# PressQueue v2 Manuscript Figure & Narrative Placement Plan (`outline_capstone_v2.docx`)

> **Status:** Locked & Approved by User (Ready for Execution in Session 05)
> **Target Manuscript:** `capstone_paper/outline_paper/papers/outline_capstone_v2.docx`
> **Safety Backup Target:** `capstone_paper/outline_paper/papers/outline_capstone_v2_backup_pre_figures.docx`
> **Reference Benchmark:** `capstone_paper/outline_paper/scratch/outline_example_1.pdf`

---

## 1. Locked User Decisions (Do Not Re-Ask)

1. **Prose Style for All Figure Introductions (UI Screens, ERD, Use Cases, Class, Activity Diagrams `AD-01`–`AD-17`, Deployment, Gantt):**
   - Keep every introduction **1 sentence (2 sentences maximum when necessary)**, brief, concrete, and meaningful.
   - Write in **natural, humanized academic English** (activate `.agents/skills/research-paper-writing/SKILL.md`, `.agents/skills/humanize-academic-writing/SKILL.md`, and `.agents/skills/scholarly/SKILL.md`, and follow USM BSIS conventions: use *"project"*, *"capstone project"*, and *"project developers"* instead of *"research"*, *"study"*, or *"researchers"*).
   - **STRICTLY ZERO em-dashes (`—`)** anywhere in inserted or revised manuscript prose.
   - Avoid unnecessary technical jargon and AI-sounding clichés or filler connectors (*"Moreover"*, *"Furthermore"*, *"Additionally"*, *"robust"*, *"seamless"*, *"comprehensive"*, *"it is important to note"*).
   - Remove any em-dashes from the earlier draft paragraphs for `01_landing_page.png` and `08_owner_more_services_modal.png` when inserting them into Word.
2. **`LIST OF FIGURES` (`P0176`–`P0177`):** **Leave blank.** Do not populate `P0177`; this task is assigned to the user's pair-mate.
3. **Page Flow & Spacing:** Match what looks cleanest and closest to `capstone_paper/outline_paper/scratch/outline_example_1.pdf`:
   - Apply `<w:keepNext/>` on each figure's intro paragraph and image paragraph so no figure separates from its intro or caption across page boundaries.
   - Let Word flow pages naturally with clean spacing (and add explicit page breaks only where a tall diagram would otherwise leave an awkward trailing gap or orphan heading, mirroring `outline_example_1.pdf`).
4. **USM Methodology Spacing Normalization (`P0445`–`P0613`, Matching `outline_example_1.1.docx`):**
   - Preserve the user's already-formatted early Methodology paragraphs (`P0404`–`P0444`) untouched.
   - From `P0445` (`Phase 1: Requirements Analysis`) through `P0613` (end of `Gantt Chart` before `LITERATURE CITED`), standardize spacing strictly to match `outline_example_1.1.docx`:
     - **Double-spaced everywhere EXCEPT tables:** Set all non-table body paragraphs, numbered lists (`P0464`–`P0467`, `P0499`–`P0504`), Functional Requirements (`P0514`–`P0530`), Fallback Procedures (`P0546`–`P0552`), Use Case FR bullet lists, and all newly added/revised figure intro paragraphs to true double-spacing (`<w:spacing w:before="0" w:after="0" w:line="480" w:lineRule="auto"/>`).
     - **Tables remain strictly single-spaced (`w:line="240" w:lineRule="auto"`):** Leave all data tables (`Tables 1–10`: `TBL#6`–`TBL#14`, `TBL#21`) single-spaced untouched.
     - **3 spaces after a section (before the next heading/subheading):** Reset `Heading2` and subsection headings in `P0445`–`P0613` to `<w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/>` and place **3 single-spaced empty spacer paragraphs** (`<w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/>`, matching `outline_example_1.1.docx` `EX P0467–P0469` / `EX P0488–P0490`) between the end of one section and the next subheading.
     - **2 spaces after a subheading (before its opening paragraph):** Place **2 single-spaced empty spacer paragraphs** (`<w:spacing w:before="0" w:after="0" w:line="240" w:lineRule="auto"/>`, matching `outline_example_1.1.docx` `EX P0456–P0457`, `EX P0462–P0463`, `EX P0815–P0816`, `EX P0860–P0861`) between every subheading and its opening paragraph.
