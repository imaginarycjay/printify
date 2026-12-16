#!/usr/bin/env python3
"""
Surgical OOXML builder for Panelist 2 (Sir Nelson G. Balneg Jr.) pre-routing revisions.

Reads:  capstone_paper/outline_paper/papers/outline_capstone_v2_routing_update.docx (READ-ONLY)
Writes: capstone_paper/outline_paper/papers/outline_capstone_v2_nelson_preroute.docx

All untouched XML parts, margins, headers/footers, styles, and Panel 1 spacing adjustments
are preserved intact.

Changes applied:
1. Shorten Specific Objectives (Option B: Ultra-Concise) across:
   - Chapter 1: Objectives of the Study
   - Chapter 3: Table 6 (Objectives-to-FR Mapping)
   - Appendix B: Application for Research Title (preserving Corbel 9pt form typography)
2. Add live Word PAGEREF cross-references in Chapter 1 (Statement of the Problem):
   - End of Current Business Process paragraph -> (See Appendix F, page [PAGEREF _RefAppF])
   - End of Proposed Solution paragraph -> (See Figure 4, page [PAGEREF _RefFig04])
3. Insert 'Proposed Business Process' (Figure 4) as the first subsection under Chapter 3
   'Project Design', shifting existing Figures 4..41 -> 5..42 across body captions, prose,
   bookmarks (_RefFig04..42), LIST OF FIGURES, and TABLE OF CONTENTS.
4. Insert 'Appendix F. Current Business Process Diagram' right after Appendix E, shifting
   existing Appendices F..J -> G..K across body headings, Chapter 3 prose, bookmarks
   (_RefAppF..K), LIST OF APPENDICES, and TABLE OF CONTENTS.
5. Enable <w:updateFields w:val="true"/> in word/settings.xml so Word refreshes all live
   PAGEREF page numbers automatically on open.
"""

from __future__ import annotations

import copy
import hashlib
import os
import re
import struct
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
PAPER_DIR = ROOT / "capstone_paper" / "outline_paper" / "papers"
DIAGRAMS_DIR = ROOT / "capstone_paper" / "outline_paper" / "diagrams"

SOURCE_DOCX = PAPER_DIR / "outline_capstone_v2_routing_update.docx"
TARGET_DOCX = PAPER_DIR / "outline_capstone_v2_nelson_preroute.docx"
CBP_PNG = DIAGRAMS_DIR / "PressQueue_Current_Business_Process.png"
PBP_PNG = DIAGRAMS_DIR / "PressQueue_Proposed_Business_Process.png"

W_NS = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"
R_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
WP_NS = "http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
A_NS = "http://schemas.openxmlformats.org/drawingml/2006/main"
PIC_NS = "http://schemas.openxmlformats.org/drawingml/2006/picture"
REL_NS = "http://schemas.openxmlformats.org/package/2006/relationships"
XML_NS = "http://www.w3.org/XML/1998/namespace"

# Option B (Ultra-Concise) Specific Objectives: [(prefix, bold_module, suffix), ...]
OBJECTIVES_RUNS = [
    (
        "develop a ",
        "Job Scheduling and Production Queue Module",
        " to display live shop workload and manage multi-printer job queues;",
    ),
    (
        "build a ",
        "Multi-Tenant Order, Prepress, and Billing Management Module",
        " to manage isolated shop workspaces, order intake, prepress review, and payment verification;",
    ),
    (
        "implement an ",
        "Inventory Management and Operational Reporting Module",
        " to track material inventory and generate operational reports; and",
    ),
    (
        "evaluate the system's functionality through ",
        "Smoke, Functional, and Regression Testing",
        ".",
    ),
]

TABLE6_OBJECTIVES = [
    (
        "Objective 1: ",
        "Develop a Job Scheduling and Production Queue Module to display live shop workload and manage multi-printer job queues.",
    ),
    (
        "Objective 2: ",
        "Build a Multi-Tenant Order, Prepress, and Billing Management Module to manage isolated shop workspaces, order intake, prepress review, and payment verification.",
    ),
    (
        "Objective 3: ",
        "Implement an Inventory Management and Operational Reporting Module to track material inventory and generate operational reports.",
    ),
    (
        "Objective 4: ",
        "Evaluate the system's functionality through Smoke, Functional, and Regression Testing.",
    ),
]


def qn(ns: str, local: str) -> str:
    return f"{{{ns}}}{local}"


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def register_all_namespaces(raw_xml: str, root_tag_name: str = "w:document") -> str:
    """Register every xmlns prefix in raw_xml and return the exact opening root tag preserving mc:Ignorable."""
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


def get_png_size(path: Path) -> tuple[int, int]:
    with path.open("rb") as f:
        header = f.read(24)
    return struct.unpack(">II", header[16:24])


def p_text(el: ET.Element) -> str:
    return "".join(t.text or "" for t in el.findall(f".//{qn(W_NS, 't')}")).strip()


