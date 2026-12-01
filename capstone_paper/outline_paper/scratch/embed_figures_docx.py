#!/usr/bin/env python3
"""
Embed Figures 3-41 into capstone_paper/outline_paper/papers/outline_capstone_v2.docx,
remove the 7 legacy [Stage ... Placeholder] box tables, normalize USM Methodology
spacing from P0445 (Phase 1: Requirements Analysis) through P0613 (end of Gantt Chart),
and run a comprehensive OOXML integrity audit.

Uses Python 3 standard library only (zipfile, xml.etree.ElementTree, struct, shutil, re).
"""

from __future__ import annotations

import copy
import os
import re
import shutil
import struct
import sys
import xml.etree.ElementTree as ET
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[3]
PAPER_DIR = ROOT / "capstone_paper" / "outline_paper" / "papers"
DIAG_DIR = ROOT / "capstone_paper" / "outline_paper" / "diagrams"

TARGET_DOCX = PAPER_DIR / "outline_capstone_v2.docx"
BACKUP_DOCX = PAPER_DIR / "outline_capstone_v2_backup_pre_figures.docx"

EMU_PER_INCH = 914_400

W_NS = "http://schemas.openxmlformats.org/wordprocessingml/2006/main"
WP_NS = "http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
A_NS = "http://schemas.openxmlformats.org/drawingml/2006/main"
PIC_NS = "http://schemas.openxmlformats.org/drawingml/2006/picture"
R_NS = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
REL_NS = "http://schemas.openxmlformats.org/package/2006/relationships"
IMG_REL_TYPE = "http://schemas.openxmlformats.org/officeDocument/2006/relationships/image"

W = f"{{{W_NS}}}"
WP = f"{{{WP_NS}}}"
A = f"{{{A_NS}}}"
PIC = f"{{{PIC_NS}}}"
R = f"{{{R_NS}}}"


# ---------------------------------------------------------------------------
# Figure Specifications (Figures 3 through 41)
# All introductions strictly follow locked rules:
# - 1 sentence (2 max if necessary), brief, concrete, humanized academic English
# - USM BSIS terminology ("project", "capstone project", "project developers")
# - STRICTLY ZERO em-dashes (—), zero AI clichés, minimal jargon
# ---------------------------------------------------------------------------

FIG_03 = {
    "num": 3,
    "path": "PressQueue_Deployment_Diagram_v5.png",
    "mode": "landscape",
    "intro": (
        "Figure 3 shows the proposed production deployment architecture of PressQueue, "
        "linking customer and shop browsers to the web application server, relational "
        "database, background job worker, private file storage, and local workstation printers."
    ),
    "caption": "Figure 3. Proposed Production Deployment Architecture of PressQueue",
}

UI_LEAD_IN = (
    "The user interface of PressQueue separates daily workflows across four role portals "
    "for customers, printing shop owners, production staff, and the platform administrator. "
    "Figures 4 through 17 present the core screens of the capstone project, covering public "
    "shop discovery, account access, order placement, shop operations, inventory control, "
    "financial reporting, and direct browser printing."
)

UI_FIGURES = [
    {
        "num": 4,
        "path": "ui/01_landing_page.png",
        "mode": "landscape",
        "intro": (
            "Figure 4 presents the public landing page, which introduces visitors to PressQueue "
            "before registration and provides direct access to the shop directory and onboarding "
            "plans. The hero preview also displays a sample order ticket showing itemized "
            "specifications, payment status, and production stages."
        ),
        "caption": "Figure 4. PressQueue Public Landing Page and Example Order Preview",
    },
    {
        "num": 5,
        "path": "ui/02_auth_login.png",
        "mode": "landscape",
        "intro": (
            "Figure 5 displays the unified sign-in screen where customers, shop owners, "
            "production staff, and the Super Admin authenticate with their registered "
            "credentials before being directed to their assigned workspace."
        ),
        "caption": "Figure 5. Unified Role-Based Sign-In Interface",
    },
    {
        "num": 6,
        "path": "ui/03_super_admin_governance.png",
        "mode": "landscape",
        "intro": (
            "As shown in Figure 6, the Super Admin console manages pending printing shop "
            "applications, workspace suspension controls, storage summaries, and global file "
            "retention limits without exposing private shop financial records."
        ),
        "caption": "Figure 6. Super Admin Tenant Governance and Global File Retention Console",
    },
    {
        "num": 7,
        "path": "ui/04_marketplace_directory.png",
        "mode": "landscape",
        "intro": (
            "Customers browse approved printing shops in the marketplace directory shown in "
            "Figure 7, where live workload tags (Normal, Busy, and At capacity) and "
            "paused-service notices help them choose an available provider."
        ),
        "caption": "Figure 7. Customer Marketplace Shop Directory with Live Workload Indicators",
    },
    {
        "num": 8,
        "path": "ui/05_customer_multi_item_checkout.png",
        "mode": "landscape",
        "intro": (
            "Figure 8 illustrates the multi-item checkout screen, which calculates live prices "
            "across combined document printing and thesis binding jobs while letting customers "
            "select either a 50 percent downpayment or full upfront payment."
        ),
        "caption": "Figure 8. Customer Multi-Item Cart, Dynamic Quotation, and Payment Selection",
    },
    {
        "num": 9,
        "path": "ui/06_customer_order_tracking.png",
        "mode": "landscape",
        "intro": (
            "In Figure 9, the customer order tracker displays separate progress stages for each "
            "item in a multi-service order, along with assigned pickup shelf tags, refund "
            "notices, and direct access to payment retry or official receipts."
        ),
        "caption": "Figure 9. Customer Split Item-Level Order Tracker and Pickup Status",
    },
    {
        "num": 10,
        "path": "ui/07_owner_app_launcher.png",
        "mode": "landscape",
        "intro": (
            "Printing shop owners enter their workspace through the modular App Launcher shown "
            "in Figure 10, which groups core management hubs alongside installed printing "
            "service modules on a single dashboard."
        ),
        "caption": "Figure 10. Printing Shop Owner Modular App Launcher",
    },
    {
        "num": 11,
        "path": "ui/08_owner_more_services_modal.png",
        "mode": "landscape",
        "intro": (
            "To match the equipment offered by each local shop without cluttering the dashboard, "
            "Figure 11 shows the More Services App Store modal where owners can install or "
            "remove optional printing modules while keeping core hubs active. Updating these "
            "modules immediately adjusts both the owner configuration tools and the public "
            "service catalog seen by customers."
        ),
        "caption": "Figure 11. Printing Shop Owner More Services App Store Modal",
    },
    {
        "num": 12,
        "path": "ui/09_owner_operations_and_fleet.png",
        "mode": "landscape",
        "intro": (
            "Figure 12 presents the shop operations workspace where owners configure workload "
            "thresholds, pause or resume individual services, and manage printer statuses and "
            "failover targets across their shop floor fleet."
        ),
        "caption": "Figure 12. Shop Operations, Printer Fleet Failover, and Service Availability Controls",
    },
    {
        "num": 13,
        "path": "ui/10_owner_inventory_bom.png",
        "mode": "landscape",
        "intro": (
            "Raw material balances, usage rates, and material recipes are monitored through the "
            "Inventory Hub in Figure 13, which highlights low-stock items when available paper "
            "or supplies fall below their configured reorder point."
        ),
        "caption": "Figure 13. Raw Material Inventory Hub and Low-Stock Reorder Alert",
    },
    {
        "num": 14,
        "path": "ui/11_owner_payment_audit_refunds.png",
        "mode": "landscape",
        "intro": (
            "Figure 14 shows the payment audit workspace used by shop owners to verify uploaded "
            "payment proofs, spot delayed reviews, settle remaining pickup balances at the "
            "counter, and record manual refunds from pre-print downgrades."
        ),
        "caption": "Figure 14. Owner Payment Proof Audit Queue, Counter Settlement, and Manual Refund Ledger",
    },
    {
        "num": 15,
        "path": "ui/12_owner_standardized_reports.png",
        "mode": "landscape",
        "intro": (
            "Through the Standardized Report Center in Figure 15, shop owners filter and "
            "generate printable or downloadable Inventory, Sales, and Live Production Schedule "
            "reports using browser print, PDF, and CSV actions."
        ),
        "caption": "Figure 15. Standardized Operational Report Center with Print, PDF, and CSV Exports",
    },
    {
        "num": 16,
        "path": "ui/13_staff_production_queue.png",
        "mode": "landscape",
        "intro": (
            "Figure 16 presents the five-stage production board used by shop staff to review "
            "uploaded files, confirm customer-supplied Cover-Only sheets, route items across "
            "printers, and track items ready for pickup."
        ),
        "caption": "Figure 16. Production Staff Multi-Printer Queue Board and Cover-Only Intake",
    },
    {
        "num": 17,
        "path": "ui/14_staff_direct_browser_print.png",
        "mode": "landscape",
        "intro": (
            "When dispatching an approved job, staff open the Direct Browser Print modal shown "
            "in Figure 17 to inspect job specifications and send the document directly to the "
            "workstation printer without saving loose copies on the desktop."
        ),
        "caption": "Figure 17. Direct Browser Print Dispatch Preview Modal",
    },
]

