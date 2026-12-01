#!/usr/bin/env python3
"""
Apply non-Chapter-2 alignment fixes onto Kaye's updated baseline
(outline_capstone_v2-chapt2_update.docx, kept untouched) and write the synced
master manuscript to outline_capstone_v2.docx.

Fixes applied:
1. Appendix I (Task Allocation Matrix, TBL#90):
   - r01: Remove UERC-violating claim of external field stakeholder interviews.
   - r02-r05: Replace 12 deleted v1 citations, broken Dynamic Reorder Point (),
     rolling burn rate, and stale "twenty (20)" count with PressQueue v2's actual
     Chapter 2 themes & verified core authors (35-study target).
   - r06: Replace 5-Stage IPOOI + Impact Stage with locked 4-Stage IPOO model
     matching Chapter 1 and Figure 1.
   - r11: Replace out-of-scope "Lead Telemetry & Algorithms Engineer" with
     "Lead Inventory & Reporting Engineer".
   - r15: Fix "1.0 in top/bottom/right" margin note to actual "1.2 in top/bottom/right".
2. Stray Heading styles:
   - Remove Heading1 from P1077 (CHRISTIAN JAMES J. PEREZ) & P1078 (KAYE P. COMISSION)
     in Appendix E while keeping bold visual styling intact.
   - Remove Heading2 from empty paragraphs P1157-P1159.
3. Literal markdown backticks:
   - Strip raw backticks (`) from Appendices F & G test case tables (TBL#27, 33, 45, 74, 78).
4. Chapter 3 pre-existing em-dashes (P0457, P0484, P0654):
   - Replace em-dashes cleanly with commas/parentheses while keeping all text and run formatting intact.

Intentionally untouched (for Kaye to apply using chapter_2_rrl_correction_guide.md):
- Chapter 2 (P0398-P0436)
- LITERATURE CITED (P0899-P0958)
- LIST OF FIGURES (TBL#04)
- Institutional form body text in Appendices A, B, C, D, E
"""

from __future__ import annotations

import copy
import os
import re
import sys
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
PAPER_DIR = ROOT / "capstone_paper" / "outline_paper" / "papers"

SOURCE_DOCX = PAPER_DIR / "outline_capstone_v2-chapt2_update.docx"
TARGET_DOCX = PAPER_DIR / "outline_capstone_v2.docx"

W_NS = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"
WP_NS = "http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
A_NS = "http://schemas.openxmlformats.org/drawingml/2006/main"
PIC_NS = "http://schemas.openxmlformats.org/drawingml/2006/picture"
R_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"

W = f"{{{W_NS}}}"
WP = f"{{{WP_NS}}}"
A = f"{{{A_NS}}}"
R = f"{{{R_NS}}}"


def p_text(p: ET.Element) -> str:
    return "".join(t.text or "" for t in p.findall(f".//{W}t"))


def register_all_namespaces(raw_xml: str) -> str:
    m = re.search(r"<w:document[^>]*>", raw_xml)
    if not m:
        raise RuntimeError("Could not locate <w:document ...> root element")
    orig_open_tag = m.group(0)
    root_declared = dict(re.findall(r'xmlns:([A-Za-z0-9_]+)="([^"]+)"', orig_open_tag))

    all_declared: dict[str, str] = {}
    for prefix, uri in re.findall(r'xmlns:([A-Za-z0-9_]+)="([^"]+)"', raw_xml):
        all_declared.setdefault(prefix, uri)
    all_declared.setdefault("a", A_NS)
    all_declared.setdefault("pic", PIC_NS)

    for prefix, uri in all_declared.items():
        ET.register_namespace(prefix, uri)

    add_attrs = [
        f'xmlns:{prefix}="{uri}"'
        for prefix, uri in sorted(all_declared.items())
        if prefix not in root_declared
    ]
    if add_attrs:
        orig_open_tag = orig_open_tag[:-1] + " " + " ".join(add_attrs) + ">"
    return orig_open_tag


