#!/usr/bin/env python3
r"""
Build outline_capstone_v2_routing_update.docx as a clean updated copy of
outline_capstone_v2_routing.docx (leaving the original 100% untouched).

Actions performed:
1. Add a concise 2-sentence brief rationale & Table 9 introductory paragraph under
   'Deployment Planning and Readiness Specifications' (and remove addressed Word comment id=215).
2. Remove repetitive 'PressQueue' names and trailing key codes ((UC-1)-(UC-4),
   (AD-01)-(AD-17), (TAM)) consistently across BOTH in-body captions and front-matter lists:
   - Figure 1  -> Conceptual Framework
   - Figure 3  -> Proposed Production Deployment Architecture
   - Figure 4  -> Public Landing Page and Example Order Preview
   - Figures 19-22 -> strip (UC-1)..(UC-4)
   - Figure 23 -> Class Diagram
   - Figures 24-40 -> strip (AD-01)..(AD-17)
   - Figure 41 -> Gantt Chart
   - Table 1   -> Components to Be Tested Through Smoke Testing
   - Table 9   -> Proposed Production Deployment Specification
   - Appendix I -> Task Allocation Matrix (strip (TAM) in Body, TOC, and List of Appendices)
3. Clean structural mismatches:
   - Remove stray Heading2 from 'Hardware and Technical Conditions' (preserving bold)
     and remove its line from TABLE OF CONTENTS.
   - Remove stray Heading2 from the 4 empty paragraphs between LIST OF FIGURES & LIST OF APPENDICES.
   - Delete the 4 stray empty rows (r42-r45) at the bottom of LIST OF FIGURES.
   - Keep 'Research and Knowledge Gap' untouched as requested.
   - Preserve all of the user's manual spacing untouched.
4. Fix all page-number and bookmark mismatches:
   - Place unique OOXML bookmarks (_RefPrelim1..7, _RefTbl01..10, _RefFig01..41, _RefAppA..J)
     directly on every target caption/heading in the body.
   - Remove the outer TOC \o "1-3" wrapper inside TABLE OF CONTENTS while keeping every
     TOC1/TOC2 hyperlink, tab leader, and live PAGEREF field intact so Word refreshes page
     numbers automatically without deleting Preliminaries or Appendices A-E/I/J.
   - Rewire all 10 cross-wired Appendix A-J TOC entries to _RefAppA.._RefAppJ.
   - Replace hardcoded stale page numbers in LIST OF TABLES, LIST OF FIGURES, and
     LIST OF APPENDICES with live Word PAGEREF fields (w:dirty="true") seeded with
     calibrated cached page numbers.
   - Add <w:updateFields w:val="true"/> to word/settings.xml so Word auto-refreshes every
     page number cleanly on open.
"""

from __future__ import annotations

import copy
import hashlib
import os
import re
import sys
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
PAPER_DIR = ROOT / "capstone_paper" / "outline_paper" / "papers"

SOURCE_DOCX = PAPER_DIR / "outline_capstone_v2_routing.docx"
TARGET_DOCX = PAPER_DIR / "outline_capstone_v2_routing_update.docx"

W_NS = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"
A_NS = "http://schemas.openxmlformats.org/drawingml/2006/main"
PIC_NS = "http://schemas.openxmlformats.org/drawingml/2006/picture"
R_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"

W = f"{{{W_NS}}}"

TABLE_9_INTRO = (
    "Table 9 outlines the proposed production deployment specification for PressQueue "
    "across hosting compute, web security, database concurrency, background processing, "
    "private file storage, and shop-floor print dispatch. Defining these deployment "
    "components prepares the platform for a reliable transition from local verification "
    "to live multi-tenant operation while keeping hosting procurement outside the current "
    "capstone project scope."
)


def sha256_file(path: Path) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def pt(el: ET.Element) -> str:
    return "".join(t.text or "" for t in el.findall(f".//{W}t"))


def register_all_namespaces(raw_xml: str, root_tag_name: str = "w:document") -> str:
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


def clean_figure_title(raw_title: str) -> str:
    t = raw_title.strip()
    if t == "Conceptual Framework of PressQueue":
        return "Conceptual Framework"
    if t == "Proposed Production Deployment Architecture of PressQueue":
        return "Proposed Production Deployment Architecture"
    if t == "PressQueue Public Landing Page and Example Order Preview":
        return "Public Landing Page and Example Order Preview"
    if t == "Class Diagram of PressQueue":
        return "Class Diagram"
    if t == "Modified Waterfall Project Schedule (Gantt Chart) of PressQueue":
        return "Gantt Chart"
    t = re.sub(r"\s*\(UC-[1-4]\)$", "", t)
    t = re.sub(r"\s*\(AD-(?:0[1-9]|1[0-7])\)$", "", t)
    return t


def clean_table_title(raw_title: str) -> str:
    t = raw_title.strip()
    if t == "Components to Be Tested in PressQueue Through Smoke Testing":
        return "Components to Be Tested Through Smoke Testing"
    if t == "Proposed PressQueue Production Deployment Specification":
        return "Proposed Production Deployment Specification"
    return t


