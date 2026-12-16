# PressQueue v2 — Session 05 Recap (Panel 2 Pre-Routing Revisions: Compact Portrait Business Process Diagrams, Ultra-Concise Objectives & Surgical OOXML Sync)

- **Date:** 2026-12-09 *(work spanned 2026-12-02 to 2026-12-09)*
- **Branch:** `documents/routing-repair` (base commit `c803a66` — `cleaned the codebase: removed the stuff that aren't used or deprecated`)
- **Authoritative Plans & Guides:**
  - `system_plan/pressqueue_v2_system_implementation_plan.md` *(system build roadmap — `WP-0` to `WP-5` complete)*
  - `system_plan/pressqueue_v2_correction_plan_v2.md` *(`CR-1`–`CR-4` complete)*
  - `system_plan/pressqueue_v2_docx_figure_placement_plan.md` *(completed prior to routing)*
  - `capstone_paper/outline_paper/plans/part_1_chapter_1_introduction.md` *(synced in Session 05)*
  - `capstone_paper/outline_paper/plans/part_3_chapter_3_methodology.md` *(synced in Session 05)*
- **Application / Backend / Database Changes:** **None.** Zero Laravel PHP files, migrations, services, Livewire views, or tests were modified in this session (strictly capstone outline manuscript & diagram work).
- **Current Git Working Tree State (Uncommitted on `documents/routing-repair`):**
  - **Active Master Manuscript:** `capstone_paper/outline_paper/papers/outline_capstone_v2_nelson_preroute.docx` (`7.78 MB`, re-saved by the user in Microsoft Word on `2026-12-09 21:58`; earlier `.docx` snapshots and our `2026-12-03` pre-save build were archived by the user into `capstone_paper/outline_paper/papers/archive/`).
  - **Generated Diagrams (`2` PNGs):**
    - `capstone_paper/outline_paper/diagrams/PressQueue_Current_Business_Process.png` (`1840 × 2060 px`)
    - `capstone_paper/outline_paper/diagrams/PressQueue_Proposed_Business_Process.png` (`2080 × 2920 px`)
  - **Reference Inputs (Untracked):**
    - `capstone_paper/outline_paper/routing-slip/nelson/pre-route-1.jpg` through `pre-route-4.jpg`
    - `capstone_paper/outline_paper/diagrams/_temp/comission_cbp.jpg` and `comission_pbp.jpg`
  - **Automation Scripts (`2` files):**
    - `capstone_paper/outline_paper/scratch/diagram_gen/generate_business_processes.mjs`
    - `capstone_paper/outline_paper/scratch/update_nelson_preroute_docx.py`
  - **Synced Markdown Guides (`2` files):**
    - `capstone_paper/outline_paper/plans/part_1_chapter_1_introduction.md`
    - `capstone_paper/outline_paper/plans/part_3_chapter_3_methodology.md`
  - **Session Recap (`1` file):** `system_plan/recap/2026-12-09_session_05_panel2_nelson_preroute_revisions_recap.md`

---

## 1. Routing Context & Panel 2 Pre-Routing Requirements

- **Panel 1:** Signed the routing slip; noted only minor spacing/formatting adjustments with no major content revisions.
- **Panel 2 (Sir Nelson G. Balneg Jr.):** Held official routing signature pending pre-routing structural fixes documented across four annotated pages (`capstone_paper/outline_paper/routing-slip/nelson/pre-route-1.jpg` to `pre-route-4.jpg`):
  1. **Current & Proposed Business Process Diagrams + Explicit Inline Cross-References:**
     - Place **Current Business Process Diagram** in the **Appendices** and explicitly reference its Appendix letter and page number at the end of the current-problem narrative in Chapter 1 (`Statement of the Problem`, Page 4).
     - Place **Proposed Business Process Diagram** in **Chapter 3 (`METHODOLOGY`)** and explicitly reference its Figure number and page number at the end of the proposed-solution narrative in Chapter 1 (`Statement of the Problem`, Page 5).
  2. **Significantly Shortened Specific Objectives (Pages 7–8):**
     - Remove verbose implementation mechanics from Specific Objectives 1–4 (such as workload badge enumerations, `50%/100%` downpayment split mechanics, prepress recalculation, BOM concurrency/ROP internals, and report name lists) that are already detailed in Scope, SRS (`FR-01`–`FR-17`), and Methodology.
     - Condense Objective 4 to concise functional evaluation wording while preserving strict **UERC human-subject ethics exemption**.

---

## 2. Work Completed in Session 05

