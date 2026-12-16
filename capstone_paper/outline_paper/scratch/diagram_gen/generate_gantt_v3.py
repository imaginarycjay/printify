#!/usr/bin/env python3
"""
Generate PressQueue_Gantt_Chart_v3.png (Super-HD, Short-Bond-Paper Readable).

Improvements over v2:
- Removes the bottom legend bar completely.
- Removes all extra outer white margin beyond the crisp table border.
- Removes the mostly-empty Duration column (moves phase durations neatly onto each phase header)
  and uses compact portrait-friendly dimensions (1034x1138 logical @ 4x -> 4136x4552px, ~713 DPI at 5.80").
- Upgrades typography by >2.1x printed size with high-contrast #0f172a ink for effortless reading on short bond paper.
- Replaces the risky Phase 5 milestone ("PressQueue Ready for Deployment") and "capstone handover"
  with defense-safe wording aligned with functional-testing + deployment-readiness-planning scope:
  "Readiness Plan & Manuscript Complete (Dec 30, 2026)".
- Runs an automated Chromium DOM bounding-box & collision audit before saving the final PNG.
"""

from __future__ import annotations

import html
import os
import re
import shutil
import subprocess
from pathlib import Path

ROOT = Path(__file__).resolve().parents[4]
OUT_PNG = ROOT / "capstone_paper" / "outline_paper" / "diagrams" / "PressQueue_Gantt_Chart_v3.png"
CHROME_EXE = "/mnt/c/Program Files/Google/Chrome/Application/chrome.exe"
WIN_TEMP_LINUX = Path("/mnt/c/Users/imagi/AppData/Local/Temp")
WIN_TEMP_WIN = r"C:\Users\imagi\AppData\Local\Temp"

SCALE = 4  # 4x super-HD (~713 DPI when printed at 5.80" width on short bond paper)

COLORS = {
    "bg": "#ffffff",
    "stroke": "#0f172a",
    "navyHeader": "#1b2e4b",
    "headerDivider": "#3b5276",
    "textPrimary": "#0f172a",
    "textBody": "#1e293b",
    "textMuted": "#334155",
    "gridRow": "#cbd5e1",
    "gridCol": "#94a3b8",
    "calloutStroke": "#334155",
    "leaderStroke": "#334155",
}

FONT_STACK = "'Segoe UI', 'Liberation Sans', Arial, sans-serif"


def esc(text: str) -> str:
    return html.escape(text, quote=True)