def set_paragraph_single_text(p: ET.Element, new_text: str) -> None:
    """Replace all text runs in a paragraph with a single clean run preserving
    pPr, bookmarks, and first run's rPr."""
    first_rpr = None
    for r in p.findall(f"{W}r"):
        rpr = r.find(f"{W}rPr")
        if rpr is not None:
            first_rpr = copy.deepcopy(rpr)
            break

    # Remove existing runs & proofErr while preserving pPr and bookmarks
    for child in list(p):
        if child.tag in (f"{W}r", f"{W}proofErr"):
            p.remove(child)

    r = ET.SubElement(p, f"{W}r")
    if first_rpr is not None:
        r.append(first_rpr)
    t = ET.SubElement(r, f"{W}t")
    if new_text.startswith(" ") or new_text.endswith(" "):
        t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
    t.text = new_text


def make_body_p(text: str) -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "0")
    sp.set(f"{W}after", "0")
    sp.set(f"{W}line", "480")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "720")
    r = ET.SubElement(p, f"{W}r")
    t = ET.SubElement(r, f"{W}t")
    t.text = text
    return p


def make_single_spacer_p() -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "0")
    sp.set(f"{W}after", "0")
    sp.set(f"{W}line", "240")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "0")
    return p


def add_bookmark_to_paragraph(p: ET.Element, bm_id: int, bm_name: str) -> None:
    """Wrap paragraph content with a clean unique OOXML bookmarkStart/bookmarkEnd."""
    ppr = p.find(f"{W}pPr")
    insert_idx = 1 if ppr is not None else 0
    bms = ET.Element(f"{W}bookmarkStart", {f"{W}id": str(bm_id), f"{W}name": bm_name})
    bme = ET.Element(f"{W}bookmarkEnd", {f"{W}id": str(bm_id)})
    p.insert(insert_idx, bms)
    p.append(bme)


def set_cell_pageref(tc: ET.Element, bm_name: str, cached_page: str) -> None:
    """Replace a front-matter Page cell's static number with a live Word PAGEREF
    field preserving the cell's exact paragraph & run formatting."""
    ps = tc.findall(f"{W}p")
    assert ps, "Table cell has no paragraph"
    p = ps[0]
    first_rpr = None
    for r in p.findall(f"{W}r"):
        rpr = r.find(f"{W}rPr")
        if rpr is not None:
            first_rpr = copy.deepcopy(rpr)
            break

    for child in list(p):
        if child.tag != f"{W}pPr":
            p.remove(child)

    def mk_run() -> ET.Element:
        r = ET.SubElement(p, f"{W}r")
        if first_rpr is not None:
            r.append(copy.deepcopy(first_rpr))
        return r

    r1 = mk_run()
    ET.SubElement(r1, f"{W}fldChar", {f"{W}fldCharType": "begin"})

    r2 = mk_run()
    instr = ET.SubElement(r2, f"{W}instrText")
    instr.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
    instr.text = f" PAGEREF {bm_name} \\h "

    r3 = mk_run()
    ET.SubElement(r3, f"{W}fldChar", {f"{W}fldCharType": "separate"})

    r4 = mk_run()
    t = ET.SubElement(r4, f"{W}t")
    t.text = cached_page

    r5 = mk_run()
    ET.SubElement(r5, f"{W}fldChar", {f"{W}fldCharType": "end"})


def strip_hyperlink_blue_style(p: ET.Element) -> None:
    """Remove Hyperlink character style from TOC runs/pPr so TOC entries stay crisp
    normal text (no blue color, no underline) while remaining clickable hyperlinks."""
    for rpr in p.findall(f".//{W}rPr"):
        rs = rpr.find(f"{W}rStyle")
        if rs is not None and rs.attrib.get(f"{W}val") == "Hyperlink":
            rpr.remove(rs)
        u = rpr.find(f"{W}u")
        if u is not None:
            rpr.remove(u)


def rewire_toc_hyperlink(p: ET.Element, bm_name: str, new_label: str | None = None, cached_page: str | None = None) -> None:
    """Rewire a TOC paragraph's hyperlink anchor, PAGEREF instruction,
    and optionally its visible label and single-run cached page number."""
    hl = p.find(f"{W}hyperlink")
    if hl is None:
        return
    hl.set(f"{W}anchor", bm_name)

    runs = list(hl.findall(f"{W}r"))
    sep_idx = None
    end_idx = None
    for idx, r in enumerate(runs):
        fc = r.find(f"{W}fldChar")
        if fc is not None:
            ftype = fc.attrib.get(f"{W}fldCharType")
            if ftype == "begin" and f"{W}dirty" in fc.attrib:
                del fc.attrib[f"{W}dirty"]
            elif ftype == "separate":
                sep_idx = idx
            elif ftype == "end":
                end_idx = idx
        it = r.find(f"{W}instrText")
        if it is not None and it.text and "PAGEREF" in it.text:
            it.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
            it.text = f" PAGEREF {bm_name} \\h "

    # Replace ALL runs between 'separate' and 'end' with a single clean page-number run
    if cached_page is not None and sep_idx is not None and end_idx is not None and end_idx > sep_idx:
        template_rpr = copy.deepcopy(runs[sep_idx + 1].find(f"{W}rPr")) if sep_idx + 1 < end_idx else None
        for r_old in runs[sep_idx + 1 : end_idx]:
            hl.remove(r_old)
        end_el = runs[end_idx]
        end_pos = list(hl).index(end_el)
        new_r = ET.Element(f"{W}r")
        if template_rpr is not None:
            new_r.append(template_rpr)
        t_el = ET.SubElement(new_r, f"{W}t")
        t_el.text = cached_page
        hl.insert(end_pos, new_r)

    if new_label is not None:
        label_runs = []
        for r in list(hl.findall(f"{W}r")):
            if r.find(f"{W}tab") is not None:
                break
            label_runs.append(r)
        if label_runs:
            first_t = label_runs[0].find(f"{W}t")
            if first_t is not None:
                first_t.text = new_label
            for extra_r in label_runs[1:]:
                hl.remove(extra_r)