FIG_18 = {
    "num": 18,
    "path": "PressQueue_ERD_v2.png",
    "mode": "landscape",
    "intro": (
        "Figure 18 maps the normalized multi-tenant database structure of PressQueue across "
        "eighteen tables covering registered printing shops, user accounts, printers, service "
        "configurations, raw material stock, orders, payments, and specification revisions."
    ),
    "caption": "Figure 18. Entity-Relationship Diagram of PressQueue",
}

UC_FIGURES = {
    "UC-1": {
        "num": 19,
        "path": "use_cases/PressQueue_UC-1_Access_Governance_ShopConfig.png",
        "mode": "landscape",
        "intro": (
            "Figure 19 models account registration, authentication, Super Admin tenant "
            "governance, and printing shop setup across five functional requirements:"
        ),
        "caption": "Figure 19. Account Access, Tenant Governance, and Shop Configuration Use Case Diagram (UC-1)",
        "last_fr_prefix": "- FR-05 ",
    },
    "UC-2": {
        "num": 20,
        "path": "use_cases/PressQueue_UC-2_Marketplace_Ordering_Payment.png",
        "mode": "landscape",
        "intro": (
            "Figure 20 illustrates customer shop browsing, multi-item order placement, upfront "
            "payment submission, and shop owner payment settlement across four functional requirements:"
        ),
        "caption": "Figure 20. Marketplace Ordering, Payment, and Settlement Use Case Diagram (UC-2)",
        "last_fr_prefix": "- FR-10 ",
    },
    "UC-3": {
        "num": 21,
        "path": "use_cases/PressQueue_UC-3_Prepress_Scheduling_Print_QA.png",
        "mode": "landscape",
        "intro": (
            "Figure 21 covers prepress file review, pre-print specification changes, "
            "multi-printer job scheduling, direct browser printing, and quality inspection "
            "across four functional requirements:"
        ),
        "caption": "Figure 21. Prepress, Scheduling, Direct Print, and Quality Control Use Case Diagram (UC-3)",
        "last_fr_prefix": "- FR-14 ",
    },
    "UC-4": {
        "num": 22,
        "path": "use_cases/PressQueue_UC-4_Inventory_Reports_Lifecycle.png",
        "mode": "landscape",
        "intro": (
            "Figure 22 details raw material inventory tracking, concurrent stock reservation, "
            "standardized operational reporting, and automated file retention across four "
            "functional requirements:"
        ),
        "caption": "Figure 22. Inventory Control, Operational Reporting, and File Lifecycle Use Case Diagram (UC-4)",
        "last_fr_prefix": "- FR-17 ",
    },
}

FIG_23 = {
    "num": 23,
    "path": "PressQueue_Class_Diagram_v2.png",
    "mode": "landscape",
    "intro": (
        "Figure 23 presents the object-oriented class model of PressQueue, organizing the "
        "User superclass and its four role subtypes alongside core tenant, production, "
        "inventory, billing, and reporting classes."
    ),
    "caption": "Figure 23. Class Diagram of PressQueue",
}

