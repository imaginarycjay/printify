# Chapter 2 (`REVIEW OF RELATED LITERATURE`), `LITERATURE CITED`, & `LIST OF FIGURES` Correction Guide

> **For:** Kaye P. Comission
> **Target Master File:** `capstone_paper/outline_paper/papers/outline_capstone_v2.docx`
> **Alignment Rule:** Chapters 1 and 3, Figures 1–41, Tables 1–10, and `Appendix I` (Task Allocation Matrix) are now **fully synced and locked** inside `outline_capstone_v2.docx`. Please apply the adjustments in this guide so **Chapter 2, `LITERATURE CITED`, and `LIST OF FIGURES`** match the rest of the manuscript 1-to-1.

---

## 1. Quick Verification Summary (Good News First!)

- **Zero Fabricated References:** Every single one of the `37` papers in your updated `LITERATURE CITED` was independently verified online and confirmed to be a **real, published academic work**.
- **Cited Findings & Metrics Are Accurate:** Your quantitative numbers match the original papers (`Mellati et al., 2026` 80.9% / 72.3% / 76.6%; `Setyadi et al., 2024` 65.33%; `Sufandi et al., 2024` 86.84%; `Azamfirei et al., 2023` 145 studies; `Greca et al., 2023` 79 studies; `Anisa et al., 2025` CV. Mega Tama Prima; `Yuniardani et al., 2024` Duta Printing & Copy).
- **Are the Studies Enough?** **Yes—you do NOT need to search for brand-new papers.** All sources are recent (`2020–2026`) and cover all 7 PressQueue themes. The only missing citations in Chapter 2 (multi-tenant RBAC, concurrent row-level stock locking, revision control, and requirements-driven testing) are **already solved by `5` real papers you already placed in `LITERATURE CITED` but forgot to cite in the body**.
  - Once you weave those `5` papers into Chapter 2 and delete the `2` off-scope leftover entries (`Albayrak Ünal et al., 2023` and `Žarković & Vlahović, 2024`), you will have **`35` cited = `35` listed** with 100% 1-to-1 parity.
  - *Note:* `Appendix I` (Task Allocation Matrix) in `outline_capstone_v2.docx` has already been updated to match this exact `35`-source structure.

---

## 2. Exact Paragraph-by-Paragraph Corrections for Chapter 2

### Fix 2.1 — Truncated Sentence in *Inventory Tracking, Material Planning, and Reorder Alerts* (CRITICAL)

**Current text (broken sentence):**
> Inventory planning studies also show structured ways to calculate material needs and restocking points. **Rahmawati et al. (2021), Wulandari and Donoriyanto (2022), Alongside MRP**, Setyadi et al. (2024) used Economic Order Quantity (EOQ) and Reorder Point (ROP) formulas in an inventory system—cutting average stock costs by 65.33% across tested items—while Sufandi et al. (2024) applied Safety Stock and ROP methods to printed learning materials, reaching up to 86.84% prediction accuracy against actual usage. Still, forecasting methods like MRP and EOQ assume steady long-term demand and supplier delivery times that go beyond daily workshop stock tracking.

**Replace with (fixes the missing predicate, removes em-dashes, and weaves in `Pophali, 2025` and `Kvet, 2023` for `FR-15` concurrent stock locking):**
> Inventory planning studies also show structured ways to calculate material needs and restocking points. Rahmawati et al. (2021) and Wulandari and Donoriyanto (2022) applied Material Requirement Planning (MRP) to calculate raw material needs and limit paper overstocking in manufacturing and paper firms. Alongside MRP, Setyadi et al. (2024) used Economic Order Quantity (EOQ) and Reorder Point (ROP) formulas in an inventory system, cutting average stock costs by 65.33% across tested items, while Sufandi et al. (2024) applied Safety Stock and ROP methods to printed learning materials, reaching up to 86.84% prediction accuracy against actual usage. In web-based ordering systems where multiple customers can check out at the same time, protecting stock counts also depends on database transaction controls. Pophali (2025) and Kvet (2023) examined ACID transaction isolation and row-level locking strategies, showing that strict database locking prevents concurrent orders from overselling limited inventory. Still, forecasting methods like MRP and EOQ assume steady long-term demand and supplier delivery times that go beyond daily workshop stock tracking.

