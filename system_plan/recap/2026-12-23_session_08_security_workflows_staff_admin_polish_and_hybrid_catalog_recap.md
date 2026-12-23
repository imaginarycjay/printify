# PressQueue v2 — Session 08 Recap (Security Workflows, Staff & Admin Polish, PakiPrint Catalog Audit, and Hybrid Catalog & Tarpaulin Architecture)

- **Date:** 2026-12-23
- **Active Branch:** `main` (`87c47ca`, pushed to `origin/main`; this recap file is newly added after `87c47ca`)
- **Branch Lineage & Key Commits:**
  - `customer-dashboard-improvement`: `613930b` *(Session 06 five-pillar upgrades — merged into `main`)*
  - `business-owner-dashboard-improvement`: `db94f63` *(Session 07 `OWN-1`–`OWN-5` + Session 08 security workflows, dependency updates, and Staff/Admin dashboard polish — merged into `main` at `0d6bf7b`)*
  - `main` CI fixes: `66f2086` (`actionlint` `SC2129`) and `6650916` (`zizmor` commit-SHA pin for `shivammathur/setup-php@2.41.0`)
  - `feat/hybrid-catalog-product-builder`: `96ec624` (`CAT-1`), `d7b0ffb` (`CAT-2`), `a364a88` (`CAT-3`), `7034937` (`CAT-4`), `73e59e9` (`CAT-5`) — pushed to `origin/feat/hybrid-catalog-product-builder` and merged into `main` via `--no-ff` at **`87c47ca`**
  - `ui-polish`: `6f09d33` *(historical pre-merge baseline)*
- **Authoritative Plans & Prior Recaps:**
  - `system_plan/pressqueue_v2_system_implementation_plan.md` *(base `WP-0`–`WP-5` roadmap — complete)*
  - `system_plan/pressqueue_v2_owner_dashboard_improvement_plan.md` *(`OWN-1`–`OWN-5` roadmap — complete & merged)*
  - `system_plan/recap/2026-12-23_session_07_pakiprint_owner_audit_and_owner_dashboard_upgrades_recap.md` *(Session 07 owner portal upgrades)*
  - `system_plan/recap/2026-12-23_session_06_pakiprint_audit_and_five_pillar_upgrades_recap.md` *(Session 06 5-pillar customer/platform upgrades)*
  - `system_plan/recap/2026-12-09_session_05_panel2_nelson_preroute_revisions_recap.md` *(capstone manuscript routing status)*
- **Dependency & Runtime Updates (`edfe132`):**
  - Aligned GitHub Actions CI PHP version with local Sail (**PHP `8.5`**).
  - Non-breaking Composer updates (`laravel/framework` `13.24.0 → 13.49.0`, `laravel/fortify` `1.37.3 → 1.45.0`, `guzzlehttp/guzzle` `7.15.3 → 8.8.1`, `livewire/livewire` `4.4.0 → 4.4.13`, `livewire/flux` `2.16.0 → 2.22.0`), reducing locked Composer security advisories from **181 → 0**.
  - Non-breaking `npm audit fix` (patching Vite advisories while keeping `pdfjs-dist` pinned to v3 to preserve existing PDF preflight imports).
- **Database Migrations Added & Executed (`3` new migrations, all applied cleanly to PostgreSQL 18 via Sail):**
  1. `database/migrations/2026_12_23_000008_create_catalog_products_tables.php` (`catalog_products`, `catalog_product_variants`, `catalog_product_option_groups`, `catalog_product_addons`, `catalog_product_form_fields`, `catalog_product_boms`)
  2. `database/migrations/2026_12_23_000009_create_tarpaulin_configs_table.php` (`tarpaulin_configs`)
  3. `database/migrations/2026_12_23_000010_add_catalog_product_refs_to_order_items_table.php` (`catalog_product_id`, `catalog_product_variant_id`)

---

## 1. Security Workflow Gate, Hardened CI & Local Pre-Push Hook (`ba6dee9`, `edfe132`, `66f2086`, `6650916`)

- **GitHub Actions Security Workflow (`.github/workflows/security.yml`):**
  - Triggers on `push`, `pull_request` to `main`, weekly schedule (`0 6 * * 1`), and `workflow_dispatch` with top-level `permissions: {}`, `persist-credentials: false`, and every third-party action pinned to an immutable 40-char commit SHA.
  - **`workflow-security`:** Audits `.github/workflows/*.yml` with `actionlint` (`v2.3.0`) and `zizmor-action` (`v0.9.2`, `advanced-security: false`, `annotations: true`).
  - **`secret-scan`:** Runs `gitleaks-action` (`v2.3.9`) over full git history plus `bash scripts/security-check.sh --skip-dep-audit`.
  - **`dependency-audit`:** Runs `dependency-review-action` (`v5.0.1`) on PRs, blocking `composer audit --locked`, and advisory `npm audit --omit=dev --audit-level=high` (summarizing pinned `pdfjs-dist` v3 cleanly in `$GITHUB_STEP_SUMMARY`).
  - **`laravel-security-gate`:** Runs PHPStan Level 7 and PressQueue's RBAC, tenant isolation, Print Bridge, public tracking, messaging, and storage telemetry Pest test suites.