def make_run(text: str, rpr_template: ET.Element | None = None, bold: bool = False) -> ET.Element:
    r = ET.Element(qn(W_NS, "r"))
    if rpr_template is not None or bold:
        rpr = copy.deepcopy(rpr_template) if rpr_template is not None else ET.Element(qn(W_NS, "rPr"))
        if bold:
            if rpr.find(qn(W_NS, "b")) is None:
                ET.SubElement(rpr, qn(W_NS, "b"))
            if rpr.find(qn(W_NS, "bCs")) is None:
                ET.SubElement(rpr, qn(W_NS, "bCs"))
        else:
            for tag in ("b", "bCs", "i", "iCs"):
                child = rpr.find(qn(W_NS, tag))
                if child is not None:
                    rpr.remove(child)
        if len(rpr) > 0:
            r.append(rpr)
    t = ET.SubElement(r, qn(W_NS, "t"))
    if text.startswith(" ") or text.endswith(" "):
        t.set(qn(XML_NS, "space"), "preserve")
    t.text = text
    return r


def make_pageref_runs(bookmark_name: str, cached_text: str, rpr_template: ET.Element | None = None) -> list[ET.Element]:
    """Create a live Word PAGEREF field WITHOUT w:dirty='true' (avoids Word's pre-pagination page=1 bug)."""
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


def replace_paragraph_with_runs(p: ET.Element, runs: list[ET.Element]) -> None:
    """Keep <w:pPr> and any bookmark markers, replacing only content runs."""
    ppr = p.find(qn(W_NS, "pPr"))
    bms_start = [c for c in list(p) if c.tag == qn(W_NS, "bookmarkStart")]
    bms_end = [c for c in list(p) if c.tag == qn(W_NS, "bookmarkEnd")]
    for c in list(p):
        p.remove(c)
    if ppr is not None:
        p.append(ppr)
    for b in bms_start:
        p.append(b)
    for r in runs:
        p.append(r)
    for b in bms_end:
        p.append(b)


def build_image_paragraph(
    template_img_p: ET.Element,
    rel_id: str,
    doc_pr_id: int,
    name: str,
    descr: str,
    cx_emu: int,
    cy_emu: int,
) -> ET.Element:
    """Clone an existing centered image paragraph and rebind its rId, docPr, and dimensions."""
    p = copy.deepcopy(template_img_p)
    # Remove any accidental bookmarks
    for tag in ("bookmarkStart", "bookmarkEnd"):
        for b in list(p.findall(f".//{qn(W_NS, tag)}")):
            parent = next((el for el in p.iter() if b in list(el)), None)
            if parent is not None:
                parent.remove(b)

    for ext in p.findall(f".//{qn(WP_NS, 'extent')}"):
        ext.set("cx", str(cx_emu))
        ext.set("cy", str(cy_emu))
    for ext in p.findall(f".//{qn(A_NS, 'ext')}"):
        ext.set("cx", str(cx_emu))
        ext.set("cy", str(cy_emu))
    for dp in p.findall(f".//{qn(WP_NS, 'docPr')}"):
        dp.set("id", str(doc_pr_id))
        dp.set("name", name)
        dp.set("descr", descr)
    for cnv in p.findall(f".//{qn(PIC_NS, 'cNvPr')}"):
        cnv.set("id", str(doc_pr_id + 1))
        cnv.set("name", name)
        cnv.set("descr", descr)
    for blip in p.findall(f".//{qn(A_NS, 'blip')}"):
        blip.set(qn(R_NS, "embed"), rel_id)
    return p


def build_bookmarked_paragraph(
    template_p: ET.Element,
    text: str,
    bookmark_id: int | None = None,
    bookmark_name: str | None = None,
    rpr_template: ET.Element | None = None,
) -> ET.Element:
    p = copy.deepcopy(template_p)
    ppr = p.find(qn(W_NS, "pPr"))
    for c in list(p):
        p.remove(c)
    if ppr is not None:
        p.append(ppr)
    if bookmark_id is not None and bookmark_name is not None:
        bs = ET.SubElement(p, qn(W_NS, "bookmarkStart"))
        bs.set(qn(W_NS, "id"), str(bookmark_id))
        bs.set(qn(W_NS, "name"), bookmark_name)
    p.append(make_run(text, rpr_template=rpr_template))
    if bookmark_id is not None and bookmark_name is not None:
        be = ET.SubElement(p, qn(W_NS, "bookmarkEnd"))
        be.set(qn(W_NS, "id"), str(bookmark_id))
    return p


def make_page_break_paragraph() -> ET.Element:
    p = ET.Element(qn(W_NS, "p"))
    r = ET.SubElement(p, qn(W_NS, "r"))
    br = ET.SubElement(r, qn(W_NS, "br"))
    br.set(qn(W_NS, "type"), "page")
    return p