AD_FIGURES = [
    (
        "AD-01",
        24,
        "Account Registration and Tenant Onboarding",
        "Figure 24 outlines the registration steps for customers, onboarding printing shop "
        "owners, and staff members accepting time-limited shop invitations.",
    ),
    (
        "AD-02",
        25,
        "Authentication, Profile Security, and Session Logout",
        "Figure 25 traces user sign-in, optional two-factor verification, role-based dashboard "
        "routing, profile security updates, and session logout.",
    ),
    (
        "AD-03",
        26,
        "Multi-Tenant Approval and Workspace Isolation",
        "Figure 26 depicts how the Super Admin reviews shop applications, handles rejections "
        "or workspace suspensions, and enforces data separation between registered shops.",
    ),
    (
        "AD-04",
        27,
        "Shop Operations, Printer Fleet, and Service Availability Configuration",
        "In Figure 27, the shop owner updates operating rules, workload limits, service pause "
        "toggles, staff access, and active or maintenance printer states.",
    ),
    (
        "AD-05",
        28,
        "Dynamic Service Catalog and Bill of Materials Configuration",
        "Figure 28 shows how shop owners enable or remove service modules, define paper and "
        "binding pricing rules, and map material usage recipes to each service.",
    ),
    (
        "AD-06",
        29,
        "Raw Material Inventory, Stock-In Replenishment, and Reorder Point Alerting",
        "Figure 29 illustrates how shop owners record incoming paper and supply deliveries, "
        "track available stock balances, and receive alerts when quantities drop below the "
        "reorder point.",
    ),
    (
        "AD-07",
        30,
        "Marketplace Shop Directory and Live Workload Display",
        "Through the workflow in Figure 30, customers filter approved printing shops and view "
        "real-time workload statuses and paused services before opening a shop profile.",
    ),
    (
        "AD-08",
        31,
        "Dynamic Quotation, Print Validation, and Multi-Item Order Placement",
        "Figure 31 tracks real-time price calculation, page and file validation, short-stock "
        "fallback choices, and multi-item order saving under a single tracking code.",
    ),
    (
        "AD-09",
        32,
        "Upfront Payment Submission and Proof Retry Recovery",
        "In Figure 32, customers select a 50 percent downpayment or full payment, submit "
        "transfer proof with duplicate-reference checks, and retry failed uploads without "
        "duplicating their order.",
    ),
    (
        "AD-10",
        33,
        "Payment Proof Verification, Counter Settlement, and Official Receipt",
        "Figure 33 details how shop owners verify uploaded payment proofs, handle proof "
        "resubmissions, record remaining counter payments upon pickup, and issue official receipts.",
    ),
    (
        "AD-11",
        34,
        "Prepress Artwork Inspection, Cover-Only Intake, and Specification Lock",
        "Figure 34 maps prepress file checking, customer-supplied paper intake for Cover-Only "
        "jobs, optional shifts to shop-supplied paper, and specification locking prior to printing.",
    ),
    (
        "AD-12",
        35,
        "Pre-Print Specification Revision and Manual Refund Management",
        "Figure 35 shows how approved pre-print specification changes adjust reserved stock, "
        "charge upgrade balances or log manual refunds for downgrades, and freeze once printing starts.",
    ),
    (
        "AD-13",
        36,
        "Multi-Printer Scheduling, Failover, and Split Order Tracking",
        "Through the workflow in Figure 36, staff assign items across available printers, "
        "reassign queued jobs during printer maintenance, tag ready items on shelves, and "
        "close the parent order only after full payment and pickup.",
    ),
    (
        "AD-14",
        37,
        "Direct Browser Print Dispatch and Quality Inspection",
        "Figure 37 traces direct browser print dispatch from the staff workstation, quality "
        "inspection approval for pickup, and paper and ink spoilage logging whenever a reprint is needed.",
    ),
    (
        "AD-15",
        38,
        "Concurrent Stock Reservation and Atomic BOM Deduction",
        "In Figure 38, the system locks raw material rows during simultaneous checkouts to "
        "prevent negative stock and converts reservations into confirmed deductions when printing runs.",
    ),
    (
        "AD-16",
        39,
        "Standardized Printable and Exportable Operational Reports",
        "Figure 39 shows how shop owners filter date ranges and export Inventory, Sales, and "
        "Live Production Schedule reports to browser print view, PDF, or CSV files.",
    ),
    (
        "AD-17",
        40,
        "Automated File Retention, Audit Trail, and Workflow Notifications",
        "Figure 40 illustrates scheduled cleanup of expired artwork on completed orders while "
        "protecting active jobs, together with aging alerts, audit logging, and workflow notifications.",
    ),
]

FIG_41 = {
    "num": 41,
    "path": "PressQueue_Gantt_Chart_v2.png",
    "mode": "landscape",
    "intro": (
        "Figure 41 presents the Modified Waterfall project schedule of PressQueue from "
        "July 2026 to December 2026, covering Requirements Analysis, System Design, "
        "Implementation, Testing and Refinement, and Deployment Planning and Readiness."
    ),
    "caption": "Figure 41. Modified Waterfall Project Schedule (Gantt Chart) of PressQueue",
}


# ---------------------------------------------------------------------------
# Heading titles inside P0445..P0613 for exact USM spacing normalization
# ---------------------------------------------------------------------------

SECTION_HEADINGS = {
    "Phase 1: Requirements Analysis",
    "Phase 2: System Design",
    "Phase 3: Implementation",
    "Phase 4: Testing and Refinement",
    "Project Assessment and System Testing Plan",
    "Smoke Testing",
    "Objectives of Smoke Testing",
    "Roles to Be Tested",
    "Test Environment",
    "Scope of Smoke Testing",
    "Test Plan for Functional Testing",
    "Scope of Functional Testing",
    "Functional Test Procedure",
    "Regression Testing",
    "Test Cases in the Appendices",
    "System Requirement Specification",
    "System Modules and Objective Mapping",
    "Functional Requirements",
    "Software Requirements Specification",
    "Hardware Requirements Specification",
    "Phase 5: Deployment Planning and Readiness",
    "Deployment Planning and Readiness Specifications",
    "Deployment Diagram",
    "Fallback Procedures",
    "Project Design",
    "User Interface Design",
    "Entity Relationship Diagram",
    "Use Case Diagram",
    "Class Diagram",
    "Activity Diagram",
    "Project Cost Estimation",
    "Gantt Chart",
}

# Child headings immediately preceded by a parent Heading2 with no intro prose in between
IMMEDIATE_CHILD_HEADINGS = {
    "System Modules and Objective Mapping",
    "User Interface Design",
}


# ---------------------------------------------------------------------------
# Helpers
# ---------------------------------------------------------------------------

def p_text(p: ET.Element) -> str:
    return "".join(t.text or "" for t in p.findall(f".//{W}t"))


def png_dimensions(path: Path) -> tuple[int, int]:
    with open(path, "rb") as f:
        header = f.read(24)
    if header[:8] != b"\x89PNG\r\n\x1a\n":
        raise ValueError(f"Not a valid PNG: {path}")
    return struct.unpack(">II", header[16:24])


def compute_emu_size(path: Path, mode: str) -> tuple[int, int]:
    w_px, h_px = png_dimensions(path)
    if mode == "landscape":
        w_in = 5.80
        h_in = w_in * (h_px / w_px)
    elif mode == "activity":
        scale = min(5.50 / w_px, 6.30 / h_px)
        w_in = w_px * scale
        h_in = h_px * scale
    else:
        raise ValueError(f"Unknown mode: {mode}")
    return round(w_in * EMU_PER_INCH), round(h_in * EMU_PER_INCH)


def ensure_ppr(p: ET.Element) -> ET.Element:
    ppr = p.find(f"{W}pPr")
    if ppr is None:
        ppr = ET.Element(f"{W}pPr")
        p.insert(0, ppr)
    return ppr


