#!/usr/bin/env python3
"""
Surgical OOXML builder for PressQueue v2 DRC-level compliance deliverables.

Reads (READ-ONLY):
  capstone_paper/outline_paper/papers/outline_capstone_v2_nelson_preroute.docx

Writes:
  1. capstone_paper/outline_paper/papers/outline_capstone_drc-level.docx
     - Appendix J: Synced & compacted 12-row Task Allocation Matrix (<= 2 pages, exact 50:50 split, blank Date Submitted)
     - Appendix K: Populated Progress Report (USM-EDR-F22-Rev.0.2025.09.08, Feb 2026 - Dec 2026, blank Date Submitted)
     - Appendix L: Embedded AI Disclosure Statement (USM-EDR-F25-Rev.0.2026.07.15, Google Gemini & Google Antigravity (Pro), blank dates)
     - Appendix M: Embedded AI Checklist (USM-EDR-F26-Rev.0.2026.07.15, blank panel/DRC checkboxes & blank dates)
     - Appendix N: Shifted Certificate of English Critic (formerly Appendix L)
     - Appendix O: Shifted Curriculum Vitae (formerly Appendix M)
     - LIST OF APPENDICES: Updated rows J-O with live PAGEREF fields (zero w:dirty="true")
  2. capstone_paper/outline_paper/papers/PressQueue_AI_Disclosure_and_Checklist_v2.docx
     - Clean standalone printable Forms F25 + F26 using authentic USM/CEIT seals, zero leftover template artifacts.

OOXML Safety Guarantees (Session 05 Rules):
  - Original source DOCX is NEVER modified (verified via SHA-256).
  - Exact <w:document ...> root tag and all xmlns:* prefixes preserved (0 nsN: leaks).
  - word/settings.xml kept byte-for-byte untouched (NO <w:updateFields w:val="true"/>).
  - Zero w:dirty="true" flags anywhere in word/document.xml (prevents Word's pre-pagination page=1 TOC bug).
  - Unique wp:docPr and pic:cNvPr IDs assigned to all cloned USM header tables.
  - Table row insertions use list(tbl).index(target_tr).
"""

from __future__ import annotations

import copy
import datetime
import hashlib
import math
import re
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
PAPER_DIR = ROOT / "capstone_paper" / "outline_paper" / "papers"

SOURCE_DOCX = PAPER_DIR / "outline_capstone_v2_nelson_preroute.docx"
PREV_DRC_DOCX = PAPER_DIR / "outline_capstone_drc-level.docx"
DRC_DOCX = PAPER_DIR / "outline_capstone_drc-level-v2.docx"
STANDALONE_AI_DOCX = PAPER_DIR / "PressQueue_AI_Disclosure_and_Checklist_v2.docx"

W_NS = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"
R_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
WP_NS = "http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
A_NS = "http://schemas.openxmlformats.org/drawingml/2006/main"
PIC_NS = "http://schemas.openxmlformats.org/drawingml/2006/picture"
REL_NS = "http://schemas.openxmlformats.org/package/2006/relationships"
XML_NS = "http://www.w3.org/XML/1998/namespace"

PROJECT_TITLE = (
    "PressQueue: A Multi-Tenant Web-Based Printing Shop Operations, "
    "Job Scheduling, and Inventory Management System"
)
PROJECT_TITLE_UPPER = PROJECT_TITLE.upper()
ADVISER_NAME = "DANILYN A. FLORES"
DRC_NAME = "CATHERINE C. DAFFON"
CRC_NAME = "ANITA C. SORNITO"
MEMBERS_LINE = "CHRISTIAN JAMES J. PEREZ, KAYE P. COMISSION"
TABLE_WIDTH = 9067  # Matches Appendix J/K USM form tables (twips)


def qn(ns: str, local: str) -> str:
    return f"{{{ns}}}{local}"


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def register_all_namespaces(raw_xml: str, root_tag_name: str = "w:document") -> str:
    """Register every xmlns prefix in raw_xml and return exact opening root tag preserving mc:Ignorable."""
    m = re.search(rf"<{re.escape(root_tag_name)}[^>]*>", raw_xml)
    if not m:
        raise RuntimeError(f"Could not locate <{root_tag_name} ...> root element")
    orig_open_tag = m.group(0)
    root_declared = dict(re.findall(r'xmlns:([A-Za-z0-9_]+)="([^"]+)"', orig_open_tag))

    all_declared: dict[str, str] = {}
    for prefix, uri in re.findall(r'xmlns:([A-Za-z0-9_]+)="([^"]+)"', raw_xml):
        all_declared.setdefault(prefix, uri)
    if root_tag_name == "w:document":
        all_declared.setdefault("a", A_NS)
        all_declared.setdefault("pic", PIC_NS)
        all_declared.setdefault("wp", WP_NS)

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


def serialize_with_preserved_root(root: ET.Element, orig_open_tag: str, root_tag_name: str = "w:document") -> bytes:
    xml_str = ET.tostring(root, encoding="unicode")
    xml_str = re.sub(rf"<{re.escape(root_tag_name)}[^>]*>", lambda _: orig_open_tag, xml_str, count=1)
    if re.search(r"</?ns\d+:", xml_str):
        raise RuntimeError("Detected nsN: namespace prefix leak in serialized XML!")
    return ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n' + xml_str).encode("utf-8")


def p_text(el: ET.Element) -> str:
    return "".join(t.text or "" for t in el.findall(f".//{qn(W_NS, 't')}")).strip()


# ---------------------------------------------------------------------------
# Compact OOXML Builders (Corbel USM Institutional Form Style)
# ---------------------------------------------------------------------------


def make_rpr(
    size_half_pt: int = 18,
    bold: bool = False,
    italic: bool = False,
    font: str = "Corbel",
    color: str = "000000",
    underline: bool = False,
) -> ET.Element:
    rpr = ET.Element(qn(W_NS, "rPr"))
    rf = ET.SubElement(rpr, qn(W_NS, "rFonts"))
    rf.set(qn(W_NS, "ascii"), font)
    rf.set(qn(W_NS, "hAnsi"), font)
    rf.set(qn(W_NS, "cs"), font)
    if bold:
        ET.SubElement(rpr, qn(W_NS, "b"))
        ET.SubElement(rpr, qn(W_NS, "bCs"))
    if italic:
        ET.SubElement(rpr, qn(W_NS, "i"))
        ET.SubElement(rpr, qn(W_NS, "iCs"))
    if underline:
        u = ET.SubElement(rpr, qn(W_NS, "u"))
        u.set(qn(W_NS, "val"), "single")
    c = ET.SubElement(rpr, qn(W_NS, "color"))
    c.set(qn(W_NS, "val"), color)
    sz = ET.SubElement(rpr, qn(W_NS, "sz"))
    sz.set(qn(W_NS, "val"), str(size_half_pt))
    szcs = ET.SubElement(rpr, qn(W_NS, "szCs"))
    szcs.set(qn(W_NS, "val"), str(size_half_pt))
    return rpr


def make_run(
    text: str,
    size_half_pt: int = 18,
    bold: bool = False,
    italic: bool = False,
    font: str = "Corbel",
    color: str = "000000",
    underline: bool = False,
) -> ET.Element:
    r = ET.Element(qn(W_NS, "r"))
    r.append(make_rpr(size_half_pt, bold, italic, font, color, underline))
    t = ET.SubElement(r, qn(W_NS, "t"))
    if text.startswith(" ") or text.endswith(" ") or "  " in text:
        t.set(qn(XML_NS, "space"), "preserve")
    t.text = text
    return r


def make_p(
    segments: list[tuple[str, bool, bool]] | str = "",
    size_half_pt: int = 18,
    align: str = "left",
    before: int = 0,
    after: int = 40,
    line: int = 240,
    font: str = "Corbel",
    color: str = "000000",
    keep_next: bool = False,
) -> ET.Element:
    """Create a styled paragraph. segments is str or list of (text, bold, italic)."""
    p = ET.Element(qn(W_NS, "p"))
    ppr = ET.SubElement(p, qn(W_NS, "pPr"))
    if keep_next:
        ET.SubElement(ppr, qn(W_NS, "keepNext"))
    sp = ET.SubElement(ppr, qn(W_NS, "spacing"))
    sp.set(qn(W_NS, "before"), str(before))
    sp.set(qn(W_NS, "after"), str(after))
    sp.set(qn(W_NS, "line"), str(line))
    sp.set(qn(W_NS, "lineRule"), "auto")
    ind = ET.SubElement(ppr, qn(W_NS, "ind"))
    ind.set(qn(W_NS, "firstLine"), "0")
    jc = ET.SubElement(ppr, qn(W_NS, "jc"))
    jc.set(qn(W_NS, "val"), align)

    if isinstance(segments, str):
        if segments:
            p.append(make_run(segments, size_half_pt=size_half_pt, font=font, color=color))
    else:
        for seg in segments:
            txt = seg[0]
            bld = seg[1] if len(seg) > 1 else False
            itl = seg[2] if len(seg) > 2 else False
            if txt == "\n":
                r_br = ET.SubElement(p, qn(W_NS, "r"))
                ET.SubElement(r_br, qn(W_NS, "br"))
            else:
                p.append(make_run(txt, size_half_pt=size_half_pt, bold=bld, italic=itl, font=font, color=color))
    return p


def make_page_break_p() -> ET.Element:
    p = ET.Element(qn(W_NS, "p"))
    ppr = ET.SubElement(p, qn(W_NS, "pPr"))
    sp = ET.SubElement(ppr, qn(W_NS, "spacing"))
    sp.set(qn(W_NS, "before"), "0")
    sp.set(qn(W_NS, "after"), "0")
    sp.set(qn(W_NS, "line"), "240")
    sp.set(qn(W_NS, "lineRule"), "auto")
    r = ET.SubElement(p, qn(W_NS, "r"))
    br = ET.SubElement(r, qn(W_NS, "br"))
    br.set(qn(W_NS, "type"), "page")
    return p


def make_appendix_label_p(letter: str, title: str, bm_id: int, bm_name: str) -> ET.Element:
    """Matches Appendix J label paragraph formatting with a clean bookmark."""
    p = ET.Element(qn(W_NS, "p"))
    ppr = ET.SubElement(p, qn(W_NS, "pPr"))
    ET.SubElement(ppr, qn(W_NS, "keepNext"))
    sp = ET.SubElement(ppr, qn(W_NS, "spacing"))
    sp.set(qn(W_NS, "before"), "0")
    sp.set(qn(W_NS, "after"), "40")
    sp.set(qn(W_NS, "line"), "240")
    sp.set(qn(W_NS, "lineRule"), "auto")
    ind = ET.SubElement(ppr, qn(W_NS, "ind"))
    ind.set(qn(W_NS, "firstLine"), "0")
    jc = ET.SubElement(ppr, qn(W_NS, "jc"))
    jc.set(qn(W_NS, "val"), "left")

    bms = ET.SubElement(p, qn(W_NS, "bookmarkStart"))
    bms.set(qn(W_NS, "id"), str(bm_id))
    bms.set(qn(W_NS, "name"), bm_name)

    p.append(make_run(f"Appendix {letter}.", size_half_pt=24, bold=True, font="Arial"))
    p.append(make_run(f" {title}", size_half_pt=24, bold=False, font="Arial"))

    bme = ET.SubElement(p, qn(W_NS, "bookmarkEnd"))
    bme.set(qn(W_NS, "id"), str(bm_id))
    return p


def add_bookmark_to_paragraph(p: ET.Element, bm_id: int, bm_name: str) -> None:
    """Wrap paragraph content with a clean bookmarkStart/bookmarkEnd."""
    ppr = p.find(qn(W_NS, "pPr"))
    insert_pos = 1 if ppr is not None else 0
    bms = ET.Element(qn(W_NS, "bookmarkStart"))
    bms.set(qn(W_NS, "id"), str(bm_id))
    bms.set(qn(W_NS, "name"), bm_name)
    bme = ET.Element(qn(W_NS, "bookmarkEnd"))
    bme.set(qn(W_NS, "id"), str(bm_id))
    p.insert(insert_pos, bms)
    p.append(bme)


def make_form_code_p(code: str) -> ET.Element:
    return make_p([(code, False, False)], size_half_pt=16, align="right", before=40, after=0, line=220, color="333333")


def set_borders(el: ET.Element, tag_name: str, sz: int = 4, color: str = "000000", val: str = "single", inside: bool = True) -> None:
    borders = ET.SubElement(el, qn(W_NS, tag_name))
    sides = ["top", "left", "bottom", "right"] + (["insideH", "insideV"] if inside else [])
    for side in sides:
        b = ET.SubElement(borders, qn(W_NS, side))
        b.set(qn(W_NS, "val"), val)
        if val != "none":
            b.set(qn(W_NS, "sz"), str(sz))
            b.set(qn(W_NS, "space"), "0")
            b.set(qn(W_NS, "color"), color)