def increment_figure_numbers_in_paragraph(p: ET.Element) -> int:
    """Increment Figure N (4..41 -> 5..42) and 'Figures 4 through 17' -> 'Figures 5 through 18'."""
    full_txt = p_text(p)
    if not re.search(r"Figures?\s+\d+", full_txt):
        return 0

    changed = 0
    for t_el in p.findall(f".//{qn(W_NS, 't')}"):
        if not t_el.text:
            continue
        orig = t_el.text

        # Handle range "Figures 4 through 17"
        def repl_range(m: re.Match[str]) -> str:
            a, b = int(m.group(2)), int(m.group(4))
            if a >= 4:
                a += 1
            if b >= 4:
                b += 1
            return f"{m.group(1)}{a}{m.group(3)}{b}"

        new = re.sub(r"(Figures\s+)(\d+)(\s+through\s+)(\d+)", repl_range, orig)

        # Handle single "Figure N"
        def repl_single(m: re.Match[str]) -> str:
            n = int(m.group(2))
            if 4 <= n <= 41:
                return f"{m.group(1)}{n + 1}"
            return m.group(0)

        new = re.sub(r"(Figure\s+)(\d+)\b", repl_single, new)
        if new != orig:
            t_el.text = new
            changed += 1
    return changed


def shift_appendix_letters_in_text(text: str) -> str:
    """Shift Appendix F..J -> G..K in descending order to avoid cascade collisions."""
    mapping = [
        ("Appendix J", "Appendix K"),
        ("Appendix I", "Appendix J"),
        ("Appendix H", "Appendix I"),
        ("Appendix G", "Appendix H"),
        ("Appendix F", "Appendix G"),
    ]
    out = text
    for old, new in mapping:
        out = re.sub(rf"\b{re.escape(old)}\b", new, out)
    return out


def update_toc_entry_hyperlink(
    p: ET.Element, new_title: str, new_anchor: str, cached_page: str
) -> None:
    """Update a TOC2 hyperlink paragraph cleanly (works for both field-based and plain-text TOC rows, zero dirty flag)."""
    hl = p.find(qn(W_NS, "hyperlink"))
    if hl is None:
        return
    hl.set(qn(W_NS, "anchor"), new_anchor)

    # Preserve existing label rPr and tab/page rPr templates
    orig_runs = hl.findall(qn(W_NS, "r"))
    label_rpr = None
    tab_rpr = None
    seen_tab = False
    for r in orig_runs:
        if r.find(qn(W_NS, "tab")) is not None:
            tab_rpr = r.find(qn(W_NS, "rPr"))
            seen_tab = True
        elif not seen_tab and label_rpr is None:
            label_rpr = r.find(qn(W_NS, "rPr"))

    if label_rpr is None:
        label_rpr = ET.Element(qn(W_NS, "rPr"))
        ET.SubElement(label_rpr, qn(W_NS, "bCs"))
        ET.SubElement(label_rpr, qn(W_NS, "noProof"))
    if tab_rpr is None:
        tab_rpr = ET.Element(qn(W_NS, "rPr"))
        ET.SubElement(tab_rpr, qn(W_NS, "noProof"))
        ET.SubElement(tab_rpr, qn(W_NS, "webHidden"))

    # Rebuild hyperlink runs cleanly: label + tab + non-dirty PAGEREF field
    for child in list(hl):
        hl.remove(child)

    r_lbl = ET.Element(qn(W_NS, "r"))
    r_lbl.append(copy.deepcopy(label_rpr))
    t_lbl = ET.SubElement(r_lbl, qn(W_NS, "t"))
    t_lbl.text = new_title
    hl.append(r_lbl)

    r_tab = ET.Element(qn(W_NS, "r"))
    r_tab.append(copy.deepcopy(tab_rpr))
    ET.SubElement(r_tab, qn(W_NS, "tab"))
    hl.append(r_tab)

    for r_pf in make_pageref_runs(new_anchor, cached_page, rpr_template=tab_rpr):
        hl.append(r_pf)


def set_table_cell_pageref(tc: ET.Element, bookmark_name: str, cached_page: str) -> None:
    """Replace a front-matter Page table cell's text with a live PAGEREF field."""
    p = tc.find(qn(W_NS, "p"))
    if p is None:
        return
    first_r = p.find(qn(W_NS, "r"))
    rpr = first_r.find(qn(W_NS, "rPr")) if first_r is not None else None
    runs = make_pageref_runs(bookmark_name, cached_page, rpr_template=rpr)
    replace_paragraph_with_runs(p, runs)


def set_table_cell_text(tc: ET.Element, text: str) -> None:
    p = tc.find(qn(W_NS, "p"))
    if p is None:
        return
    first_r = p.find(qn(W_NS, "r"))
    rpr = first_r.find(qn(W_NS, "rPr")) if first_r is not None else None
    replace_paragraph_with_runs(p, [make_run(text, rpr_template=rpr)])