- **Hardened CI & Dependabot:**
  - Updated `.github/workflows/tests.yml` to **PHP `8.5`**, added concurrency cancellation, and tightened top-level `permissions: {}`.
  - Expanded `.github/dependabot.yml` to cover `github-actions`, `composer`, and `npm`.
- **Local Pre-Push Gate:**
  - Created `scripts/security-check.sh`, `.githooks/pre-push`, and `composer security:check` in `composer.json`.
  - Activated locally via `git config core.hooksPath .githooks`; runs automatically before every `git push`.
- **Live CI Fixes Applied on `main`:**
  - `66f2086`: Grouped `$GITHUB_STEP_SUMMARY` redirects to satisfy `actionlint` shellcheck `SC2129`.
  - `6650916`: Pinned `shivammathur/setup-php` to exact `2.41.0` commit SHA (`c91f2a269170e088f7ac26baf75b2ed61772ce8a`) to satisfy `zizmor` `ref-version-mismatch`.
- **Livewire `4.4.13` Compatibility Update (`edfe132`):**
  - Updated `tests/Feature/OrderCheckoutAndPaymentTest.php` to assert HTTP `404` (`assertNotFound()`) when `ModelNotFoundException` is thrown inside a Livewire action.

---

## 2. Production Staff & Platform Admin Dashboard Polish (`db94f63`, merged at `0d6bf7b`)

- **Production Staff Dashboard (`resources/views/pages/staff/staff-dashboard.blade.php` + `app/Models/Order.php`):**
  - Added `Order::isWalkInPos()`, fixed Walk-In POS customer display (`displayCustomerName()`), `Walk-In POS` badges, and walk-in search across Kanban, List View, and Job Ticket modal.
  - Added clickable **Live Printer Fleet & Bridge Strip** (`All Printers` + per-printer status dots, active job counts, and `Bridge Online/Offline` indicators).
  - Added live shop workload badge, optional `Auto-Sync` (`wire:poll.30s`) toggle, floor filters (`My Jobs`, `Prepress / Hold`, `Revisions`), Document Printing List View metadata fixes, multi-item count (`+N more`), shelf bin/revision/hold/aging chips, and dynamic `$this->shopPrinters` in the Job Ticket modal.
  - Added `wire:key` across Kanban columns/cards and List rows, and removed duplicate `@persist('toast')`.
- **Platform Admin Governance Console (`resources/views/pages/admin-shops.blade.php` + `app/Support/Navigation.php`):**
  - Migrated to `<x-workspace-header>` with `Super Admin` badge, Quick Section Jump pills (`Moderation`, `Storage`, `Retention Policy`, `Audit Log`) with live counts, 4 upgraded KPI cards with storage quota bar, live shop search (`q`), status counts on filter tabs, strictly non-financial tenant metadata (preserving financial ledger isolation), and Governance Audit Log category filters + display limit selector (`10`/`25`/`50`).
  - Updated Admin sidebar in `app/Support/Navigation.php` with live pending-review badge and section anchor links.
- **Tests Added:** `tests/Feature/StaffAndAdminDashboardPolishTest.php` (`3` Pest tests covering staff walk-in/printer/list-view fixes, admin search/isolation/audit filters, and workflow security invariants).

---

## 3. Read-Only PakiPrint Catalog Builder Audit

A strictly read-only, non-destructive Playwright Chromium inspection (`mcr.microsoft.com/playwright:v1.59.1-noble`; zero mutations, zero credentials stored in repo) audited PakiPrint's product creation and editing flow (`/catalog/products`, `/catalog/products/create`, `/catalog/products/420/edit`, all 7 setup tabs + pricing formula modal):
- **Adopted into PressQueue v2's Tier 2 Custom Product Builder:** 6-tab product workbench (General, Variants & Pricing with Live Price Simulator, Option Groups, Add-ons, Composite Multi-Material BOM, Order Form & Artwork), area/dimension & tiered bulk pricing formulas with minimum area billing, custom order form fields, and `Setup Required` badges for incomplete products.
- **Where PressQueue v2 Surpasses PakiPrint:** Preserves dedicated Tier 1 engineering modules for complex domain services (`document_printing` PDF preflight + imposition, `thesis_binding` spine & hardbound cover rules, and `tarpaulin` roll-width waste + DPI preflight + 4-part BOQ + RIP Export) while backing every Tier 2 custom product with real multi-material BOM + `lockForUpdate()` atomic inventory deduction and unified Online + Walk-In POS + Staff Queue integration.