---

### Fix 2.2 — Missing Co-Author + Em-Dashes in *Online Ordering and Connected Print Shop Workflows*

- Change `Dhiman (2021)` to **`Dhiman and Phansikar (2021)`** (two-author APA 7 rule).
- Remove the two em-dashes (`—`) around the Mellati et al. (2026) metrics.

**Replace the last two sentences of the first paragraph under *Online Ordering and Connected Print Shop Workflows* with:**
> Outside the printing industry, Dhiman and Phansikar (2021) showed that sending online orders straight into a central queue and admin panel helps staff handle requests in an organized way. Looking at system speed, Mellati et al. (2026) found that web ordering systems noticeably improve efficiency in small businesses by cutting user data lookup time by 80.9% (from 11,228 ms to 2,148 ms) and order processing time by 72.3% (from 16,954 ms to 4,697 ms) for an average gain of 76.6%, while Redis caching kept the system fast and steady.

---

### Fix 2.3 — Weave `Pappula et al. (2025)` into *Multi-Tenant Setup, Data Separation, and Cloud Security*

In the **second paragraph** (right after the sentence ending *"even if those checks add extra processing work."*), append this single sentence to ground PressQueue's 4-role access control (`FR-02`, `FR-03`):

> Comparing access-control designs for multi-tenant full-stack applications, Pappula et al. (2025) further showed that structured role-based access control (RBAC) enforces predictable user permissions across separate tenant workspaces.

---

### Fix 2.4 — Remove Em-Dashes + Weave `Morshedzadeh et al. (2021)` into *File Checking, Prepress Preparation, and Specification Control*

1. In the **first paragraph**, replace the two em-dashes (`—`) with parentheses:
   > Roudný and Držková (2020) surveyed nearly one hundred printing companies in the Czech Republic and found that many prepress delays came from incomplete or poorly prepared customer files (such as missing page bleeds, unwanted printer marks, and missing print instructions) and noted that organized file checking cuts down preparation time.
2. In the **second paragraph**, add `Morshedzadeh et al. (2021)` right after the sentence about specification changes to back PressQueue's `FR-12` Specification Revision Requests:
   > Letting order details like paper weight, page count, or binding style change freely after approval without recalculating totals can also cause mismatches between printed output, reserved supplies, and customer bills. In manufacturing lifecycle workflows, Morshedzadeh et al. (2021) highlighted that controlled change and revision management is necessary to keep production specifications consistent whenever requirements are updated. Prepress checks must therefore protect both file readiness and agreed order specifications.

---

### Fix 2.5 — Replace `Furthermore,` in *Quality Checks, Reprint Tracking, and Material Spoilage*

In the **second paragraph**, replace the AI-style opener `Furthermore,` with natural phrasing:

> If reprint waste is ignored, physical supplies will no longer match system records, whereas charging customers for shop printing mistakes would be unfair.

---

### Fix 2.6 — Weave `Wang et al. (2025)` into *Functional and Regression Testing for Connected Web Systems*

In the **first paragraph**, insert `Wang et al. (2025)` right after `Mumtaz et al. (2024)` to back PressQueue's requirements-based verification plan in Chapter 3 (`ST-01`–`ST-12`, `FT-01`–`FT-46`):

> In a systematic review of requirements-driven software testing, Wang et al. (2025) also emphasized tying test cases directly to documented system requirements so functional verification stays traceable and verifiable.

---

### Fix 2.7 — Remove Em-Dashes & Align USM BSIS Terminology in *Research and Knowledge Gap*