def set_spacing(
    p: ET.Element,
    before: int = 0,
    after: int = 0,
    line: int = 480,
    line_rule: str = "auto",
) -> None:
    ppr = ensure_ppr(p)
    sp = ppr.find(f"{W}spacing")
    if sp is None:
        sp = ET.SubElement(ppr, f"{W}spacing")
    sp.attrib.clear()
    sp.set(f"{W}before", str(before))
    sp.set(f"{W}after", str(after))
    sp.set(f"{W}line", str(line))
    sp.set(f"{W}lineRule", line_rule)


def set_keep_next(p: ET.Element, enabled: bool = True) -> None:
    ppr = ensure_ppr(p)
    kn = ppr.find(f"{W}keepNext")
    if enabled and kn is None:
        ET.SubElement(ppr, f"{W}keepNext")
    elif not enabled and kn is not None:
        ppr.remove(kn)


def make_spacer_p(keep_next: bool = False) -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    if keep_next:
        ET.SubElement(ppr, f"{W}keepNext")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "0")
    sp.set(f"{W}after", "0")
    sp.set(f"{W}line", "240")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "0")
    return p


def make_body_p(text: str, keep_next: bool = False) -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    if keep_next:
        ET.SubElement(ppr, f"{W}keepNext")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "0")
    sp.set(f"{W}after", "0")
    sp.set(f"{W}line", "480")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "720")
    r = ET.SubElement(p, f"{W}r")
    t = ET.SubElement(r, f"{W}t")
    if text.startswith(" ") or text.endswith(" "):
        t.set("{http://www.w3.org/XML/1998/namespace}space", "preserve")
    t.text = text
    return p


def make_image_p(
    rid: str,
    doc_pr_id: int,
    name: str,
    descr: str,
    cx: int,
    cy: int,
) -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    ET.SubElement(ppr, f"{W}keepNext")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "120")
    sp.set(f"{W}after", "120")
    sp.set(f"{W}line", "240")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "0")
    jc = ET.SubElement(ppr, f"{W}jc")
    jc.set(f"{W}val", "center")

    r = ET.SubElement(p, f"{W}r")
    rpr = ET.SubElement(r, f"{W}rPr")
    ET.SubElement(rpr, f"{W}noProof")
    drawing = ET.SubElement(r, f"{W}drawing")

    inline = ET.SubElement(
        drawing,
        f"{WP}inline",
        {"distT": "0", "distB": "0", "distL": "0", "distR": "0"},
    )
    ET.SubElement(inline, f"{WP}extent", {"cx": str(cx), "cy": str(cy)})
    ET.SubElement(inline, f"{WP}effectExtent", {"l": "0", "t": "0", "r": "0", "b": "0"})
    ET.SubElement(inline, f"{WP}docPr", {"id": str(doc_pr_id), "name": name, "descr": descr})
    cnv_gf = ET.SubElement(inline, f"{WP}cNvGraphicFramePr")
    ET.SubElement(cnv_gf, f"{A}graphicFrameLocks", {"noChangeAspect": "1"})

    graphic = ET.SubElement(inline, f"{A}graphic")
    graphic_data = ET.SubElement(
        graphic,
        f"{A}graphicData",
        {"uri": "http://schemas.openxmlformats.org/drawingml/2006/picture"},
    )
    pic = ET.SubElement(graphic_data, f"{PIC}pic")
    nv_pic_pr = ET.SubElement(pic, f"{PIC}nvPicPr")
    ET.SubElement(nv_pic_pr, f"{PIC}cNvPr", {"id": str(doc_pr_id), "name": name})
    ET.SubElement(nv_pic_pr, f"{PIC}cNvPicPr")

    blip_fill = ET.SubElement(pic, f"{PIC}blipFill")
    ET.SubElement(blip_fill, f"{A}blip", {f"{R}embed": rid})
    stretch = ET.SubElement(blip_fill, f"{A}stretch")
    ET.SubElement(stretch, f"{A}fillRect")

    sp_pr = ET.SubElement(pic, f"{PIC}spPr")
    xfrm = ET.SubElement(sp_pr, f"{A}xfrm")
    ET.SubElement(xfrm, f"{A}off", {"x": "0", "y": "0"})
    ET.SubElement(xfrm, f"{A}ext", {"cx": str(cx), "cy": str(cy)})
    prst = ET.SubElement(sp_pr, f"{A}prstGeom", {"prst": "rect"})
    ET.SubElement(prst, f"{A}avLst")

    return p


def make_caption_p(caption_text: str) -> ET.Element:
    p = ET.Element(f"{W}p")
    ppr = ET.SubElement(p, f"{W}pPr")
    sp = ET.SubElement(ppr, f"{W}spacing")
    sp.set(f"{W}before", "60")
    sp.set(f"{W}after", "240")
    sp.set(f"{W}line", "240")
    sp.set(f"{W}lineRule", "auto")
    ind = ET.SubElement(ppr, f"{W}ind")
    ind.set(f"{W}firstLine", "0")
    jc = ET.SubElement(ppr, f"{W}jc")
    jc.set(f"{W}val", "center")

    r = ET.SubElement(p, f"{W}r")
    t = ET.SubElement(r, f"{W}t")
    t.text = caption_text
    return p


def register_all_namespaces(raw_xml: str) -> str:
    """Register every xmlns:prefix found anywhere in the original word/document.xml
    and return a canonical <w:document ...> opening tag declaring all of them
    so mc:Ignorable and all descendant prefixes (e.g., a, pic, a14) remain valid."""
    m = re.search(r"<w:document[^>]*>", raw_xml)
    if not m:
        raise RuntimeError("Could not locate <w:document ...> root element")
    orig_open_tag = m.group(0)
    root_declared = dict(re.findall(r'xmlns:([A-Za-z0-9_]+)="([^"]+)"', orig_open_tag))

    # Collect every namespace declared anywhere in document.xml (root + descendants)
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


class MediaRegistrar:
    def __init__(self, rels_root: ET.Element, start_rid: int, start_img_idx: int, start_docpr_id: int):
        self.rels_root = rels_root
        self.next_rid = start_rid
        self.next_img_idx = start_img_idx
        self.next_docpr_id = start_docpr_id
        self.media_files: dict[str, bytes] = {}
        self.registered_specs: list[dict] = []

    def add_figure(self, fig_num: int, rel_png_path: str, mode: str, caption: str) -> tuple[ET.Element, ET.Element]:
        png_path = DIAG_DIR / rel_png_path
        if not png_path.exists():
            raise FileNotFoundError(f"Missing diagram PNG for Figure {fig_num}: {png_path}")
        cx, cy = compute_emu_size(png_path, mode)
        img_name = f"image{self.next_img_idx}.png"
        self.next_img_idx += 1
        rid = f"rId{self.next_rid}"
        self.next_rid += 1
        docpr_id = self.next_docpr_id
        self.next_docpr_id += 1

        self.media_files[f"word/media/{img_name}"] = png_path.read_bytes()
        ET.SubElement(
            self.rels_root,
            f"{{{REL_NS}}}Relationship",
            {"Id": rid, "Type": IMG_REL_TYPE, "Target": f"media/{img_name}"},
        )
        img_p = make_image_p(
            rid=rid,
            doc_pr_id=docpr_id,
            name=f"Figure {fig_num}",
            descr=caption,
            cx=cx,
            cy=cy,
        )
        cap_p = make_caption_p(caption)
        self.registered_specs.append(
            {
                "num": fig_num,
                "rid": rid,
                "media": f"word/media/{img_name}",
                "docpr_id": docpr_id,
                "cx": cx,
                "cy": cy,
                "caption": caption,
            }
        )
        return img_p, cap_p