---

## 4. Hybrid Catalog Product Builder & Dedicated Tarpaulin Module (`CAT-1`–`CAT-5`, merged at `87c47ca`)

Executed on dedicated feature branch `feat/hybrid-catalog-product-builder` (branched off `6650916`), committed sequentially across 5 atomic Conventional Commits, pushed, and merged into `main` via `--no-ff` (`87c47ca`):

### `CAT-1` (`96ec624`) — Schema, Models & 10 PH Print Shop Starter Templates
- **Migrations:** `2026_12_23_000008_create_catalog_products_tables.php`, `2026_12_23_000009_create_tarpaulin_configs_table.php`, `2026_12_23_000010_add_catalog_product_refs_to_order_items_table.php`.
- **Models:** `app/Models/CatalogProduct.php`, `CatalogProductVariant.php`, `CatalogProductOptionGroup.php`, `CatalogProductAddon.php`, `CatalogProductFormField.php`, `CatalogProductBom.php`, `TarpaulinConfig.php`; updated `PrintShop.php`, `OrderItem.php`, `ServiceBom.php` (`USAGE_PER_AREA`).
- **Registry & Templates:**
  - Updated `app/Services/PrintServiceCatalog.php` registering `product_catalog` as a 4th pre-installed App Store hub and exposing `tier2TemplateKeys()` (`pvc_id`, `sticker`, `tshirt`, `mug`, `trophy`).
  - Created `app/Services/CatalogProductTemplateService.php` with **10 real-world PH print shop starter templates** (`pvc_id`, `sticker`, `tshirt`, `mug`, `trophy`, `calling_cards`, `flyers_brochures`, `certificates`, `lamination`, `sintra_signage`) plus `instantiateForShop()` and `ensureTemplateForAppStoreKey()`.
  - Updated `tests/Feature/BusinessOwnerWizardTest.php` (`assertCount(12)`).

### `CAT-2` (`d7b0ffb`) — Pricing Engines, Composite BOM Locks & Checkout/POS Services
- **`app/Services/CatalogProductPricingService.php`:** Calculates `fixed`, `area_formula` (with `min_area_units` floor), and `tiered` bulk pricing, option group modifiers, per-unit/per-order add-ons, and validates custom form fields.
- **`app/Services/TarpaulinPricingService.php`:** Enforces roll-width rules, computes `consumed_roll_sqft` (including roll waste), eyelet/seaming/dowel hardware pricing, eco-solvent ink ml, and image DPI threshold checks.
- **`app/Services/InventoryDeductionService.php`:** Extended atomic `lockForUpdate()` stock reservation & deduction for composite `CatalogProductBom` recipes, inventory-linked add-ons, and 4-part Tarpaulin BOQ (roll media sqft + eco-solvent ink ml + eyelets + dowels).
- **`app/Services/OrderCheckoutService.php` & `app/Services/CounterPosService.php`:** Added `validateArtworkUpload()` and matching `custom_product` and `tarpaulin` checkout/walk-in POS branches.

### `CAT-3` (`a364a88`) — Tier 2 PakiPrint-Style 6-Tab Custom Product Builder
- **`resources/views/pages/owner/catalog/index.blade.php` (`/owner/catalog`):** KPI strip, search/category/status filters, `Setup Required` badges, **10 PH Starter Templates + Blank Custom Product** picker modal, duplicate, toggle active, and delete actions.
- **`resources/views/pages/owner/catalog/edit.blade.php` (`/owner/catalog/{product}/edit`):** 6-tab workbench (`General`, `Variants & Pricing` with Live Price Simulator, `Options`, `Add-ons`, `Composite Multi-Material BOM & Stock`, `Order Form & Artwork`).
- **Routing, Navigation & App Store Auto-Seeding:** Wired `routes/web.php`, `app/Support/Navigation.php` (sidebar + `backTarget()`), and `resources/views/pages/owner/owner-dashboard.blade.php` (toggling Tier 2 App Store keys automatically seeds the matching starter template via `ensureTemplateForAppStoreKey()`).

### `CAT-4` (`7034937`) — Tier 1 Dedicated Wide-Format Tarpaulin Module
- **`resources/views/pages/owner/tarpaulin-printing.blade.php` (`/owner/tarpaulin`):** 4-tab owner configurator (`Roll Media & Rates`, `Finishing & Hardware`, `Multi-Material BOQ`, `DPI & Wide-Format Rules`).
- **`resources/views/pages/customer/tarpaulin-order-wizard.blade.php`:** Dedicated customer tarpaulin wizard with proportional live preview, roll-width validation, client-side Alpine `Image` DPI preflight check, finishing/hardware options, and checkout.