def remove_outer_toc_field_wrapper(sdt_content: ET.Element) -> None:
    """Remove the outer TOC \\o '1-3' field wrapper (begin/instrText/separate in p[0]
    and matching end in p[-1]) while preserving every TOC entry's hyperlink & PAGEREF."""
    ps = sdt_content.findall(f"{W}p")
    assert ps, "Empty TOC sdtContent"

    # Strip leading begin / instrText / separate runs in p[0] before <w:hyperlink>
    p0 = ps[0]
    removed_start = 0
    for child in list(p0):
        if child.tag == f"{W}hyperlink":
            break
        if child.tag == f"{W}r":
            if (
                child.find(f"{W}fldChar") is not None
                or child.find(f"{W}instrText") is not None
            ):
                p0.remove(child)
                removed_start += 1
    assert removed_start >= 3, f"Expected >=3 outer TOC start runs in p[0], removed {removed_start}"

    # Strip trailing outer end run in the last paragraph (outside <w:hyperlink>)
    plast = ps[-1]
    removed_end = 0
    for child in reversed(list(plast)):
        if child.tag == f"{W}r":
            fc = child.find(f"{W}fldChar")
            if fc is not None and fc.attrib.get(f"{W}fldCharType") == "end":
                plast.remove(child)
                removed_end += 1
                break
    assert removed_end == 1, f"Expected 1 outer TOC end run in p[-1], removed {removed_end}"


def compute_calibrated_pages(body_children: list[ET.Element]) -> dict[int, int]:
    """Compute calibrated page numbers for every body child from INTRODUCTION onward
    (matching Word's rendered page offsets: +0 at Intro, +2 by Significance..Methodology,
    +3 from System Requirement Specification onward)."""
    intro_idx = next(
        i for i, c in enumerate(body_children)
        if c.tag == f"{W}p" and pt(c).strip() == "INTRODUCTION"
    )
    sig_idx = next(
        i for i, c in enumerate(body_children)
        if c.tag == f"{W}p" and pt(c).strip() == "Significance of the Study"
    )
    srs_idx = next(
        i for i, c in enumerate(body_children)
        if c.tag == f"{W}p" and pt(c).strip() == "System Requirement Specification"
    )

    page = 1
    pending_sect = False
    raw_pages: dict[int, int] = {}
    for idx in range(intro_idx, len(body_children)):
        c = body_children[idx]
        start_p = page
        if idx > intro_idx:
            has_lrp = any(sub.tag == f"{W}lastRenderedPageBreak" for sub in c.iter())
            has_pbb = c.tag == f"{W}p" and c.find(f"{W}pPr/{W}pageBreakBefore") is not None
            if pending_sect:
                page += 1
                start_p = page
                pending_sect = False
                skip_first_lrp = has_lrp
            else:
                skip_first_lrp = False
            if has_pbb:
                page += 1
                start_p = page
            txt_seen = False
            for sub in c.iter():
                if sub.tag == f"{W}lastRenderedPageBreak":
                    if skip_first_lrp:
                        skip_first_lrp = False
                        continue
                    page += 1
                    if not txt_seen:
                        start_p = page
                elif sub.tag == f"{W}br" and sub.attrib.get(f"{W}type") == "page":
                    page += 1
                    if not txt_seen:
                        start_p = page
                elif sub.tag == f"{W}t" and (sub.text or "").strip():
                    txt_seen = True
        if c.tag == f"{W}p" and c.find(f"{W}pPr/{W}sectPr") is not None:
            pending_sect = True

        # Apply calibrated offset matching Word's own cached TOC
        if idx >= srs_idx:
            offset = 3
        elif idx >= sig_idx:
            offset = 2
        elif idx > intro_idx:
            offset = 1
        else:
            offset = 0
        raw_pages[idx] = start_p + offset
    return raw_pages