def normalize_heading_p(p: ET.Element) -> None:
    ppr = ensure_ppr(p)
    set_spacing(p, before=0, after=0, line=240, line_rule="auto")
    set_keep_next(p, True)
    ind = ppr.find(f"{W}ind")
    if ind is None:
        ind = ET.SubElement(ppr, f"{W}ind")
    ind.attrib.clear()
    ind.set(f"{W}firstLine", "0")
    jc = ppr.find(f"{W}jc")
    if jc is None:
        jc = ET.SubElement(ppr, f"{W}jc")
    jc.set(f"{W}val", "left")


def build_docx() -> list[str]:
    """Build updated outline_capstone_v2.docx from immutable backup; return list of newly written/revised intros."""
    if not BACKUP_DOCX.exists():
        shutil.copy2(TARGET_DOCX, BACKUP_DOCX)
        print(f"Created safety backup: {BACKUP_DOCX}")
    else:
        print(f"Using existing immutable safety backup: {BACKUP_DOCX}")

    with zipfile.ZipFile(BACKUP_DOCX, "r") as zin:
        orig_doc_xml = zin.read("word/document.xml").decode("utf-8")
        orig_rels_xml = zin.read("word/_rels/document.xml.rels").decode("utf-8")
        all_members = {name: zin.read(name) for name in zin.namelist()}
        zip_infos = {info.filename: info for info in zin.infolist()}

    orig_open_tag = register_all_namespaces(orig_doc_xml)
    doc_root = ET.fromstring(orig_doc_xml.encode("utf-8"))

    ET.register_namespace("", REL_NS)
    rels_root = ET.fromstring(orig_rels_xml.encode("utf-8"))

    # Determine next safe rId, image index, and docPr id
    existing_rids = [
        int(m.group(1))
        for rel in rels_root
        if (m := re.fullmatch(r"rId(\d+)", rel.attrib.get("Id", "")))
    ]
    start_rid = max(existing_rids) + 1

    existing_img_nums = [
        int(m.group(1))
        for name in all_members
        if (m := re.search(r"^word/media/image(\d+)\.", name))
    ]
    start_img_idx = max(existing_img_nums) + 1

    existing_docpr_ids = {
        int(el.attrib["id"])
        for el in doc_root.findall(f".//{WP}docPr")
        if el.attrib.get("id", "").isdigit()
    } | {
        int(el.attrib["id"])
        for el in doc_root.findall(f".//{PIC}cNvPr")
        if el.attrib.get("id", "").isdigit()
    }
    start_docpr_id = 50001
    while any((start_docpr_id + k) in existing_docpr_ids for k in range(100)):
        start_docpr_id += 100

    media = MediaRegistrar(rels_root, start_rid, start_img_idx, start_docpr_id)

    body = doc_root.find(f"{W}body")
    assert body is not None

    # Locate exact body child indices corresponding to 0-based paragraph indices P0445 and P0613
    children = list(body)
    p_count = -1
    idx_p445 = None
    idx_p613 = None
    for idx, child in enumerate(children):
        if child.tag == f"{W}p":
            p_count += 1
            if p_count == 445:
                idx_p445 = idx
            elif p_count == 613:
                idx_p613 = idx

    assert idx_p445 is not None and idx_p613 is not None
    assert p_text(children[idx_p445]).strip() == "Phase 1: Requirements Analysis", (
        f"Unexpected P0445 text: {p_text(children[idx_p445])!r}"
    )
    assert children[idx_p613].find(f".//{W}sectPr") is not None, "P0613 must contain Chapter 3 sectPr!"

    prefix_nodes = children[:idx_p445]       # Untouched P0000..P0444 (incl. List of Figures, Fig 1, RRL + comment 211, early Methodology, Fig 2)
    target_slice = children[idx_p445:idx_p613]  # P0445..P0612 and TBL#06..TBL#22
    suffix_nodes = children[idx_p613:]       # Untouched P0613 (with sectPr) and P0614+ (LITERATURE CITED, Appendices A-J)

    new_middle: list[ET.Element] = []
    written_intros: list[str] = []

    ad_lookup = {code: (fig_num, title, intro) for code, fig_num, title, intro in AD_FIGURES}
    uc_by_prefix = {
        "Figure X.1.": UC_FIGURES["UC-1"],
        "Figure X.2.": UC_FIGURES["UC-2"],
        "Figure X.3.": UC_FIGURES["UC-3"],
        "Figure X.4.": UC_FIGURES["UC-4"],
    }
    active_uc: dict | None = None
    deleted_placeholders = 0

    def append_heading(p_el: ET.Element, title_txt: str) -> None:
        normalize_heading_p(p_el)
        if title_txt in IMMEDIATE_CHILD_HEADINGS:
            # Parent Heading2 already inserted 2 post-heading spacers directly before this child heading!
            pass
        else:
            # 3 single-spaced blank lines after the preceding section before this subheading
            for _ in range(3):
                new_middle.append(make_spacer_p(keep_next=False))
        new_middle.append(p_el)
        # 2 single-spaced blank lines after every heading/subheading before its opening paragraph
        for _ in range(2):
            new_middle.append(make_spacer_p(keep_next=True))

    for node in target_slice:
        if node.tag == f"{W}tbl":
            tbl_txt = "".join(t.text or "" for t in node.findall(f".//{W}t")).strip()
            if tbl_txt.startswith("[Stage ") and "Placeholder" in tbl_txt:
                deleted_placeholders += 1
                continue
            # Keep genuine data tables (Tables 1-10: TBL#06..TBL#14, TBL#21) completely untouched
            new_middle.append(node)
            continue

        if node.tag != f"{W}p":
            new_middle.append(node)
            continue

        txt = p_text(node).strip()

        # Drop old ad-hoc empty spacer paragraphs inside P0445..P0612 so spacing is 100% canonical
        if txt == "":
            continue

        # 1. Section & subsection headings
        if txt in SECTION_HEADINGS:
            append_heading(node, txt)
            continue

        # 2. Table title paragraphs ("Table 1. ..." .. "Table 10. ...")
        if re.match(r"^Table\s+(10|[1-9])\.\s+", txt):
            # Add 1 clean single-spaced spacer between a previous table/paragraph and Table N.,
            # except right after a heading's 2 post-heading spacers (e.g., Table 9).
            if new_middle and not (
                new_middle[-1].tag == f"{W}p" and p_text(new_middle[-1]).strip() == ""
            ):
                new_middle.append(make_spacer_p(keep_next=False))
            set_spacing(node, before=120, after=60, line=240, line_rule="auto")
            set_keep_next(node, True)
            new_middle.append(node)
            continue

        # 3. Figure 3: Deployment Diagram intro (P0542)
        if txt.startswith("The deployment diagram illustrates client web browsers"):
            intro_p = make_body_p(FIG_03["intro"], keep_next=True)
            img_p, cap_p = media.add_figure(
                FIG_03["num"], FIG_03["path"], FIG_03["mode"], FIG_03["caption"]
            )
            new_middle.extend([intro_p, img_p, cap_p])
            written_intros.append(FIG_03["intro"])
            continue

        # 4. Figures 4-17: User Interface Design (replaces P0555 fragment)
        if txt.startswith("Role-differentiated web interfaces covering account registration"):
            new_middle.append(make_body_p(UI_LEAD_IN, keep_next=False))
            written_intros.append(UI_LEAD_IN)
            for ui in UI_FIGURES:
                intro_p = make_body_p(ui["intro"], keep_next=True)
                img_p, cap_p = media.add_figure(
                    ui["num"], ui["path"], ui["mode"], ui["caption"]
                )
                new_middle.extend([intro_p, img_p, cap_p])
                written_intros.append(ui["intro"])
            continue

        # 5. Figure 18: Entity Relationship Diagram (replaces P0558 fragment)
        if txt.startswith("Normalized multi-tenant database schema connecting registered"):
            intro_p = make_body_p(FIG_18["intro"], keep_next=True)
            img_p, cap_p = media.add_figure(
                FIG_18["num"], FIG_18["path"], FIG_18["mode"], FIG_18["caption"]
            )
            new_middle.extend([intro_p, img_p, cap_p])
            written_intros.append(FIG_18["intro"])
            continue

        # 6. Figures 19-22: Use Case Diagram intro replacements (Figure X.1..X.4)
        matched_uc = None
        for pref, uc_spec in uc_by_prefix.items():
            if txt.startswith(pref):
                matched_uc = uc_spec
                break
        if matched_uc is not None:
            active_uc = matched_uc
            intro_p = make_body_p(matched_uc["intro"], keep_next=True)
            new_middle.append(intro_p)
            written_intros.append(matched_uc["intro"])
            continue

        # Verbatim FR bullets under UC-1..UC-4
        if active_uc is not None and txt.startswith("- FR-"):
            set_spacing(node, before=0, after=0, line=480, line_rule="auto")
            is_last_bullet = txt.startswith(active_uc["last_fr_prefix"])
            set_keep_next(node, is_last_bullet)
            new_middle.append(node)
            if is_last_bullet:
                img_p, cap_p = media.add_figure(
                    active_uc["num"], active_uc["path"], active_uc["mode"], active_uc["caption"]
                )
                new_middle.extend([img_p, cap_p])
                active_uc = None
            continue

        # 7. Figure 23: Class Diagram (replaces P0585 fragment)
        if txt.startswith("Object-oriented domain model illustrating the User superclass"):
            intro_p = make_body_p(FIG_23["intro"], keep_next=True)
            img_p, cap_p = media.add_figure(
                FIG_23["num"], FIG_23["path"], FIG_23["mode"], FIG_23["caption"]
            )
            new_middle.extend([intro_p, img_p, cap_p])
            written_intros.append(FIG_23["intro"])
            continue

        # 8. Figures 24-40: Activity Diagrams (AD-01..AD-17)
        m_ad = re.match(r"^(AD-(?:0[1-9]|1[0-7]))\.\s+", txt)
        if m_ad:
            ad_code = m_ad.group(1)
            fig_num, locked_title, intro_text = ad_lookup[ad_code]
            caption = f"Figure {fig_num}. Activity Diagram for {locked_title} ({ad_code})"
            intro_p = make_body_p(intro_text, keep_next=True)
            img_p, cap_p = media.add_figure(
                fig_num,
                f"activity_diagrams/PressQueue_{ad_code}.png",
                "activity",
                caption,
            )
            new_middle.extend([intro_p, img_p, cap_p])
            written_intros.append(intro_text)
            continue

        # 9. Figure 41: Gantt Chart (replaces P0611)
        if txt.startswith("The project schedule spans the five Modified Waterfall phases"):
            intro_p = make_body_p(FIG_41["intro"], keep_next=True)
            img_p, cap_p = media.add_figure(
                FIG_41["num"], FIG_41["path"], FIG_41["mode"], FIG_41["caption"]
            )
            new_middle.extend([intro_p, img_p, cap_p])
            written_intros.append(FIG_41["intro"])
            continue

        # 10. All remaining non-table paragraphs in P0445..P0612:
        #     Body prose, numbered lists, FR-01..FR-17, Fallback Procedures 1..7,
        #     section lead-ins -> true double-spacing (line=480, before=0, after=0)
        set_spacing(node, before=0, after=0, line=480, line_rule="auto")
        new_middle.append(node)

    assert deleted_placeholders == 7, f"Expected to delete 7 placeholder tables, deleted {deleted_placeholders}"
    assert len(media.registered_specs) == 39, f"Expected 39 new figures, registered {len(media.registered_specs)}"

    # Rebuild body children in place
    for child in list(body):
        body.remove(child)
    for child in prefix_nodes + new_middle + suffix_nodes:
        body.append(child)

    # Serialize word/document.xml preserving original root tag + all xmlns + mc:Ignorable
    serialized_doc = ET.tostring(doc_root, encoding="unicode")
    serialized_doc = re.sub(r"^<w:document[^>]*>", orig_open_tag, serialized_doc, count=1)
    new_doc_bytes = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + serialized_doc).encode("utf-8")

    # Serialize word/_rels/document.xml.rels
    serialized_rels = ET.tostring(rels_root, encoding="unicode")
    new_rels_bytes = ('<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\r\n' + serialized_rels).encode("utf-8")

    # Write output DOCX preserving original compression and all untouched parts
    tmp_path = TARGET_DOCX.with_suffix(".docx.tmp")
    with zipfile.ZipFile(tmp_path, "w", compression=zipfile.ZIP_DEFLATED) as zout:
        for name, data in all_members.items():
            info = copy.copy(zip_infos[name])
            if name == "word/document.xml":
                zout.writestr(info, new_doc_bytes)
            elif name == "word/_rels/document.xml.rels":
                zout.writestr(info, new_rels_bytes)
            else:
                zout.writestr(info, data)
        for media_path, png_bytes in media.media_files.items():
            # PNGs are already compressed; store cleanly like Word does
            zout.writestr(media_path, png_bytes, compress_type=zipfile.ZIP_STORED)

    os.replace(tmp_path, TARGET_DOCX)
    print(f"Successfully updated {TARGET_DOCX} ({TARGET_DOCX.stat().st_size:,} bytes)")
    print(f"  Embedded 39 new figures (Figures 3-41), deleted {deleted_placeholders} placeholder box tables.")
    return written_intros