5. **Delete All 7 Legacy Stage Placeholder Box Tables:** Remove the 7 single-row placeholder boxes currently sitting inside `outline_capstone_v2.docx` (`TBL#15` after `P0542`, `TBL#16` after `P0555`, `TBL#17` after `P0558`, `TBL#18` after `P0582`, `TBL#19` after `P0585`, `TBL#20` after `P0605`, and `TBL#22` after `P0611`) when embedding `Figures 3–41`, while preserving `Tables 1–10` (`TBL#6`–`TBL#14`, `TBL#21`) completely intact.

---

## 2. Verified OOXML Baseline of `outline_capstone_v2.docx`

Inspected directly in Session 04 (`913` top-level paragraphs, `1.2 MB` ZIP/OOXML package):

- **Page Geometry (Chapter 3, `sect[4]` / `sect[5]`):**
  - US Letter (`8.50" × 11.00"`, `12240 × 15840` twips).
  - Margins: Left `1.50"` (`2160` twips), Right `1.20"` (`1728` twips), Top/Bottom `1.20"` (`1728` twips).
  - **Printable content box:** **`5.80"` wide × `8.60"` tall** (`5,303,520 × 7,863,840` EMU).
- **Exact Image Sizing Rules (Aspect-Ratio Locked via `noChangeAspect="1"`):**
  - **Landscape diagrams & 14 UI screenshots (`16:10`, `2880×1800`):** `5.80"` wide (`3.63"` tall for UI screenshots; `2.97"`–`4.21"` tall for Deployment, ERD, UC-1–UC-4, Class, and Gantt).
  - **Portrait-balanced Activity Diagrams (`AD-01`–`AD-17`):** Fit within **`5.50"` max width × `6.30"` max height** so each intro + swimlane diagram + centered caption fits cleanly on a single page.
- **Exact XML Styling Conventions Observed:**
  - **Body prose (`P0542`, `P0555`):** Normal document style with `<w:pPr><w:ind w:firstLine="720"/></w:pPr>` (`0.50"` first-line indent).
  - **Inline figure paragraphs (matching `P0396`):** Centered `<wp:inline>` drawing (`<w:jc w:val="center"/>`, `<w:ind w:firstLine="0"/>`, `<w:keepNext/>`, `<w:spacing w:before="120" w:after="120"/>`). Never use floating `<wp:anchor>`.
  - **Caption paragraphs (matching `P0397`, `P0444`):** Centered Normal text (`<w:jc w:val="center"/>`, `<w:ind w:firstLine="0"/>`, `<w:spacing w:before="60" w:after="240"/>`) formatted strictly as `Figure N. <Title>`.
- **Existing Assets Preserved Untouched:**
  - **Figure 1** (`P0396`–`P0397`: `image5.png`, Conceptual Framework of PressQueue).
  - **Figure 2** (`P0443`–`P0444`: `image6.png`, Modified Waterfall Development Model for PressQueue).
  - **Chapter 2 RRL & Word Comment `id=211`** (`Christian James Perez: "to be fixed"`).
  - All existing `Tables 1–10`, `Appendices A–J`, headers, footers, styles, and institutional images (`image1`, `image7`, `image9`, `image10`).

---

## 3. Complete Figure Placement Map (`Figures 3–41`, `39` New PNGs)