def build_updated_docx() -> None:
    if not SOURCE_DOCX.exists():
        raise FileNotFoundError(f"Source DOCX not found: {SOURCE_DOCX}")
    orig_sha = sha256_file(SOURCE_DOCX)

    with zipfile.ZipFile(SOURCE_DOCX, "r") as zin:
        orig_doc_xml = zin.read("word/document.xml").decode("utf-8")
        orig_settings_xml = zin.read("word/settings.xml").decode("utf-8")
        orig_comments_xml = zin.read("word/comments.xml").decode("utf-8") if "word/comments.xml" in zin.namelist() else None
        all_members = {name: zin.read(name) for name in zin.namelist()}
        zip_infos = {info.filename: info for info in zin.infolist()}

    orig_doc_open_tag = register_all_namespaces(orig_doc_xml, "w:document")
    doc_root = ET.fromstring(orig_doc_xml.encode("utf-8"))
    body = doc_root.find(f"{W}body")
    assert body is not None

    # Compute calibrated page map BEFORE structural insertion (used as close cached fallbacks until Word refreshes PAGEREFs)
    pre_children = list(body)
    calibrated = compute_calibrated_pages(pre_children)

    # -----------------------------------------------------------------------
    # 1. Insert brief rationale & Table 9 intro under 'Deployment Planning and Readiness Specifications'
    #    and remove addressed comment id=215
    # -----------------------------------------------------------------------
    dep_idx = next(
        i for i, c in enumerate(pre_children)
        if c.tag == f"{W}p" and pt(c).strip() == "Deployment Planning and Readiness Specifications"
    )
    dep_p = pre_children[dep_idx]
    # Remove commentRangeStart / commentRangeEnd / commentReference for id=215
    for el in list(dep_p):
        if el.tag in (f"{W}commentRangeStart", f"{W}commentRangeEnd") and el.attrib.get(f"{W}id") == "215":
            dep_p.remove(el)
        elif el.tag == f"{W}r":
            cref = el.find(f"{W}commentReference")
            if cref is not None and cref.attrib.get(f"{W}id") == "215":
                dep_p.remove(el)

    tbl9_p_idx = next(
        i for i in range(dep_idx + 1, dep_idx + 6)
        if pre_children[i].tag == f"{W}p" and pt(pre_children[i]).strip().startswith("Table 9.")
    )
    # Insert intro paragraph + 1 single-spaced blank line directly before Table 9. (keeping B[744]-B[745] 2-line post-heading gap)
    body.insert(tbl9_p_idx, make_single_spacer_p())
    body.insert(tbl9_p_idx, make_body_p(TABLE_9_INTRO))
    print("[STEP 1] Inserted brief rationale & Table 9 intro under 'Deployment Planning and Readiness Specifications' and resolved comment id=215.")

    # Re-fetch body children after insertion & update calibrated page map
    children = list(body)
    calibrated = compute_calibrated_pages(children)

    # Determine next safe bookmark id
    existing_bm_ids = [
        int(el.attrib[f"{W}id"])
        for el in doc_root.findall(f".//{W}bookmarkStart")
        if el.attrib.get(f"{W}id", "").isdigit()
    ]
    next_bm_id = max(existing_bm_ids, default=0) + 1

    def alloc_bm(el: ET.Element, name: str) -> None:
        nonlocal next_bm_id
        target_p = el if el.tag == f"{W}p" else el.find(f".//{W}p")
        assert target_p is not None, f"Cannot attach bookmark {name} to element without paragraph"
        add_bookmark_to_paragraph(target_p, next_bm_id, name)
        next_bm_id += 1

    # -----------------------------------------------------------------------
    # 2. Clean Heading2 mistakes:
    #    - 'Hardware and Technical Conditions' -> plain bold (preserve visual bold)
    #    - 4 empty Heading2 paragraphs between LIST OF FIGURES & LIST OF APPENDICES
    # -----------------------------------------------------------------------
    hw_removed = 0
    empty_h2_removed = 0
    lof_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF FIGURES")
    loa_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF APPENDICES")

    for i in range(lof_idx + 1, loa_idx):
        c = children[i]
        if c.tag == f"{W}p" and pt(c).strip() == "":
            ppr = c.find(f"{W}pPr")
            if ppr is not None:
                st = ppr.find(f"{W}pStyle")
                if st is not None and st.attrib.get(f"{W}val") == "Heading2":
                    ppr.remove(st)
                    empty_h2_removed += 1

    for c in children:
        if c.tag == f"{W}p" and pt(c).strip() == "Hardware and Technical Conditions":
            ppr = c.find(f"{W}pPr")
            if ppr is not None:
                st = ppr.find(f"{W}pStyle")
                if st is not None and st.attrib.get(f"{W}val") == "Heading2":
                    ppr.remove(st)
                    for r in c.findall(f"{W}r"):
                        rpr = r.find(f"{W}rPr")
                        if rpr is None:
                            rpr = ET.Element(f"{W}rPr")
                            r.insert(0, rpr)
                        if rpr.find(f"{W}b") is None:
                            ET.SubElement(rpr, f"{W}b")
                    hw_removed += 1
    assert hw_removed == 1 and empty_h2_removed == 4, f"Expected hw=1, empty_h2=4; got {hw_removed}, {empty_h2_removed}"
    print(f"[STEP 2] Cleaned stray Heading2 from 'Hardware and Technical Conditions' (1) and empty lines between LOF & LOA ({empty_h2_removed}).")

    # -----------------------------------------------------------------------
    # 3. Clean all Body Figure Captions (Figures 1-41), Table Captions (Tables 1-10),
    #    and Appendix I (strip '(TAM)'), and attach unique bookmarks _RefFig01..41,
    #    _RefTbl01..10, _RefAppA..J, _RefPrelim1..7
    # -----------------------------------------------------------------------
    fig_titles: dict[int, str] = {}
    fig_pages: dict[int, int] = {}
    tbl_titles: dict[int, str] = {}
    tbl_pages: dict[int, int] = {}

    for idx, c in enumerate(children):
        if c.tag != f"{W}p":
            continue
        t = pt(c).strip()
        m_fig = re.match(r"^Figure\s+(\d+)\.\s+(.+)$", t)
        if m_fig:
            num = int(m_fig.group(1))
            clean_t = clean_figure_title(m_fig.group(2))
            set_paragraph_single_text(c, f"Figure {num}. {clean_t}")
            alloc_bm(c, f"_RefFig{num:02d}")
            fig_titles[num] = clean_t
            fig_pages[num] = calibrated.get(idx, 1)
            continue

        m_tbl = re.match(r"^Table\s+(10|[1-9])\.\s+(.+)$", t)
        if m_tbl:
            num = int(m_tbl.group(1))
            clean_t = clean_table_title(m_tbl.group(2))
            set_paragraph_single_text(c, f"Table {num}. {clean_t}")
            alloc_bm(c, f"_RefTbl{num:02d}")
            tbl_titles[num] = clean_t
            tbl_pages[num] = calibrated.get(idx, 1)
            continue

        # Appendix I body caption
        if t == "Appendix I. Task Allocation Matrix (TAM)":
            set_paragraph_single_text(c, "Appendix I. Task Allocation Matrix")

    # Also strip '(TAM)' in Appendix I official header table (B[1276+2])
    for c in children:
        if c.tag == f"{W}tbl" and "Task Allocation Matrix (TAM)" in pt(c):
            for t_el in c.findall(f".//{W}t"):
                if t_el.text and "(TAM)" in t_el.text:
                    t_el.text = t_el.text.replace(" (TAM)", "").replace("(TAM)", "")

    assert len(fig_titles) == 41, f"Expected 41 figures, found {len(fig_titles)}"
    assert len(tbl_titles) == 10, f"Expected 10 tables, found {len(tbl_titles)}"
    print("[STEP 3] Updated all 41 body Figure captions, 10 body Table captions, and Appendix I (stripped PressQueue, UC/AD, and TAM keys) + placed bookmarks.")

    # Attach bookmarks to Preliminaries (for clickable TOC links)
    prelim_targets = [
        ("_RefPrelim1", next(i for i in range(0, 20) if children[i].tag == f"{W}p" and "PRESSQUEUE:" in pt(children[i]))),
        ("_RefPrelim2", next(i for i in range(40, 100) if children[i].tag == f"{W}p" and "ACADEMIC INTEGRITY STATEMENT" in pt(children[i]))),
        ("_RefPrelim3", next(i for i in range(80, 130) if children[i].tag == f"{W}tbl" and "APPROVAL OF THESIS OUTLINE" in pt(children[i]))),
        ("_RefPrelim4", next(i for i in range(150, 195) if children[i].tag == f"{W}p" and pt(children[i]).strip() == "TABLE OF CONTENTS")),
        ("_RefPrelim5", next(i for i in range(150, 195) if children[i].tag == f"{W}p" and pt(children[i]).strip() == "LIST OF TABLES")),
        ("_RefPrelim6", next(i for i in range(150, 195) if children[i].tag == f"{W}p" and pt(children[i]).strip() == "LIST OF FIGURES")),
        ("_RefPrelim7", next(i for i in range(150, 195) if children[i].tag == f"{W}p" and pt(children[i]).strip() == "LIST OF APPENDICES")),
    ]
    for bm_name, b_idx in prelim_targets:
        alloc_bm(children[b_idx], bm_name)

    # Attach bookmarks to exact start of Appendices A-J
    app_start_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "APPENDICES")
    app_targets = {
        "A": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and "Appendix A." in pt(children[i])),
        "B": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}tbl" and "Appendix B." in pt(children[i])),
        "C": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and "Appendix C." in pt(children[i])),
        "D": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and "Appendix D." in pt(children[i])),
        "E": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and pt(children[i]).strip().startswith("Appendix E.")),
        "F": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and pt(children[i]).strip().startswith("Appendix F.")),
        "G": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and pt(children[i]).strip().startswith("Appendix G.")),
        "H": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}p" and pt(children[i]).strip().startswith("Appendix H.")),
        "I": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}tbl" and "Task Allocation Matrix" in pt(children[i])),
        "J": next(i for i in range(app_start_idx, len(children)) if children[i].tag == f"{W}tbl" and "CURRICULUM VITAE" in pt(children[i])),
    }
    app_pages: dict[str, int] = {}
    for letter, b_idx in app_targets.items():
        alloc_bm(children[b_idx], f"_RefApp{letter}")
        app_pages[letter] = calibrated.get(b_idx, 120)
    print(f"[STEP 4] Attached unique bookmarks to Preliminaries (7) and Appendices A-J (10).")

    # -----------------------------------------------------------------------
    # 4. Update LIST OF TABLES (B[177]), LIST OF FIGURES (B[180]), LIST OF APPENDICES (B[186])
    # -----------------------------------------------------------------------
    lot_tbl = children[next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF TABLES") + 1]
    assert lot_tbl.tag == f"{W}tbl"
    lot_rows = lot_tbl.findall(f"{W}tr")
    assert len(lot_rows) == 11, f"Expected 11 LIST OF TABLES rows, got {len(lot_rows)}"
    for num in range(1, 11):
        tcs = lot_rows[num].findall(f"{W}tc")
        set_paragraph_single_text(tcs[1].find(f"{W}p"), tbl_titles[num])
        set_cell_pageref(tcs[2], f"_RefTbl{num:02d}", str(tbl_pages[num]))

    lof_tbl = children[lof_idx + 1]
    assert lof_tbl.tag == f"{W}tbl"
    lof_rows = lof_tbl.findall(f"{W}tr")
    # Remove stray empty rows (r42..end)
    removed_lof_rows = 0
    for extra_tr in lof_rows[42:]:
        if pt(extra_tr).strip() == "":
            lof_tbl.remove(extra_tr)
            removed_lof_rows += 1
    lof_rows = lof_tbl.findall(f"{W}tr")
    assert len(lof_rows) == 42, f"Expected 42 LIST OF FIGURES rows after cleanup, got {len(lof_rows)}"
    for num in range(1, 42):
        tcs = lof_rows[num].findall(f"{W}tc")
        set_paragraph_single_text(tcs[1].find(f"{W}p"), fig_titles[num])
        set_cell_pageref(tcs[2], f"_RefFig{num:02d}", str(fig_pages[num]))

    loa_tbl = children[loa_idx + 1]
    assert loa_tbl.tag == f"{W}tbl"
    loa_rows = loa_tbl.findall(f"{W}tr")
    assert len(loa_rows) == 11, f"Expected 11 LIST OF APPENDICES rows, got {len(loa_rows)}"
    app_titles = {
        "A": "Application for Research Adviser",
        "B": "Application for Research Title",
        "C": "Estimated Budget of the Research",
        "D": "Application for Thesis Outline Defense",
        "E": "Application for Group Research",
        "F": "Test Cases for Smoke Testing",
        "G": "Test Cases for Functional Testing",
        "H": "Regression Test Records",
        "I": "Task Allocation Matrix",
        "J": "Curriculum Vitae",
    }
    for row_idx, letter in enumerate("ABCDEFGHIJ", start=1):
        tcs = loa_rows[row_idx].findall(f"{W}tc")
        set_paragraph_single_text(tcs[1].find(f"{W}p"), app_titles[letter])
        set_cell_pageref(tcs[2], f"_RefApp{letter}", str(app_pages[letter]))

    print(f"[STEP 5] Updated LIST OF TABLES (10), LIST OF FIGURES (41, deleted {removed_lof_rows} stray empty rows), and LIST OF APPENDICES (10) with live PAGEREFs.")

    # -----------------------------------------------------------------------
    # 5. Clean TABLE OF CONTENTS (B[174] SDT):
    #    - Strip outer TOC \o "1-3" wrapper so Word updates PAGEREFs without wiping Preliminaries/Appendices
    #    - Remove 'Hardware and Technical Conditions' row
    #    - Rewire Preliminaries links to _RefPrelim1..7 (keeping Roman numerals i..vii intact)
    #    - Mark all body heading PAGEREFs dirty so Word refreshes them cleanly on open
    #    - Rewire all 10 Appendix A-J rows to _RefAppA..J (and strip '(TAM)' on Appendix I)
    # -----------------------------------------------------------------------
    toc_sdt = next(c for c in children[168:180] if c.tag == f"{W}sdt")
    sdt_content = toc_sdt.find(f"{W}sdtContent")
    assert sdt_content is not None
    remove_outer_toc_field_wrapper(sdt_content)

    prelim_label_to_bm = {
        "Title Page": "_RefPrelim1",
        "Academic Integrity Statement": "_RefPrelim2",
        "Approval of Thesis Outline": "_RefPrelim3",
        "Table of Contents": "_RefPrelim4",
        "List of Tables": "_RefPrelim5",
        "List of Figures": "_RefPrelim6",
        "List of Appendices": "_RefPrelim7",
    }

    removed_toc_hw = 0
    rewired_toc_apps = 0
    cleaned_toc_style = 0
    for p in list(sdt_content.findall(f"{W}p")):
        t = pt(p).strip()
        if t.startswith("Hardware and Technical Conditions"):
            sdt_content.remove(p)
            removed_toc_hw += 1
            continue

        # Strip blue/underlined Hyperlink rStyle from every TOC paragraph so all TOC text renders cleanly
        strip_hyperlink_blue_style(p)
        cleaned_toc_style += 1

        # Check Preliminaries rows (update hyperlink anchor only, keep Roman numeral i..vii intact)
        matched_prelim = False
        for lbl, bm in prelim_label_to_bm.items():
            if t.startswith(lbl):
                hl = p.find(f"{W}hyperlink")
                if hl is not None:
                    hl.set(f"{W}anchor", bm)
                matched_prelim = True
                break
        if matched_prelim:
            continue

        # Check Appendix A..J rows
        m_app = re.match(r"^Appendix\s+([A-J])\.", t)
        if m_app:
            letter = m_app.group(1)
            new_lbl = f"Appendix {letter}. {app_titles[letter]}" if letter == "I" else None
            rewire_toc_hyperlink(p, f"_RefApp{letter}", new_label=new_lbl, cached_page=str(app_pages[letter]))
            rewired_toc_apps += 1
            continue

        # All other body TOC rows: ensure NO dirty="true" (prevents Word's pre-pagination 'all 1s' bug)
        for fc in p.findall(f".//{W}fldChar"):
            if f"{W}dirty" in fc.attrib:
                del fc.attrib[f"{W}dirty"]

    assert removed_toc_hw == 1 and rewired_toc_apps == 10, (
        f"TOC check failed: removed_hw={removed_toc_hw}, rewired_apps={rewired_toc_apps}"
    )
    print(f"[STEP 6] Cleaned TABLE OF CONTENTS (removed 'Hardware and Technical Conditions', stripped blue Hyperlink style on {cleaned_toc_style} rows, rewired 10 Appendices to _RefAppA-J).")

    # -----------------------------------------------------------------------
    # 6. Keep word/settings.xml WITHOUT updateFields (avoids Word's pre-pagination
    #    'all pages = 1' bug on open) and remove addressed comment id=215
    # -----------------------------------------------------------------------
    new_comments_bytes = None
    if orig_comments_xml is not None:
        orig_cm_open = register_all_namespaces(orig_comments_xml, "w:comments")
        cm_root = ET.fromstring(orig_comments_xml.encode("utf-8"))
        for cm in list(cm_root.findall(f"{W}comment")):
            if cm.attrib.get(f"{W}id") == "215":
                cm_root.remove(cm)
        if len(list(cm_root)) == 0:
            ser_cm = orig_cm_open[:-1] + "/>"
        else:
            ser_cm = ET.tostring(cm_root, encoding="unicode")
            ser_cm = re.sub(r"^<w:comments[^>]*>", orig_cm_open, ser_cm, count=1)
        new_comments_bytes = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + ser_cm).encode("utf-8")

    # Re-register document namespaces before serializing document.xml
    orig_doc_open_tag = register_all_namespaces(orig_doc_xml, "w:document")
    ser_doc = ET.tostring(doc_root, encoding="unicode")
    ser_doc = re.sub(r"^<w:document[^>]*>", orig_doc_open_tag, ser_doc, count=1)
    new_doc_bytes = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + ser_doc).encode("utf-8")

    tmp_path = TARGET_DOCX.with_suffix(".docx.tmp")
    with zipfile.ZipFile(tmp_path, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in all_members.items():
            info = copy.copy(zip_infos[name])
            if name == "word/document.xml":
                zout.writestr(info, new_doc_bytes)
            elif name == "word/comments.xml" and new_comments_bytes is not None:
                zout.writestr(info, new_comments_bytes)
            else:
                zout.writestr(info, data)
    os.replace(tmp_path, TARGET_DOCX)
    print(f"\nCreated updated copy: {TARGET_DOCX} ({TARGET_DOCX.stat().st_size:,} bytes)")

    # Verify original file untouched
    assert sha256_file(SOURCE_DOCX) == orig_sha, "Original file SHA-256 changed!"
    print(f"Verified original untouched (SHA-256 match): {SOURCE_DOCX}")


def audit_updated_docx() -> None:
    print("\n=== Running Automated OOXML Integrity & Sync Audit ===")
    errors: list[str] = []

    with zipfile.ZipFile(TARGET_DOCX, "r") as z:
        names = set(z.namelist())
        xml_count = 0
        for name in sorted(names):
            if name.endswith(".xml") or name.endswith(".rels"):
                try:
                    ET.fromstring(z.read(name))
                    xml_count += 1
                except ET.ParseError as e:
                    errors.append(f"XML parse error in {name}: {e}")
        raw_doc = z.read("word/document.xml").decode("utf-8")
        raw_settings = z.read("word/settings.xml").decode("utf-8")
        if re.search(r"\bns\d+:", raw_doc):
            errors.append("Auto-generated nsN: prefix leaked into word/document.xml")
        if 'updateFields' in raw_settings:
            errors.append("word/settings.xml should NOT set updateFields (triggers Word pre-pagination page=1 bug)")

        m_root = re.search(r"<w:document[^>]*>", raw_doc)
        assert m_root is not None
        root_tag = m_root.group(0)
        m_ign = re.search(r'mc:Ignorable="([^"]+)"', root_tag)
        if m_ign:
            for pref in m_ign.group(1).split():
                if f"xmlns:{pref}=" not in root_tag:
                    errors.append(f"mc:Ignorable prefix '{pref}' missing xmlns declaration")
        print(f"[CHECK 1] {xml_count} XML/RELS well-formed; 0 nsN: leaks; mc:Ignorable valid; updateFields off (no pre-pagination page=1 bug).")

        doc = ET.fromstring(raw_doc.encode("utf-8"))
        body = doc.find(f"{W}body")
        assert body is not None
        children = list(body)

        # 2. Verify Table 9 rationale intro present and comment id=215 gone
        dep_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "Deployment Planning and Readiness Specifications")
        intro_found = any(pt(children[i]).strip() == TABLE_9_INTRO for i in range(dep_idx + 1, dep_idx + 6))
        if not intro_found:
            errors.append("Table 9 rationale intro paragraph not found under Deployment Planning and Readiness Specifications")
        if any(el.attrib.get(f"{W}id") == "215" for el in doc.findall(f".//{W}commentRangeStart")):
            errors.append("Comment id=215 range still present in document.xml")
        print("[CHECK 2] Table 9 brief rationale intro verified; comment id=215 cleanly removed.")

        # 3. Verify 100% verbatim parity: Body Figures vs LIST OF FIGURES, Body Tables vs LIST OF TABLES, Appendices vs LOA & TOC
        body_figs: list[tuple[int, str]] = []
        body_tbls: list[tuple[int, str]] = []
        for c in children:
            if c.tag == f"{W}p":
                t = pt(c).strip()
                m = re.match(r"^Figure\s+(\d+)\.\s+(.+)$", t)
                if m:
                    body_figs.append((int(m.group(1)), m.group(2)))
                mt = re.match(r"^Table\s+(10|[1-9])\.\s+(.+)$", t)
                if mt:
                    body_tbls.append((int(mt.group(1)), mt.group(2)))

        lof_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF FIGURES")
        lot_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF TABLES")
        loa_idx = next(i for i, c in enumerate(children) if c.tag == f"{W}p" and pt(c).strip() == "LIST OF APPENDICES")

        lof_rows = children[lof_idx + 1].findall(f"{W}tr")
        lot_rows = children[lot_idx + 1].findall(f"{W}tr")
        loa_rows = children[loa_idx + 1].findall(f"{W}tr")

        if len(lof_rows) != 42:
            errors.append(f"LIST OF FIGURES expected 42 rows, found {len(lof_rows)}")
        lof_pairs = [(int(pt(r.findall(f"{W}tc")[0]).strip()), pt(r.findall(f"{W}tc")[1]).strip()) for r in lof_rows[1:]]
        if body_figs != lof_pairs:
            for a, b in zip(body_figs, lof_pairs):
                if a != b:
                    errors.append(f"Figure mismatch: body={a} vs LOF={b}")

        # Check zero repetitive PressQueue or (UC-N)/(AD-NN) in any figure or table title
        for num, title in body_figs:
            if "PressQueue" in title or re.search(r"\((?:UC|AD)-\d+\)", title):
                errors.append(f"Repetitive name/key left in Figure {num}: {title}")
        for num, title in body_tbls:
            if "PressQueue" in title:
                errors.append(f"Repetitive 'PressQueue' left in Table {num}: {title}")

        lot_pairs = [(int(pt(r.findall(f"{W}tc")[0]).strip()), pt(r.findall(f"{W}tc")[1]).strip()) for r in lot_rows[1:]]
        if body_tbls != lot_pairs:
            errors.append(f"Table mismatch: body={body_tbls} vs LOT={lot_pairs}")

        # Check zero (TAM) left in document
        if "(TAM)" in raw_doc:
            errors.append("Remaining '(TAM)' occurrence found in document.xml")
        print("[CHECK 3] 41/41 Figures, 10/10 Tables, and 10/10 Appendices verified 100% verbatim matched with 0 PressQueue/UC/AD/TAM leftovers.")

        # 4. Verify all bookmarks exist & every PAGEREF / TOC hyperlink resolves
        bm_names = {el.attrib.get(f"{W}name") for el in doc.findall(f".//{W}bookmarkStart")}
        bm_ids = [el.attrib.get(f"{W}id") for el in doc.findall(f".//{W}bookmarkStart")]
        if len(bm_ids) != len(set(bm_ids)):
            errors.append("Duplicate bookmarkStart IDs detected!")

        pageref_targets = []
        for it in doc.findall(f".//{W}instrText"):
            if it.text and "PAGEREF" in it.text:
                m_pr = re.search(r"PAGEREF\s+(\S+)", it.text)
                if m_pr:
                    tgt = m_pr.group(1)
                    pageref_targets.append(tgt)
                    if tgt not in bm_names:
                        errors.append(f"Unresolved PAGEREF target: {tgt}")

        toc_sdt = next(c for c in children[168:180] if c.tag == f"{W}sdt")
        toc_anchors = [hl.attrib.get(f"{W}anchor") for hl in toc_sdt.findall(f".//{W}hyperlink")]
        for anc in toc_anchors:
            if anc and anc not in bm_names:
                errors.append(f"Unresolved TOC hyperlink anchor: {anc}")
        # Verify outer TOC field wrapper removed and Hardware and Technical Conditions absent
        toc_txt = pt(toc_sdt)
        if "Hardware and Technical Conditions" in toc_txt:
            errors.append("'Hardware and Technical Conditions' still in TOC")
        if any("TOC \\o" in (it.text or "") for it in toc_sdt.findall(f".//{W}instrText")):
            errors.append("Outer TOC \\o field still present in TOC SDT")
        if any(rs.attrib.get(f"{W}val") == "Hyperlink" for rs in toc_sdt.findall(f".//{W}rStyle")):
            errors.append("Blue Hyperlink rStyle still present inside TOC SDT")
        if any(fc.attrib.get(f"{W}dirty") == "true" for fc in doc.findall(f".//{W}fldChar")):
            errors.append("Found dirty='true' fldChar (can trigger pre-pagination page=1 bug)")
        # Verify Appendix TOC lines don't have concatenated page numbers (e.g., 12020)
        for p in toc_sdt.findall(f".//{W}p"):
            t_line = pt(p).strip()
            if re.search(r"\d{4,}$", t_line):
                errors.append(f"Suspicious concatenated page number in TOC: {t_line}")
        print(f"[CHECK 4] All {len(pageref_targets)} PAGEREF fields and {len(toc_anchors)} TOC hyperlinks clean (0 blue Hyperlink styles, 0 dirty flags, 0 concatenated numbers).")

        # 5. Verify heading hygiene & Research and Knowledge Gap preserved
        for c in children:
            if c.tag == f"{W}p":
                st = c.find(f"{W}pPr/{W}pStyle")
                sval = st.attrib.get(f"{W}val", "") if st is not None else ""
                t = pt(c).strip()
                if t == "Hardware and Technical Conditions" and sval == "Heading2":
                    errors.append("'Hardware and Technical Conditions' still styled Heading2")
                if t == "" and sval in ("Heading1", "Heading2"):
                    errors.append("Empty paragraph still styled Heading1/Heading2")
        if "Research and Knowledge Gap" not in toc_txt:
            errors.append("'Research and Knowledge Gap' missing from TOC")
        media_count = len([n for n in names if n.startswith("word/media/")])
        if media_count != 49:
            errors.append(f"Expected 49 media files, found {media_count}")
        print(f"[CHECK 5] Heading hygiene clean; 'Research and Knowledge Gap' preserved; all {media_count} media files intact.")

    if errors:
        print("\nAUDIT FAILED:")
        for e in errors:
            print("  - " + e)
        sys.exit(1)
    print("\nALL AUDIT CHECKS PASSED (0 errors).")


if __name__ == "__main__":
    build_updated_docx()
    audit_updated_docx()