def rebuild_tam_cell(tc: ET.Element, blocks: list[tuple[str, list[str]]]) -> None:
    """Replace paragraphs inside a TAM description cell while cloning the cell's
    existing paragraph and run formatting (font, size, spacing)."""
    existing_ps = tc.findall(f"{W}p")
    template_ppr = copy.deepcopy(existing_ps[0].find(f"{W}pPr")) if existing_ps else None

    # Find a non-bold run template and a bold run template from existing paragraphs
    base_rpr = None
    bold_rpr = None
    for p in existing_ps:
        for r in p.findall(f"{W}r"):
            rpr = r.find(f"{W}rPr")
            if rpr is not None:
                if rpr.find(f"{W}b") is not None and bold_rpr is None:
                    bold_rpr = copy.deepcopy(rpr)
                elif rpr.find(f"{W}b") is None and base_rpr is None:
                    base_rpr = copy.deepcopy(rpr)
    if base_rpr is None and bold_rpr is not None:
        base_rpr = copy.deepcopy(bold_rpr)
        for tag in (f"{W}b", f"{W}bCs"):
            el = base_rpr.find(tag)
            if el is not None:
                base_rpr.remove(el)
    if bold_rpr is None:
        bold_rpr = copy.deepcopy(base_rpr) if base_rpr is not None else ET.Element(f"{W}rPr")
        if bold_rpr.find(f"{W}b") is None:
            ET.SubElement(bold_rpr, f"{W}b")

    for p in existing_ps:
        tc.remove(p)

    def make_p(text: str, bold: bool = False) -> ET.Element:
        p = ET.Element(f"{W}p")
        if template_ppr is not None:
            p.append(copy.deepcopy(template_ppr))
        r = ET.SubElement(p, f"{W}r")
        rpr_src = bold_rpr if bold else base_rpr
        if rpr_src is not None:
            r.append(copy.deepcopy(rpr_src))
        t = ET.SubElement(r, f"{W}t")
        if text.startswith(" ") or text.endswith(" "):
            t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
        t.text = text
        return p

    for b_idx, (header, bullets) in enumerate(blocks):
        if b_idx > 0:
            tc.append(make_p("", bold=False))
        tc.append(make_p(header, bold=True))
        for bullet in bullets:
            tc.append(make_p(f"• {bullet}", bold=False))


def replace_text_in_paragraph_preserving_runs(p: ET.Element, replacements: list[tuple[str, str]]) -> bool:
    """Replace substrings inside a paragraph's <w:t> runs (or consolidate cleanly if split across runs)."""
    full = p_text(p)
    updated = full
    for old, new in replacements:
        updated = updated.replace(old, new)
    if updated == full:
        return False

    # Try direct single-run replacements first to preserve per-run formatting (e.g., bold FR-11 prefix)
    changed_in_place = False
    for old, new in replacements:
        for t in p.findall(f".//{W}t"):
            if t.text and old in t.text:
                t.text = t.text.replace(old, new)
                changed_in_place = True

    if p_text(p) == updated and changed_in_place:
        return True

    # Fallback: preserve the first bold run (if any, like FR-11 title) and place remaining text cleanly
    runs = p.findall(f"{W}r")
    if not runs:
        return False
    # Rebuild non-bold tail runs if a split occurred
    first_non_bold_idx = None
    prefix_len = 0
    for idx, r in enumerate(runs):
        rpr = r.find(f"{W}rPr")
        is_bold = rpr is not None and rpr.find(f"{W}b") is not None
        r_txt = "".join(t.text or "" for t in r.findall(f"{W}t"))
        if is_bold and first_non_bold_idx is None:
            prefix_len += len(r_txt)
        else:
            first_non_bold_idx = idx
            break

    if first_non_bold_idx is not None and updated[:prefix_len] == full[:prefix_len]:
        tail_rpr = copy.deepcopy(runs[first_non_bold_idx].find(f"{W}rPr"))
        for r in runs[first_non_bold_idx:]:
            p.remove(r)
        new_r = ET.SubElement(p, f"{W}r")
        if tail_rpr is not None:
            new_r.append(tail_rpr)
        t = ET.SubElement(new_r, f"{W}t")
        tail_txt = updated[prefix_len:]
        if tail_txt.startswith(" ") or tail_txt.endswith(" "):
            t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
        t.text = tail_txt
        return True

    # Pure single-style paragraph fallback
    rpr0 = copy.deepcopy(runs[0].find(f"{W}rPr"))
    for r in runs:
        p.remove(r)
    new_r = ET.SubElement(p, f"{W}r")
    if rpr0 is not None:
        new_r.append(rpr0)
    t = ET.SubElement(new_r, f"{W}t")
    t.text = updated
    return True