1. **Rename Subheading:** `Research and Knowledge Gap` → **`Literature Synthesis and Project Gap`** *(avoids "Research" for a BSIS capstone project)*.
2. **Opening paragraph of Chapter 2 (`P0399`):** Change `"areas of information-systems research"` → `"areas of information-systems literature"`.
3. **Second paragraph of Gap section (`P0430`):** Remove the two em-dashes (`—`) and replace `"The research gap"` with `"The project gap"`:
   > At the same time, existing studies look at these features in separate settings (such as single-shop websites, large offset printing plants, general retail inventory tools, or cloud database benchmarks) rather than combining them for local, student-serving printing hubs. Existing systems rarely bring together multi-shop data separation, live customer workload badges, flexible upfront payment checks (50% downpayment or 100% full payment), Cover-Only customer-supplied paper intake, prepress specification locking with revision recalculation, item-level multi-printer queues, direct browser printing, and separate QA spoilage tracking in one connected workflow. The project gap is therefore practical and integrative rather than a claim that no scheduling or inventory software exists.
4. **Final sentence (`P0431`):** Change `"explored in future studies"` → `"explored in future capstone projects"`.

---

## 3. Chapter 2 Heading Styles & USM Spacing Checklist (Match Chapter 3)

In Microsoft Word, apply these exact styles so Chapter 2 matches Chapter 3 and auto-populates the Table of Contents cleanly:
1. Apply **`Heading 1`** (centered, bold, all-caps) to **`REVIEW OF RELATED LITERATURE`** (currently plain Normal bold).
2. Apply **`Heading 2`** (left-aligned, bold, single-spaced, `0 pt` before/after) to all **8 Chapter 2 subheadings**:
   - `Multi-Tenant Setup, Data Separation, and Cloud Security`
   - `Online Ordering and Connected Print Shop Workflows`
   - `File Checking, Prepress Preparation, and Specification Control`
   - `Job Scheduling and Multi-Printer Task Assignment`
   - `Inventory Tracking, Material Planning, and Reorder Alerts`
   - `Quality Checks, Reprint Tracking, and Material Spoilage`
   - `Functional and Regression Testing for Connected Web Systems`
   - `Literature Synthesis and Project Gap`
3. **USM Spacing Rule (same as Chapter 3):**
   - **3 single-spaced blank lines** after the end of one subsection before the next `Heading 2` subheading.
   - **2 single-spaced blank lines** after each `Heading 2` subheading before its opening paragraph.
   - **Double-spaced (`2.0`, `0 pt` before/after, `0.5 in` first-line indent)** on all body paragraphs.

---

## 4. Corrected `LITERATURE CITED` — Complete 35-Entry APA 7 List (Copy-Paste Ready)

### Summary of Reference Fixes Made Below (`14` Metadata Fixes + `2` Deletions)
| Entry | What Was Wrong | What Is Fixed Below |
| :--- | :--- | :--- |
| `Albayrak Ünal et al. (2023)` & `Žarković & Vlahović (2024)` | Uncited leftover / off-scope entries | **Removed** (`37 → 35` entries, 100% 1-to-1 parity) |
| `Tanaman et al. (2023)` | Garbled authors (split `Jhon Lloyd Baylosis` and `Mark Lester Catungal` into 4 fake names; wrong initials `D.P.`), missing vol/issue/pages/DOI | Fixed exact 5 authors + `12(5), 44–48` + verified DOI |
| `Cahyadi et al. (2021)` | Wrong volume `2(1)` and wrong DOI `v2i1.283`; ALL-CAPS title | Fixed to verified **`6(1), 62–83`**, DOI `v6i1.283`, sentence case |
| `Asim & Arbaiy (2026)` | Typo `Albadullallah Co.` and ALL-CAPS `ARBAIY, N. .` | Fixed to **`Alfudullallah Co.`** and `Arbaiy, N.` |
| `Akram (2026)` | Lowercase `layth.` | Fixed to `Akram, S. L.` |
| `Battula (2024)` & `Baumann et al. (2021)` | Missing conference proceedings names | Added full IEEE conference proceedings titles |
| `Makatora et al. (2024)` | Mixed untransliterated Cyrillic (`Макатьора, Д. А., Зенкін, М. А.`) | Transliterated cleanly to `Makatora, D. A., Zenkin, M. A.` |
| `Mellati et al. (2026)` | Full first names mixed with initials + double dot `P. .` | Standardized all 5 authors to APA 7 `Last, F. M.` |
| `Mascarenhas et al. (2020)` | Author 4 surname listed as `Ramchandra, A.` | Corrected to `Dessai, A. R.` |
| `Pushpan (2024)` | Full first name `Shinu.`, periods instead of commas, bare DOI | Standardized to APA 7 (`10(6), 1117–1126. https://doi.org/...`) |
| `Yuniardani et al. (2024)` | Repeated `&` between every author + ALL-CAPS title | Standardized to APA 7 authors + sentence-case title |
| `Sufandi et al. (2024)` | Indonesian title missing APA 7 English bracketed translation | Added `[Calculating the efficiency of printed teaching material requirements...]` |
| `Destouet (2023)`, `Jiang (2022)`, `Smagowicz (2024)`, `Zonta (2022)` | Missing DOIs (and missing trailing period on Zonta) | Added verified `https://doi.org/...` links |