def build_gantt_svg() -> tuple[int, int, str]:
    # Flush outer border: 1px inset with 2px stroke = 0px wasted whitespace outside border
    TABLE_X = 1
    TABLE_Y = 1
    COL1_W = 492
    MONTH_W = 90
    TIME_X = TABLE_X + COL1_W
    TABLE_W = COL1_W + 6 * MONTH_W  # 1032
    TABLE_RIGHT = TABLE_X + TABLE_W  # 1033

    HEADER_H = 52
    PHASE_H = 42
    TASK_H = 38

    MONTH_DAYS = [31, 31, 30, 31, 30, 31]  # Jul..Dec 2026
    months = ["Jul 2026", "Aug 2026", "Sep 2026", "Oct 2026", "Nov 2026", "Dec 2026"]

    def date_x(month: int, day: int, is_end: bool = False) -> int:
        m_idx = month - 7
        days_in_m = MONTH_DAYS[m_idx]
        frac = day / days_in_m if is_end else (day - 1) / days_in_m
        x = round(TIME_X + (m_idx + frac) * MONTH_W)
        # Keep right-most end/diamond cleanly inside outer border without clipping
        if is_end:
            x = min(x, TABLE_RIGHT - 11)
        return x

    phases = [
        {
            "title": "1. Requirements Analysis",
            "duration": "Jul – Early Aug 2026",
            "color": "#3b82c4",
            "tint": "#e6f0fa",
            "milestone": {
                "month": 8,
                "day": 7,
                "label": "Requirements Approved",
                "dateLabel": "(Aug 7, 2026)",
                "placement": "right",
                "boxW": 212,
            },
            "tasks": [
                {"text": "1.1 Audit local printing shop & prepress workflows", "s": (7, 1), "e": (7, 14)},
                {"text": "1.2 Define multi-tenant boundaries & workload rules", "s": (7, 10), "e": (7, 24)},
                {"text": "1.3 Specify multi-printer scheduling & BOM rules", "s": (7, 18), "e": (7, 31)},
                {"text": "1.4 Finalize SRS (FR-01–FR-17) & verification plan", "s": (7, 27), "e": (8, 7)},
            ],
        },
        {
            "title": "2. System and UI/UX Design",
            "duration": "Aug – Mid Sep 2026",
            "color": "#6b5bb8",
            "tint": "#ede9fa",
            "milestone": {
                "month": 9,
                "day": 14,
                "label": "Design Approved",
                "dateLabel": "(Sep 14, 2026)",
                "placement": "right",
                "boxW": 170,
            },
            "tasks": [
                {"text": "2.1 Design multi-tenant architecture & 18-table ERD", "s": (8, 8), "e": (8, 22)},
                {"text": "2.2 Model modular Use Case, Class & Activity Diagrams", "s": (8, 18), "e": (9, 2)},
                {"text": "2.3 Design Editorial Light-Mode role UI & navigation", "s": (8, 28), "e": (9, 11)},
                {"text": "2.4 Review & finalize system design and test specs", "s": (9, 6), "e": (9, 14)},
            ],
        },
        {
            "title": "3. Implementation",
            "duration": "Mid Sep – Mid Nov 2026",
            "color": "#2f8f8b",
            "tint": "#e1f3f2",
            "milestone": {
                "month": 11,
                "day": 15,
                "label": "Core Implementation Complete",
                "dateLabel": "(Nov 15, 2026)",
                "placement": "left-corridor",
                "boxW": 258,
            },
            "tasks": [
                {"text": "3.1 Build auth, tenant governance & workspace isolation", "s": (9, 15), "e": (9, 27)},
                {"text": "3.2 Build shop ops, printer fleet & service/BOM catalog", "s": (9, 25), "e": (10, 10)},
                {"text": "3.3 Build marketplace, multi-item cart & 50%/100% billing", "s": (10, 6), "e": (10, 21)},
                {"text": "3.4 Build prepress locks, spec revisions & refund ledger", "s": (10, 18), "e": (11, 1)},
                {"text": "3.5 Build printer queue, failover, direct print & QA", "s": (10, 27), "e": (11, 10)},
                {"text": "3.6 Build reports (Print/PDF/CSV), alerts & TTL cleanup", "s": (11, 4), "e": (11, 15)},
            ],
        },
        {
            "title": "4. Testing and Refinement",
            "duration": "Mid Nov – Mid Dec 2026",
            "color": "#cf8622",
            "tint": "#fcf1df",
            "milestone": {
                "month": 12,
                "day": 12,
                "label": "Testing & Refinement Complete",
                "dateLabel": "(Dec 12, 2026)",
                "placement": "left-corridor",
                "boxW": 262,
            },
            "tasks": [
                {"text": "4.1 Prepare isolated multi-tenant datasets & sample files", "s": (11, 16), "e": (11, 20)},
                {"text": "4.2 Execute Smoke Testing (ST-01–ST-12) across 4 roles", "s": (11, 19), "e": (11, 24)},
                {"text": "4.3 Execute Role-Based Functional Testing (FT-01–FT-46)", "s": (11, 23), "e": (12, 4)},
                {"text": "4.4 Refine defects, UI consistency & universal navigation", "s": (12, 1), "e": (12, 8)},
                {"text": "4.5 Conduct targeted Regression Testing & verification", "s": (12, 7), "e": (12, 12)},
            ],
        },
        {
            "title": "5. Deployment Planning and Readiness",
            "duration": "Mid – End Dec 2026",
            "color": "#4e8f3c",
            "tint": "#e7f3e3",
            "milestone": {
                "month": 12,
                "day": 30,
                "label": "Readiness Plan & Manuscript Complete",
                "dateLabel": "(Dec 30, 2026)",
                "placement": "left-corridor",
                "boxW": 310,
            },
            "tasks": [
                {"text": "5.1 Document proposed VPS topology & security specs", "s": (12, 13), "e": (12, 18)},
                {"text": "5.2 Prepare operational fallback & recovery procedures", "s": (12, 16), "e": (12, 22)},
                {"text": "5.3 Finalize technical docs, diagrams & UI captures", "s": (12, 19), "e": (12, 25)},
                {"text": "5.4 Complete final manuscript & documentation package", "s": (12, 21), "e": (12, 30)},
            ],
        },
    ]

    body_h = sum(PHASE_H + len(p["tasks"]) * TASK_H for p in phases)
    TABLE_H = HEADER_H + body_h
    width = TABLE_W + 2
    height = TABLE_H + 2

    parts: list[str] = []

    # Table background
    parts.append(
        f'<rect x="{TABLE_X}" y="{TABLE_Y}" width="{TABLE_W}" height="{TABLE_H}" fill="#ffffff" />'
    )

    # Header row
    parts.append(
        f'<rect x="{TABLE_X}" y="{TABLE_Y}" width="{TABLE_W}" height="{HEADER_H}" fill="{COLORS["navyHeader"]}" />'
    )
    parts.append(
        f'<text x="{TABLE_X + 16}" y="{TABLE_Y + 33}" font-size="17" font-weight="700" fill="#ffffff">Phase / Activity</text>'
    )
    for idx, m_label in enumerate(months):
        mx = TIME_X + idx * MONTH_W + MONTH_W / 2
        parts.append(
            f'<text x="{mx:.1f}" y="{TABLE_Y + 33}" text-anchor="middle" font-size="16" font-weight="700" fill="#ffffff">{esc(m_label)}</text>'
        )

    # Render phase bands and task rows
    cur_y = TABLE_Y + HEADER_H
    phase_geoms = []

    for p_idx, phase in enumerate(phases):
        phase_top = cur_y
        # Full-width phase tint band
        parts.append(
            f'<rect x="{TABLE_X}" y="{cur_y}" width="{TABLE_W}" height="{PHASE_H}" fill="{phase["tint"]}" />'
        )
        parts.append(
            f'<line x1="{TABLE_X}" y1="{cur_y}" x2="{TABLE_RIGHT}" y2="{cur_y}" stroke="#94a3b8" stroke-width="1.2" />'
        )
        # Invisible container box for DOM check of COL1 phase row
        phase_row_id = f"phase-row-{p_idx}"
        parts.append(
            f'<rect x="{TABLE_X}" y="{cur_y}" width="{COL1_W}" height="{PHASE_H}" fill="none" stroke="none" data-container-id="{phase_row_id}" />'
        )
        parts.append(
            f'<text x="{TABLE_X + 14}" y="{cur_y + 27}" font-size="16" font-weight="700" fill="{COLORS["textPrimary"]}" data-box-id="{phase_row_id}" data-phase-title="{p_idx}">{esc(phase["title"])}</text>'
        )
        parts.append(
            f'<text x="{TIME_X - 12}" y="{cur_y + 26.5}" text-anchor="end" font-size="13" font-weight="600" fill="{COLORS["textMuted"]}" data-box-id="{phase_row_id}" data-phase-dur="{p_idx}">{esc(phase["duration"])}</text>'
        )

        cur_y += PHASE_H
        task_geoms = []

        for t_idx, task in enumerate(phase["tasks"]):
            row_y = cur_y
            task_row_id = f"task-row-{p_idx}-{t_idx}"
            # Subtle zebra shading on alternate task rows for effortless horizontal eye tracking
            if t_idx % 2 == 1:
                parts.append(
                    f'<rect x="{TABLE_X}" y="{row_y}" width="{TABLE_W}" height="{TASK_H}" fill="#f8fafc" />'
                )
            parts.append(
                f'<line x1="{TABLE_X}" y1="{row_y}" x2="{TABLE_RIGHT}" y2="{row_y}" stroke="{COLORS["gridRow"]}" stroke-width="1.0" />'
            )
            parts.append(
                f'<rect x="{TABLE_X}" y="{row_y}" width="{COL1_W}" height="{TASK_H}" fill="none" stroke="none" data-container-id="{task_row_id}" />'
            )
            parts.append(
                f'<text x="{TABLE_X + 20}" y="{row_y + 24.5}" font-size="15" font-weight="500" fill="{COLORS["textPrimary"]}" data-box-id="{task_row_id}">{esc(task["text"])}</text>'
            )

            sx = date_x(task["s"][0], task["s"][1], is_end=False)
            ex = date_x(task["e"][0], task["e"][1], is_end=True)
            bar_w = max(14, ex - sx)
            bar_y = row_y + 8
            bar_h = TASK_H - 16  # 22px tall crisp bar

            parts.append(
                f'<rect x="{sx}" y="{bar_y}" width="{bar_w}" height="{bar_h}" rx="4" fill="{phase["color"]}" data-obstacle-for="callout" data-label="{esc(task["text"])}" />'
            )

            task_geoms.append(
                {
                    "rowY": row_y,
                    "barY": bar_y,
                    "barH": bar_h,
                    "sx": sx,
                    "ex": ex,
                    "cy": row_y + TASK_H / 2,
                }
            )
            cur_y += TASK_H

        phase_geoms.append(
            {
                "phase": phase,
                "phaseTop": phase_top,
                "phaseBottom": cur_y,
                "taskGeoms": task_geoms,
            }
        )

    # Vertical column dividers
    parts.append(
        f'<line x1="{TIME_X}" y1="{TABLE_Y + HEADER_H}" x2="{TIME_X}" y2="{TABLE_Y + TABLE_H}" stroke="{COLORS["gridCol"]}" stroke-width="1.3" />'
    )
    parts.append(
        f'<line x1="{TIME_X}" y1="{TABLE_Y}" x2="{TIME_X}" y2="{TABLE_Y + HEADER_H}" stroke="{COLORS["headerDivider"]}" stroke-width="1.2" />'
    )
    for i in range(1, 6):
        vx = TIME_X + i * MONTH_W
        parts.append(
            f'<line x1="{vx}" y1="{TABLE_Y + HEADER_H}" x2="{vx}" y2="{TABLE_Y + TABLE_H}" stroke="{COLORS["gridRow"]}" stroke-width="1.1" />'
        )
        parts.append(
            f'<line x1="{vx}" y1="{TABLE_Y}" x2="{vx}" y2="{TABLE_Y + HEADER_H}" stroke="{COLORS["headerDivider"]}" stroke-width="1.1" />'
        )

    # Phase dependency arrows, milestone diamonds, and callout boxes on top of grid
    for idx, pg in enumerate(phase_geoms):
        ms = pg["phase"]["milestone"]
        last_task = pg["taskGeoms"][-1]
        dm_x = date_x(ms["month"], ms["day"], is_end=True)
        dm_y = last_task["cy"]
        dm_r = 8.5

        # Phase dependency arrow from this milestone to next phase's first bar
        # Clean Z-connector stepping slightly left inside the next phase band so the arrowhead enters pointing RIGHT
        if idx < len(phase_geoms) - 1:
            next_pg = phase_geoms[idx + 1]
            next_first = next_pg["taskGeoms"][0]
            mid_y = next_first["cy"]
            jog_y = next_pg["phaseTop"] + PHASE_H / 2
            jog_x = min(dm_x, next_first["sx"]) - 14
            parts.append(
                f'<path d="M {dm_x} {dm_y + dm_r:.1f} L {dm_x} {jog_y:.1f} '
                f'L {jog_x} {jog_y:.1f} L {jog_x} {mid_y:.1f} L {next_first["sx"] - 2} {mid_y:.1f}" '
                f'fill="none" stroke="{COLORS["stroke"]}" stroke-width="1.9" stroke-linejoin="round" '
                f'marker-end="url(#arrow-solid)" />'
            )

        # Milestone diamond
        d_pts = (
            f"{dm_x},{dm_y - dm_r:.1f} "
            f"{dm_x + dm_r:.1f},{dm_y:.1f} "
            f"{dm_x},{dm_y + dm_r:.1f} "
            f"{dm_x - dm_r:.1f},{dm_y:.1f}"
        )
        parts.append(
            f'<polygon points="{d_pts}" fill="{COLORS["navyHeader"]}" stroke="#ffffff" stroke-width="1.5" '
            f'data-obstacle-for="callout" data-label="Milestone {esc(ms["label"])}" />'
        )

        # Callout box
        box_w = ms["boxW"]
        box_h = 46
        callout_id = f"ms-callout-{idx}"

        if ms["placement"] == "right":
            bx = dm_x + 22
            by = round(dm_y - box_h / 2)
            parts.append(
                f'<line x1="{dm_x + dm_r:.1f}" y1="{dm_y:.1f}" x2="{bx}" y2="{dm_y:.1f}" '
                f'stroke="{COLORS["leaderStroke"]}" stroke-width="1.5" />'
            )
        else:
            # 'left-corridor': spaciously positioned left of the last two bars,
            # leader routes cleanly along the 16px horizontal corridor between the penultimate and final task bar
            prev_task = pg["taskGeoms"][-2]
            gap_y = last_task["rowY"]  # exact midpoint of 16px clear corridor between prev_task bar and last_task bar
            # Position box cleanly to the left of prev_task bar (with >= 28px clearance)
            bx = prev_task["sx"] - box_w - 30
            bx = max(TIME_X + 12, bx)
            by = round(gap_y - box_h / 2)
            parts.append(
                f'<path d="M {bx + box_w} {gap_y} L {dm_x} {gap_y} L {dm_x} {dm_y - dm_r - 1:.1f}" '
                f'fill="none" stroke="{COLORS["leaderStroke"]}" stroke-width="1.5" />'
            )

        parts.append(
            f'<rect x="{bx}" y="{by}" width="{box_w}" height="{box_h}" rx="5" fill="#ffffff" '
            f'stroke="{COLORS["calloutStroke"]}" stroke-width="1.5" '
            f'data-container-id="{callout_id}" data-collision-group="callout" />'
        )
        parts.append(
            f'<text x="{bx + box_w / 2:.1f}" y="{by + 19.5}" text-anchor="middle" '
            f'font-size="14" font-weight="700" fill="{COLORS["textPrimary"]}" data-box-id="{callout_id}">{esc(ms["label"])}</text>'
        )
        parts.append(
            f'<text x="{bx + box_w / 2:.1f}" y="{by + 37.5}" text-anchor="middle" '
            f'font-size="13" font-weight="600" fill="{COLORS["textMuted"]}" data-box-id="{callout_id}">{esc(ms["dateLabel"])}</text>'
        )

    # Outer table border flush on top
    parts.append(
        f'<rect x="{TABLE_X}" y="{TABLE_Y}" width="{TABLE_W}" height="{TABLE_H}" fill="none" stroke="{COLORS["stroke"]}" stroke-width="2" />'
    )

    body = "\n".join(parts)
    svg = f"""<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="{width}" height="{height}" viewBox="0 0 {width} {height}">
  <defs>
    <marker id="arrow-solid" viewBox="0 0 10 10" refX="8.6" refY="5" markerWidth="7" markerHeight="7" orient="auto">
      <path d="M 0 1.2 L 9 5 L 0 8.8 z" fill="{COLORS["stroke"]}"/>
    </marker>
    <style>
      text {{ font-family: {FONT_STACK}; }}
    </style>
  </defs>
  <rect x="0" y="0" width="{width}" height="{height}" fill="{COLORS["bg"]}" />
  {body}
</svg>"""
    return width, height, svg