| Fig # | Paragraph Anchor (`outline_capstone_v2.docx`) | Source PNG (`capstone_paper/outline_paper/diagrams/`) | Render Size (`W × H`) | Prose & Caption Action |
| :---: | :--- | :--- | :---: | :--- |
| **3** | `P0541`–`P0543` (`Deployment Diagram`) | `PressQueue_Deployment_Diagram_v5.png` | `5.80" × 2.97"` | Tighten `P0542` to cite `Figure 3` cleanly (no em-dashes); embed `v5` + `Figure 3. Proposed Production Deployment Architecture of PressQueue`. |
| **4** | `P0554`–`P0556` (`User Interface Design`) | `ui/01_landing_page.png` | `5.80" × 3.63"` | Replace `P0555` fragment with a brief 1–2 sentence section lead-in, then insert 1–2 sentence intro citing `Figure 4` + `Figure 4. PressQueue Public Landing Page and Example Order Preview`. |
| **5** | After Fig. 4 | `ui/02_auth_login.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 5` (`FR-01`, `FR-02`) + `Figure 5. Unified Role-Based Sign-In Interface`. |
| **6** | After Fig. 5 | `ui/03_super_admin_governance.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 6` (`FR-03`, `FR-17`) + `Figure 6. Super Admin Tenant Governance and Global File Retention Console`. |
| **7** | After Fig. 6 | `ui/04_marketplace_directory.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 7` (`FR-07`) + `Figure 7. Customer Marketplace Shop Directory with Live Workload Indicators`. |
| **8** | After Fig. 7 | `ui/05_customer_multi_item_checkout.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 8` (`FR-08`, `FR-09`) + `Figure 8. Customer Multi-Item Cart, Dynamic Quotation, and Payment Selection`. |
| **9** | After Fig. 8 | `ui/06_customer_order_tracking.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 9` (`FR-09`, `FR-12`, `FR-13`) + `Figure 9. Customer Split Item-Level Order Tracker and Pickup Status`. |
| **10** | After Fig. 9 | `ui/07_owner_app_launcher.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 10` (`FR-05`) + `Figure 10. Printing Shop Owner Modular App Launcher`. |
| **11** | After Fig. 10 | `ui/08_owner_more_services_modal.png` | `5.80" × 3.63"` | Clean 1–2 sentence intro citing `Figure 11` (`FR-05`, zero em-dashes) + `Figure 11. Printing Shop Owner More Services App Store Modal`. |
| **12** | After Fig. 11 | `ui/09_owner_operations_and_fleet.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 12` (`FR-04`) + `Figure 12. Shop Operations, Printer Fleet Failover, and Service Availability Controls`. |
| **13** | After Fig. 12 | `ui/10_owner_inventory_bom.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 13` (`FR-06`, `FR-15`) + `Figure 13. Raw Material Inventory Hub and Low-Stock Reorder Alert`. |
| **14** | After Fig. 13 | `ui/11_owner_payment_audit_refunds.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 14` (`FR-10`, `FR-12`) + `Figure 14. Owner Payment Proof Audit Queue, Counter Settlement, and Manual Refund Ledger`. |
| **15** | After Fig. 14 | `ui/12_owner_standardized_reports.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 15` (`FR-16`) + `Figure 15. Standardized Operational Report Center with Print, PDF, and CSV Exports`. |
| **16** | After Fig. 15 | `ui/13_staff_production_queue.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 16` (`FR-11`, `FR-13`, `FR-14`) + `Figure 16. Production Staff Multi-Printer Queue Board and Cover-Only Intake`. |
| **17** | After Fig. 16 | `ui/14_staff_direct_browser_print.png` | `5.80" × 3.63"` | 1–2 sentence intro citing `Figure 17` (`FR-14`) + `Figure 17. Direct Browser Print Dispatch Preview Modal`. |
| **18** | `P0557`–`P0559` (`Entity Relationship Diagram`) | `PressQueue_ERD_v2.png` | `5.80" × 4.21"` | Replace `P0558` fragment with a clear 1–2 sentence intro citing `Figure 18` + `Figure 18. Entity-Relationship Diagram of PressQueue`. |
| **19** | `P0562`–`P0567` (`Use Case Diagram`, `UC-1`) | `use_cases/PressQueue_UC-1_Access_Governance_ShopConfig.png` | `5.80" × 4.18"` | Replace `Figure X.1.` prefix with a concise 1–2 sentence intro citing `Figure 19`, keep verbatim `FR-01`–`FR-05` list, embed `UC-1` + `Figure 19. Account Access, Tenant Governance, and Shop Configuration Use Case Diagram (UC-1)`. |
| **20** | `P0568`–`P0572` (`UC-2`) | `use_cases/PressQueue_UC-2_Marketplace_Ordering_Payment.png` | `5.80" × 3.75"` | Replace `Figure X.2.` prefix with a concise 1–2 sentence intro citing `Figure 20`, keep verbatim `FR-07`–`FR-10` list, embed `UC-2` + `Figure 20. Marketplace Ordering, Payment, and Settlement Use Case Diagram (UC-2)`. |
| **21** | `P0573`–`P0577` (`UC-3`) | `use_cases/PressQueue_UC-3_Prepress_Scheduling_Print_QA.png` | `5.80" × 3.84"` | Replace `Figure X.3.` prefix with a concise 1–2 sentence intro citing `Figure 21`, keep verbatim `FR-11`–`FR-14` list, embed `UC-3` + `Figure 21. Prepress, Scheduling, Direct Print, and Quality Control Use Case Diagram (UC-3)`. |
| **22** | `P0578`–`P0582` (`UC-4`) | `use_cases/PressQueue_UC-4_Inventory_Reports_Lifecycle.png` | `5.80" × 3.75"` | Replace `Figure X.4.` prefix with a concise 1–2 sentence intro citing `Figure 22`, keep verbatim `FR-06`, `FR-15`–`FR-17` list, embed `UC-4` + `Figure 22. Inventory Control, Operational Reporting, and File Lifecycle Use Case Diagram (UC-4)`. |
| **23** | `P0584`–`P0586` (`Class Diagram`) | `PressQueue_Class_Diagram_v2.png` | `5.80" × 4.07"` | Replace `P0585` fragment with a clear 1–2 sentence intro citing `Figure 23` + `Figure 23. Class Diagram of PressQueue`. |
| **24–40** | `P0589`–`P0605` (`Activity Diagram`, `AD-01`–`AD-17`) | `activity_diagrams/PressQueue_AD-01.png` … `PressQueue_AD-17.png` | `≤ 5.50" × 6.30"` | Replace each bare `AD-XX.` line with a brief, humanized 1-sentence (2 max) intro citing `Figure 24`–`Figure 40` (zero em-dashes, plain language), centered PNG, and caption `Figure N. Activity Diagram for <Exact Locked FR Title> (AD-XX)`. |
| **41** | `P0610`–`P0613` (`Gantt Chart`) | `PressQueue_Gantt_Chart_v2.png` | `5.80" × 3.63"` | Refine `P0611` to cite `Figure 41` and the July 2026 to December 2026 Modified Waterfall schedule (zero em-dashes) + embed `PressQueue_Gantt_Chart_v2.png` + `Figure 41. Modified Waterfall Project Schedule (Gantt Chart) of PressQueue`. |