### Complete APA 7 `LITERATURE CITED` (Replace Entire List with These `35` Entries; Keep Hanging Indent & Italicized Journal/Proceedings Titles + Volume Numbers)

1. Akram, S. L. (2026). Ensuring data protection within multi-tenant databases built on cloud infrastructure. *Iraqi Journal for Computers and Informatics*, *52*(1), 63–89. https://doi.org/10.25195/ijci.v52i1.660
2. Anisa, S., Zakir, A., & Elhanafi, A. M. (2025). Web-based product printing order information system with interactive design editor. *Krisnadana Journal*, *5*(1), 11–23. https://doi.org/10.58982/v87t7848
3. Asim, I., & Arbaiy, N. (2026). Business inventory management system for Alfudullallah Co. *Applied Information Technology and Computer Science*, *7*(1), 1324–1338.
4. Azamfirei, V., Psarommatis, F., & Lagrosen, Y. (2023). Application of automation for in-line quality inspection, a zero-defect manufacturing approach. *Journal of Manufacturing Systems*, *67*, 1–22. https://doi.org/10.1016/j.jmsy.2022.12.010
5. Battula, M. (2024). A systematic review on a multi-tenant database management system in cloud computing. In *2024 International Conference on Cognitive Robotics and Intelligent Systems (ICC-ROBINS)* (pp. 890–897). IEEE. https://doi.org/10.1109/icc-robins60238.2024.10533959
6. Baumann, P., Kammermann, M. S., & Elsaesser, S. (2021). Minimizing paper waste and setup costs in offset printing. In *2021 IEEE International Conference on Industrial Engineering and Engineering Management (IEEM)* (pp. 858–862). IEEE. https://doi.org/10.1109/ieem50564.2021.9673049
7. Cahyadi, T., Susanto, A., & Riyono, D. (2021). Control of packaging print quality with an integrated production flow system in prepress. *Kreator*, *6*(1), 62–83. https://doi.org/10.46961/kreator.v6i1.283
8. Chaudhari, S. A., Botts, A., Nimbalkar, S. U., Tatarzyn, C., Burry, T., & Wenning, T. (2025). Challenges in tracking waste reduction performance improvement in manufacturing plants. *Journal of Advanced Manufacturing and Processing*, *7*(3). https://doi.org/10.1002/amp2.70009
9. Destouet, C., Tlahig, H., Bettayeb, B., & Mazari, B. (2023). Flexible job shop scheduling problem under Industry 5.0: A survey on human reintegration, environmental consideration and resilience improvement. *Journal of Manufacturing Systems*, *67*, 155–173. https://doi.org/10.1016/j.jmsy.2023.01.004
10. Dhiman, K., & Phansikar, M. (2021). Online food ordering management system. *International Journal for Research in Applied Science and Engineering Technology*, *9*(7), 2096–2107.
11. Greca, R., Miranda, B., & Bertolino, A. (2023). State of practical applicability of regression testing research: A live systematic literature review. *ACM Computing Surveys*, *55*(13s), 1–36. https://doi.org/10.1145/3579851
12. Hashim, W., & Hussein, N. A.-H. K. (2024). Securing cloud computing environments: An analysis of multi-tenancy vulnerabilities and countermeasures. *Shifra*, *2024*, 8–16. https://doi.org/10.70470/shifra/2024/002
13. Jiang, Z., Yuan, S., Ma, J., & Wang, Q. (2022). The evolution of production scheduling from Industry 3.0 through Industry 4.0. *International Journal of Production Research*, *60*(11), 3534–3554. https://doi.org/10.1080/00207543.2021.1925772
14. Kvet, M. (2023). Enhanced data locking to serve ACID transaction properties in the Oracle database. In *34th Conference of Open Innovations Association (FRUCT)* (pp. 73–80). IEEE. https://doi.org/10.23919/fruct60429.2023.10328165
15. Makatora, A. V., Makatora, D. A., Zenkin, M. A., & Kubanov, R. A. (2024). Using information technologies to manage printing production: Integration and optimisation based on the system-process approach. *Business Inform*, *7*(558), 165–180. https://doi.org/10.32983/2222-4459-2024-7-165-180
16. Mascarenhas, M., Lamani, A., Matkar, C., Dessai, A. R., & Kotharkar, A. (2020). An automated inventory management system. *International Journal of Computer Applications*, *176*(14), 21–23. https://doi.org/10.5120/ijca2020920064
17. Mellati, P., Saraswati, G. W., Mahmud, W., Lutfina, E., & Caturkusuma, R. M. (2026). Optimization of web-based printing order management system using Redis database for efficient data handling. *Sinkron: Jurnal dan Penelitian Teknik Informatika*, *10*(1), 220–231. https://doi.org/10.33395/sinkron.v10i1.15502
18. Morshedzadeh, I., Ng, A. H. C., & Jeusfeld, M. A. (2021). Managing manufacturing data and information in product lifecycle management systems considering changes and revisions. *International Journal of Product Lifecycle Management*, *13*(3), 244–264. https://doi.org/10.1504/ijplm.2021.118041
19. Mumtaz, J. A., Komariansyah, K. K., Hapsari, H. D., Mahardhika, B. J., Chandra, L. D., Rusafni, M. R., Wicaksono, A. P., & Mindara, G. P. (2024). Functional testing of the JivaJoy online product stock management and ordering system software using black box testing. *International Journal of Computer Technology and Science*, *2*(1), 47–57. https://doi.org/10.62951/ijcts.v2i1.126
20. Pappula, K. K., Rusum, G. P., & Anasuri, S. (2025). Role-based vs. attribute-based access control in multi-tenant full-stack applications. *American International Journal of Computer Science and Technology*, *7*(2), 86–99. https://doi.org/10.63282/3117-5481/aijcst-v7i2p107
21. Pasaribu, J. S. (2021). Development of a web based inventory information system. *International Journal of Engineering, Science and Information Technology*, *1*(2), 24–31. https://doi.org/10.52088/ijesty.v1i2.51
22. Pophali, A. (2025). Managing concurrent transactions in e-commerce: Isolation levels and locking strategies for inventory management. *World Journal of Advanced Engineering Technology and Sciences*, *15*(2), 1532–1540. https://doi.org/10.30574/wjaets.2025.15.2.0689
23. Pushpan, S. (2024). Multi-tenant architecture: A comprehensive framework for building scalable SaaS applications. *International Journal of Scientific Research in Computer Science, Engineering and Information Technology*, *10*(6), 1117–1126. https://doi.org/10.32628/CSEIT241061151
24. Rahmawati, A., Saputra, R. A., & Yulianti, I. (2021). Development of manufacturing inventory management system using material requirement planning method. *Jurnal Riset Informatika*, *4*(1), 37–44. https://doi.org/10.34288/jri.v4i1.135
25. Roudný, P., & Držková, M. (2020). Use of prepress automation in the Czech Republic and examples of automated processing for selected prepress tasks. In *10th International Symposium on Graphic Engineering and Design (GRID 2020)* (pp. 631–641). https://doi.org/10.24867/grid-2020-p72
26. Setyadi, H. A., Al Amin, B., & Widodo, P. (2024). Implementation economic order quantity and reorder point methods in inventory management information systems. *Journal of Information Systems and Informatics*, *6*(1), 103–117. https://doi.org/10.51519/journalisi.v6i1.647
27. Shah, K. (2026). Data tier architectures for enterprise SaaS: A comparative performance study of tenant isolation models. *International Journal of Intelligent Systems and Data Science*, *1*(2). https://doi.org/10.67231/x7z7ys59
28. Singhal, P., Kundu, S., & Kumar, A. (2020). An automation perspective of print production workflow system. *International Journal of Innovative Technology and Exploring Engineering*, *9*(3), 1979–1983. https://doi.org/10.35940/ijitee.c9112.019320
29. Smagowicz, J., Szwed, C., & Berlec, T. (2024). An assortment–quantity optimization problem in printing industry using simulation modelling. *Sustainability*, *16*(4), 1693. https://doi.org/10.3390/su16041693
30. Sufandi, U. U., Pandiangan, P., Hidayat, A., & Trihapningsari, D. (2024). Menghitung efisiensi kebutuhan bahan ajar cetak Universitas Terbuka menggunakan model safety stock dan reorder point [Calculating the efficiency of printed teaching material requirements at Universitas Terbuka using safety stock and reorder point models]. *INSERT: Information System and Emerging Technology Journal*, *5*(2), 110–127. https://doi.org/10.23887/insert.v5i2.79851
31. Tanaman, M. T., Baylosis, J. L. A., Abiles, B. J. A., Catungal, M. L. P., & Encarnacion, P. C. (2023). Web-based inventory management system. *International Journal of Sciences and Applied Information Technology*, *12*(5), 44–48. https://doi.org/10.30534/ijsait/2023/021252023
32. Wang, F., Arora, C., Tantithamthavorn, C. K., Huang, K., & Aleti, A. (2025). Requirements-driven automated software testing: A systematic review. *ACM Transactions on Software Engineering and Methodology*, *35*(10), 1–70. https://doi.org/10.1145/3767739
33. Wulandari, S. K., & Donoriyanto, D. S. (2022). Inventory control of brown paper raw materials using the material requirement planning method in paper company. *Journal of Industrial Engineering Management*, *7*(3), 215–224.
34. Yuniardani, S., Azizah, N. L., Dijaya, R., & Fitrani, A. S. (2024). Web-based print order information system at Duta Printing and Copy Sidoarjo. *Journal of Artificial Intelligence and Digital Economy*, *1*(12), 69–74. https://doi.org/10.61796/jaide.v1i12.1543
35. Zonta, T., da Costa, C. A., Zeiser, F. A., de Oliveira Ramos, G., Kunst, R., & da Rosa Righi, R. (2022). A predictive maintenance model for optimizing production schedule using deep neural networks. *Journal of Manufacturing Systems*, *62*, 450–462. https://doi.org/10.1016/j.jmsy.2021.12.013