def run_audit_and_render(width: int, height: int, svg: str) -> None:
    audit_html_path = WIN_TEMP_LINUX / "pressqueue_gantt_v3_audit.html"
    render_html_path = WIN_TEMP_LINUX / "pressqueue_gantt_v3_render.html"
    tmp_png_linux = WIN_TEMP_LINUX / "pressqueue_gantt_v3.png"
    tmp_png_win = f"{WIN_TEMP_WIN}\\pressqueue_gantt_v3.png"

    audit_script = f"""
<script>
window.addEventListener('load', () => {{
  const W = {width}, H = {height};
  const errors = [];
  const svg = document.querySelector('svg');
  const intersect = (a, b, tol = 1.0) =>
    a.left < b.right - tol && a.right > b.left + tol &&
    a.top < b.bottom - tol && a.bottom > b.top + tol;

  const containers = new Map();
  svg.querySelectorAll('[data-container-id]').forEach((el) => {{
    containers.set(el.getAttribute('data-container-id'), el.getBoundingClientRect());
  }});

  // 1. Text fits inside container with safe horizontal padding
  svg.querySelectorAll('[data-box-id]').forEach((textEl) => {{
    const boxId = textEl.getAttribute('data-box-id');
    const br = containers.get(boxId);
    if (!br) {{ errors.push('Missing container ' + boxId); return; }}
    const tr = textEl.getBoundingClientRect();
    const minPadX = boxId.startsWith('ms-callout') ? 6 : 8;
    if (tr.left < br.left + minPadX - 1 || tr.right > br.right - minPadX + 1 || tr.top < br.top - 1 || tr.bottom > br.bottom + 1) {{
      errors.push('Text overflow in ' + boxId + ': "' + textEl.textContent.trim() + '" text=[' +
        Math.round(tr.left)+','+Math.round(tr.top)+','+Math.round(tr.right)+','+Math.round(tr.bottom)+'] vs box=[' +
        Math.round(br.left)+','+Math.round(br.top)+','+Math.round(br.right)+','+Math.round(br.bottom)+']');
    }}
  }});

  // 2. Phase title vs phase duration clearance
  for (let i = 0; i < 5; i++) {{
    const t = svg.querySelector('[data-phase-title="' + i + '"]');
    const d = svg.querySelector('[data-phase-dur="' + i + '"]');
    if (t && d) {{
      const tr = t.getBoundingClientRect(), dr = d.getBoundingClientRect();
      if (tr.right > dr.left - 12) {{
        errors.push('Phase ' + i + ' title too close to duration: titleRight=' + Math.round(tr.right) + ' durLeft=' + Math.round(dr.left));
      }}
    }}
  }}

  // 3. Callout boxes vs obstacles (bars, diamonds) and each other
  const callouts = [];
  svg.querySelectorAll('[data-collision-group="callout"]').forEach((el) => {{
    callouts.push({{ id: el.getAttribute('data-container-id'), rect: el.getBoundingClientRect() }});
  }});
  for (let i = 0; i < callouts.length; i++) {{
    for (let j = i + 1; j < callouts.length; j++) {{
      if (intersect(callouts[i].rect, callouts[j].rect, 1.0)) {{
        errors.push('Callout overlap: ' + callouts[i].id + ' vs ' + callouts[j].id);
      }}
    }}
  }}
  svg.querySelectorAll('[data-obstacle-for="callout"]').forEach((obs) => {{
    const or = obs.getBoundingClientRect();
    for (const c of callouts) {{
      if (intersect(or, c.rect, 1.0)) {{
        errors.push('Obstacle collision: ' + c.id + ' hits "' + obs.getAttribute('data-label') + '"');
      }}
    }}
  }});

  // 4. Viewport bounds check
  svg.querySelectorAll('rect, polygon, path, text').forEach((el) => {{
    const r = el.getBoundingClientRect();
    if (r.width === 0 && r.height === 0) return;
    if (r.left < -1 || r.top < -1 || r.right > W + 1 || r.bottom > H + 1) {{
      errors.push('Out of bounds <' + el.tagName + '> "' + (el.textContent || '').trim().slice(0, 30) + '"');
    }}
  }});

  const out = document.createElement('pre');
  out.id = 'audit-result';
  out.textContent = JSON.stringify(errors);
  document.body.appendChild(out);
}});
</script>
"""

    base_html = f"""<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <style>
    html, body {{ margin: 0; padding: 0; width: {width}px; height: {height}px; overflow: hidden; background: #ffffff; }}
    svg {{ display: block; width: {width}px; height: {height}px; }}
  </style>
</head>
<body>{svg}__EXTRA__</body>
</html>"""

    audit_html_path.write_text(base_html.replace("__EXTRA__", audit_script), encoding="utf-8")
    render_html_path.write_text(base_html.replace("__EXTRA__", ""), encoding="utf-8")

    try:
        # 1. Run DOM audit via --dump-dom
        audit_proc = subprocess.run(
            [
                CHROME_EXE,
                "--headless=new",
                "--disable-gpu",
                "--hide-scrollbars",
                f"--window-size={width},{height}",
                "--dump-dom",
                "file:///C:/Users/imagi/AppData/Local/Temp/pressqueue_gantt_v3_audit.html",
            ],
            capture_output=True,
            text=True,
            timeout=30,
        )
        if audit_proc.returncode != 0:
            raise RuntimeError(f"Chrome audit failed: {audit_proc.stderr}")

        m = re.search(r'<pre id="audit-result">(.*?)</pre>', audit_proc.stdout, re.S)
        if not m:
            raise RuntimeError("Could not find #audit-result in Chrome DOM dump")

        audit_json = html.unescape(m.group(1)).strip()
        if audit_json != "[]":
            raise RuntimeError(f"DOM audit FAILED with errors:\n{audit_json}")
        print("[PASS] DOM text-fit, phase-clearance, obstacle & bounds audit: 0 errors")

        # 2. Render 4x super-HD PNG screenshot
        if tmp_png_linux.exists():
            tmp_png_linux.unlink()

        render_proc = subprocess.run(
            [
                CHROME_EXE,
                "--headless=new",
                "--disable-gpu",
                "--hide-scrollbars",
                f"--force-device-scale-factor={SCALE}",
                f"--window-size={width},{height}",
                f"--screenshot={tmp_png_win}",
                "file:///C:/Users/imagi/AppData/Local/Temp/pressqueue_gantt_v3_render.html",
            ],
            capture_output=True,
            text=True,
            timeout=30,
        )
        if render_proc.returncode != 0 or not tmp_png_linux.exists():
            raise RuntimeError(f"Chrome screenshot failed: {render_proc.stderr}")

        OUT_PNG.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(tmp_png_linux, OUT_PNG)
        size_kb = OUT_PNG.stat().st_size / 1024
        print(
            f"[PASS] Rendered {OUT_PNG.relative_to(ROOT)} "
            f"({width * SCALE}x{height * SCALE}px @ {SCALE}x, {size_kb:.1f} KB)"
        )
    finally:
        for p in (audit_html_path, render_html_path, tmp_png_linux):
            if p.exists():
                p.unlink()


def main() -> None:
    width, height, svg = build_gantt_svg()
    run_audit_and_render(width, height, svg)


if __name__ == "__main__":
    main()