### 2.1 Review of Pair Mate's Draft Diagrams & Compact Portrait Redesign
- Audited `comission_cbp.jpg` (`732 × 1302`, `H/W = 1.78`, JPEG) and `comission_pbp.jpg` (`962 × 1961`, `H/W = 2.04`, JPEG) and confirmed 5 defects in `comission_pbp.jpg`:
  1. QA rework loop routed back *before* `Confirm one-time reserved BOM deduction`, contradicting one-time BOM deduction.
  2. Bottom split-order check (`All items claimed and zero balance? → No`) formed a closed self-loop inside `PressQueue System` rather than returning to production/pickup.
  3. Narrow `1:2.04` JPEG aspect ratio shrank text severely on portrait pages.
  4. Decision-diamond text collided with slanted borders.
  5. Awkward jogged connector between `Lock specifications` and `Assign printer / staff`.
- Built [generate_business_processes.mjs](file:///home/imaginarycjay/printify/capstone_paper/outline_paper/scratch/diagram_gen/generate_business_processes.mjs) using `svg_kit.mjs` + local Docker image `mcr.microsoft.com/playwright:v1.59.1-noble` (Node 24 + headless Chromium CDP `Page.captureScreenshot` with exact clip and live DOM bounding-box overflow audit).
- Iterated from initial horizontal landscape (`3040×1580` / `4080×2120`, which printed too small inside USM's `5.80"` portrait usable width) to **Compact Portrait** vertical swimlanes using horizontal row pairing (compacting height only without losing any content):
  - **`PressQueue_Current_Business_Process.png`:** `920 × 1030` logical → **`1840 × 2060 px` @ 2×** (`H/W = 1.12`), 3 lanes (`Customer`, `Owner / Counter Staff`, `Production Staff`), `16` nodes, `16` edges, **`0` crossings**, **`0` DOM overflows**. Embedded at **`5.80" × 6.49"`** so it fits cleanly on one page with the `Appendix F` heading and intro.
  - **`PressQueue_Proposed_Business_Process.png`:** `1040 × 1460` logical → **`2080 × 2920 px` @ 2×** (`H/W = 1.40`), 4 lanes (`Customer`, `PressQueue Platform`, `Printing Shop Owner`, `Production Staff`), `26` nodes, `30` edges, **`0` crossings**, **`0` DOM overflows**. Embedded at **`5.55" × 7.79"`** (~2.2×–2.4× larger printed text than landscape), fixing all 5 PBP defects (rework loops straight into `Quality passed?` bypassing one-time BOM deduction; `No (remaining items)` routes cleanly up outer-left margin to `Assign printer & staff; dispatch via browser or bind`).

### 2.2 Surgical OOXML Manuscript Updates (`update_nelson_preroute_docx.py`)
Built [update_nelson_preroute_docx.py](file:///home/imaginarycjay/printify/capstone_paper/outline_paper/scratch/update_nelson_preroute_docx.py) to apply targeted OOXML edits read-only from `outline_capstone_v2_routing_update.docx` → `outline_capstone_v2_nelson_preroute.docx` while leaving all untouched paragraphs, margins, headers/footers, and Panel 1 spacing intact:

1. **Shortened Specific Objectives — Option B (Ultra-Concise, 53 words):**
   - `1. develop a Job Scheduling and Production Queue Module to display live shop workload and manage multi-printer job queues;`
   - `2. build a Multi-Tenant Order, Prepress, and Billing Management Module to manage isolated shop workspaces, order intake, prepress review, and payment verification;`
   - `3. implement an Inventory Management and Operational Reporting Module to track material inventory and generate operational reports; and`
   - `4. evaluate the system's functionality through Smoke, Functional, and Regression Testing.`
   - Synced verbatim across **Chapter 1 (`Objectives of the Study`)**, **Chapter 3 (`Table 6`)**, and **`Appendix B` (`Application for Research Title`, preserving exact `Corbel 9pt` form typography)**.
2. **Chapter 1 (`Statement of the Problem`) Live Cross-References:**
   - End of Current Business Process paragraph: `This existing manual workflow and its operational bottlenecks are illustrated in the Current Business Process Diagram (See Appendix F, page [PAGEREF _RefAppF]).`
   - End of Proposed Solution paragraph: `The streamlined end-to-end operational workflow of the proposed platform is presented in the Proposed Business Process Diagram (See Figure 4, page [PAGEREF _RefFig04]).`
3. **Chapter 3 `Proposed Business Process` (`Figure 4`) & Renumbering (`Figures 4–41 → 5–42`):**
   - Inserted new `Heading2` subsection `Proposed Business Process` as the first subsection under `Project Design` (immediately before `User Interface Design`) with intro narrative, `Figure 4` (`5.55" × 7.79"`), and bookmark `_RefFig04`.
   - Shifted existing `Figures 4–41 → 5–42` across `77` Chapter 3 text runs (including `Figures 5 through 18` and `Figure 42. Gantt Chart`), bookmarks `_RefFig04..42`, `LIST OF FIGURES` (`42` rows with live `PAGEREF`), and `TABLE OF CONTENTS`.
4. **`Appendix F. Current Business Process Diagram` & Re-Lettering (`Appendices F–J → G–K`):**
   - Inserted `Appendix F. Current Business Process Diagram` directly after `Appendix E` (strict APA 7 / USM first-citation order) with intro narrative, `5.80" × 6.49"` diagram, bookmark `_RefAppF`, and trailing page break.
   - Shifted `Appendices F–J → G–K` (`G` Smoke Testing, `H` Functional Testing, `I` Regression Test Records, `J` Task Allocation Matrix, `K` Curriculum Vitae) across body headings, Chapter 3 prose (`Appendix G/H/I`), `TABLE OF CONTENTS`, `LIST OF APPENDICES`, and bookmarks `_RefAppA..K`.
5. **Markdown Guides Synced:**
   - Updated [part_1_chapter_1_introduction.md](file:///home/imaginarycjay/printify/capstone_paper/outline_paper/plans/part_1_chapter_1_introduction.md) and [part_3_chapter_3_methodology.md](file:///home/imaginarycjay/printify/capstone_paper/outline_paper/plans/part_3_chapter_3_methodology.md) to match Option B Objectives, `Figure 4`, and `Appendices F–K`.

### 2.3 Critical OOXML Traps Resolved (Preserve in Future DOCX Edits)
- **Word Pre-Pagination `page=1` TOC Bug:** Initial build set `w:dirty="true"` on `fldChar` + `<w:updateFields w:val="true"/>` in `word/settings.xml`, which caused Word to evaluate `PAGEREF` fields before layout pagination completed (displaying `1` for every TOC entry). **Resolution:** Strip all `w:dirty="true"` flags across `word/document.xml`, leave `word/settings.xml` byte-for-byte untouched without `updateFields`, and refresh page numbers manually in Word *after* pagination settles (`Ctrl+A` → `F9`).
- **Root `<w:document>` `mc:Ignorable` Namespace Preservation:** Always preserve the exact original `<w:document ...>` opening tag and all declared `xmlns:*` prefixes (as in `update_routing_docx.py`) so `0` `nsN:` leaks occur and Word validates `mc:Ignorable` cleanly.
- **OOXML `<w:tbl>` Child Index Offset:** `<w:tblPr>` and `<w:tblGrid>` precede `<w:tr>` rows inside `<w:tbl>`; always insert new rows using `list(tbl).index(target_tr)` rather than raw row numbers.

---

## 3. Verification Results

- **Diagram Audits (`generate_business_processes.mjs`):**
  - `PressQueue_Current_Business_Process.png` (`1840 × 2060 px`): `0` crossings, `0` DOM text overflows, visually inspected.
  - `PressQueue_Proposed_Business_Process.png` (`2080 × 2920 px`): `0` crossings, `0` DOM text overflows, visually inspected.
- **Automated 10-Point OOXML Integrity Audit (post-fix build):**
  - Objectives parity across Chapter 1, `Table 6`, and `Appendix B` (`Corbel 9pt` preserved): **PASS**
  - Live `PAGEREF _RefAppF` and `PAGEREF _RefFig04` in `Statement of the Problem`: **PASS**
  - All `151` bookmarks & `PAGEREF` targets resolved (`0` duplicate `_Ref*`, `0` broken links): **PASS**
  - Contiguous `Figures 1–42` (body captions, prose, `LIST OF FIGURES`) & `Appendices A–K` (body, TOC, `LIST OF APPENDICES`, Chapter 3 prose): **PASS**
  - Embedded Compact Portrait media (`5.80" × 6.49"` CBP, `5.55" × 7.79"` PBP): **PASS**
  - `42` XML/RELS parts well-formed, `0` `nsN:` leaks, valid `mc:Ignorable`, `0` `w:dirty="true"` flags, `word/settings.xml` untouched, original source SHA-256 unchanged: **PASS**
- **User Word Review:** User opened, reviewed, and saved the working copy (`capstone_paper/outline_paper/papers/outline_capstone_v2_nelson_preroute.docx`, `2026-12-09 21:58`) and archived prior snapshots into `capstone_paper/outline_paper/papers/archive/`.

---

## 4. Open Items & Next Steps

1. **Panel 2 (Sir Nelson G. Balneg Jr.) Official Routing Review:** Present `outline_capstone_v2_nelson_preroute.docx` for official routing check and apply any follow-up line edits he marks once he begins full review.
2. **Panel 3 Routing Review:** Route the manuscript to the third panelist (Sir Ryan Z. Gonzaga) after Panel 2 signs off.
3. **Git Housekeeping:** Once routing edits settle (or at the user's request), clean up temporary files (`_temp/`, `:Zone.Identifier` artifacts) and commit the `documents/routing-repair` branch cleanly.
4. **Laravel Codebase Status:** Unchanged since Session 04 (`composer test`: Pint + PHPStan Level 7 + 150 Pest tests passing). No pending backend/UI blockers unless panel routing requests new system behavior.