def make_table(
    col_widths: list[int],
    bordered: bool = True,
    pad_tb: int = 40,
    pad_lr: int = 80,
) -> ET.Element:
    tbl = ET.Element(qn(W_NS, "tbl"))
    tblpr = ET.SubElement(tbl, qn(W_NS, "tblPr"))
    tblw = ET.SubElement(tblpr, qn(W_NS, "tblW"))
    tblw.set(qn(W_NS, "w"), str(sum(col_widths)))
    tblw.set(qn(W_NS, "type"), "dxa")
    layout = ET.SubElement(tblpr, qn(W_NS, "tblLayout"))
    layout.set(qn(W_NS, "type"), "fixed")
    if bordered:
        set_borders(tblpr, "tblBorders", sz=4, color="000000", val="single", inside=True)
    else:
        set_borders(tblpr, "tblBorders", val="none", inside=True)
    cm = ET.SubElement(tblpr, qn(W_NS, "tblCellMar"))
    for side, w in (("top", pad_tb), ("left", pad_lr), ("bottom", pad_tb), ("right", pad_lr)):
        s = ET.SubElement(cm, qn(W_NS, side))
        s.set(qn(W_NS, "w"), str(w))
        s.set(qn(W_NS, "type"), "dxa")

    grid = ET.SubElement(tbl, qn(W_NS, "tblGrid"))
    for w in col_widths:
        gc = ET.SubElement(grid, qn(W_NS, "gridCol"))
        gc.set(qn(W_NS, "w"), str(w))
    return tbl


def make_cell(
    width: int,
    paragraphs: list[ET.Element],
    grid_span: int = 1,
    shading: str | None = None,
    valign: str = "top",
    no_borders: bool = False,
) -> ET.Element:
    tc = ET.Element(qn(W_NS, "tc"))
    tcpr = ET.SubElement(tc, qn(W_NS, "tcPr"))
    tcw = ET.SubElement(tcpr, qn(W_NS, "tcW"))
    tcw.set(qn(W_NS, "w"), str(width))
    tcw.set(qn(W_NS, "type"), "dxa")
    if grid_span > 1:
        gs = ET.SubElement(tcpr, qn(W_NS, "gridSpan"))
        gs.set(qn(W_NS, "val"), str(grid_span))
    if no_borders:
        set_borders(tcpr, "tcBorders", val="none", inside=False)
    if shading:
        shd = ET.SubElement(tcpr, qn(W_NS, "shd"))
        shd.set(qn(W_NS, "val"), "clear")
        shd.set(qn(W_NS, "color"), "auto")
        shd.set(qn(W_NS, "fill"), shading)
    va = ET.SubElement(tcpr, qn(W_NS, "vAlign"))
    va.set(qn(W_NS, "val"), valign)
    for p in paragraphs:
        tc.append(p)
    return tc


def make_row(
    cells: list[ET.Element],
    is_header: bool = False,
    cant_split: bool = True,
    min_height: int | None = None,
) -> ET.Element:
    tr = ET.Element(qn(W_NS, "tr"))
    trpr = ET.SubElement(tr, qn(W_NS, "trPr"))
    if cant_split:
        ET.SubElement(trpr, qn(W_NS, "cantSplit"))
    if is_header:
        ET.SubElement(trpr, qn(W_NS, "tblHeader"))
    if min_height is not None:
        th = ET.SubElement(trpr, qn(W_NS, "trHeight"))
        th.set(qn(W_NS, "val"), str(min_height))
        th.set(qn(W_NS, "hRule"), "atLeast")
    for tc in cells:
        tr.append(tc)
    return tr


def clone_usm_header_table(template_tbl: ET.Element, new_title: str, id_counter: list[int]) -> ET.Element:
    """Deep-copy authentic USM/CEIT header table, rewrite Row 1 title, and assign fresh unique drawing IDs."""
    tbl = copy.deepcopy(template_tbl)
    # Assign unique wp:docPr and pic:cNvPr ids
    for tag in (qn(WP_NS, "docPr"), qn(PIC_NS, "cNvPr")):
        for el in tbl.findall(f".//{tag}"):
            id_counter[0] += 1
            el.set("id", str(id_counter[0]))
    # Strip any copied bookmarks
    for bm_tag in (qn(W_NS, "bookmarkStart"), qn(W_NS, "bookmarkEnd")):
        for parent in tbl.iter():
            for child in list(parent):
                if child.tag == bm_tag:
                    parent.remove(child)
    # Replace row 1 text with new_title
    rows = tbl.findall(qn(W_NS, "tr"))
    if len(rows) < 2:
        raise RuntimeError("USM header template table must have at least 2 rows")
    title_p = rows[1].find(f".//{qn(W_NS, 'p')}")
    if title_p is None:
        raise RuntimeError("USM header template missing Row 1 paragraph")
    first_r = title_p.find(qn(W_NS, "r"))
    rpr_tpl = copy.deepcopy(first_r.find(qn(W_NS, "rPr"))) if first_r is not None and first_r.find(qn(W_NS, "rPr")) is not None else None
    for child in list(title_p):
        if child.tag != qn(W_NS, "pPr"):
            title_p.remove(child)
    r_new = ET.SubElement(title_p, qn(W_NS, "r"))
    if rpr_tpl is not None:
        r_new.append(rpr_tpl)
    t_new = ET.SubElement(r_new, qn(W_NS, "t"))
    t_new.text = new_title
    return tbl


def make_pageref_runs(bookmark_name: str, cached_text: str, rpr_template: ET.Element | None = None) -> list[ET.Element]:
    """Create a live Word PAGEREF field WITHOUT w:dirty='true'."""
    runs: list[ET.Element] = []

    def new_r() -> ET.Element:
        r = ET.Element(qn(W_NS, "r"))
        if rpr_template is not None and len(rpr_template) > 0:
            r.append(copy.deepcopy(rpr_template))
        return r

    r_begin = new_r()
    fc_begin = ET.SubElement(r_begin, qn(W_NS, "fldChar"))
    fc_begin.set(qn(W_NS, "fldCharType"), "begin")
    runs.append(r_begin)

    r_instr = new_r()
    instr = ET.SubElement(r_instr, qn(W_NS, "instrText"))
    instr.set(qn(XML_NS, "space"), "preserve")
    instr.text = f" PAGEREF {bookmark_name} \\h "
    runs.append(r_instr)

    r_sep = new_r()
    fc_sep = ET.SubElement(r_sep, qn(W_NS, "fldChar"))
    fc_sep.set(qn(W_NS, "fldCharType"), "separate")
    runs.append(r_sep)

    r_val = new_r()
    t_val = ET.SubElement(r_val, qn(W_NS, "t"))
    t_val.text = cached_text
    runs.append(r_val)

    r_end = new_r()
    fc_end = ET.SubElement(r_end, qn(W_NS, "fldChar"))
    fc_end.set(qn(W_NS, "fldCharType"), "end")
    runs.append(r_end)
    return runs


# ---------------------------------------------------------------------------
# CONTENT 1: COMPACT 12-ROW TASK ALLOCATION MATRIX (APPENDIX J, <= 2 PAGES)
# Exact 50.0% Perez (600/12) : 50.0% Comission (600/12)
# ---------------------------------------------------------------------------

TAM_ROWS: list[tuple[str, int, int, list[tuple[str, bool, bool]]]] = [
    (
        "Problem Statement & Objectives",
        60,
        40,
        [
            ("Perez: ", True, False),
            ("Defined multi-tenant print-shop bottlenecks, General Objective, 4 Specific Objectives, and technical scope/limitations. ", False, False),
            ("Comission: ", True, False),
            ("Drafted cohesive Statement of the Problem narrative, Significance of the Study, and Operational Definition of Terms (UERC ethics-exempt).", False, False),
        ],
    ),
    (
        "Related Literature (Multi-Tenancy, Ordering & Prepress)",
        30,
        70,
        [
            ("Comission: ", True, False),
            ("Reviewed multi-tenant SaaS, web-to-print, and prepress studies (Pushpan, 2024; Shah, 2026; Battula, 2024; Akram, 2026; Anisa et al., 2025; Yuniardani et al., 2024; Roudný & Držková, 2020; Cahyadi et al., 2021). ", False, False),
            ("Perez: ", True, False),
            ("Mapped findings to workspace isolation, pricing rules, Cover-Only intake, and prepress locks.", False, False),
        ],
    ),
    (
        "Related Literature (Scheduling, Inventory, QA & Testing)",
        60,
        40,
        [
            ("Perez: ", True, False),
            ("Analyzed scheduling, BOM/ROP stock control, and software testing studies (Smagowicz et al., 2024; Zonta et al., 2022; Destouet et al., 2023; Rahmawati et al., 2021; Mumtaz et al., 2024; Greca et al., 2023). ", False, False),
            ("Comission: ", True, False),
            ("Synthesized SME stock/spoilage studies (Tanaman et al., 2023; Asim & Arbaiy, 2026; Chaudhari et al., 2025) and audited all 29 APA entries.", False, False),
        ],
    ),
    (
        "Synthesis & Research Gap",
        40,
        60,
        [
            ("Comission: ", True, False),
            ("Synthesized all 29 verified sources across 7 thematic areas linking manual counter bottlenecks to connected multi-tenant web operations. ", False, False),
            ("Perez: ", True, False),
            ("Defined the integrative project gap unifying tenant isolation, item-level queues, flexible billing, browser print dispatch, and BOM/spoilage tracking.", False, False),
        ],
    ),
    (
        "Conceptual Framework (4-Stage IPOO)",
        50,
        50,
        [
            ("Jointly ", True, False),
            ("structured the 4-Stage IPOO model aligned with developer-executed functional testing. ", False, False),
            ("Perez: ", True, False),
            ("Specified technical Inputs, 5-Phase Modified Waterfall Processes, and Outputs. ", False, False),
            ("Comission: ", True, False),
            ("Defined verification-bounded Outcomes and produced Figure 1.", False, False),
        ],
    ),
    (
        "System Architecture & Backend (Modules 1–4; FR-01–FR-17)",
        70,
        30,
        [
            ("Perez (Lead): ", True, False),
            ("Built Laravel 13/Livewire 4 tenant isolation, 18-table schema, dynamic pricing, 50%/100% payment retry & refunds, prepress locks, multi-printer failover, browser print, row-locked BOM/spoilage, 3 reports (Print/PDF/CSV), and file purge. ", False, False),
            ("Comission: ", True, False),
            ("Co-defined FR-01–FR-17 rules, bounds, and role permissions.", False, False),
        ],
    ),
    (
        "UI/UX Design & Frontend Views (Figures 5–18)",
        30,
        70,
        [
            ("Comission (Lead): ", True, False),
            ("Designed Editorial Light-Mode Blade/Flux UI across Super Admin, Owner App Launcher/More Services modal, Inventory Hub, Report Center, Staff queue/Cover-Only intake, and Customer marketplace/cart/split tracker. ", False, False),
            ("Perez: ", True, False),
            ("Wired Livewire 4 interactivity, browser print modal, and live captures (Figures 5–18).", False, False),
        ],
    ),
    (
        "Methodology: Research Design & Business Processes",
        50,
        50,
        [
            ("Jointly ", True, False),
            ("authored UERC-exempt developmental research design, Modified Waterfall model (Figure 2), deployment readiness (Figure 3, Table 9), and Current/Proposed Business Process diagrams (Appendix F, Figure 4). ", False, False),
            ("Comission: ", True, False),
            ("Drafted locale, ethics, and cost estimate (Table 10). ", False, False),
            ("Perez: ", True, False),
            ("Specified hardware/software stacks (Tables 7–8) and 7 fallback procedures.", False, False),
        ],
    ),
    (
        "Methodology: UML Modeling & Schedule (Figures 19–42)",
        40,
        60,
        [
            ("Comission (Lead): ", True, False),
            ("Modeled 4 modular Use Case diagrams (Figures 20–23), 17 swimlane Activity Diagrams (Figures 25–41, 1-to-1 with FR-01–FR-17), and Gantt Chart (Figure 42). ", False, False),
            ("Perez: ", True, False),
            ("Built 18-table Crow's Foot ERD (Figure 19) and Class Diagram (Figure 24), verifying all logic against migrations.", False, False),
        ],
    ),
    (
        "Methodology: Verification & Testing (Appendices G–I)",
        70,
        30,
        [
            ("Perez (Lead): ", True, False),
            ("Engineered ISO/IEC/IEEE 29119 Smoke (ST-01–ST-12), Functional (FT-01–FT-46), and Regression (RT) test plans plus 150 automated Pest feature tests and PHPStan Level 7 checks. ", False, False),
            ("Comission: ", True, False),
            ("Conducted role walkthroughs, verified Table 6 FR traceability, and compiled Tables 1–5 and Appendices G–I.", False, False),
        ],
    ),
    (
        "Formatting, Referencing & Final Editing",
        40,
        60,
        [
            ("Comission (Lead): ", True, False),
            ("Enforced USM layout, APA 7th edition citations/references (29 entries), BSIS terminology, grammar, and manuscript proofreading across Chapters 1–3. ", False, False),
            ("Perez: ", True, False),
            ("Audited cross-references across FR-01–FR-17, Tables 1–10, Figures 1–42, and Appendices A–O.", False, False),
        ],
    ),
    (
        "Oral Presentation & Panel Routing Revisions",
        60,
        40,
        [
            ("Perez: ", True, False),
            ("Built technical architecture/testing slides, demo seeder environment, and post-defense v2 code, diagram, and pre-routing manuscript syncs. ", False, False),
            ("Comission: ", True, False),
            ("Designed defense deck, problem/RRL/UI storyboards, and coordinated adviser and panel routing compliance.", False, False),
        ],
    ),
]