### `CAT-5` (`73e59e9`) — Storefront, Dynamic Custom Product Wizard, POS, Staff Queue & Tests
- **`resources/views/pages/customer/custom-product-order-wizard.blade.php`:** Dynamically rendered wizard driven by `CatalogProduct` variants, pricing mode, option groups, add-ons, custom form fields, and artwork upload rules.
- **`resources/views/pages/shop.blade.php`:** Added Flagship Tarpaulin service card, Custom Print Products catalog grid, and fixed a pre-existing literal `&amp;` escape in the storefront subtitle (`Shop directory & services`).
- **`resources/views/pages/owner/pos.blade.php`:** Added `Tarpaulin` and `Custom Products` builder tabs to Walk-In Counter POS.
- **`resources/views/pages/staff/staff-dashboard.blade.php`:** Added `Tarpaulin` and `Custom Products` category filters, card/list/ticket metadata rendering, and wide-format **RIP Export** link on tarpaulin items.
- **Tests Added:**
  - `tests/Feature/HybridCatalogProductBuilderTest.php`
  - `tests/Feature/TarpaulinServiceModuleTest.php`

---

## 5. Verification Results (Verified on `main` at `87c47ca`)

| Gate | Command / Tool | Result |
| :--- | :--- | :--- |
| **Database Migrations** | `./vendor/bin/sail artisan migrate --force` | **PASS** — 3 new migrations (`000008`–`000010`) applied cleanly to PostgreSQL 18 |
| **Laravel Pint** | `./vendor/bin/sail bin pint --test` (via `composer test`) | **PASS** — `0` formatting issues |
| **PHPStan Static Analysis (Level 7)** | `./vendor/bin/sail composer types:check` | **PASS** — `127/127` files, **`0` errors** |
| **Full Pest 5 Suite (on `main`)** | `./vendor/bin/sail composer test` | **PASS** — **`188` passed (`1,518` assertions)** in `14.36s` |
| **Vite Production Build** | `./vendor/bin/sail npm run build` | **PASS** — built cleanly in `1.89s` |
| **Local Security Gate** | `bash scripts/security-check.sh` & `.githooks/pre-push` | **PASS** — `0` Composer advisories (non-blocking warning only for pinned `pdfjs-dist` v3) |
| **Live Browser QA (Playwright Chromium)** | `1440×900` desktop + `390×844` mobile across 10 hybrid catalog & tarpaulin screens | **PASS** — **`10/10` screens**, **`0` console/JS errors**, **`0` horizontal overflow** |
| **GitHub Actions `security` on `main` (`87c47ca`)** | Run `51336984606` | **PASS** — all 4 jobs green (`Audit GitHub Actions Workflows`, `Secret & Hygiene Scan`, `Dependency Vulnerability Audit`, `Static Security & Tenant Isolation Gate`) |
| **GitHub Actions `tests` on `main` (`87c47ca`)** | Run `51336984610` | **PASS** — `ci` completed with `success` |

---

## 6. Open Items & Recommended Next Steps

1. **Commit & Push This Session 08 Recap:** `system_plan/recap/2026-12-23_session_08_security_workflows_staff_admin_polish_and_hybrid_catalog_recap.md` is currently untracked on `main` — commit and push it if you want it persisted on GitHub before starting the next milestone.
2. **Optional Tier 1 Module (`rush_id_photo`):** Deferred by design during Session 08; implement when you are ready for a dedicated Rush ID photo layout/crop generator (`1x1`, `2x2`, passport gang-sheet).
3. **Dependabot PRs & `pdfjs-dist` v6 Upgrade:** Dependabot opened automated update branches on GitHub (including `pdfjs-dist` `6.5.438`, `laravel-vite-plugin` `3.2.1`, `tailwindcss` `4.3.5`, and GitHub Actions updates). Review/merge safe minor updates and plan a dedicated PR if migrating PDF preflight from `pdfjs-dist` v3 to v6.
4. **Optional Local Dev DB Cleanup:** Live QA ensured sample `sintra_signage` products and enabled `tarpaulin` configs exist on local dev shops `1` (`Kabacan Academic Press`) and `4`. Keep for manual testing or clean up if a fresh seed is preferred.
5. **Capstone Manuscript & Screenshot Sync:** When ready to update `capstone_paper/outline_paper/`, recapture fresh Light-Mode UI screenshots (including the Hybrid Custom Product Builder, Dedicated Tarpaulin Configurator/Wizard, Walk-In POS, Staff Queue, and Admin Governance Console) and sync documentation while keeping all **17 locked FR titles (`FR-01`–`FR-17`)** intact.