---

## 4. Implementation & Verification Protocol (For Session 05)

1. Build `capstone_paper/outline_paper/scratch/embed_figures_docx.py` using Python 3 stdlib (`zipfile`, `xml.etree.ElementTree`, `struct`, `shutil`).
2. Copy `outline_capstone_v2.docx` to `outline_capstone_v2_backup_pre_figures.docx` first.
3. Run the placement script and then run an automated OOXML verification script asserting:
   - All `.xml` and `.rels` members parse cleanly.
   - All `41` manuscript figures (`2` original + `39` newly inserted) plus institutional images resolve to valid files in `word/media/` with unique `rId` and unique `wp:docPr/@id`.
   - Exact sequential captions `Figure 1.` through `Figure 41.`, zero remaining `Figure X.` placeholders, zero remaining `[Stage ... Placeholder]` box tables (`TBL#15`–`TBL#20`, `TBL#22` removed; `Tables 1–10` intact), zero em-dashes (`—`) inside all newly written/revised intro paragraphs, `P0177` (`LIST OF FIGURES`) left untouched, exact USM spacing verified across `P0445`–`P0613` (`3` single-spaced blank lines before subheadings, `2` single-spaced blank lines after subheadings before paragraphs, `line="480"` double-spacing on all non-table paragraphs, `line="240"` single-spacing preserved inside tables), and Word comment `id=211` preserved.
4. Note for manual user check: Open `outline_capstone_v2.docx` in Microsoft Word to verify zero repair dialogs, clean page alignment, and print readability.
