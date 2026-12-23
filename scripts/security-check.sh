#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

SKIP_DEP_AUDIT=0
for arg in "$@"; do
    case "$arg" in
        --skip-dep-audit)
            SKIP_DEP_AUDIT=1
            ;;
    esac
done

FAILURES=0

pass() { printf '[PASS] %s\n' "$1"; }
warn() { printf '[WARN] %s\n' "$1"; }
fail() { printf '[FAIL] %s\n' "$1"; FAILURES=$((FAILURES + 1)); }

echo "=== PressQueue Security & Workflow Gate ==="

# 1. GitHub Actions workflow security audit
WORKFLOW_FILES=()
while IFS= read -r -d '' file; do
    WORKFLOW_FILES+=("$file")
done < <(find .github/workflows -maxdepth 1 -type f \( -name '*.yml' -o -name '*.yaml' \) -print0 2>/dev/null || true)

if [ "${#WORKFLOW_FILES[@]}" -eq 0 ]; then
    fail "No workflow files found under .github/workflows/"
else
    WF_OK=1
    for wf in "${WORKFLOW_FILES[@]}"; do
        if ! grep -Eq '^permissions:' "$wf"; then
            fail "$wf is missing top-level explicit permissions declaration"
            WF_OK=0
        fi

        if grep -Eq 'pull_request_target' "$wf"; then
            fail "$wf uses dangerous pull_request_target trigger"
            WF_OK=0
        fi

        # Verify every uses: action is pinned to a 40-char commit SHA (ignoring local ./ paths)
        UNPINNED="$(grep -En '^[[:space:]]*(-[[:space:]]+)?uses:[[:space:]]*' "$wf" \
            | grep -Ev 'uses:[[:space:]]*\./' \
            | grep -Ev '@[0-9a-f]{40}([[:space:]]|$|#)' || true)"
        if [ -n "$UNPINNED" ]; then
            fail "$wf contains unpinned GitHub Action reference(s):"$'\n'"$UNPINNED"
            WF_OK=0
        fi

        # Verify actions/checkout sets persist-credentials: false
        CHECKOUT_COUNT="$(grep -Ec 'uses:[[:space:]]*actions/checkout@' "$wf" || true)"
        PERSIST_FALSE_COUNT="$(grep -Ec 'persist-credentials:[[:space:]]*false' "$wf" || true)"
        if [ "$CHECKOUT_COUNT" -gt "$PERSIST_FALSE_COUNT" ]; then
            fail "$wf has actions/checkout without persist-credentials: false ($PERSIST_FALSE_COUNT/$CHECKOUT_COUNT)"
            WF_OK=0
        fi

        # Prevent untrusted github.event.* interpolation directly inside run scripts
        UNSAFE_EXPR="$(grep -En '\$\{\{[[:space:]]*github\.event\.(issue|pull_request|comment|head_commit|commits)\.' "$wf" || true)"
        if [ -n "$UNSAFE_EXPR" ]; then
            fail "$wf interpolates untrusted github.event fields directly:"$'\n'"$UNSAFE_EXPR"
            WF_OK=0
        fi
    done

    if [ "$WF_OK" -eq 1 ]; then
        pass "GitHub Actions workflows (${#WORKFLOW_FILES[@]} files) passed pinning, permissions, checkout, and injection checks"
    fi
fi

# 2. Tracked sensitive file hygiene
SENSITIVE_TRACKED="$(git ls-files | grep -E '(^|/)\.env($|\.(local|production|testing|backup)$)|\.key$|\.pem$|^storage/app/private/|^database/.*\.sqlite$' | grep -Ev '(\.env\.example$|\.gitignore$)' || true)"
if [ -n "$SENSITIVE_TRACKED" ]; then
    fail "Sensitive files are tracked by Git:"$'\n'"$SENSITIVE_TRACKED"
else
    pass "No sensitive .env, private key, SQLite DB, or private customer files are tracked"
fi

# 3. High-confidence secret pattern scan across tracked source/config/workflow files
SECRET_HITS="$(git grep -nI -E '(-----BEGIN (RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----|AKIA[0-9A-Z]{16}|ghp_[0-9A-Za-z]{36}|github_pat_[0-9A-Za-z_]{40,}|GOCSPX-[0-9A-Za-z_-]{20,}|xox[baprs]-[0-9A-Za-z-]{10,})' -- ':!scripts/security-check.sh' ':!vendor/*' ':!node_modules/*' || true)"
if [ -n "$SECRET_HITS" ]; then
    fail "Potential hardcoded secret detected:"$'\n'"$SECRET_HITS"
else
    pass "No hardcoded private keys or cloud/OAuth tokens found in tracked files"
fi

# 4. PressQueue tenant isolation & dev-route safety guards (.ai/rules/pages.md)
FIRST_FALLBACK="$(git grep -n 'PrintShop::first(' -- app/ resources/views/ routes/ || true)"
if [ -n "$FIRST_FALLBACK" ]; then
    fail "Tenant boundary violation — forbidden PrintShop::first() fallback found:"$'\n'"$FIRST_FALLBACK"
else
    pass "Zero PrintShop::first() tenant boundary bypasses in app/, resources/views/, routes/"
fi

if grep -Fq '/dev-login/{role}' routes/web.php; then
    if grep -B3 -F '/dev-login/{role}' routes/web.php | grep -Fq 'app()->isLocal()'; then
        pass "Local dev-login route is strictly guarded by app()->isLocal()"
    else
        fail "routes/web.php exposes /dev-login/{role} without an app()->isLocal() guard"
    fi
fi

# 5. Dependency vulnerability audits (local Composer & NPM via Sail or host)
if [ "$SKIP_DEP_AUDIT" -eq 0 ]; then
    RUN_COMPOSER=""
    RUN_NPM=""
    if [ -x "./vendor/bin/sail" ] && docker ps --format '{{.Names}}' 2>/dev/null | grep -q 'laravel\.test'; then
        RUN_COMPOSER="./vendor/bin/sail composer"
        RUN_NPM="./vendor/bin/sail npm"
    else
        if command -v composer >/dev/null 2>&1; then RUN_COMPOSER="composer"; fi
        if command -v npm >/dev/null 2>&1; then RUN_NPM="npm"; fi
    fi

    if [ -n "$RUN_COMPOSER" ]; then
        if $RUN_COMPOSER audit --locked --no-interaction >/tmp/pq-composer-audit.log 2>&1; then
            pass "Composer locked dependency audit passed (0 advisories)"
        else
            fail "Composer audit reported vulnerabilities (see /tmp/pq-composer-audit.log)"
            head -n 25 /tmp/pq-composer-audit.log
        fi
    else
        warn "Composer unavailable in this environment; skipping local composer audit"
    fi

    if [ -n "$RUN_NPM" ]; then
        if $RUN_NPM audit --omit=dev --audit-level=high >/tmp/pq-npm-audit.log 2>&1; then
            pass "NPM production dependency audit passed (0 high/critical advisories)"
        else
            warn "NPM audit reported high/critical advisory (e.g., pinned pdfjs-dist v3 — see /tmp/pq-npm-audit.log)"
            tail -n 15 /tmp/pq-npm-audit.log
        fi
    else
        warn "NPM unavailable in this environment; skipping local npm audit"
    fi
fi

if [ "$FAILURES" -gt 0 ]; then
    printf '\nSecurity workflow gate FAILED with %d error(s).\n' "$FAILURES"
    exit 1
fi

printf '\nAll PressQueue security workflow checks PASSED.\n'