TAM_UPDATES: dict[int, list[tuple[str, list[str]]]] = {
    1: [
        (
            "Member A (Christian James J. Perez):",
            [
                "Identified and formulated the core technical challenges: manual order calculation overhead, unmonitored shop-floor queue delays, and decoupled inventory stockouts.",
                "Authored the General Objective and the four (4) Specific Objectives aligning system engineering with practical commercial printing shop workflows.",
                "Defined the architectural boundaries and operational scope of the multi-tenant job scheduling, flexible billing, and Bill of Materials (BOM) inventory modules.",
            ],
        ),
        (
            "Member B (Kaye P. Comission):",
            [
                "Analyzed documented printing shop operational bottlenecks and academic campus printing requirements to ground the project scope without external human-subject surveys or interviews.",
                "Synthesized customer and shop-floor workflow pain points into cohesive narrative paragraphs conforming to USM BSIS non-itemized Statement of the Problem conventions.",
                "Drafted the Significance of the Study section for university students, printing shop owners, production staff, platform administrators, and future project developers.",
            ],
        ),
    ],
    2: [
        (
            "Member B (Kaye P. Comission):",
            [
                "Conducted literature searches across Google Scholar, IEEE Xplore, ACM, Elsevier, and DOAJ for multi-tenant SaaS architecture, web-based print ordering, and prepress workflow control.",
                "Synthesized verified studies including Pushpan (2024), Shah (2026), Battula (2024), Akram (2026), Hashim and Hussein (2024), Pappula et al. (2025), Anisa et al. (2025), Yuniardani et al. (2024), Dhiman and Phansikar (2021), Mellati et al. (2026), Singhal et al. (2020), Makatora et al. (2024), Roudný and Držková (2020), Cahyadi et al. (2021), and Morshedzadeh et al. (2021).",
                "Connected multi-tenant workspace isolation, web-to-print order intake, and prepress specification locking directly to PressQueue's operational design.",
            ],
        ),
        (
            "Member A (Christian James J. Perez):",
            [
                "Evaluated technical architectures in reviewed literature against multi-tenant workspace isolation, role-based access control, and dynamic multi-variable printing quotation rules.",
                "Aligned literature findings with PressQueue's prepress lock, Cover-Only intake, and pre-print Specification Revision Request mechanisms.",
            ],
        ),
    ],
    3: [
        (
            "Member A (Christian James J. Perez):",
            [
                "Investigated multi-printer job scheduling workflows, machine capacity allocation, and shop-floor workload coordination across industrial and retail printing literature.",
                "Analyzed verified scheduling studies including Smagowicz et al. (2024), Zonta et al. (2022), Jiang et al. (2022), Destouet et al. (2023), and Baumann et al. (2021).",
                "Formulated the technical rationale for decomposing multi-service orders into independent item-level production tickets across a five-stage queue board paired with live service workload indicators.",
            ],
        ),
        (
            "Member B (Kaye P. Comission):",
            [
                "Reviewed and synthesized scheduling, quality inspection, and rework spoilage studies including Chaudhari et al. (2025) and Azamfirei et al. (2023).",
                "Documented how informal shop-floor handoffs and unrecorded reprint waste disrupt fulfillment accuracy and inventory records.",
                "Encoded citations, standardized paragraph formatting, and verified publication metadata.",
            ],
        ),
    ],
    4: [
        (
            "Member A (Christian James J. Perez):",
            [
                "Reviewed inventory planning, Reorder Point (ROP) alerting, and transactional database concurrency literature including Rahmawati et al. (2021), Wulandari and Donoriyanto (2022), Setyadi et al. (2024), Sufandi et al. (2024), Pophali (2025), and Kvet (2023).",
                "Aligned Bill of Materials (BOM) stock reservation, row-level database locking during concurrent checkouts, static Reorder Point (ROP) alerts, and separate QA spoilage deduction with PressQueue's inventory module.",
                "Reviewed requirements-driven black-box and regression testing literature including Mumtaz et al. (2024), Greca et al. (2023), and Wang et al. (2025).",
            ],
        ),
        (
            "Member B (Kaye P. Comission):",
            [
                "Surveyed SME computerized inventory tracking studies including Tanaman et al. (2023), Asim and Arbaiy (2026), Pasaribu (2021), and Mascarenhas et al. (2020).",
                "Synthesized how automated stock tracking and low-stock threshold alerts prevent unexpected paper and binding consumable shortages.",
                "Compiled publication metadata and cross-checked APA 7th edition entries in Literature Cited.",
            ],
        ),
    ],
    5: [
        (
            "Member B (Kaye P. Comission):",
            [
                "Authored the literature synthesis integrating findings across all seven thematic areas (35 verified academic sources) spanning multi-tenancy, web ordering, prepress control, scheduling, BOM inventory, spoilage logging, and software testing.",
                "Articulated how local print shops transition from fragmented manual logs and chat orders to connected multi-tenant web operations.",
                "Structured the narrative bridging customer queue visibility, shop-floor scheduling, and material control.",
            ],
        ),
        (
            "Member A (Christian James J. Perez):",
            [
                "Articulated the practical and integrative project gap: existing tools address online storefronts, scheduling, or inventory separately rather than unifying multi-shop isolation, flexible payment verification, item-level queues, browser print dispatch, and BOM spoilage tracking.",
                "Grounded the capstone project boundaries strictly within developer-executed Smoke, Functional, and Regression Testing.",
            ],
        ),
    ],
    6: [
        (
            "Collaborative Effort:",
            [
                "Jointly structured the 4-Stage Input-Process-Output-Outcome (IPOO) conceptual framework model conforming to the USM BSIS capstone project scope.",
            ],
        ),
        (
            "Member A (Christian James J. Perez):",
            [
                "Defined the Input Stage parameters (stakeholder workflow bottlenecks, four user roles, configurable catalogs, BOM and ROP baselines, print files, Cover-Only specifications, payment proofs, and verification plans) and Process Stage workflows (5-phase Modified Waterfall lifecycle, live workload indicators, item-level scheduling, direct browser print, prepress locks, concurrent stock locking, and structured testing).",
                "Specified the verifiable deliverables under the Output Stage (PressQueue multi-tenant web platform, standardized Inventory, Sales, and Schedule reports, and completed Smoke, Functional, and Regression test records).",
            ],
        ),
        (
            "Member B (Kaye P. Comission):",
            [
                "Formulated the Outcome Stage bounded strictly within developer-executed functional verification (verified functional conformance, confirmed multi-tenant isolation, split pickup visibility, flexible payment and manual-refund enforcement, synchronized BOM/spoilage accounting, and deployment readiness).",
                "Designed and illustrated the formal conceptual framework diagram (Figure 1. Conceptual Framework of PressQueue).",
            ],
        ),
    ],
    11: [
        (
            "Member A (Christian James J. Perez - Lead Inventory & Reporting Engineer):",
            [
                "Engineered the Bill of Materials (BOM) stock reservation and atomic inventory deduction triggered as jobs advance through production print dispatch.",
                "Implemented configurable static Reorder Point (ROP) low-stock alerting and decoupled paper and ink/toner QA spoilage logging without altering customer billing.",
                "Programmed the three standardized operational reports (Inventory and Stock Movement, Sales and Revenue, and Live Production Schedule and Job Status) with Browser Print View, PDF, and CSV exports.",
            ],
        ),
        (
            "Member B (Kaye P. Comission - UI/UX Dashboard Support):",
            [
                "Designed the owner Inventory Hub, Analytics, and Standardized Report Center interfaces featuring clear KPI cards and low-stock alerts.",
                "Built the inventory ledger tables, stock movement history views, and staff QA spoilage submission modal.",
                "Verified filter controls and print/export layout readability across all reporting views.",
            ],
        ),
    ],
    15: [
        (
            "Member B (Kaye P. Comission - Lead Formatting Specialist):",
            [
                "Standardized manuscript margins (1.5 in left, 1.2 in top, bottom, and right), font hierarchy (Arial 12 pt), double line spacing (2.0), and paragraph indentation per USM guidelines.",
                "Verified all in-text citations and compiled the Literature Cited section in strict compliance with APA 7th edition formatting.",
                "Formatted formal tables, figure captions, List of Figures, and appendices according to institutional standards.",
            ],
        ),
        (
            "Member A (Christian James J. Perez - Technical Formatting Support):",
            [
                "Verified technical terminology, database entity naming conventions, and alignment across functional requirements (FR-01 to FR-17) and test cases (ST-01 to ST-12, FT-01 to FT-46).",
                "Formatted and embedded all system diagrams and Light-Mode UI screenshots (Figures 1 to 41) with verified OOXML integrity.",
            ],
        ),
    ],
}