def build_tam_table() -> ET.Element:
    assert len(TAM_ROWS) == 12
    perez_sum = sum(r[1] for r in TAM_ROWS)
    comission_sum = sum(r[2] for r in TAM_ROWS)
    assert perez_sum == 600 and comission_sum == 600, f"TAM must sum to 600/600, got {perez_sum}/{comission_sum}"

    col_w = [1650, 1290, TABLE_WIDTH - 1650 - 1290]  # 1650 | 1290 | 6127
    tbl = make_table(col_w, bordered=True, pad_tb=30, pad_lr=70)

    hdr = make_row(
        [
            make_cell(
                col_w[0],
                [make_p([("Thesis Components", True, False), ("\n", False, False), ("(revised as appropriate)", False, True)], size_half_pt=18, align="center", after=0, line=220)],
                shading="F2F4F7",
                valign="center",
            ),
            make_cell(
                col_w[1],
                [make_p([("Member/s Assigned", True, False), ("\n", False, False), ("(% contribution)", False, True)], size_half_pt=18, align="center", after=0, line=220)],
                shading="F2F4F7",
                valign="center",
            ),
            make_cell(
                col_w[2],
                [make_p([("Description", True, False)], size_half_pt=18, align="center", after=0, line=220)],
                shading="F2F4F7",
                valign="center",
            ),
        ],
        is_header=True,
        cant_split=True,
    )
    tbl.append(hdr)

    for comp, pct_p, pct_c, desc_segs in TAM_ROWS:
        row = make_row(
            [
                make_cell(col_w[0], [make_p([(comp, True, False)], size_half_pt=18, align="left", after=0, line=225)], valign="top"),
                make_cell(
                    col_w[1],
                    [
                        make_p(
                            [
                                (f"Perez – {pct_p}%", False, False),
                                ("\n", False, False),
                                (f"Comission – {pct_c}%", False, False),
                            ],
                            size_half_pt=18,
                            align="left",
                            after=0,
                            line=225,
                        )
                    ],
                    valign="top",
                ),
                make_cell(col_w[2], [make_p(desc_segs, size_half_pt=18, align="left", after=0, line=225)], valign="top"),
            ],
            cant_split=True,
        )
        tbl.append(row)

    # Compact cumulative 50:50 summary row
    total_row = make_row(
        [
            make_cell(col_w[0], [make_p([("Overall Allocation", True, False)], size_half_pt=18, align="left", after=0, line=220)], shading="F2F4F7", valign="center"),
            make_cell(
                col_w[1],
                [make_p([("Perez – 50.0%", True, False), ("\n", False, False), ("Comission – 50.0%", True, False)], size_half_pt=18, align="left", after=0, line=220)],
                shading="F2F4F7",
                valign="center",
            ),
            make_cell(
                col_w[2],
                [make_p([("Balanced 50.0% : 50.0% mean contribution across all 12 project components (600% ÷ 12 each).", False, True)], size_half_pt=18, align="left", after=0, line=220)],
                shading="F2F4F7",
                valign="center",
            ),
        ],
        cant_split=True,
    )
    tbl.append(total_row)
    return tbl


def blank_tam_dates(tbl_meta: ET.Element, tbl_sig: ET.Element) -> None:
    """Clear 2026.12.07 in TAM metadata table and ensure blank underline for Date Submitted."""
    for tr in tbl_meta.findall(qn(W_NS, "tr")):
        for tc in tr.findall(qn(W_NS, "tc")):
            if "Date Submitted" in p_text(tc):
                p = tc.find(qn(W_NS, "p"))
                if p is not None:
                    for ch in list(p):
                        if ch.tag != qn(W_NS, "pPr"):
                            p.remove(ch)
                    p.append(make_run("Date Submitted: ", size_half_pt=20, bold=True))
                    p.append(make_run("________________", size_half_pt=20, bold=False))
    for tr in tbl_sig.findall(qn(W_NS, "tr")):
        for tc in tr.findall(qn(W_NS, "tc")):
            if "Date Submitted" in p_text(tc):
                p = tc.find(qn(W_NS, "p"))
                if p is not None:
                    for ch in list(p):
                        if ch.tag != qn(W_NS, "pPr"):
                            p.remove(ch)
                    p.append(make_run("Date Submitted: ", size_half_pt=20, bold=True))
                    p.append(make_run("________________", size_half_pt=20, bold=False))


# ---------------------------------------------------------------------------
# CONTENT 2: PROGRESS REPORT (APPENDIX K, USM-EDR-F22-Rev.0.2025.09.08)
# Date Covered: February 2026 – December 2026 (blank Date Submitted)
# ---------------------------------------------------------------------------

PROGRESS_ACTIVITIES: list[tuple[tuple[int, int, int], str, str, str]] = [
    ((2026, 2, 6), "Submitted Application for Research Adviser and discussed initial printing shop operations concept.", "Perez, Comission", "Signed Appendix A"),
    ((2026, 3, 18), "Prepared and filed Application for Research Title outlining preliminary objectives and scope.", "Perez, Comission", "Signed Appendix B"),
    ((2026, 7, 15), "Conducted preliminary informal interviews, workplace observations, and routine document reviews with local printing shops in Kabacan, Cotabato to establish domain bottlenecks and requirements.", "Perez, Comission", "Field-grounded requirements baseline"),
    ((2026, 8, 12), "Initialized Laravel 13, Livewire 4, Flux UI, and Tailwind CSS v4 codebase with role authentication.", "Perez, Comission", "Working application base"),
    ((2026, 8, 23), "Built initial document printing, thesis binding, Cover-Only intake, inventory hub, and staff production modules.", "Perez, Comission", "Prototype v1 modules"),
    ((2026, 9, 10), "Drafted Chapter 1, Chapter 2 literature themes, initial ERD, Use Case, and Activity diagrams.", "Perez, Comission", "Outline v1 draft & diagrams"),
    ((2026, 9, 25), "Consolidated Chapter 3 methodology, functional requirements, and literature citations in APA 7th edition.", "Perez, Comission", "Complete v1 manuscript draft"),
    ((2026, 10, 19), "Filed Application for Group Research and completed pre-defense formatting and proofreading.", "Perez, Comission", "Signed Appendix E & proofed v1"),
    ((2026, 10, 21), "Finalized outline v1 manuscript, preliminary AI disclosure, and defense presentation deck for printing.", "Perez, Comission", "Printed v1 outline & slides"),
    ((2026, 11, 2), "Completed Capstone Outline Defense; received panel feedback and adviser modeling audit.", "Perez, Comission", "Defense results & revision list"),
    ((2026, 11, 7), "Rebranded system to PressQueue and refactored database into isolated multi-tenant SaaS architecture.", "Perez, Comission", "Multi-tenant PressQueue base"),
    ((2026, 11, 21), "Completed v2 Work Packages (order_items normalization, 50%/100% payment retry, prepress locks, spec revisions/refunds, multi-printer failover, browser print, dual QA spoilage, 3 reports, retention cleanup; 150 Pest tests + PHPStan Level 7 passing).", "Perez, Comission", "Verified PressQueue v2 system"),
    ((2026, 11, 23), "Completed Editorial Light-Mode UI overhaul, captured 14 live screenshots (Figures 5–18), and generated pure academic diagram suite (Figures 1–3, 19–42).", "Perez, Comission", "14 UI captures & pure UML/ERD suite"),
    ((2026, 12, 1), "Synced Chapters 1–3 with 17 locked FRs, 29 verified references, UERC-exempt testing (ST-01–12, FT-01–46), and embedded all figures for routing.", "Perez, Comission", "Routing-ready v2 manuscript"),
    ((2026, 12, 9), "Secured Panel 1 routing sign-off; completed Panel 2 pre-routing fixes (Current & Proposed Business Process diagrams, concise Specific Objectives) and aligned TAM, Progress Report, and AI Disclosure/Checklist for DRC review.", "Perez, Comission", "DRC-level outline manuscript"),
]