---

## 5. Final Front-Matter Reminder (`LIST OF FIGURES`, `TABLE OF CONTENTS`, `LIST OF TABLES`, `LIST OF APPENDICES`)

When you finish updating Chapter 2 and `LITERATURE CITED` inside `outline_capstone_v2.docx`:
1. Replace the old 4-row `(Stage 2)` / `4+` placeholder table under **`LIST OF FIGURES`** with all **`41` embedded figures (`Figure 1` through `Figure 41`)** matching the exact captions already in `outline_capstone_v2.docx`:
   - `Figure 1.` Conceptual Framework of PressQueue
   - `Figure 2.` Modified Waterfall Development Model for PressQueue
   - `Figure 3.` Proposed Production Deployment Architecture of PressQueue
   - `Figure 4.` PressQueue Public Landing Page and Example Order Preview
   - `Figure 5.` Unified Role-Based Sign-In Interface
   - `Figure 6.` Super Admin Tenant Governance and Global File Retention Console
   - `Figure 7.` Customer Marketplace Shop Directory with Live Workload Indicators
   - `Figure 8.` Customer Multi-Item Cart, Dynamic Quotation, and Payment Selection
   - `Figure 9.` Customer Split Item-Level Order Tracker and Pickup Status
   - `Figure 10.` Printing Shop Owner Modular App Launcher
   - `Figure 11.` Printing Shop Owner More Services App Store Modal
   - `Figure 12.` Shop Operations, Printer Fleet Failover, and Service Availability Controls
   - `Figure 13.` Raw Material Inventory Hub and Low-Stock Reorder Alert
   - `Figure 14.` Owner Payment Proof Audit Queue, Counter Settlement, and Manual Refund Ledger
   - `Figure 15.` Standardized Operational Report Center with Print, PDF, and CSV Exports
   - `Figure 16.` Production Staff Multi-Printer Queue Board and Cover-Only Intake
   - `Figure 17.` Direct Browser Print Dispatch Preview Modal
   - `Figure 18.` Entity-Relationship Diagram of PressQueue
   - `Figure 19.` Account Access, Tenant Governance, and Shop Configuration Use Case Diagram (UC-1)
   - `Figure 20.` Marketplace Ordering, Payment, and Settlement Use Case Diagram (UC-2)
   - `Figure 21.` Prepress, Scheduling, Direct Print, and Quality Control Use Case Diagram (UC-3)
   - `Figure 22.` Inventory Control, Operational Reporting, and File Lifecycle Use Case Diagram (UC-4)
   - `Figure 23.` Class Diagram of PressQueue
   - `Figure 24.` Activity Diagram for Account Registration and Tenant Onboarding (AD-01)
   - `Figure 25.` Activity Diagram for Authentication, Profile Security, and Session Logout (AD-02)
   - `Figure 26.` Activity Diagram for Multi-Tenant Approval and Workspace Isolation (AD-03)
   - `Figure 27.` Activity Diagram for Shop Operations, Printer Fleet, and Service Availability Configuration (AD-04)
   - `Figure 28.` Activity Diagram for Dynamic Service Catalog and Bill of Materials Configuration (AD-05)
   - `Figure 29.` Activity Diagram for Raw Material Inventory, Stock-In Replenishment, and Reorder Point Alerting (AD-06)
   - `Figure 30.` Activity Diagram for Marketplace Shop Directory and Live Workload Display (AD-07)
   - `Figure 31.` Activity Diagram for Dynamic Quotation, Print Validation, and Multi-Item Order Placement (AD-08)
   - `Figure 32.` Activity Diagram for Upfront Payment Submission and Proof Retry Recovery (AD-09)
   - `Figure 33.` Activity Diagram for Payment Proof Verification, Counter Settlement, and Official Receipt (AD-10)
   - `Figure 34.` Activity Diagram for Prepress Artwork Inspection, Cover-Only Intake, and Specification Lock (AD-11)
   - `Figure 35.` Activity Diagram for Pre-Print Specification Revision and Manual Refund Management (AD-12)
   - `Figure 36.` Activity Diagram for Multi-Printer Scheduling, Failover, and Split Order Tracking (AD-13)
   - `Figure 37.` Activity Diagram for Direct Browser Print Dispatch and Quality Inspection (AD-14)
   - `Figure 38.` Activity Diagram for Concurrent Stock Reservation and Atomic BOM Deduction (AD-15)
   - `Figure 39.` Activity Diagram for Standardized Printable and Exportable Operational Reports (AD-16)
   - `Figure 40.` Activity Diagram for Automated File Retention, Audit Trail, and Workflow Notifications (AD-17)
   - `Figure 41.` Modified Waterfall Project Schedule (Gantt Chart) of PressQueue
2. Fill in the final Word page numbers (`TBD` → actual page numbers) across `TABLE OF CONTENTS`, `LIST OF TABLES`, `LIST OF FIGURES`, and `LIST OF APPENDICES` right before printing/PDF export. *(Note: Accidental `Heading 1` tags on our signature names in Appendix E have already been removed in `outline_capstone_v2.docx`, so Word's TOC refresh will be clean!)*