def run_fixes() -> None:
    if not SOURCE_DOCX.exists():
        raise FileNotFoundError(f"Source DOCX not found: {SOURCE_DOCX}")

    with zipfile.ZipFile(SOURCE_DOCX, "r") as zin:
        orig_doc_xml = zin.read("word/document.xml").decode("utf-8")
        all_members = {name: zin.read(name) for name in zin.namelist()}
        zip_infos = {info.filename: info for info in zin.infolist()}

    orig_open_tag = register_all_namespaces(orig_doc_xml)
    doc_root = ET.fromstring(orig_doc_xml.encode("utf-8"))
    body = doc_root.find(f"{W}body")
    assert body is not None

    paras = [c for c in body if c.tag == f"{W}p"]
    tbls = [c for c in body if c.tag == f"{W}tbl"]

    # 1. Update Appendix I TAM (TBL#90)
    tam = tbls[89]
    tam_rows = tam.findall(f"{W}tr")
    header_txt = "".join(t.text or "" for t in tam_rows[0].findall(f".//{W}t"))
    assert "Thesis components" in header_txt, f"Unexpected TBL#90 header: {header_txt!r}"
    for ri, blocks in TAM_UPDATES.items():
        tcs = tam_rows[ri].findall(f"{W}tc")
        assert len(tcs) >= 3, f"TAM row {ri} missing description column"
        rebuild_tam_cell(tcs[2], blocks)
    print(f"[FIX 1] Updated {len(TAM_UPDATES)} rows in Appendix I Task Allocation Matrix (TBL#90).")

    # 2. Remove stray Heading1 on Appendix E student names (P1077, P1078) and Heading2 on empty P1157-P1159
    stray_fixed = 0
    for idx in (1077, 1078):
        p = paras[idx]
        txt = p_text(p).strip()
        assert txt in ("CHRISTIAN JAMES J. PEREZ", "KAYE P. COMISSION"), f"Unexpected P{idx}: {txt!r}"
        ppr = p.find(f"{W}pPr")
        if ppr is not None:
            st = ppr.find(f"{W}pStyle")
            if st is not None and st.attrib.get(f"{W}val") == "Heading1":
                ppr.remove(st)
                # Preserve visual bold styling explicitly on runs since Heading1 implied bold
                for r in p.findall(f"{W}r"):
                    rpr = r.find(f"{W}rPr")
                    if rpr is None:
                        rpr = ET.Element(f"{W}rPr")
                        r.insert(0, rpr)
                    if rpr.find(f"{W}b") is None:
                        ET.SubElement(rpr, f"{W}b")
                stray_fixed += 1

    for idx in (1157, 1158, 1159):
        p = paras[idx]
        assert p_text(p).strip() == "", f"Expected empty P{idx}, got {p_text(p)!r}"
        ppr = p.find(f"{W}pPr")
        if ppr is not None:
            st = ppr.find(f"{W}pStyle")
            if st is not None and st.attrib.get(f"{W}val") == "Heading2":
                ppr.remove(st)
                stray_fixed += 1
    print(f"[FIX 2] Removed stray Heading1/Heading2 tags from {stray_fixed} non-heading paragraphs (P1077-P1078, P1157-P1159).")

    # 3. Strip literal markdown backticks in Appendices F & G test case tables
    backtick_runs_cleaned = 0
    for tbl in tbls[26:87]:  # Appendices F, G, H test tables
        for t in tbl.findall(f".//{W}t"):
            if t.text and "`" in t.text:
                t.text = t.text.replace("`", "")
                backtick_runs_cleaned += 1
    print(f"[FIX 3] Stripped literal markdown backticks from {backtick_runs_cleaned} XML text runs in Appendices F-H.")

    # 4. Clean 3 pre-existing em-dashes in Chapter 3 (P0457, P0484, P0654)
    ch3_replacements = {
        457: [
            (
                "critical operational scenarios—such as concurrent stock demand, interrupted payment proof submissions, duplex and binding capacity limits, quality-control rework, partial order pickups, and pre-print specification changes—to ensure",
                "critical operational scenarios (such as concurrent stock demand, interrupted payment proof submissions, duplex and binding capacity limits, quality-control rework, partial order pickups, and pre-print specification changes) to ensure",
            )
        ],
        484: [
            (
                "local commercial printing shop operations—including counter queuing delays, slow manual price quoting, uncoordinated shop-floor assignments, unrecorded reprint waste, and lost payment records—and consolidate",
                "local commercial printing shop operations, including counter queuing delays, slow manual price quoting, uncoordinated shop-floor assignments, unrecorded reprint waste, and lost payment records, and consolidate",
            )
        ],
        654: [
            (
                "uploaded print files prior to production—either rejecting defective artwork with corrective remarks for customer re-upload or approving valid files—and require",
                "uploaded print files prior to production (either rejecting defective artwork with corrective remarks for customer re-upload or approving valid files) and require",
            )
        ],
    }
    ch3_fixed = 0
    for idx, reps in ch3_replacements.items():
        if replace_text_in_paragraph_preserving_runs(paras[idx], reps):
            ch3_fixed += 1
        else:
            raise RuntimeError(f"Failed to replace em-dash in Chapter 3 P{idx:04d}")
    print(f"[FIX 4] Cleaned pre-existing em-dashes in {ch3_fixed} Chapter 3 paragraphs (P0457, P0484, P0654).")

    # Serialize cleanly preserving original root tag + all xmlns + mc:Ignorable
    serialized_doc = ET.tostring(doc_root, encoding="unicode")
    serialized_doc = re.sub(r"^<w:document[^>]*>", orig_open_tag, serialized_doc, count=1)
    new_doc_bytes = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + serialized_doc).encode("utf-8")

    tmp_path = TARGET_DOCX.with_suffix(".docx.tmp")
    with zipfile.ZipFile(tmp_path, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in all_members.items():
            info = copy.copy(zip_infos[name])
            if name == "word/document.xml":
                zout.writestr(info, new_doc_bytes)
            else:
                zout.writestr(info, data)

    os.replace(tmp_path, TARGET_DOCX)
    print(f"\nWrote synced master DOCX: {TARGET_DOCX} ({TARGET_DOCX.stat().st_size:,} bytes)")
    print(f"Original Kaye file preserved untouched: {SOURCE_DOCX}")


def audit_output() -> None:
    print("\n=== Running Automated OOXML Integrity & Alignment Audit ===")
    errors: list[str] = []

    with zipfile.ZipFile(SOURCE_DOCX, "r") as z_src, zipfile.ZipFile(TARGET_DOCX, "r") as z:
        names = set(z.namelist())

        # 1. XML/RELS well-formedness
        xml_count = 0
        for name in sorted(names):
            if name.endswith(".xml") or name.endswith(".rels"):
                try:
                    ET.fromstring(z.read(name))
                    xml_count += 1
                except ET.ParseError as e:
                    errors.append(f"XML parse error in {name}: {e}")
        raw_doc = z.read("word/document.xml").decode("utf-8")
        if re.search(r"\bns\d+:", raw_doc):
            errors.append("Auto-generated nsN: prefix leaked into word/document.xml")

        m_root = re.search(r"<w:document[^>]*>", raw_doc)
        assert m_root is not None
        root_tag = m_root.group(0)
        m_ign = re.search(r'mc:Ignorable="([^"]+)"', root_tag)
        if m_ign:
            for pref in m_ign.group(1).split():
                if f"xmlns:{pref}=" not in root_tag:
                    errors.append(f"mc:Ignorable prefix '{pref}' missing xmlns declaration")
        print(f"[CHECK 1] {xml_count} XML/RELS files well-formed; 0 nsN: leaks; mc:Ignorable valid.")

        doc = ET.fromstring(raw_doc.encode("utf-8"))
        doc_src = ET.fromstring(z_src.read("word/document.xml"))
        body = doc.find(f"{W}body")
        body_src = doc_src.find(f"{W}body")
        assert body is not None and body_src is not None

        paras = [c for c in body if c.tag == f"{W}p"]
        paras_src = [c for c in body_src if c.tag == f"{W}p"]
        tbls = [c for c in body if c.tag == f"{W}tbl"]

        # 2. Verify Chapter 2 (P0398-P0436) and LITERATURE CITED (P0899-P0958) untouched
        for idx in list(range(398, 437)) + list(range(899, 959)):
            if p_text(paras[idx]) != p_text(paras_src[idx]):
                errors.append(f"Untouched Ch2/LitCited paragraph P{idx:04d} unexpectedly modified")
        print("[CHECK 2] Kaye's Chapter 2 (P0398-P0436) and LITERATURE CITED (P0899-P0958) preserved untouched.")

        # 3. Verify Appendix I TAM (TBL#90) clean of all contradictions
        tam_txt = "".join(t.text or "" for t in tbls[89].findall(f".//{W}t"))
        banned_tam = [
            "stakeholder interviews",
            "field inquiries",
            "5-Stage",
            "Impact Stage",
            "Apriadi",
            "Susila",
            "Saragih",
            "Kurniawan",
            "Joshi",
            "Bhaktha",
            "Hernada",
            "Rolf",
            "Munyaka",
            "Ugbebor",
            "Jebbor",
            "Albayrak",
            "Dynamic Reorder Point ()",
            "rolling burn rate",
            "Telemetry",
            "1.0 in top/bottom/right",
            "twenty (20)",
        ]
        for term in banned_tam:
            if term.lower() in tam_txt.lower():
                errors.append(f"Stale/contradictory term still in Appendix I TAM: {term!r}")
        for required in ("4-Stage Input-Process-Output-Outcome (IPOO)", "1.2 in top, bottom, and right", "35 verified academic sources"):
            if required not in tam_txt:
                errors.append(f"Expected synced phrase missing from Appendix I TAM: {required!r}")
        print("[CHECK 3] Appendix I TAM (TBL#90) verified clean of all UERC, IPOO, citation, telemetry, and margin contradictions.")

        # 4. Stray headings removed
        for idx in (1077, 1078, 1157, 1158, 1159):
            st = paras[idx].find(f"{W}pPr/{W}pStyle")
            if st is not None and st.attrib.get(f"{W}val") in ("Heading1", "Heading2"):
                errors.append(f"Stray heading style remains on P{idx:04d}")
        print("[CHECK 4] Zero stray Heading1/Heading2 tags on student names or empty paragraphs.")

        # 5. Backticks in Appendices F-H = 0; Em-dashes in Chapter 3 = 0
        bt_count = sum("".join(t.text or "" for t in tbl.findall(f".//{W}t")).count("`") for tbl in tbls[26:87])
        if bt_count != 0:
            errors.append(f"Found {bt_count} remaining markdown backticks in Appendices F-H")
        ch3_em = [i for i in range(437, 899) if "—" in p_text(paras[i]) or "\u2014" in p_text(paras[i])]
        if ch3_em:
            errors.append(f"Remaining em-dashes in Chapter 3: {ch3_em}")
        print("[CHECK 5] 0 markdown backticks in Appendices F-H; 0 em-dashes in Chapter 3.")

        # 6. All 41 figures, 10 tables, 12 STs, 46 FTs, and all sectPr preserved
        fig_nums = []
        for p in paras:
            m = re.match(r"^Figure\s+(\d+)\.\s+", p_text(p).strip())
            if m:
                fig_nums.append(int(m.group(1)))
        if fig_nums != list(range(1, 42)):
            errors.append(f"Figure sequence mismatch: {fig_nums}")
        st_count = sum(1 for p in paras if re.match(r"^Test Case No\.\s*ST-", p_text(p).strip()))
        ft_count = sum(1 for p in paras if re.match(r"^Test Case No\.\s*FT-", p_text(p).strip()))
        if (st_count, ft_count) != (12, 46):
            errors.append(f"Test case counts mismatch: ST={st_count}, FT={ft_count}")
        if len(doc.findall(f".//{W}sectPr")) != len(doc_src.findall(f".//{W}sectPr")):
            errors.append("Section break (sectPr) count changed!")
        print(f"[CHECK 6] All 41 figures, {st_count} STs, {ft_count} FTs, and {len(doc.findall(f'.//{W}sectPr'))} section breaks preserved.")

    if errors:
        print("\nAUDIT FAILED:")
        for e in errors:
            print("  - " + e)
        sys.exit(1)
    print("\nALL AUDIT CHECKS PASSED (0 errors).")


if __name__ == "__main__":
    run_fixes()
    audit_output()