def build_progress_report_elements() -> list[ET.Element]:
    els: list[ET.Element] = []

    # 1. Metadata Table
    m_w = [1800, TABLE_WIDTH - 1800]
    t_meta = make_table(m_w, bordered=True, pad_tb=35, pad_lr=80)
    for lbl, val in [
        ("Thesis Title", PROJECT_TITLE),
        ("Adviser", ADVISER_NAME),
        ("Group Members", MEMBERS_LINE),
        ("Date Covered", "February 2026 – December 2026"),
    ]:
        t_meta.append(
            make_row(
                [
                    make_cell(m_w[0], [make_p([(lbl, True, False)], size_half_pt=18, after=0, line=220)], shading="F2F4F7", valign="center"),
                    make_cell(m_w[1], [make_p([(val, False, False)], size_half_pt=18, after=0, line=220)], valign="center"),
                ],
                cant_split=True,
            )
        )
    els.append(t_meta)
    els.append(make_p([("Summary of Group Activities", True, False)], size_half_pt=19, before=100, after=40, keep_next=True))

    # 2. Summary of Group Activities Table
    a_w = [620, 1240, 4287, 1220, 1700]
    assert sum(a_w) == TABLE_WIDTH
    t_act = make_table(a_w, bordered=True, pad_tb=30, pad_lr=60)
    t_act.append(
        make_row(
            [
                make_cell(w, [make_p([(h, True, False)], size_half_pt=17, align="center", after=0, line=215)], shading="F2F4F7", valign="center")
                for w, h in zip(a_w, ["Day", "Date", "Activities / Tasks Completed", "Members Involved", "Output"])
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for (y, m, d), task, members, output in PROGRESS_ACTIVITIES:
        dt = datetime.date(y, m, d)
        day_str = dt.strftime("%a")
        date_str = dt.strftime("%b %d, %Y")
        t_act.append(
            make_row(
                [
                    make_cell(a_w[0], [make_p([(day_str, False, False)], size_half_pt=17, align="center", after=0, line=215)]),
                    make_cell(a_w[1], [make_p([(date_str, False, False)], size_half_pt=17, align="left", after=0, line=215)]),
                    make_cell(a_w[2], [make_p([(task, False, False)], size_half_pt=17, align="left", after=0, line=215)]),
                    make_cell(a_w[3], [make_p([(members, False, False)], size_half_pt=17, align="left", after=0, line=215)]),
                    make_cell(a_w[4], [make_p([(output, False, False)], size_half_pt=17, align="left", after=0, line=215)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_act)

    # 3. Individual Contributions Table
    els.append(make_p([("Individual Contributions", True, False)], size_half_pt=19, before=100, after=40, keep_next=True))
    ic_w = [1650, 5217, 2200]
    assert sum(ic_w) == TABLE_WIDTH
    t_ic = make_table(ic_w, bordered=True, pad_tb=35, pad_lr=70)
    t_ic.append(
        make_row(
            [
                make_cell(w, [make_p([(h, True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center")
                for w, h in zip(ic_w, ["Name", "Assigned Tasks", "Progress / Completion"])
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for name, tasks, prog in [
        (
            "Christian James J. Perez",
            "Problem formulation & 4 Specific Objectives; Technical RRL (scheduling, inventory, testing) & project gap; Conceptual Framework inputs/processes/outputs; Full-stack Laravel 13/Livewire 4 multi-tenant backend across Modules 1–4 (FR-01–FR-17); 18-table ERD & Class Diagram; ISO/IEC/IEEE 29119 Smoke/Functional/Regression test plans, 150 Pest tests & PHPStan Level 7 verification; Deployment & fallback specs; Live UI captures & routing revisions.",
            "100% Completed (Outline, Verified v2 System, Diagrams, and DRC Pre-Routing Revisions).",
        ),
        (
            "Kaye P. Comission",
            "Statement of the Problem narrative, Significance of the Study, and Operational Definition of Terms; RRL synthesis across 29 verified sources (7 thematic areas); Conceptual Framework outcomes & Figure 1; Editorial Light-Mode UI/UX design across all 4 roles; Current & Proposed Business Process diagrams, 4 Use Case diagrams, 17 Activity Diagrams, and Gantt Chart; Role walkthroughs, FR traceability (Table 6), APA 7th edition referencing, final editing, and routing coordination.",
            "100% Completed (Outline, UI/UX & UML Models, RRL Synthesis, and DRC Pre-Routing Revisions).",
        ),
    ]:
        t_ic.append(
            make_row(
                [
                    make_cell(ic_w[0], [make_p([(name, True, False)], size_half_pt=17, after=0, line=220)]),
                    make_cell(ic_w[1], [make_p([(tasks, False, False)], size_half_pt=17, after=0, line=220)]),
                    make_cell(ic_w[2], [make_p([(prog, False, False)], size_half_pt=17, after=0, line=220)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_ic)

    # 4. Accomplishment Summary Table
    els.append(make_p([("Accomplishment Summary", True, False)], size_half_pt=19, before=100, after=40, keep_next=True))
    as_w = [1900, TABLE_WIDTH - 1900]
    t_as = make_table(as_w, bordered=True, pad_tb=35, pad_lr=70)
    for lbl, txt in [
        (
            "Major Outputs Accomplished",
            "Completed and verified the PressQueue v2 multi-tenant web platform covering all 17 locked functional requirements (FR-01 to FR-17) with 150 passing automated Pest tests and zero PHPStan Level 7 errors; produced 14 live Editorial Light-Mode UI screenshots (Figures 5–18), pure academic UML/ERD/Deployment/Gantt diagrams (Figures 1–3, 19–42), and compact portrait Current and Proposed Business Process diagrams (Appendix F and Figure 4); updated Chapters 1–3 with 29 verified APA 7th references, concise Specific Objectives, UERC-exempt testing plans (Appendices G–I), compact TAM (Appendix J), and updated AI Disclosure/Checklist (Appendices L–M).",
        ),
        (
            "Issues Encountered",
            "Post-defense panel review required transitioning from the initial single-shop prototype to an isolated multi-tenant SaaS architecture (PressQueue), adopting UERC-exempt developer-led functional testing, resolving five panel edge cases (concurrent stock locking, dual paper/ink QA spoilage, payment proof retry, split early pickup, and pre-print spec revisions/manual refunds), replacing cluttered diagram layouts with pure academic UML notation, and addressing Panel 2 pre-routing requirements for compact portrait business process diagrams and shorter Specific Objectives.",
        ),
        (
            "Actions Taken",
            "Executed sequential Modified Waterfall Work Packages (WP-0 to WP-5) and post-build refinement cycles (CR-1 to CR-4) to rebrand, normalize order_items, enforce transactional row locking, overhaul the Light-Mode UI, and regenerate all diagrams with automated zero-overlap audits. Applied surgical OOXML updates preserving manuscript margins and Panel 1 edits while syncing cross-references, Figure/Appendix numbering, TAM, Progress Report, and AI Disclosure records for Panel 2, Panel 3, and DRC review.",
        ),
    ]:
        t_as.append(
            make_row(
                [
                    make_cell(as_w[0], [make_p([(lbl, True, False)], size_half_pt=17, after=0, line=220)], shading="F2F4F7"),
                    make_cell(as_w[1], [make_p([(txt, False, False)], size_half_pt=17, after=0, line=220)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_as)

    # 5. Sign-off Block (Blank Date Submitted)
    els.append(make_p("", size_half_pt=12, before=40, after=0, line=160))
    s_w = [4534, 4533]
    t_sig = make_table(s_w, bordered=True, pad_tb=40, pad_lr=80)
    t_sig.append(
        make_row(
            [
                make_cell(s_w[0], [make_p([("Prepared and Submitted by:", True, False)], size_half_pt=18, after=0, line=220)]),
                make_cell(s_w[1], [make_p([("Date Submitted: ", True, False), ("________________", False, False)], size_half_pt=18, after=0, line=220)]),
            ],
            cant_split=True,
        )
    )
    t_sig.append(
        make_row(
            [
                make_cell(
                    s_w[0],
                    [
                        make_p("", size_half_pt=18, before=120, after=0, line=200),
                        make_p([("CHRISTIAN JAMES J. PEREZ", True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Name and Signature of Group Member", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                ),
                make_cell(
                    s_w[1],
                    [
                        make_p("", size_half_pt=18, before=120, after=0, line=200),
                        make_p([("KAYE P. COMISSION", True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Name and Signature of Group Member", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                ),
            ],
            cant_split=True,
        )
    )
    els.append(t_sig)
    els.append(make_form_code_p("USM-EDR-F22-Rev.0.2025.09.08"))
    return els


# ---------------------------------------------------------------------------
# CONTENT 3: AI DISCLOSURE STATEMENT (FORM F25, USM-EDR-F25-Rev.0.2026.07.15)
# AI Tools Used: Google Gemini & Google Antigravity (Pro) ONLY (NO ChatGPT!)
# Includes Computer code generation or correction checked [X]; dates blank.
# ---------------------------------------------------------------------------

GEMINI_PROMPTS: list[tuple[str, str]] = [
    (
        '"Review our Chapter 1 introduction and Statement of the Problem narrative to ensure multi-tenant print shop bottlenecks, Cover-Only intake, and 50%/100% upfront payment workflows read clearly in formal BSIS academic English without itemized SOP questions."',
        "Chapter 1: Introduction & Statement of the Problem (pp. 1–5)",
    ),
    (
        '"Shorten our four Specific Objectives into concise, module-aligned statements removing verbose implementation mechanics already detailed in Scope and Chapter 3, while maintaining exact parity with Table 6 and Appendix B."',
        "Chapter 1: Objectives of the Project (p. 7), Table 6 (p. 55), & Appendix B (p. 121)",
    ),
    (
        '"Check our Scope and Limitations, Expected Outputs, Operational Definition of Terms, and 4-Stage IPOO Conceptual Framework for alignment with PressQueue v2 and UERC-exempt developer-led functional verification."',
        "Chapter 1: Scope, Outputs, Operational Terms, & Conceptual Framework (pp. 8–23)",
    ),
    (
        '"Help organize our 29 verified literature sources across seven thematic areas (multi-tenancy, online print ordering, prepress control, job scheduling, BOM/ROP inventory, QA spoilage, and functional/regression testing) and verify APA 7th edition formatting."',
        "Chapter 2: Review of Related Literature & Literature Cited (pp. 24–34, 113–118)",
    ),
    (
        '"Review our Chapter 3 developmental research design, 5-Phase Modified Waterfall narrative, ISO/IEC/IEEE 29119 Smoke (ST-01–ST-12), Functional (FT-01–FT-46), and Regression test structures, and Phase 5 deployment/fallback specifications."',
        "Chapter 3: Methodology & Appendices G–I (pp. 35–69, 126–154)",
    ),
    (
        '"Audit consistency across our 17 locked Functional Requirements (FR-01 to FR-17), Software/Hardware specs, Project Cost Estimate, Task Allocation Matrix, and Progress Report."',
        "Chapter 3: SRS & Costing (pp. 55–66, 111) & Appendices J–K",
    ),
]

ANTIGRAVITY_PROMPTS: list[tuple[str, str]] = [
    (
        '"Refactor our Laravel 13 and Livewire 4 application from the initial single-shop prototype into multi-tenant PressQueue with strict PrintShop workspace isolation, suspended-shop governance, and configurable workload thresholds."',
        "System Implementation: Tenant Governance & Shop Operations (FR-01–FR-04, FR-07)",
    ),
    (
        '"Normalize order_items for mixed multi-service carts, implement SELECT ... FOR UPDATE concurrent BOM stock reservation, 50%/100% upfront payment proof retry recovery, prepress specification locking, pre-print revision/manual refund ledger, multi-printer failover, inline browser print dispatch, dual paper/ink QA spoilage, 3 standardized reports (Print/PDF/CSV), and daily retention cleanup."',
        "System Implementation: Ordering, Scheduling, Billing, Inventory & Reports (FR-05–FR-17)",
    ),
    (
        '"Overhaul the Blade/Flux frontend into a cohesive Editorial Light-Mode theme, build a representative demo seeder, and write comprehensive Pest 5 feature tests and PHPStan Level 7 checks covering all 17 functional requirements and panel edge cases."',
        "UI/UX Refinement & Automated Verification (150 Pest Tests, PHPStan L7; Figures 5–18)",
    ),
    (
        '"Write SVG/HTML rendering scripts for our pure academic UML, ERD, Deployment, Gantt, and Compact Portrait Current/Proposed Business Process diagrams with automated bounding-box overflow checks, and write surgical OOXML scripts to sync figures, tables, bookmarks, and appendices cleanly."',
        "System Modeling Diagrams & Manuscript OOXML Sync (Figures 1–4, 19–42; Appendix F)",
    ),
]

NON_TEXT_MEDIA_ROWS: list[tuple[str, str, str]] = [
    (
        "Figures 1 & 2 (pp. 23, 41)",
        '"Generate clean academic diagram layout scripts for our 4-Stage IPOO Conceptual Framework and 5-Phase Modified Waterfall Model with zero text clipping."',
        "Figure 1 (Conceptual Framework) & Figure 2 (Modified Waterfall Development Model). Diagram layout and rendering script assisted by Google Gemini & Google Antigravity (Pro), November 2026; verified by project developers.",
    ),
    (
        "Figure 3 (p. 67)",
        '"Generate a pure UML 2.5 Deployment Diagram script depicting PressQueue\'s single-VPS Nginx, PHP-FPM/Livewire, relational DB, queue/scheduler, and browser print/RIP workstations."',
        "Figure 3 (Proposed Production Deployment Architecture). Rendering script assisted by Google Antigravity (Pro), November 2026; verified by project developers.",
    ),
    (
        "Figure 4 (p. 71) & Appendix F (p. 125)",
        '"Design compact portrait swimlane diagrams for PressQueue\'s Current Business Process (3 lanes) and Proposed Business Process (4 lanes) with zero connector crossings and verified rework/split-order loops."',
        "Figure 4 (Proposed Business Process Diagram) & Appendix F (Current Business Process Diagram). Layout and SVG rendering script assisted by Google Antigravity (Pro), December 2026; audited for zero crossings and zero text overflows by project developers.",
    ),
    (
        "Figures 19–24 (pp. 87–93)",
        '"Render pure academic notation scripts for the 18-table Crow\'s Foot ERD, four modular Use Case diagrams (UC-1 to UC-4), and UML Class Diagram matching our live Laravel migrations and FR-01 to FR-17."',
        "Figures 19–24 (ERD, Modular Use Case Diagrams, and Class Diagram). Diagram rendering assisted by Google Antigravity (Pro), November 2026; audited 1-to-1 against live schema and FR-01–FR-17 by project developers.",
    ),
    (
        "Figures 25–42 (pp. 94–112)",
        '"Render 17 swimlane Activity Diagrams (AD-01 to AD-17) aligned 1-to-1 with FR-01 to FR-17 and the Modified Waterfall Gantt Chart (July–December 2026) in clean monochrome academic notation."',
        "Figures 25–42 (Activity Diagrams AD-01–AD-17 and Gantt Chart). Rendering scripts assisted by Google Antigravity (Pro), November 2026; validated by project developers.",
    ),
]


def build_f25_elements(usm_header_template: ET.Element, id_counter: list[int], include_appendix_heading: bool, bm_id: int | None = None) -> list[ET.Element]:
    els: list[ET.Element] = []
    if include_appendix_heading and bm_id is not None:
        els.append(make_appendix_label_p("L", "AI Disclosure Statement", bm_id, "_RefAppL"))
    els.append(clone_usm_header_table(usm_header_template, "AI DISCLOSURE STATEMENT", id_counter))
    els.append(make_p("", size_half_pt=10, before=20, after=0, line=140))

    els.append(make_p([("This research paper serves as an attachment for:", True, False)], size_half_pt=18, before=20, after=20, line=220))
    els.append(make_p([("☒  Outline defense / Final Outline          ☐  Manuscript defense / Final Manuscript", False, False)], size_half_pt=18, before=0, after=60, line=220))

    els.append(make_p([("This research paper used AI for ", True, False), ("(Check all that apply):", False, True)], size_half_pt=18, before=20, after=30, line=220))

    cat_w = [4534, 4533]
    t_cat = make_table(cat_w, bordered=True, pad_tb=30, pad_lr=80)
    for left, right in [
        ("☒  Improving word choice and sentence structure", "☒  Improving paragraph organization and overall tone"),
        ("☒  Computer code generation or correction", "☒  Improvement of graphics"),
        ("☐  Assistance in interpretation of data", "☒  Summarization"),
        ("☐  Transcription and/or Translation", "☒  Brainstorming"),
        ("☐  I did not use AI in this paper", "☒  Idea framing"),
    ]:
        t_cat.append(
            make_row(
                [
                    make_cell(cat_w[0], [make_p([(left, False, False)], size_half_pt=18, after=0, line=220)]),
                    make_cell(cat_w[1], [make_p([(right, False, False)], size_half_pt=18, after=0, line=220)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_cat)

    els.append(make_p([("The use of AI for this paper is reflected herein:", False, False)], size_half_pt=18, before=80, after=30, line=220))
    els.append(
        make_p(
            [
                ("Note: ", True, True),
                (
                    "In accordance with iterative drafting and software-engineering workflows, the tables below present consolidated substantive prompts grouped by AI tool, target manuscript section, and verified system artifact.",
                    False,
                    True,
                ),
            ],
            size_half_pt=16,
            before=0,
            after=50,
            line=210,
            color="333333",
        )
    )

    # Tool 1: Google Gemini
    els.append(make_p([("AI Tool Used: ", True, False), ("Google Gemini", True, False)], size_half_pt=18, before=40, after=30, line=220, keep_next=True))
    p_w = [6067, 3000]
    t_gem = make_table(p_w, bordered=True, pad_tb=30, pad_lr=70)
    t_gem.append(
        make_row(
            [
                make_cell(p_w[0], [make_p([("Prompts Used", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(p_w[1], [make_p([("Target Manuscript Section & Page Reference", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for prm, loc in GEMINI_PROMPTS:
        t_gem.append(
            make_row(
                [
                    make_cell(p_w[0], [make_p([(prm, False, False)], size_half_pt=17, after=0, line=215)]),
                    make_cell(p_w[1], [make_p([(loc, False, False)], size_half_pt=17, after=0, line=215)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_gem)

    # Tool 2: Google Antigravity (Pro)
    els.append(make_p([("AI Tool Used: ", True, False), ("Google Antigravity (Pro)", True, False)], size_half_pt=18, before=80, after=30, line=220, keep_next=True))
    t_agy = make_table(p_w, bordered=True, pad_tb=30, pad_lr=70)
    t_agy.append(
        make_row(
            [
                make_cell(p_w[0], [make_p([("Prompts Used", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(p_w[1], [make_p([("Target Scope / System & Diagram Artifacts", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for prm, loc in ANTIGRAVITY_PROMPTS:
        t_agy.append(
            make_row(
                [
                    make_cell(p_w[0], [make_p([(prm, False, False)], size_half_pt=17, after=0, line=215)]),
                    make_cell(p_w[1], [make_p([(loc, False, False)], size_half_pt=17, after=0, line=215)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_agy)

    # Non-Text Media Disclosure
    els.append(make_p([("Disclosure of AI Use in Non-Text Media, Including Images, Videos, etc.", True, False)], size_half_pt=18, before=80, after=30, line=220, keep_next=True))
    m_w = [1650, 3817, 3600]
    assert sum(m_w) == TABLE_WIDTH
    t_med = make_table(m_w, bordered=True, pad_tb=30, pad_lr=65)
    t_med.append(
        make_row(
            [
                make_cell(m_w[0], [make_p([("Figure Number or Location", True, False)], size_half_pt=17, align="center", after=0, line=215)], shading="F2F4F7", valign="center"),
                make_cell(m_w[1], [make_p([("Prompt Used", True, False)], size_half_pt=17, align="center", after=0, line=215)], shading="F2F4F7", valign="center"),
                make_cell(m_w[2], [make_p([("Caption / Disclosure Note", True, False)], size_half_pt=17, align="center", after=0, line=215)], shading="F2F4F7", valign="center"),
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for fig_loc, prm, cap in NON_TEXT_MEDIA_ROWS:
        t_med.append(
            make_row(
                [
                    make_cell(m_w[0], [make_p([(fig_loc, True, False)], size_half_pt=17, after=0, line=215)]),
                    make_cell(m_w[1], [make_p([(prm, False, False)], size_half_pt=17, after=0, line=215)]),
                    make_cell(m_w[2], [make_p([(cap, False, False)], size_half_pt=17, after=0, line=215)]),
                ],
                cant_split=True,
            )
        )
    els.append(t_med)

    els.append(
        make_p(
            [
                ("Note on User Interface Screenshots (Figures 5–18, pp. 73–86): ", True, True),
                (
                    "All fourteen UI figures are direct live browser captures of the running PressQueue web application rendered locally and are not AI-generated images.",
                    False,
                    True,
                ),
            ],
            size_half_pt=16,
            before=40,
            after=60,
            line=210,
            color="333333",
        )
    )

    # Authors' Declaration (Verbatim official USM F25 statement)
    els.append(
        make_p(
            [
                (
                    "All AI-assisted outputs were critically reviewed, edited, and validated by the authors, adviser, and department research coordinator to ensure accuracy, originality, academic integrity, and compliance with ethical research practices. The authors assume full responsibility for the content and integrity of this paper.",
                    False,
                    False,
                )
            ],
            size_half_pt=18,
            align="both",
            before=40,
            after=80,
            line=230,
        )
    )

    # Student Signatures (Blank Dates)
    s_w = [4534, 4533]
    t_stu = make_table(s_w, bordered=False, pad_tb=30, pad_lr=80)
    t_stu.append(
        make_row(
            [
                make_cell(
                    s_w[0],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([("CHRISTIAN JAMES J. PEREZ", True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Printed Name and Signature of Student", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
                make_cell(
                    s_w[1],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([("KAYE P. COMISSION", True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Printed Name and Signature of Student", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
            ],
            cant_split=True,
        )
    )
    els.append(t_stu)

    # Approval Block (Blank Dates)
    els.append(make_p([("APPROVED:", True, False)], size_half_pt=18, before=80, after=20, line=220, keep_next=True))
    t_app = make_table(s_w, bordered=False, pad_tb=30, pad_lr=80)
    t_app.append(
        make_row(
            [
                make_cell(
                    s_w[0],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([(ADVISER_NAME, True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Adviser", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
                make_cell(
                    s_w[1],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([(DRC_NAME, True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Department Research Coordinator", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
            ],
            cant_split=True,
        )
    )
    els.append(t_app)
    els.append(make_form_code_p("USM-EDR-F25-Rev.0.2026.07.15"))
    return els


# ---------------------------------------------------------------------------
# CONTENT 4: AI CHECKLIST (FORM F26, USM-EDR-F26-Rev.0.2026.07.15)
# Panel/DRC evaluation boxes left blank for official checking; dates blank.
# ---------------------------------------------------------------------------

F26_SEC1_ITEMS = [
    "The student can explain complex passages from the thesis in simpler terms when asked by the panel. For example, the student can answer questions such as: How can you explain this paragraph of the thesis?",
    "The student can justify the sources, citations, or theoretical concepts used in the literature review. For example, the student can answer questions such as: What is the main argument of this cited study? How or what part of this cited study is relevant in your research?",
    "(For manuscript defense only) The student can clearly explain how the data were analyzed. Sample question: How did you analyze your data?",
    "All cited references are existing (i.e., There are no fake references).",
    "All information presented in the thesis is accurate, and assertions supported by references are true to the cited sources.",
]

F26_SEC2_ITEMS = [
    ("A. Sanctionable AI use", True),
    ("A1. The thesis contains fake citations or references.", False),
    ("A2. The thesis contains hallucinations, fake data, unsupported claims, and/or claims that are not true to the cited sources.", False),
    ("B. According to Prompts", True),
    ("B1. Portions of the thesis were generated by AI, without substantial human input.", False),
    ("B2. AI was used as the sole tool for analyzing the results.", False),
    ("B3. Personal information was fed into the system.", False),
    ("B4. References were summarized using AI, with little indication that the student actually read the original source.", False),
    ("B5. The thesis contains fake citations or references.", False),
]


def build_f26_elements(usm_header_template: ET.Element, id_counter: list[int], include_appendix_heading: bool, bm_id: int | None = None) -> list[ET.Element]:
    els: list[ET.Element] = []
    if include_appendix_heading and bm_id is not None:
        els.append(make_appendix_label_p("M", "AI Checklist", bm_id, "_RefAppM"))
    els.append(clone_usm_header_table(usm_header_template, "AI CHECKLIST", id_counter))
    els.append(make_p("", size_half_pt=10, before=20, after=0, line=140))

    # Header Metadata (Blank Date!)
    hm_w = [6667, 2400]
    t_hm = make_table(hm_w, bordered=False, pad_tb=20, pad_lr=40)
    t_hm.append(
        make_row(
            [
                make_cell(
                    hm_w[0],
                    [make_p([("Thesis title: ", True, False), (PROJECT_TITLE_UPPER, False, False)], size_half_pt=18, after=0, line=220)],
                    no_borders=True,
                ),
                make_cell(
                    hm_w[1],
                    [make_p([("Date: ", True, False), ("________________", False, False)], size_half_pt=18, align="right", after=0, line=220)],
                    no_borders=True,
                ),
            ],
            cant_split=True,
        )
    )
    t_hm.append(
        make_row(
            [
                make_cell(
                    TABLE_WIDTH,
                    [make_p([("Name of student/s: ", True, False), (MEMBERS_LINE, False, False)], size_half_pt=18, after=0, line=220)],
                    grid_span=2,
                    no_borders=True,
                )
            ],
            cant_split=True,
        )
    )
    els.append(t_hm)

    # Section 1: For Outline/Manuscript Defense
    els.append(make_p([("For Outline/Manuscript Defense", True, False)], size_half_pt=18, before=60, after=20, line=220, keep_next=True))
    els.append(make_p([("☒  Defense          ☐  1st re-defense          ☐  2nd re-defense", False, False)], size_half_pt=18, before=0, after=40, line=220))

    c_w = [TABLE_WIDTH - 1300, 650, 650]
    t_s1 = make_table(c_w, bordered=True, pad_tb=30, pad_lr=70)
    t_s1.append(
        make_row(
            [
                make_cell(c_w[0], [make_p([("Demonstration of Student Knowledge", True, False)], size_half_pt=18, align="left", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(c_w[1], [make_p([("Yes", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(c_w[2], [make_p([("No", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for item in F26_SEC1_ITEMS:
        t_s1.append(
            make_row(
                [
                    make_cell(c_w[0], [make_p([(item, False, False)], size_half_pt=17, after=0, line=215)]),
                    make_cell(c_w[1], [make_p("", size_half_pt=17, align="center", after=0, line=215)], valign="center"),
                    make_cell(c_w[2], [make_p("", size_half_pt=17, align="center", after=0, line=215)], valign="center"),
                ],
                cant_split=True,
            )
        )
    els.append(t_s1)

    els.append(make_p([("☐  (At least one \"No\") The student has to re-defend.", False, False)], size_half_pt=17, before=40, after=20, line=215))
    els.append(make_p([("☐  The student has demonstrated knowledge of all claims and may proceed to be evaluated on other aspects of the paper.", False, False)], size_half_pt=17, before=0, after=60, line=215))

    # Section 2: For Approval of Outline/Manuscript
    els.append(make_p([("For Approval of Outline/Manuscript", True, False)], size_half_pt=18, before=40, after=20, line=220, keep_next=True))
    els.append(make_p([("☐  1st checking        ☐  2nd checking        ☐  3rd checking        ☐  4th checking", False, False)], size_half_pt=18, before=0, after=40, line=220))

    t_s2 = make_table(c_w, bordered=True, pad_tb=28, pad_lr=70)
    t_s2.append(
        make_row(
            [
                make_cell(c_w[0], [make_p([("INDICATORS OF IRRESPONSIBLE USE OF AI", True, False)], size_half_pt=18, align="left", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(c_w[1], [make_p([("Yes", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
                make_cell(c_w[2], [make_p([("No", True, False)], size_half_pt=18, align="center", after=0, line=220)], shading="F2F4F7", valign="center"),
            ],
            is_header=True,
            cant_split=True,
        )
    )
    for txt, is_subhdr in F26_SEC2_ITEMS:
        if is_subhdr:
            t_s2.append(
                make_row(
                    [
                        make_cell(TABLE_WIDTH, [make_p([(txt, True, False)], size_half_pt=17, after=0, line=215)], grid_span=3, shading="F9FAFB"),
                    ],
                    cant_split=True,
                )
            )
        else:
            t_s2.append(
                make_row(
                    [
                        make_cell(c_w[0], [make_p([(txt, False, False)], size_half_pt=17, after=0, line=215)]),
                        make_cell(c_w[1], [make_p("", size_half_pt=17, align="center", after=0, line=215)], valign="center"),
                        make_cell(c_w[2], [make_p("", size_half_pt=17, align="center", after=0, line=215)], valign="center"),
                    ],
                    cant_split=True,
                )
            )
    els.append(t_s2)

    els.append(
        make_p(
            [("☐  (At least one \"Yes\" in section A) Thesis contains sanctionable use of AI, and must be revised. ", False, False), ("(Note: If instances of A1 and/or A2 persist after the first revision, students will be subject to approved sanctions.)", False, True)],
            size_half_pt=17,
            before=40,
            after=20,
            line=215,
        )
    )
    els.append(make_p([("☐  (At least one \"Yes\" in section B) Thesis contains irresponsible use of AI, and must be revised.", False, False)], size_half_pt=17, before=0, after=20, line=215))
    els.append(make_p([("☐  Thesis is found to be compliant with responsible use of AI.", True, False)], size_half_pt=17, before=0, after=60, line=215))

    # Approval Sign-off (Blank Dates; matches official F26 + p. iii Approval of Thesis Outline)
    els.append(make_p([("Approved:", True, False)], size_half_pt=18, before=40, after=20, line=220, keep_next=True))
    s_w = [4534, 4533]
    t_app = make_table(s_w, bordered=False, pad_tb=30, pad_lr=80)
    t_app.append(
        make_row(
            [
                make_cell(
                    s_w[0],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([(ADVISER_NAME, True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("Adviser", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
                make_cell(
                    s_w[1],
                    [
                        make_p("", size_half_pt=16, before=80, after=0, line=180),
                        make_p([(CRC_NAME, True, False)], size_half_pt=18, align="center", after=0, line=220),
                        make_p([("College Research Coordinator", False, False)], size_half_pt=17, align="center", after=20, line=210),
                        make_p([("Date: ______________________", False, False)], size_half_pt=17, align="center", after=0, line=210),
                    ],
                    no_borders=True,
                ),
            ],
            cant_split=True,
        )
    )
    els.append(t_app)
    els.append(make_form_code_p("USM-EDR-F26-Rev.0.2026.07.15"))
    return els


# ---------------------------------------------------------------------------
# LIST OF APPENDICES UPDATER (tbl 215)
# ---------------------------------------------------------------------------


def update_list_of_appendices(tbl_loa: ET.Element) -> None:
    rows = tbl_loa.findall(qn(W_NS, "tr"))
    # Locate row I (PAGEREF template) and remove rows J..end, then rebuild J..O cleanly
    row_i_tpl = None
    remove_from_idx = None
    for idx, tr in enumerate(rows):
        cells = [p_text(tc) for tc in tr.findall(qn(W_NS, "tc"))]
        if cells and cells[0] == "I":
            row_i_tpl = copy.deepcopy(tr)
        if cells and cells[0] == "J":
            remove_from_idx = idx
            break
    if row_i_tpl is None or remove_from_idx is None:
        raise RuntimeError("Could not locate Appendix I template or Appendix J row in LIST OF APPENDICES")

    # Remove old J..M rows safely
    for tr in rows[remove_from_idx:]:
        tbl_loa.remove(tr)

    # Extract rPr from page column of template row
    tpl_tcs = row_i_tpl.findall(qn(W_NS, "tc"))
    page_r = tpl_tcs[2].find(f".//{qn(W_NS, 'r')}")
    page_rpr = copy.deepcopy(page_r.find(qn(W_NS, "rPr"))) if page_r is not None and page_r.find(qn(W_NS, "rPr")) is not None else None

    new_entries = [
        ("J", "Task Allocation Matrix (TAM)", "_RefAppJ", "155"),
        ("K", "Progress Report", "_RefAppK", "157"),
        ("L", "AI Disclosure Statement", "_RefAppL", "160"),
        ("M", "AI Checklist", "_RefAppM", "164"),
        ("N", "Certificate of English Critic", "_RefAppN", "166"),
        ("O", "Curriculum Vitae", "_RefAppO", "167"),
    ]

    for letter, title, bm, cached_pg in new_entries:
        tr = copy.deepcopy(row_i_tpl)
        tcs = tr.findall(qn(W_NS, "tc"))

        # Col 0: Appendix Letter
        p0 = tcs[0].find(qn(W_NS, "p"))
        r0 = p0.find(qn(W_NS, "r"))
        r0_rpr = copy.deepcopy(r0.find(qn(W_NS, "rPr"))) if r0 is not None and r0.find(qn(W_NS, "rPr")) is not None else None
        for ch in list(p0):
            if ch.tag != qn(W_NS, "pPr"):
                p0.remove(ch)
        nr0 = ET.SubElement(p0, qn(W_NS, "r"))
        if r0_rpr is not None:
            nr0.append(r0_rpr)
        ET.SubElement(nr0, qn(W_NS, "t")).text = letter

        # Col 1: Appendix Title
        p1 = tcs[1].find(qn(W_NS, "p"))
        r1 = p1.find(qn(W_NS, "r"))
        r1_rpr = copy.deepcopy(r1.find(qn(W_NS, "rPr"))) if r1 is not None and r1.find(qn(W_NS, "rPr")) is not None else None
        for ch in list(p1):
            if ch.tag != qn(W_NS, "pPr"):
                p1.remove(ch)
        nr1 = ET.SubElement(p1, qn(W_NS, "r"))
        if r1_rpr is not None:
            nr1.append(r1_rpr)
        ET.SubElement(nr1, qn(W_NS, "t")).text = title

        # Col 2: Live PAGEREF (zero w:dirty="true")
        p2 = tcs[2].find(qn(W_NS, "p"))
        for ch in list(p2):
            if ch.tag != qn(W_NS, "pPr"):
                p2.remove(ch)
        for run in make_pageref_runs(bm, cached_pg, page_rpr):
            p2.append(run)

        tbl_loa.append(tr)


def replace_plain_p_text(p: ET.Element, new_text: str) -> None:
    """Replace paragraph text while preserving its original <w:pPr> (font/size/spacing inherited from document style)."""
    for ch in list(p):
        if ch.tag != qn(W_NS, "pPr"):
            p.remove(ch)
    r = ET.SubElement(p, qn(W_NS, "r"))
    t = ET.SubElement(r, qn(W_NS, "t"))
    if new_text.startswith(" ") or new_text.endswith(" "):
        t.set(qn(XML_NS, "space"), "preserve")
    t.text = new_text


def apply_adviser_chapter3_revisions(body: ET.Element) -> None:
    """
    Apply Adviser Ma'am Danilyn A. Flores's Chapter 3 revisions:
      1. Data Collection Procedure: Add Stage 1 (Preliminary Domain Scoping — anonymized local printing shop
         interviews, observations, and non-confidential workflow document reviews in Kabacan, Cotabato)
         followed cleanly by Stage 2 (Synthetic Verification Environment & Testing Execution).
      2. Ethical Consideration: Align Stage 1 informal shop-floor consultations with strict UERC exemption
         (no PII, no confidential ledgers, no human-subject evaluation surveys).
      3. Project Development Approach: Add '(Figure 2)' reference and remove the verbatim duplicate
         'Design of the Project' heading + duplicate Modified Waterfall paragraph.
      4. Phase 1: Requirements Analysis: Align clause referencing preliminary local printing-shop consultations.
    """
    children = list(body)
    p_dcp_1 = p_dcp_2 = p_ethics = p_pda_1 = p_dup_hdr = p_dup_para = p_phase1 = None

    for idx, el in enumerate(children):
        if el.tag != qn(W_NS, "p"):
            continue
        txt = p_text(el)
        if txt.startswith("The project developers derive test cases directly from the approved functional requirements"):
            p_dcp_1 = el
        elif txt.startswith("Execution proceeds in three structured stages."):
            p_dcp_2 = el
        elif txt.startswith("Because functional verification evaluates deterministic system logic using role accounts"):
            p_ethics = el
        elif txt.startswith("PressQueue follows the five-phase Modified Waterfall Model"):
            if p_pda_1 is None:
                p_pda_1 = el
            else:
                p_dup_para = el
        elif txt == "Design of the Project" and p_pda_1 is not None and p_dup_hdr is None:
            p_dup_hdr = el
        elif txt.startswith("During Requirements Analysis, the project developers examine core bottlenecks"):
            p_phase1 = el

    missing = [
        name
        for name, val in [
            ("p_dcp_1", p_dcp_1),
            ("p_dcp_2", p_dcp_2),
            ("p_ethics", p_ethics),
            ("p_pda_1", p_pda_1),
            ("p_dup_hdr", p_dup_hdr),
            ("p_dup_para", p_dup_para),
            ("p_phase1", p_phase1),
        ]
        if val is None
    ]
    if missing:
        raise RuntimeError(f"Missing Chapter 3 anchor paragraphs: {missing}")

    # 1. Insert Stage 1 (Preliminary Domain Scoping — Option A anonymized) right before p_dcp_1
    stage1_text = (
        "Data collection for this capstone project proceeded in two distinct stages: preliminary domain scoping "
        "during initial requirements formulation and structured system verification during functional testing. "
        "During the preliminary stage, the project developers conducted informal interviews, direct workplace "
        "observations, and routine operational document reviews across selected local commercial printing and "
        "binding shops in Kabacan, Cotabato. Conversations with shop owners and production personnel, paired "
        "with observations of daily counter intake, job queuing, and material handling, surfaced recurring "
        "bottlenecks during peak academic periods such as thesis and graduation seasons, including manual "
        "logbook recording, slow verbal price estimation, physical pending-job stacks without priority tracking, "
        "repeated customer follow-ups, mixed full-package and bind-only (Cover-Only) intake friction, and "
        "unmonitored shortages of paper and binding supplies. Reviewing routine non-confidential workflow "
        "references (such as blank job order slips, counter price lists, and material lists) grounded the "
        "Current Business Process Diagram (Appendix F) and informed the seventeen functional requirements "
        "(FR-01 to FR-17), without collecting personal respondent records, confidential financial ledgers, "
        "or formal survey responses."
    )
    p_stage1 = copy.deepcopy(p_dcp_1)
    replace_plain_p_text(p_stage1, stage1_text)
    pos_dcp1 = list(body).index(p_dcp_1)
    body.insert(pos_dcp1, p_stage1)

    # Light transition on existing Stage 2 paragraphs (preserving all existing details verbatim)
    old_dcp1 = p_text(p_dcp_1)
    replace_plain_p_text(
        p_dcp_1,
        "Building on those field-grounded operational requirements, " + old_dcp1[0].lower() + old_dcp1[1:],
    )
    old_dcp2 = p_text(p_dcp_2)
    replace_plain_p_text(
        p_dcp_2,
        old_dcp2.replace("Execution proceeds in three structured stages.", "Execution of system verification proceeds in three structured stages.", 1),
    )

    # 2. Align Ethical Consideration (preserving strict UERC human-subject exemption)
    old_ethics = p_text(p_ethics)
    ethics_prefix = (
        "Preliminary informal interviews and workflow observations conducted with local printing shops during "
        "early project scoping focused solely on routine business processes and non-confidential service "
        "workflows, with shop identities anonymized and no personally identifiable information, private "
        "customer records, or human-subject survey responses collected. "
    )
    updated_ethics = ethics_prefix + old_ethics.replace("the study recruits no human participants", "the capstone project recruits no human evaluation participants", 1)
    replace_plain_p_text(p_ethics, updated_ethics)

    # 3. Update Project Development Approach intro paragraph to reference Figure 2 (preserving bold on Modified Waterfall Model)
    for ch in list(p_pda_1):
        if ch.tag != qn(W_NS, "pPr"):
            p_pda_1.remove(ch)
    for txt_seg, is_bold in [
        ("PressQueue follows the five-phase ", False),
        ("Modified Waterfall Model", True),
        (
            " (Requirements Analysis, System Design, Implementation, Testing and Refinement, and Deployment "
            "Planning and Readiness), as illustrated in Figure 2. This structured progression moves cleanly from "
            "approved functional requirements through deployment readiness while allowing controlled feedback "
            "loops to earlier stages whenever a design, concurrency, or functional defect arises during build "
            "verification.",
            False,
        ),
    ]:
        r = ET.SubElement(p_pda_1, qn(W_NS, "r"))
        if is_bold:
            rpr = ET.SubElement(r, qn(W_NS, "rPr"))
            ET.SubElement(rpr, qn(W_NS, "b"))
            ET.SubElement(rpr, qn(W_NS, "bCs"))
        t = ET.SubElement(r, qn(W_NS, "t"))
        if txt_seg.startswith(" ") or txt_seg.endswith(" "):
            t.set(qn(XML_NS, "space"), "preserve")
        t.text = txt_seg

    # Delete redundant 'Design of the Project' heading, duplicate paragraph, and extra spacers between p_pda_1 and Figure 2 image
    cur = list(body)
    i_pda = cur.index(p_pda_1)
    i_dup = cur.index(p_dup_para)
    # Keep at most 1 blank spacer paragraph immediately after p_pda_1; remove everything from i_pda+2 through i_dup inclusive
    to_remove = cur[i_pda + 2 : i_dup + 1]
    assert p_dup_hdr in to_remove and p_dup_para in to_remove
    for el in to_remove:
        body.remove(el)

    # 4. Align Phase 1: Requirements Analysis with preliminary local printing-shop consultations
    old_p1 = p_text(p_phase1)
    updated_p1 = old_p1.replace(
        "During Requirements Analysis, the project developers examine core bottlenecks in local commercial printing shop operations,",
        "During Requirements Analysis, grounded in preliminary workflow interviews and shop-floor observations with local commercial printing shops in Kabacan, Cotabato, the project developers examine core bottlenecks in printing shop operations,",
        1,
    )
    assert updated_p1 != old_p1, "Failed to update Phase 1: Requirements Analysis paragraph"
    replace_plain_p_text(p_phase1, updated_p1)


def clean_doi_utm_links(rels_bytes: bytes) -> tuple[bytes, int]:
    """Strip ?utm_source=chatgpt.com query parameters from DOI hyperlink targets in word/_rels/document.xml.rels."""
    ET.register_namespace("", REL_NS)
    rels_root = ET.fromstring(rels_bytes)
    cleaned = 0
    for rel in rels_root:
        tgt = rel.attrib.get("Target", "")
        if "?utm_source=chatgpt.com" in tgt:
            rel.set("Target", tgt.replace("?utm_source=chatgpt.com", ""))
            cleaned += 1
    out = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n' + ET.tostring(rels_root, encoding="unicode")).encode("utf-8")
    return out, cleaned


# ---------------------------------------------------------------------------
# BUILDERS
# ---------------------------------------------------------------------------


def build_drc_manuscript() -> tuple[ET.Element, dict[str, bytes]]:
    """Build outline_capstone_drc-level.docx and also return USM header table + source parts for standalone F25/F26."""
    with zipfile.ZipFile(SOURCE_DOCX, "r") as zin:
        parts = {name: zin.read(name) for name in zin.namelist()}

    raw_doc_xml = parts["word/document.xml"].decode("utf-8")
    orig_open_tag = register_all_namespaces(raw_doc_xml, "w:document")
    root = ET.fromstring(raw_doc_xml)
    body = root.find(qn(W_NS, "body"))
    assert body is not None

    # Find max bookmark ID and max drawing ID
    bm_id = max(int(b.attrib.get(qn(W_NS, "id"), 0)) for b in root.findall(f".//{qn(W_NS, 'bookmarkStart')}"))
    max_docpr = max(
        [int(e.attrib.get("id", 0)) for e in root.findall(f".//{qn(WP_NS, 'docPr')}") if e.attrib.get("id", "").isdigit()]
        + [int(e.attrib.get("id", 0)) for e in root.findall(f".//{qn(PIC_NS, 'cNvPr')}") if e.attrib.get("id", "").isdigit()]
        + [1000]
    )
    id_counter = [max_docpr + 100]

    def next_bm() -> int:
        nonlocal bm_id
        bm_id += 1
        return bm_id

    # Locate key elements dynamically (never hardcode fragile indices)
    children = list(body)
    tbl_loa = None
    idx_app_j = idx_tam_hdr = idx_tam_meta = idx_tam_main = idx_tam_sig = None
    idx_app_k = idx_prog_hdr = None
    idx_eng_hdr = idx_eng_lbl = None
    idx_cv_tbl = None

    for i, el in enumerate(children):
        tag = el.tag.split("}")[-1]
        txt = p_text(el)
        if tag == "tbl" and tbl_loa is None and txt.startswith("AppendixTitlePage") and "Application for Research Adviser" in txt:
            tbl_loa = el
        elif tag == "p" and txt == "Appendix J. Task Allocation Matrix":
            idx_app_j = i
        elif tag == "tbl" and idx_app_j is not None and idx_tam_hdr is None and "Task Allocation Matrix" in txt and "UNIVERSITY OF SOUTHERN MINDANAO" in txt:
            idx_tam_hdr = i
        elif tag == "tbl" and idx_tam_hdr is not None and idx_tam_meta is None and "Thesis Title" in txt and "Adviser" in txt:
            idx_tam_meta = i
        elif tag == "tbl" and idx_tam_meta is not None and idx_tam_main is None and "Thesis components" in txt:
            idx_tam_main = i
        elif tag == "tbl" and idx_tam_main is not None and idx_tam_sig is None and "Submitted by" in txt:
            idx_tam_sig = i
        elif tag == "p" and "Appendix K. Progress Report" in txt:
            idx_app_k = i
        elif tag == "tbl" and idx_app_k is not None and idx_prog_hdr is None and "PROGRESS REPORT" in txt:
            idx_prog_hdr = i
        elif tag == "tbl" and idx_prog_hdr is not None and idx_eng_hdr is None and "CERTIFICATE OF ENGLISH CRITIC" in txt:
            idx_eng_hdr = i
        elif tag == "p" and "Appendix L. Certificate of English Critic" in txt:
            idx_eng_lbl = i
        elif tag == "tbl" and idx_eng_lbl is not None and idx_cv_tbl is None and "CURRICULUM VITAE" in txt:
            idx_cv_tbl = i

    required = {
        "tbl_loa": tbl_loa,
        "idx_app_j": idx_app_j,
        "idx_tam_hdr": idx_tam_hdr,
        "idx_tam_meta": idx_tam_meta,
        "idx_tam_main": idx_tam_main,
        "idx_tam_sig": idx_tam_sig,
        "idx_app_k": idx_app_k,
        "idx_prog_hdr": idx_prog_hdr,
        "idx_eng_hdr": idx_eng_hdr,
        "idx_eng_lbl": idx_eng_lbl,
        "idx_cv_tbl": idx_cv_tbl,
    }
    missing = [k for k, v in required.items() if v is None]
    if missing:
        raise RuntimeError(f"Could not locate required manuscript anchors: {missing}")

    # Preserve untouched USM header template before any edits
    usm_header_template = copy.deepcopy(children[idx_tam_hdr])

    # 0. Apply Adviser Chapter 3 revisions (Data Collection, Ethical Consideration, remove redundant Design of the Project, Phase 1)
    apply_adviser_chapter3_revisions(body)

    # 1. Update Appendix J (TAM)
    add_bookmark_to_paragraph(children[idx_app_j], next_bm(), "_RefAppJ")
    blank_tam_dates(children[idx_tam_meta], children[idx_tam_sig])
    # Shrink blank spacer paragraphs around TAM tables so 2-page budget stays crisp
    for sp_idx in (idx_tam_hdr + 1, idx_tam_meta + 1, idx_tam_main + 1):
        if children[sp_idx].tag == qn(W_NS, "p") and not p_text(children[sp_idx]):
            ppr = children[sp_idx].find(qn(W_NS, "pPr"))
            if ppr is None:
                ppr = ET.SubElement(children[sp_idx], qn(W_NS, "pPr"))
            sp = ppr.find(qn(W_NS, "spacing"))
            if sp is None:
                sp = ET.SubElement(ppr, qn(W_NS, "spacing"))
            sp.set(qn(W_NS, "before"), "0")
            sp.set(qn(W_NS, "after"), "0")
            sp.set(qn(W_NS, "line"), "100")
            sp.set(qn(W_NS, "lineRule"), "exact")

    # Replace old 17-row TAM table with compact 12-row TAM table
    new_tam_tbl = build_tam_table()
    pos_tam = list(body).index(children[idx_tam_main])
    body.remove(children[idx_tam_main])
    body.insert(pos_tam, new_tam_tbl)

    # Add form code + explicit page break right after TAM signature block (before Appendix K)
    pos_after_sig = list(body).index(children[idx_tam_sig]) + 1
    body.insert(pos_after_sig, make_form_code_p("USM-EDR-F20-Rev.0.2025.09.08"))
    body.insert(pos_after_sig + 1, make_page_break_p())

    # 2. Populate Appendix K (Progress Report)
    add_bookmark_to_paragraph(children[idx_app_k], next_bm(), "_RefAppK")
    # Remove all empty paragraphs between idx_prog_hdr and idx_eng_hdr
    prog_hdr_el = children[idx_prog_hdr]
    eng_hdr_el = children[idx_eng_hdr]
    cur_list = list(body)
    start_del = cur_list.index(prog_hdr_el) + 1
    end_del = cur_list.index(eng_hdr_el)
    for empty_el in cur_list[start_del:end_del]:
        body.remove(empty_el)

    # Insert Progress Report elements + page break + Appendix L (F25) + page break + Appendix M (F26) + page break
    insert_els: list[ET.Element] = []
    insert_els.append(make_p("", size_half_pt=10, before=20, after=0, line=140))
    insert_els.extend(build_progress_report_elements())
    insert_els.append(make_page_break_p())
    insert_els.extend(build_f25_elements(usm_header_template, id_counter, include_appendix_heading=True, bm_id=next_bm()))
    insert_els.append(make_page_break_p())
    insert_els.extend(build_f26_elements(usm_header_template, id_counter, include_appendix_heading=True, bm_id=next_bm()))
    insert_els.append(make_page_break_p())

    ins_pos = list(body).index(eng_hdr_el)
    for offset, el in enumerate(insert_els):
        body.insert(ins_pos + offset, el)

    # 3. Shift Appendix L (Certificate of English Critic) -> Appendix N & bookmark _RefAppN
    eng_lbl_el = children[idx_eng_lbl]
    replaced_l = 0
    for t in eng_lbl_el.findall(f".//{qn(W_NS, 't')}"):
        if t.text == "L":
            t.text = "N"
            replaced_l += 1
        elif t.text and "Appendix L." in t.text:
            t.text = t.text.replace("Appendix L.", "Appendix N.")
            replaced_l += 1
    assert replaced_l >= 2, f"Expected >=2 Appendix L -> N updates in Certificate of English Critic, got {replaced_l}"
    add_bookmark_to_paragraph(eng_lbl_el, next_bm(), "_RefAppN")

    # 4. Shift Curriculum Vitae bookmark _RefAppK -> _RefAppO
    cv_tbl_el = children[idx_cv_tbl]
    renamed_cv = False
    for bms in cv_tbl_el.findall(f".//{qn(W_NS, 'bookmarkStart')}"):
        if bms.attrib.get(qn(W_NS, "name")) == "_RefAppK":
            bms.set(qn(W_NS, "name"), "_RefAppO")
            renamed_cv = True
    if not renamed_cv:
        first_p = cv_tbl_el.find(f".//{qn(W_NS, 'p')}")
        if first_p is not None:
            add_bookmark_to_paragraph(first_p, next_bm(), "_RefAppO")

    # 5. Update LIST OF APPENDICES (J..O with live PAGEREF, zero w:dirty)
    update_list_of_appendices(tbl_loa)

    # 6. Strip ANY w:dirty="true" across entire word/document.xml (Session 05 TOC protection)
    for fc in root.findall(f".//{qn(W_NS, 'fldChar')}"):
        if qn(W_NS, "dirty") in fc.attrib:
            del fc.attrib[qn(W_NS, "dirty")]

    # 7. Strip ?utm_source=chatgpt.com from Chapter 2 / Literature Cited DOI hyperlinks in document.xml.rels
    cleaned_rels_bytes, utm_cleaned = clean_doi_utm_links(parts["word/_rels/document.xml.rels"])
    assert utm_cleaned == 5, f"Expected 5 DOI utm_source links cleaned, got {utm_cleaned}"

    # Serialize and write DRC v2 DOCX (leaving word/settings.xml byte-for-byte untouched!)
    new_doc_bytes = serialize_with_preserved_root(root, orig_open_tag, "w:document")
    with zipfile.ZipFile(DRC_DOCX, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in parts.items():
            if name == "word/document.xml":
                zout.writestr(name, new_doc_bytes)
            elif name == "word/_rels/document.xml.rels":
                zout.writestr(name, cleaned_rels_bytes)
            else:
                zout.writestr(name, data)

    return usm_header_template, parts


def build_standalone_ai_docx(usm_header_template: ET.Element, source_parts: dict[str, bytes]) -> None:
    """Build clean, lightweight standalone PressQueue_AI_Disclosure_and_Checklist_v2.docx with authentic USM/CEIT seals."""
    raw_doc_xml = source_parts["word/document.xml"].decode("utf-8")
    orig_open_tag = register_all_namespaces(raw_doc_xml, "w:document")
    root = ET.fromstring(raw_doc_xml)
    body = root.find(qn(W_NS, "body"))
    assert body is not None

    for ch in list(body):
        body.remove(ch)

    id_counter = [5000]
    for el in build_f25_elements(usm_header_template, id_counter, include_appendix_heading=False):
        body.append(el)
    body.append(make_page_break_p())
    for el in build_f26_elements(usm_header_template, id_counter, include_appendix_heading=False):
        body.append(el)

    # Clean Short Bond (Letter) sectPr with 1.25" left, 0.9" right, 0.85" top/bottom
    sect = ET.SubElement(body, qn(W_NS, "sectPr"))
    pgsz = ET.SubElement(sect, qn(W_NS, "pgSz"))
    pgsz.set(qn(W_NS, "w"), "12240")
    pgsz.set(qn(W_NS, "h"), "15840")
    pgmar = ET.SubElement(sect, qn(W_NS, "pgMar"))
    pgmar.set(qn(W_NS, "top"), "1224")
    pgmar.set(qn(W_NS, "right"), "1296")
    pgmar.set(qn(W_NS, "bottom"), "1224")
    pgmar.set(qn(W_NS, "left"), "1800")
    pgmar.set(qn(W_NS, "header"), "720")
    pgmar.set(qn(W_NS, "footer"), "720")
    pgmar.set(qn(W_NS, "gutter"), "0")

    new_doc_bytes = serialize_with_preserved_root(root, orig_open_tag, "w:document")

    # Prune document.xml.rels to ONLY core Word rels + the 3 USM/CEIT seal images
    used_rids = {b.attrib.get(qn(R_NS, "embed")) for b in body.findall(f".//{qn(A_NS, 'blip')}")}
    keep_core_targets = {"styles.xml", "settings.xml", "webSettings.xml", "fontTable.xml", "theme/theme1.xml", "numbering.xml"}
    rels_root = ET.fromstring(source_parts["word/_rels/document.xml.rels"])
    ET.register_namespace("", REL_NS)
    kept_media: set[str] = set()
    for rel in list(rels_root):
        rid = rel.attrib.get("Id")
        tgt = rel.attrib.get("Target", "")
        if rid in used_rids:
            kept_media.add(f"word/{tgt}")
        elif tgt in keep_core_targets:
            pass
        else:
            rels_root.remove(rel)
    new_rels_bytes = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
        + ET.tostring(rels_root, encoding="unicode")
    ).encode("utf-8")

    # Keep only parts referenced by standalone doc (strips 42 manuscript figures & comments)
    allowed_parts = {
        "[Content_Types].xml",
        "_rels/.rels",
        "docProps/app.xml",
        "docProps/core.xml",
        "word/document.xml",
        "word/_rels/document.xml.rels",
        "word/styles.xml",
        "word/settings.xml",
        "word/webSettings.xml",
        "word/fontTable.xml",
        "word/numbering.xml",
        "word/theme/theme1.xml",
    } | kept_media

    # Prune [Content_Types].xml Overrides that point to removed parts
    ct_ns = "http://schemas.openxmlformats.org/package/2006/content-types"
    ET.register_namespace("", ct_ns)
    ct_root = ET.fromstring(source_parts["[Content_Types].xml"])
    for ov in list(ct_root):
        if ov.tag == f"{{{ct_ns}}}Override":
            part_name = ov.attrib.get("PartName", "").lstrip("/")
            if part_name not in allowed_parts:
                ct_root.remove(ov)
    new_ct_bytes = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'
        + ET.tostring(ct_root, encoding="unicode")
    ).encode("utf-8")

    with zipfile.ZipFile(STANDALONE_AI_DOCX, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in source_parts.items():
            if name not in allowed_parts:
                continue
            if name == "word/document.xml":
                zout.writestr(name, new_doc_bytes)
            elif name == "word/_rels/document.xml.rels":
                zout.writestr(name, new_rels_bytes)
            elif name == "[Content_Types].xml":
                zout.writestr(name, new_ct_bytes)
            else:
                zout.writestr(name, data)


# ---------------------------------------------------------------------------
# AUTOMATED INTEGRITY & PAGE-BUDGET VERIFICATION AUDIT
# ---------------------------------------------------------------------------


def estimate_tam_pages() -> tuple[float, list[tuple[str, int, int]]]:
    """Conservative height estimate in points for Appendix J under sectPr (usable height = 646.2 pt/page)."""
    fixed_pt = 18 + 96 + 6 + 58 + 6 + 28 + 28 + 6 + 64 + 14  # = 324 pt across 2 pages
    chars_per_line = 70  # Conservative for Corbel 9pt in 6127-twip column
    line_pt = 11.2
    row_pad_pt = 8.0
    details = []
    rows_pt = 0.0
    for comp, _, _, segs in TAM_ROWS:
        desc_len = sum(len(s[0]) for s in segs if s[0] != "\n")
        desc_lines = max(2, math.ceil(desc_len / chars_per_line))
        comp_lines = math.ceil(len(comp) / 20)
        lines = max(desc_lines, comp_lines, 2)
        h = lines * line_pt + row_pad_pt
        rows_pt += h
        details.append((comp, desc_len, lines))
    rows_pt += 28.0  # Overall Allocation summary row
    total_pt = fixed_pt + rows_pt
    return total_pt / 646.2, details


def verify_docx(path: Path, is_full_manuscript: bool, og_settings_bytes: bytes) -> None:
    print(f"\n=== AUDIT: {path.name} ===")
    with zipfile.ZipFile(path, "r") as z:
        # 1. Every XML / RELS file parses cleanly
        xml_count = 0
        for name in z.namelist():
            if name.endswith(".xml") or name.endswith(".rels"):
                ET.fromstring(z.read(name))
                xml_count += 1
        raw_doc = z.read("word/document.xml").decode("utf-8")
        assert not re.search(r"</?ns\d+:", raw_doc), "nsN: leak found!"
        assert 'w:dirty="true"' not in raw_doc, "w:dirty='true' found!"
        assert z.read("word/settings.xml") == og_settings_bytes, "word/settings.xml was modified!"
        root = ET.fromstring(raw_doc)

    # Check unique wp:docPr IDs
    docpr_ids = [e.attrib.get("id") for e in root.findall(f".//{qn(WP_NS, 'docPr')}")]
    assert len(docpr_ids) == len(set(docpr_ids)), f"Duplicate wp:docPr IDs detected!"

    full_txt = "".join(t.text or "" for t in root.findall(f".//{qn(W_NS, 't')}"))

    if is_full_manuscript:
        # Extract Appendix J..end text for targeted cleanliness checks
        idx_j = full_txt.find("Appendix J. Task Allocation Matrix")
        assert idx_j != -1, "Missing Appendix J!"
        tail_txt = full_txt[idx_j:]
        for forbidden in [
            "Printify",
            "ChatGPT",
            "OpenAI",
            "YouthLink",
            "Fitz Gerald",
            "DANILYN P.",
            "2026.12.07",
            "35 verified",
            "Figures 1 to 41",
            "Appendices F, G, and H",
            "qualitative interview guides",
            "Pappula",
            "Morshedzadeh",
            "Pophali",
            "Kvet",
            "Pasaribu",
            "Wang et al.",
        ]:
            assert forbidden not in tail_txt, f"Forbidden stale string in Appendices J-O: {forbidden!r}"

        for required in [
            "Appendix J. Task Allocation Matrix",
            "Appendix K. Progress Report",
            "Appendix L. AI Disclosure Statement",
            "Appendix M. AI Checklist",
            "Appendix N. Certificate of English Critic",
            "Google Gemini",
            "Google Antigravity (Pro)",
            "USM-EDR-F20-Rev.0.2025.09.08",
            "USM-EDR-F22-Rev.0.2025.09.08",
            "USM-EDR-F25-Rev.0.2026.07.15",
            "USM-EDR-F26-Rev.0.2026.07.15",
            "February 2026 – December 2026",
            "Balanced 50.0% : 50.0%",
        ]:
            assert required in tail_txt, f"Missing expected text in Appendices J-O: {required!r}"

        # Bookmark resolution check for all PAGEREFs
        bms = {b.attrib.get(qn(W_NS, "name")) for b in root.findall(f".//{qn(W_NS, 'bookmarkStart')}")}
        for app_bm in ("_RefAppJ", "_RefAppK", "_RefAppL", "_RefAppM", "_RefAppN", "_RefAppO"):
            assert app_bm in bms, f"Missing bookmark {app_bm}"
        broken = []
        for instr in root.findall(f".//{qn(W_NS, 'instrText')}"):
            if instr.text:
                m = re.search(r"PAGEREF\s+(\S+)", instr.text)
                if m and m.group(1) not in bms:
                    broken.append(m.group(1))
        assert not broken, f"Broken PAGEREF targets: {broken}"
        # Check Chapter 3 Adviser revisions + DOI link cleanup
        assert full_txt.count("PressQueue follows the five-phase Modified Waterfall Model") == 1, "Duplicate Modified Waterfall paragraph still present!"
        assert "Design of the Project" not in full_txt, "Redundant 'Design of the Project' heading still present!"
        assert "preliminary domain scoping during initial requirements formulation" in full_txt, "Missing Stage 1 Data Collection Procedure!"
        assert "selected local commercial printing and binding shops in Kabacan, Cotabato" in full_txt, "Missing Option A anonymized shop wording!"
        assert "Purehandz" not in full_txt, "Unexpected 'Purehandz' string found in anonymized Option A output!"
        with zipfile.ZipFile(path, "r") as zchk:
            rels_txt = zchk.read("word/_rels/document.xml.rels").decode("utf-8")
            assert "utm_source" not in rels_txt and "chatgpt" not in rels_txt.lower(), "Leftover utm_source/chatgpt in document.xml.rels!"

        print(f"  [PASS] {xml_count} XML/RELS valid, 0 nsN leaks, 0 w:dirty, settings.xml untouched")
        print(f"  [PASS] Adviser Ch.3 revisions verified (1x Modified Waterfall, 0x Design of the Project, 2-stage Data Collection, UERC-aligned Ethics)")
        print(f"  [PASS] All 5 DOI hyperlinks stripped of ?utm_source=chatgpt.com cleanly")
        print(f"  [PASS] All _RefAppJ..O bookmarks & PAGEREFs resolved (0 broken links)")
        print(f"  [PASS] Zero stale v1/ChatGPT/YouthLink/date artifacts in Appendices J–O")
    else:
        for forbidden in ["Printify", "ChatGPT", "OpenAI", "YouthLink", "Fitz Gerald", "DANILYN P.", "2026.12.07"]:
            assert forbidden not in full_txt, f"Forbidden string in standalone AI docx: {forbidden!r}"
        for required in [
            "AI DISCLOSURE STATEMENT",
            "AI CHECKLIST",
            "Google Gemini",
            "Google Antigravity (Pro)",
            "☒  Computer code generation or correction",
            "USM-EDR-F25-Rev.0.2026.07.15",
            "USM-EDR-F26-Rev.0.2026.07.15",
            ADVISER_NAME,
            DRC_NAME,
            CRC_NAME,
        ]:
            assert required in full_txt, f"Missing expected text in standalone AI docx: {required!r}"
        print(f"  [PASS] {xml_count} XML/RELS valid, 0 nsN leaks, 0 w:dirty, clean standalone F25+F26")


def main() -> None:
    og_sha_before = sha256_file(SOURCE_DOCX)
    prev_drc_sha_before = sha256_file(PREV_DRC_DOCX) if PREV_DRC_DOCX.exists() else None
    with zipfile.ZipFile(SOURCE_DOCX, "r") as zin:
        og_settings = zin.read("word/settings.xml")

    est_pages, tam_details = estimate_tam_pages()
    print(f"TAM 12-row balance: Perez 50.0% (600/12) : Comission 50.0% (600/12)")
    print(f"TAM conservative height estimate: {est_pages:.2f} pages (target <= 2.00 pages)")
    for comp, dlen, lines in tam_details:
        print(f"  - {comp[:44]:44s} | {dlen:3d} chars | ~{lines} lines")
    assert est_pages <= 1.85, f"TAM estimate {est_pages:.2f} too close to 2-page ceiling!"

    usm_hdr, parts = build_drc_manuscript()
    build_standalone_ai_docx(usm_hdr, parts)

    verify_docx(DRC_DOCX, is_full_manuscript=True, og_settings_bytes=og_settings)
    verify_docx(STANDALONE_AI_DOCX, is_full_manuscript=False, og_settings_bytes=og_settings)

    og_sha_after = sha256_file(SOURCE_DOCX)
    assert og_sha_before == og_sha_after, "Source DOCX checksum changed!"
    if prev_drc_sha_before is not None:
        assert prev_drc_sha_before == sha256_file(PREV_DRC_DOCX), "Previous DRC DOCX checksum changed!"
    print(f"\n[PASS] OG source unchanged (SHA-256: {og_sha_after[:16]}...)")
    if prev_drc_sha_before is not None:
        print(f"[PASS] Prior outline_capstone_drc-level.docx unchanged (SHA-256: {prev_drc_sha_before[:16]}...)")
    print(f"[DONE] Created: {DRC_DOCX}")
    print(f"[DONE] Created: {STANDALONE_AI_DOCX}")


if __name__ == "__main__":
    main()