def main() -> None:
    assert SOURCE_DOCX.exists(), f"Missing source docx: {SOURCE_DOCX}"
    assert CBP_PNG.exists(), f"Missing CBP PNG: {CBP_PNG}"
    assert PBP_PNG.exists(), f"Missing PBP PNG: {PBP_PNG}"

    orig_sha = sha256_file(SOURCE_DOCX)
    with zipfile.ZipFile(SOURCE_DOCX, "r") as zin:
        zip_infos = {info.filename: info for info in zin.infolist()}
        files = {name: zin.read(name) for name in zin.namelist()}

    orig_doc_xml = files["word/document.xml"].decode("utf-8")
    orig_rels_xml = files["word/_rels/document.xml.rels"].decode("utf-8")

    orig_doc_open_tag = register_all_namespaces(orig_doc_xml, "w:document")
    doc = ET.fromstring(orig_doc_xml.encode("utf-8"))
    rels = ET.fromstring(orig_rels_xml.encode("utf-8"))

    body = doc.find(qn(W_NS, "body"))
    assert body is not None

    # Compute next unique IDs
    max_bm_id = max(
        (
            int(b.get(qn(W_NS, "id"), "0"))
            for b in doc.iter(qn(W_NS, "bookmarkStart"))
            if b.get(qn(W_NS, "id"), "").isdigit()
        ),
        default=500,
    )
    next_bm_id = max_bm_id + 10

    def alloc_bm_id() -> int:
        nonlocal next_bm_id
        val = next_bm_id
        next_bm_id += 1
        return val

    # Safe unique docPr IDs (keep well below 2^31-1; scan existing numeric IDs < 1000000)
    small_doc_ids = [
        int(e.get("id", "0"))
        for e in doc.iter(qn(WP_NS, "docPr"))
        if e.get("id", "").isdigit() and int(e.get("id", "0")) < 1_000_000
    ]
    next_doc_pr_id = max(small_doc_ids, default=50000) + 100

    max_rid = max(
        (
            int(m.group(1))
            for r in rels
            if (m := re.match(r"rId(\d+)$", r.get("Id", "")))
        ),
        default=100,
    )
    cbp_rid = f"rId{max_rid + 1}"
    pbp_rid = f"rId{max_rid + 2}"

    # Register new media files & relationships
    files["word/media/pressqueue_cbp_landscape.png"] = CBP_PNG.read_bytes()
    files["word/media/pressqueue_pbp_landscape.png"] = PBP_PNG.read_bytes()

    img_rel_type = "http://schemas.openxmlformats.org/officeDocument/2006/relationships/image"
    for rid, target in [
        (cbp_rid, "media/pressqueue_cbp_landscape.png"),
        (pbp_rid, "media/pressqueue_pbp_landscape.png"),
    ]:
        rel = ET.SubElement(rels, qn(REL_NS, "Relationship"))
        rel.set("Id", rid)
        rel.set("Type", img_rel_type)
        rel.set("Target", target)

    # Calculate exact EMU dimensions for Compact Portrait fit inside USM margins (5.80" x 8.60" usable)
    # CBP (920x1030): 5.80" wide x 6.49" tall -> fits on 1 page with Appendix F heading + intro
    # PBP (1040x1460): 5.55" wide x 7.79" tall -> fits cleanly on 1 full page with Figure 4 caption
    CBP_WIDTH_EMU = 5303520  # 5.80 in
    PBP_WIDTH_EMU = 5074920  # 5.55 in
    cbp_w, cbp_h = get_png_size(CBP_PNG)
    pbp_w, pbp_h = get_png_size(PBP_PNG)
    cbp_cy_emu = round(CBP_WIDTH_EMU * (cbp_h / cbp_w))
    pbp_cy_emu = round(PBP_WIDTH_EMU * (pbp_h / pbp_w))

    children = list(body)

    # -------------------------------------------------------------------------
    # STEP 1: Shorten Specific Objectives (Chapter 1, Appendix B, Table 6)
    # -------------------------------------------------------------------------
    # 1A. Chapter 1 Objectives of the Study
    obj_hdr_idx = next(i for i, el in enumerate(children) if el.tag == qn(W_NS, "p") and p_text(el) == "Objectives of the Study")
    ch1_obj_paras = [
        el
        for el in children[obj_hdr_idx + 1 : obj_hdr_idx + 15]
        if el.tag == qn(W_NS, "p")
        and el.find(f"./{qn(W_NS, 'pPr')}/{qn(W_NS, 'pStyle')}") is not None
        and el.find(f"./{qn(W_NS, 'pPr')}/{qn(W_NS, 'pStyle')}").get(qn(W_NS, "val")) == "ListParagraph"
        and p_text(el)
    ]
    assert len(ch1_obj_paras) == 4, f"Expected 4 Chapter 1 objectives, found {len(ch1_obj_paras)}"
    for p, (pre, mod, suf) in zip(ch1_obj_paras, OBJECTIVES_RUNS):
        runs = [make_run(pre), make_run(mod, bold=True), make_run(suf)]
        replace_paragraph_with_runs(p, runs)
    print("Updated Chapter 1 Specific Objectives (4 items -> Option B Ultra-Concise)")

    # 1B. Appendix B Objectives (preserve Corbel 9pt run formatting!)
    appb_intro_idx = next(
        i for i, el in enumerate(children) if el.tag == qn(W_NS, "p") and p_text(el) == "The study has the following objectives:"
    )
    appb_obj_paras = [
        el
        for el in children[appb_intro_idx + 1 : appb_intro_idx + 10]
        if el.tag == qn(W_NS, "p")
        and el.find(f"./{qn(W_NS, 'pPr')}/{qn(W_NS, 'pStyle')}") is not None
        and el.find(f"./{qn(W_NS, 'pPr')}/{qn(W_NS, 'pStyle')}").get(qn(W_NS, "val")) == "ListParagraph"
        and p_text(el)
    ]
    assert len(appb_obj_paras) == 4, f"Expected 4 Appendix B objectives, found {len(appb_obj_paras)}"
    for p, (pre, mod, suf) in zip(appb_obj_paras, OBJECTIVES_RUNS):
        first_r = p.find(qn(W_NS, "r"))
        rpr_tpl = first_r.find(qn(W_NS, "rPr")) if first_r is not None else None
        runs = [
            make_run(pre, rpr_template=rpr_tpl, bold=False),
            make_run(mod, rpr_template=rpr_tpl, bold=True),
            make_run(suf, rpr_template=rpr_tpl, bold=False),
        ]
        replace_paragraph_with_runs(p, runs)
    print("Updated Appendix B Objectives (4 items -> Option B Ultra-Concise, Corbel 9pt preserved)")

    # 1C. Chapter 3 Table 6 (Mapping of Project Objectives, System Modules, and Functional Requirements)
    table6 = next(
        el
        for el in children
        if el.tag == qn(W_NS, "tbl")
        and "Objective" in p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0])
        and "System Module" in p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0])
    )
    t6_rows = table6.findall(f"./{qn(W_NS, 'tr')}")
    assert len(t6_rows) == 5, f"Expected 5 rows in Table 6, found {len(t6_rows)}"
    for row, (label_bold, body_txt) in zip(t6_rows[1:], TABLE6_OBJECTIVES):
        cell0 = row.findall(f"./{qn(W_NS, 'tc')}")[0]
        p = cell0.find(qn(W_NS, "p"))
        assert p is not None
        first_r = p.find(qn(W_NS, "r"))
        rpr_tpl = first_r.find(qn(W_NS, "rPr")) if first_r is not None else None
        replace_paragraph_with_runs(
            p,
            [
                make_run(label_bold, rpr_template=rpr_tpl, bold=True),
                make_run(body_txt, rpr_template=rpr_tpl, bold=False),
            ],
        )
    print("Updated Chapter 3 Table 6 Objectives (4 rows synced)")

    # -------------------------------------------------------------------------
    # STEP 2: Add Live PAGEREF Cross-References in Statement of the Problem
    # -------------------------------------------------------------------------
    sop_p2 = next(
        el
        for el in children
        if el.tag == qn(W_NS, "p")
        and p_text(el).startswith("Inside the workshop, owners and production staff lack unified scheduling")
    )
    sop_p3 = next(
        el
        for el in children
        if el.tag == qn(W_NS, "p")
        and p_text(el).startswith("Accordingly, this capstone project seeks to design, develop, and verify")
    )

    last_r_p2 = sop_p2.findall(qn(W_NS, "r"))[-1]
    rpr_p2 = last_r_p2.find(qn(W_NS, "rPr"))
    sop_p2.append(
        make_run(
            " This existing manual workflow and its operational bottlenecks are illustrated in the Current Business Process Diagram (See Appendix F, page ",
            rpr_template=rpr_p2,
        )
    )
    for r in make_pageref_runs("_RefAppF", "123", rpr_template=rpr_p2):
        sop_p2.append(r)
    sop_p2.append(make_run(").", rpr_template=rpr_p2))

    last_r_p3 = sop_p3.findall(qn(W_NS, "r"))[-1]
    rpr_p3 = last_r_p3.find(qn(W_NS, "rPr"))
    sop_p3.append(
        make_run(
            " The streamlined end-to-end operational workflow of the proposed platform is presented in the Proposed Business Process Diagram (See Figure 4, page ",
            rpr_template=rpr_p3,
        )
    )
    for r in make_pageref_runs("_RefFig04", "71", rpr_template=rpr_p3):
        sop_p3.append(r)
    sop_p3.append(make_run(").", rpr_template=rpr_p3))
    print("Added live PAGEREF cross-references to Statement of the Problem paragraphs 2 & 3")

    # -------------------------------------------------------------------------
    # STEP 3: Shift Existing Bookmarks & Figures 4..41 -> 5..42, Insert Figure 4
    # -------------------------------------------------------------------------
    # 3A. Shift existing _RefFig04.._RefFig41 -> _RefFig05.._RefFig42 (descending!)
    for n in range(41, 3, -1):
        old_name = f"_RefFig{n:02d}"
        new_name = f"_RefFig{n + 1:02d}"
        for bm in doc.iter(qn(W_NS, "bookmarkStart")):
            if bm.get(qn(W_NS, "name")) == old_name:
                bm.set(qn(W_NS, "name"), new_name)

    # 3B. Increment Figure 4..41 -> 5..42 in Chapter 3 from Project Design through Literature Cited
    proj_design_idx = next(i for i, el in enumerate(children) if el.tag == qn(W_NS, "p") and p_text(el) == "Project Design")
    lit_cited_idx = next(i for i, el in enumerate(children) if el.tag == qn(W_NS, "p") and p_text(el) == "LITERATURE CITED")
    fig_updates = 0
    for el in children[proj_design_idx:lit_cited_idx]:
        if el.tag == qn(W_NS, "p"):
            fig_updates += increment_figure_numbers_in_paragraph(el)
    print(f"Shifted Chapter 3 Figure 4..41 -> 5..42 across {fig_updates} text runs")

    # Grab clean templates BEFORE insertion
    ui_design_idx = next(i for i, el in enumerate(children) if el.tag == qn(W_NS, "p") and p_text(el) == "User Interface Design")
    tpl_heading2 = children[ui_design_idx]
    tpl_body_p = children[ui_design_idx + 3]  # "The user interface of PressQueue..."
    tpl_img_p = next(
        el
        for el in children[ui_design_idx : ui_design_idx + 12]
        if el.tag == qn(W_NS, "p") and el.findall(f".//{qn(A_NS, 'blip')}")
    )
    tpl_caption_p = next(
        el
        for el in children[ui_design_idx : ui_design_idx + 14]
        if el.tag == qn(W_NS, "p") and p_text(el).startswith("Figure 5.")
    )

    # Build new Proposed Business Process subsection (Heading2 + intro + Figure 4 image + caption + spacing)
    toc_pbp_bm = "_TocProposedBP"
    pbp_heading = build_bookmarked_paragraph(
        tpl_heading2,
        "Proposed Business Process",
        bookmark_id=alloc_bm_id(),
        bookmark_name=toc_pbp_bm,
    )
    pbp_intro = build_bookmarked_paragraph(
        tpl_body_p,
        "Figure 4 illustrates the proposed end-to-end operational workflow of PressQueue across customers, the multi-tenant platform, printing shop owners, and production staff. Beginning with approved-shop discovery and live workload visibility, the workflow coordinates itemized quoting, atomic Bill of Materials stock reservation, flexible upfront payment proof verification, prepress file and Cover-Only intake inspection, specification locking, multi-printer browser print dispatch, decoupled paper and ink spoilage logging, split item-level pickup with balance settlement, standardized reporting, and scheduled post-completion file cleanup.",
    )
    pbp_img_p = build_image_paragraph(
        tpl_img_p,
        rel_id=pbp_rid,
        doc_pr_id=next_doc_pr_id,
        name="Figure 4",
        descr="Figure 4. Proposed Business Process Diagram",
        cx_emu=PBP_WIDTH_EMU,
        cy_emu=pbp_cy_emu,
    )
    next_doc_pr_id += 10
    pbp_caption = build_bookmarked_paragraph(
        tpl_caption_p,
        "Figure 4. Proposed Business Process Diagram",
        bookmark_id=alloc_bm_id(),
        bookmark_name="_RefFig04",
    )
    pbp_spacer = copy.deepcopy(children[ui_design_idx - 1])  # preserves existing blank spacer style

    # Insert Proposed Business Process directly before User Interface Design
    insert_pos_pbp = list(body).index(tpl_heading2)
    for offset, node in enumerate([pbp_heading, copy.deepcopy(pbp_spacer), pbp_intro, pbp_img_p, pbp_caption, pbp_spacer]):
        body.insert(insert_pos_pbp + offset, node)
    print("Inserted Chapter 3 'Proposed Business Process' subsection with Figure 4")

    # 3C. Update LIST OF FIGURES table (renumber 4..41 -> 5..42, insert row 4, wire live PAGEREF)
    lof_tbl = next(
        el
        for el in list(body)
        if el.tag == qn(W_NS, "tbl")
        and p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0]).startswith("Figure")
        and "Title" in p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0])
    )
    lof_rows = lof_tbl.findall(f"./{qn(W_NS, 'tr')}")
    assert len(lof_rows) == 42, f"Expected 42 rows (header + 41 figures) in LIST OF FIGURES, found {len(lof_rows)}"

    # Update rows 1..3 Page cells to live PAGEREF _RefFig01..03
    for idx in range(1, 4):
        tcs = lof_rows[idx].findall(f"./{qn(W_NS, 'tc')}")
        cached = p_text(tcs[2]) or str(idx * 20)
        set_table_cell_pageref(tcs[2], f"_RefFig{idx:02d}", cached)

    # Shift existing rows 4..41 -> 5..42 and wire live PAGEREF _RefFig05..42
    for idx in range(4, 42):
        tcs = lof_rows[idx].findall(f"./{qn(W_NS, 'tc')}")
        new_num = idx + 1
        old_page = p_text(tcs[2])
        cached = str(int(old_page) + 1) if old_page.isdigit() else old_page
        set_table_cell_text(tcs[0], str(new_num))
        set_table_cell_pageref(tcs[2], f"_RefFig{new_num:02d}", cached)

    # Insert new Row 4 (Proposed Business Process Diagram) directly before former Row 4 (now Figure 5)
    new_lof_row = copy.deepcopy(lof_rows[4])
    new_lof_tcs = new_lof_row.findall(f"./{qn(W_NS, 'tc')}")
    set_table_cell_text(new_lof_tcs[0], "4")
    set_table_cell_text(new_lof_tcs[1], "Proposed Business Process Diagram")
    set_table_cell_pageref(new_lof_tcs[2], "_RefFig04", "71")
    lof_tbl.insert(list(lof_tbl).index(lof_rows[4]), new_lof_row)
    print("Updated LIST OF FIGURES (42 figures with live PAGEREF _RefFig01..42)")

    # -------------------------------------------------------------------------
    # STEP 4: Shift Appendices F..J -> G..K, Insert Appendix F (Current Business Process)
    # -------------------------------------------------------------------------
    # 4A. Shift bookmarks _RefAppF.._RefAppJ -> _RefAppG.._RefAppK (descending!)
    for old_ch, new_ch in [("J", "K"), ("I", "J"), ("H", "I"), ("G", "H"), ("F", "G")]:
        old_bm = f"_RefApp{old_ch}"
        new_bm = f"_RefApp{new_ch}"
        for bm in doc.iter(qn(W_NS, "bookmarkStart")):
            if bm.get(qn(W_NS, "name")) == old_bm:
                bm.set(qn(W_NS, "name"), new_bm)

    # 4B. Shift Appendix F..I headings & body text mentions (Chapter 3 + Appendix body)
    app_shifted = 0
    for el in list(body):
        if el.tag == qn(W_NS, "sdt"):
            continue  # TOC handled explicitly below
        if el.tag == qn(W_NS, "tbl") and el is lof_tbl:
            continue
        txt = p_text(el)
        if re.search(r"\bAppendix [F-J]\b", txt):
            for t_el in el.findall(f".//{qn(W_NS, 't')}"):
                if t_el.text and re.search(r"\bAppendix [F-J]\b", t_el.text):
                    t_el.text = shift_appendix_letters_in_text(t_el.text)
                    app_shifted += 1
    print(f"Shifted Appendix F..J -> G..K across {app_shifted} body text runs")

    # 4C. Insert Appendix F. Current Business Process Diagram right before Appendix G (Smoke Testing)
    app_g_heading = next(
        el
        for el in list(body)
        if el.tag == qn(W_NS, "p") and p_text(el) == "Appendix G. Test Cases for Smoke Testing"
    )
    cbp_heading = build_bookmarked_paragraph(
        app_g_heading,
        "Appendix F. Current Business Process Diagram",
        bookmark_id=alloc_bm_id(),
        bookmark_name="_RefAppF",
    )
    # Remove any copied <w:lastRenderedPageBreak/> inside cloned runs
    for lrpb in list(cbp_heading.findall(f".//{qn(W_NS, 'lastRenderedPageBreak')}")):
        parent = next((el for el in cbp_heading.iter() if lrpb in list(el)), None)
        if parent is not None:
            parent.remove(lrpb)

    cbp_intro = build_bookmarked_paragraph(
        tpl_body_p,
        "This diagram illustrates the existing manual business process of independent printing and binding shops across customers, shop owners or counter staff, and production staff. It traces the recurring operational bottlenecks described in Chapter 1, including the absence of live queue visibility, manual price estimation, uncoordinated flat job tickets, desktop file downloads, unlogged quality-assurance reprints, and manual stock and report compilation.",
    )
    cbp_img_p = build_image_paragraph(
        tpl_img_p,
        rel_id=cbp_rid,
        doc_pr_id=next_doc_pr_id,
        name="Appendix F",
        descr="Appendix F. Current Business Process Diagram",
        cx_emu=CBP_WIDTH_EMU,
        cy_emu=cbp_cy_emu,
    )
    next_doc_pr_id += 10
    cbp_pb = make_page_break_paragraph()

    insert_pos_cbp = list(body).index(app_g_heading)
    for offset, node in enumerate([cbp_heading, cbp_intro, cbp_img_p, cbp_pb]):
        body.insert(insert_pos_cbp + offset, node)
    print("Inserted 'Appendix F. Current Business Process Diagram' before Appendix G")

    # 4D. Update LIST OF APPENDICES table (shift F..J -> G..K, insert F, wire live PAGEREF)
    loa_tbl = next(
        el
        for el in list(body)
        if el.tag == qn(W_NS, "tbl")
        and p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0]).startswith("Appendix")
        and "Title" in p_text(el.findall(f"./{qn(W_NS, 'tr')}")[0])
    )
    loa_rows = loa_tbl.findall(f"./{qn(W_NS, 'tr')}")
    assert len(loa_rows) == 11, f"Expected 11 rows (header + A..J) in LIST OF APPENDICES, found {len(loa_rows)}"

    # Wire A..E Page cells to live PAGEREF _RefAppA..E
    for idx, letter in enumerate(["A", "B", "C", "D", "E"], start=1):
        tcs = loa_rows[idx].findall(f"./{qn(W_NS, 'tc')}")
        cached = p_text(tcs[2])
        set_table_cell_pageref(tcs[2], f"_RefApp{letter}", cached)

    # Shift F..J -> G..K and wire live PAGEREF _RefAppG..K
    for idx, new_letter in enumerate(["G", "H", "I", "J", "K"], start=6):
        tcs = loa_rows[idx].findall(f"./{qn(W_NS, 'tc')}")
        old_page = p_text(tcs[2])
        cached = str(int(old_page) + 2) if old_page.isdigit() else old_page
        set_table_cell_text(tcs[0], new_letter)
        set_table_cell_pageref(tcs[2], f"_RefApp{new_letter}", cached)

    # Insert new Row 6 (F: Current Business Process Diagram) directly before former Row 6 (now Appendix G)
    new_loa_row = copy.deepcopy(loa_rows[6])
    new_loa_tcs = new_loa_row.findall(f"./{qn(W_NS, 'tc')}")
    set_table_cell_text(new_loa_tcs[0], "F")
    set_table_cell_text(new_loa_tcs[1], "Current Business Process Diagram")
    set_table_cell_pageref(new_loa_tcs[2], "_RefAppF", "123")
    loa_tbl.insert(list(loa_tbl).index(loa_rows[6]), new_loa_row)
    print("Updated LIST OF APPENDICES (Appendices A..K with live PAGEREF _RefAppA..K)")

    # -------------------------------------------------------------------------
    # STEP 5: Update TABLE OF CONTENTS (Proposed Business Process + Appendices F..K)
    # -------------------------------------------------------------------------
    toc_sdt = next(el for el in list(body) if el.tag == qn(W_NS, "sdt") and "Project Design" in p_text(el))
    toc_content = toc_sdt.find(qn(W_NS, "sdtContent"))
    assert toc_content is not None

    toc_paras = list(toc_content)
    # 5A. Insert "Proposed Business Process" right before "User Interface Design"
    toc_ui_p = next(p for p in toc_paras if p.tag == qn(W_NS, "p") and p_text(p).startswith("User Interface Design"))
    toc_pbp_p = copy.deepcopy(toc_ui_p)
    update_toc_entry_hyperlink(toc_pbp_p, "Proposed Business Process", toc_pbp_bm, "70")
    update_toc_entry_hyperlink(toc_ui_p, "User Interface Design", "_Toc246378250", "71")
    toc_content.insert(list(toc_content).index(toc_ui_p), toc_pbp_p)

    # 5B. Shift Appendix F..J -> G..K in TOC, then insert Appendix F before Appendix G
    app_toc_updates = [
        ("Appendix J.", "Appendix K. Curriculum Vitae", "_RefAppK", "159"),
        ("Appendix I.", "Appendix J. Task Allocation Matrix", "_RefAppJ", "150"),
        ("Appendix H.", "Appendix I. Regression Test Records", "_RefAppI", "147"),
        ("Appendix G.", "Appendix H. Test Cases for Functional Testing", "_RefAppH", "129"),
        ("Appendix F.", "Appendix G. Test Cases for Smoke Testing", "_RefAppG", "124"),
    ]
    toc_app_g_p = None
    for prefix, new_label, new_anchor, cached_pg in app_toc_updates:
        target_p = next(p for p in list(toc_content) if p.tag == qn(W_NS, "p") and p_text(p).startswith(prefix))
        update_toc_entry_hyperlink(target_p, new_label, new_anchor, cached_pg)
        if prefix == "Appendix F.":
            toc_app_g_p = target_p

    assert toc_app_g_p is not None
    toc_app_f_p = copy.deepcopy(toc_app_g_p)
    update_toc_entry_hyperlink(toc_app_f_p, "Appendix F. Current Business Process Diagram", "_RefAppF", "123")
    toc_content.insert(list(toc_content).index(toc_app_g_p), toc_app_f_p)

    # Strip any w:dirty="true" across the entire document to prevent Word's pre-pagination page=1 bug
    for fc in doc.iter(qn(W_NS, "fldChar")):
        if qn(W_NS, "dirty") in fc.attrib:
            del fc.attrib[qn(W_NS, "dirty")]
    print("Updated TABLE OF CONTENTS (added Proposed Business Process & Appendix F, shifted G..K, 0 dirty flags)")

    # Serialize word/document.xml preserving exact original <w:document ...> root tag & mc:Ignorable namespaces
    orig_doc_open_tag = register_all_namespaces(orig_doc_xml, "w:document")
    ser_doc = ET.tostring(doc, encoding="unicode")
    ser_doc = re.sub(r"^<w:document[^>]*>", orig_doc_open_tag, ser_doc, count=1)
    files["word/document.xml"] = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + ser_doc
    ).encode("utf-8")

    # Serialize word/_rels/document.xml.rels preserving default Relationships namespace
    ET.register_namespace("", REL_NS)
    ser_rels = ET.tostring(rels, encoding="unicode")
    files["word/_rels/document.xml.rels"] = (
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + ser_rels
    ).encode("utf-8")

    # NOTE: word/settings.xml is intentionally left byte-for-byte untouched (NO updateFields)
    # to prevent Microsoft Word's pre-pagination 'all pages = 1' bug on initial open.

    tmp_path = TARGET_DOCX.with_suffix(".docx.tmp")
    with zipfile.ZipFile(tmp_path, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in files.items():
            if name in zip_infos:
                zout.writestr(copy.copy(zip_infos[name]), data)
            else:
                zout.writestr(name, data)
    os.replace(tmp_path, TARGET_DOCX)

    assert sha256_file(SOURCE_DOCX) == orig_sha, "Source file SHA-256 changed!"
    print(f"Wrote {TARGET_DOCX} ({TARGET_DOCX.stat().st_size / (1024 * 1024):.2f} MB) | Original SHA-256 intact")


if __name__ == "__main__":
    main()