def audit_docx(written_intros: list[str] | None = None) -> None:
    print("\n=== Running Automated OOXML Integrity & Compliance Audit ===")
    errors: list[str] = []

    with zipfile.ZipFile(TARGET_DOCX, "r") as z:
        names = set(z.namelist())

        # 1. XML well-formedness for every .xml and .rels entry
        xml_count = 0
        for name in sorted(names):
            if name.endswith(".xml") or name.endswith(".rels"):
                try:
                    ET.fromstring(z.read(name))
                    xml_count += 1
                except ET.ParseError as e:
                    errors.append(f"XML parse error in {name}: {e}")
        print(f"[CHECK 1] XML/RELS well-formedness: {xml_count} files parsed cleanly.")

        raw_doc = z.read("word/document.xml").decode("utf-8")
        doc = ET.fromstring(raw_doc.encode("utf-8"))
        rels = ET.fromstring(z.read("word/_rels/document.xml.rels"))

        # Check mc:Ignorable prefixes all declared on <w:document>
        m_root = re.search(r"<w:document[^>]*>", raw_doc)
        assert m_root is not None
        root_tag = m_root.group(0)
        m_ign = re.search(r'mc:Ignorable="([^"]+)"', root_tag)
        if m_ign:
            for pref in m_ign.group(1).split():
                if f"xmlns:{pref}=" not in root_tag:
                    errors.append(f"mc:Ignorable prefix '{pref}' missing xmlns declaration on <w:document>")
        print("[CHECK 2] mc:Ignorable namespace declarations verified.")

        # 2. Relationships & media resolution + unique rIds + unique docPr IDs
        rid_map: dict[str, str] = {}
        for rel in rels:
            rid = rel.attrib["Id"]
            if rid in rid_map:
                errors.append(f"Duplicate relationship Id: {rid}")
            rid_map[rid] = rel.attrib["Target"]

        blips = doc.findall(f".//{A}blip")
        embed_rids = [b.attrib.get(f"{R}embed") for b in blips if b.attrib.get(f"{R}embed")]
        missing_media = []
        for rid in embed_rids:
            if rid not in rid_map:
                errors.append(f"Missing relationship for blip embed {rid}")
                continue
            target_path = "word/" + rid_map[rid].lstrip("/")
            if target_path not in names:
                missing_media.append((rid, target_path))
        if missing_media:
            errors.append(f"Unresolved media targets: {missing_media}")

        docpr_ids = [el.attrib.get("id") for el in doc.findall(f".//{WP}docPr")]
        if len(docpr_ids) != len(set(docpr_ids)):
            dups = {x for x in docpr_ids if docpr_ids.count(x) > 1}
            errors.append(f"Duplicate wp:docPr/@id values: {dups}")

        new_media_count = sum(1 for n in names if re.match(r"^word/media/image(1[1-9]|[2-4][0-9])\.png$", n))
        if new_media_count != 39:
            errors.append(f"Expected 39 new media files (image11..image49.png), found {new_media_count}")
        print(
            f"[CHECK 3] Media & Drawings: {len(embed_rids)} blips resolved, "
            f"{new_media_count} new PNGs in word/media/, {len(docpr_ids)} unique wp:docPr IDs."
        )

        # 3. Sequential captions Figure 1. through Figure 41., zero Figure X., zero Stage Placeholders
        body = doc.find(f"{W}body")
        assert body is not None
        paras = [c for c in body if c.tag == f"{W}p"]
        tbls = [c for c in body if c.tag == f"{W}tbl"]

        fig_captions: list[tuple[int, str]] = []
        fig_x_hits: list[str] = []
        for p in paras:
            t = p_text(p).strip()
            m_cap = re.match(r"^Figure\s+(\d+)\.\s+(.+)$", t)
            if m_cap:
                fig_captions.append((int(m_cap.group(1)), t))
            if "Figure X." in t:
                fig_x_hits.append(t[:80])

        cap_nums = [n for n, _ in fig_captions]
        expected_nums = list(range(1, 42))
        if cap_nums != expected_nums:
            errors.append(f"Figure captions mismatch! Got {cap_nums}, expected 1..41")
        if fig_x_hits:
            errors.append(f"Remaining 'Figure X.' placeholders found: {fig_x_hits}")

        # Verify every newly embedded Figure 3..41 has centered <wp:inline> immediately before caption
        children = list(body)
        inline_ok = 0
        for idx, el in enumerate(children):
            if el.tag == f"{W}p":
                t = p_text(el).strip()
                m_cap = re.match(r"^Figure\s+(\d+)\.\s+", t)
                if m_cap and int(m_cap.group(1)) >= 3:
                    prev = children[idx - 1]
                    if prev.tag != f"{W}p" or prev.find(f".//{WP}inline") is None:
                        errors.append(f"Figure {m_cap.group(1)} caption not preceded by <wp:inline> image")
                    elif prev.find(f".//{WP}anchor") is not None:
                        errors.append(f"Figure {m_cap.group(1)} uses floating <wp:anchor>")
                    else:
                        inline_ok += 1
                    # Also verify intro paragraph precedes image with keepNext
                    intro_el = children[idx - 2]
                    if intro_el.tag != f"{W}p" or intro_el.find(f"{W}pPr/{W}keepNext") is None:
                        errors.append(f"Figure {m_cap.group(1)} intro/bullet missing <w:keepNext/>")
        print(f"[CHECK 4] Sequential captions Figure 1..41 verified; {inline_ok}/39 inline figures + keepNext verified.")

        # 4. Placeholder tables removed & Tables 1-10 intact with single spacing
        placeholder_tbls = []
        for ti, tbl in enumerate(tbls, start=1):
            tt = "".join(t.text or "" for t in tbl.findall(f".//{W}t"))
            if "[Stage " in tt and "Placeholder" in tt:
                placeholder_tbls.append((ti, tt[:80]))
        if placeholder_tbls:
            errors.append(f"Remaining placeholder tables: {placeholder_tbls}")

        # Verify Table 1..Table 10 captions and single-spaced cells inside their following tables
        found_tables = []
        for idx, el in enumerate(children):
            if el.tag == f"{W}p":
                t = p_text(el).strip()
                m_t = re.match(r"^Table\s+(10|[1-9])\.\s+", t)
                if m_t:
                    tnum = int(m_t.group(1))
                    found_tables.append(tnum)
                    nxt = children[idx + 1]
                    if nxt.tag != f"{W}tbl":
                        errors.append(f"Table {tnum} caption not followed by <w:tbl>")
                    else:
                        cell_lines = {
                            p.find(f"{W}pPr/{W}spacing").attrib.get(f"{W}line")
                            for p in nxt.findall(f".//{W}p")
                            if p.find(f"{W}pPr/{W}spacing") is not None
                        }
                        if cell_lines != {"240"}:
                            errors.append(f"Table {tnum} cell spacing altered: {cell_lines}")
        if found_tables != list(range(1, 11)):
            errors.append(f"Expected Tables 1..10 intact, found: {found_tables}")
        print(f"[CHECK 5] Zero placeholder tables; Tables 1-10 intact with line='240' single spacing.")

        # 5. LIST OF FIGURES (P0176-P0177) untouched & Word comment id=211 intact
        if p_text(paras[176]).strip() != "LIST OF FIGURES" or p_text(paras[177]).strip() != "":
            errors.append(f"LIST OF FIGURES P0176-P0177 altered: {p_text(paras[176])!r}, {p_text(paras[177])!r}")
        c_ids = [el.attrib.get(f"{W}id") for el in doc.findall(f".//{W}commentRangeStart")]
        if "211" not in c_ids or "word/comments.xml" not in names:
            errors.append(f"Word comment id=211 missing! commentRangeStart={c_ids}")
        print(f"[CHECK 6] LIST OF FIGURES (P0176-P0177) untouched; Word comment id=211 intact.")

        # 6. Zero em-dashes and zero banned terms in newly written/revised prose
        if written_intros is not None:
            bad_em = [s[:80] for s in written_intros if "\u2014" in s or "—" in s]
            if bad_em:
                errors.append(f"Em-dash found in newly written prose: {bad_em}")
            banned_words = [
                r"\bmoreover\b", r"\bfurthermore\b", r"\badditionally\b",
                r"\brobust\b", r"\bseamless\b", r"\bcomprehensive\b", r"\bstreamlined\b",
                r"\bresearchers?\b", r"\bthis study\b", r"\bthe study\b",
            ]
            bad_style = []
            for s in written_intros:
                for pat in banned_words:
                    if re.search(pat, s, re.I):
                        bad_style.append((pat, s[:80]))
            if bad_style:
                errors.append(f"Banned cliché/non-USM term in newly written prose: {bad_style}")
            print(f"[CHECK 7] All {len(written_intros)} newly written/revised intros verified: 0 em-dashes, 0 clichés, USM terminology clean.")

        # 7. USM Methodology spacing audit across Phase 1..end of Gantt Chart
        start_idx = None
        end_idx = None
        for idx, el in enumerate(children):
            if el.tag == f"{W}p":
                t = p_text(el).strip()
                if t == "Phase 1: Requirements Analysis" and start_idx is None:
                    start_idx = idx
                elif t == "LITERATURE CITED" and end_idx is None:
                    end_idx = idx
        assert start_idx is not None and end_idx is not None

        # Verify sectPr paragraph right before LITERATURE CITED is preserved
        if children[end_idx - 1].find(f".//{W}sectPr") is None:
            errors.append("Chapter 3 trailing sectPr paragraph before LITERATURE CITED is missing!")

        heading_checks = 0
        body_checks = 0
        for idx in range(start_idx, end_idx - 1):
            el = children[idx]
            if el.tag != f"{W}p":
                continue
            t = p_text(el).strip()
            sp = el.find(f"{W}pPr/{W}spacing")
            line_val = sp.attrib.get(f"{W}line") if sp is not None else None
            before_val = sp.attrib.get(f"{W}before") if sp is not None else None
            after_val = sp.attrib.get(f"{W}after") if sp is not None else None

            if t in SECTION_HEADINGS:
                heading_checks += 1
                if (line_val, before_val, after_val) != ("240", "0", "0"):
                    errors.append(f"Heading '{t}' spacing not (240,0,0): {(line_val, before_val, after_val)}")
                # Check 3 spacers before (or 2 if immediate child heading)
                expected_pre = 2 if t in IMMEDIATE_CHILD_HEADINGS else 3
                for k in range(1, expected_pre + 1):
                    pre = children[idx - k]
                    pre_sp = pre.find(f"{W}pPr/{W}spacing")
                    if pre.tag != f"{W}p" or p_text(pre).strip() != "" or pre_sp is None or pre_sp.attrib.get(f"{W}line") != "240":
                        errors.append(f"Heading '{t}' missing spacer -{k} (expected {expected_pre} single-spaced blank lines)")
                # Check 2 spacers after
                for k in range(1, 3):
                    post = children[idx + k]
                    post_sp = post.find(f"{W}pPr/{W}spacing")
                    if post.tag != f"{W}p" or p_text(post).strip() != "" or post_sp is None or post_sp.attrib.get(f"{W}line") != "240":
                        errors.append(f"Heading '{t}' missing post-spacer +{k} (expected 2 single-spaced blank lines)")
            elif t == "" and el.find(f".//{WP}inline") is None:
                if line_val != "240" or after_val != "0":
                    errors.append(f"Empty spacer at body[{idx}] not single-spaced (240/0): {sp.attrib if sp is not None else None}")
            elif el.find(f".//{WP}inline") is not None:
                if line_val != "240":
                    errors.append(f"Inline image paragraph at body[{idx}] line != 240: {line_val}")
            elif re.match(r"^Figure\s+\d+\.\s+", t):
                if line_val != "240":
                    errors.append(f"Figure caption '{t[:40]}' line != 240: {line_val}")
            elif re.match(r"^Table\s+(10|[1-9])\.\s+", t):
                if line_val != "240":
                    errors.append(f"Table caption '{t[:40]}' line != 240: {line_val}")
            else:
                body_checks += 1
                if (line_val, before_val, after_val) != ("480", "0", "0"):
                    errors.append(f"Non-table prose '{t[:50]}' not double-spaced (480,0,0): {(line_val, before_val, after_val)}")

        print(
            f"[CHECK 8] USM Methodology spacing verified across {heading_checks} headings/subheadings "
            f"and {body_checks} double-spaced body/list/FR/fallback/intro paragraphs."
        )

    if errors:
        print("\nAUDIT FAILED:")
        for err in errors:
            print("  - " + err)
        sys.exit(1)
    print("\nALL AUDIT CHECKS PASSED (0 errors).")


if __name__ == "__main__":
    intros = build_docx()
    audit_docx(intros)
