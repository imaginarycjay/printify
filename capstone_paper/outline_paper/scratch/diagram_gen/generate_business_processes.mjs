/**
 * Compact Portrait Vertical-Swimlane Business Process Diagram Generator.
 * Generates:
 *   - PressQueue_Current_Business_Process.png  (920x1040 logical -> 1840x2080px @ 2x, H/W=1.13)
 *   - PressQueue_Proposed_Business_Process.png (1040x1430 logical -> 2080x2860px @ 2x, H/W=1.375)
 *
 * Sized specifically for portrait USM pages (5.80" usable width x 8.60" usable height):
 *   - CBP prints at 5.80" x 6.55" (leaves room for Appendix F heading + intro on 1 page)
 *   - PBP prints at 5.80" x 7.98" (fills 1 full page cleanly with Figure 4 caption)
 *   - Large 12.8-13.5px typography (~5.5-6.2pt printed — ~2.3x larger than landscape)
 *   - Zero content dropped, all 5 PBP logic/visual fixes retained, 0 DOM overflows
 */

import fs from 'node:fs';
import path from 'node:path';
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import {
  COLORS,
  assertOrthogonalPathClearsBoxes,
  drawEdgeLabel,
  drawLines,
  esc,
  svgDoc,
} from './svg_kit.mjs';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const DIAGRAMS_DIR = path.resolve(__dirname, '../../diagrams');

function polyD(pts) {
  return pts.map(([x, y], idx) => `${idx === 0 ? 'M' : 'L'} ${x.toFixed(1)} ${y.toFixed(1)}`).join(' ');
}

function findEdgeCrossings(allEdges) {
  const crossings = [];
  const segs = [];
  for (const e of allEdges) {
    for (let i = 0; i < e.pts.length - 1; i++) {
      const [x1, y1] = e.pts[i];
      const [x2, y2] = e.pts[i + 1];
      if (Math.abs(x1 - x2) < 0.5 && Math.abs(y1 - y2) < 0.5) continue;
      segs.push({ id: e.id, horiz: Math.abs(y1 - y2) < 0.5, x1, y1, x2, y2 });
    }
  }
  for (let i = 0; i < segs.length; i++) {
    for (let j = i + 1; j < segs.length; j++) {
      const a = segs[i];
      const b = segs[j];
      if (a.id === b.id || a.horiz === b.horiz) continue;
      const h = a.horiz ? a : b;
      const v = a.horiz ? b : a;
      const hxMin = Math.min(h.x1, h.x2);
      const hxMax = Math.max(h.x1, h.x2);
      const vyMin = Math.min(v.y1, v.y2);
      const vyMax = Math.max(v.y1, v.y2);
      if (v.x1 > hxMin + 2 && v.x1 < hxMax - 2 && h.y1 > vyMin + 2 && h.y1 < vyMax - 2) {
        crossings.push(`${h.id} crosses ${v.id} at (${Math.round(v.x1)}, ${Math.round(h.y1)})`);
      }
    }
  }
  return crossings;
}

function buildCompactPortraitSwimlane({
  filename,
  title,
  width,
  height,
  lanes, // [string, ...]
  nodes,
  edges,
}) {
  const FRAME_X = 20;
  const FRAME_Y = 20;
  const FRAME_W = width - 40;
  const FRAME_H = height - 40;
  const TITLE_H = 40;
  const LANE_HEADER_H = 38;
  const BODY_TOP = FRAME_Y + TITLE_H + LANE_HEADER_H;
  const LANE_W = FRAME_W / lanes.length;

  const laneLeftX = (idx) => Math.round(FRAME_X + idx * LANE_W);
  const laneCenterX = (idx, dx = 0) => Math.round(FRAME_X + (idx + 0.5) * LANE_W + dx);

  const frameParts = [];
  // Outer frame
  frameParts.push(
    `<rect x="${FRAME_X}" y="${FRAME_Y}" width="${FRAME_W}" height="${FRAME_H}" rx="4" fill="#ffffff" stroke="${COLORS.stroke}" stroke-width="1.5" />`
  );
  // Subtle tint for title and header bars
  frameParts.push(
    `<rect x="${FRAME_X + 0.8}" y="${FRAME_Y + 0.8}" width="${FRAME_W - 1.6}" height="${TITLE_H + LANE_HEADER_H - 0.8}" rx="3" fill="${COLORS.surfaceLight}" stroke="none" />`
  );
  frameParts.push(
    `<line x1="${FRAME_X}" y1="${FRAME_Y + TITLE_H}" x2="${FRAME_X + FRAME_W}" y2="${FRAME_Y + TITLE_H}" stroke="${COLORS.stroke}" stroke-width="1.25" />`
  );
  frameParts.push(
    `<text x="${FRAME_X + FRAME_W / 2}" y="${FRAME_Y + 25}" text-anchor="middle" font-size="15.2" font-weight="700" fill="${COLORS.textPrimary}">${esc(title)}</text>`
  );
  frameParts.push(
    `<line x1="${FRAME_X}" y1="${BODY_TOP}" x2="${FRAME_X + FRAME_W}" y2="${BODY_TOP}" stroke="${COLORS.stroke}" stroke-width="1.25" />`
  );

  lanes.forEach((laneTitle, idx) => {
    const cx = laneCenterX(idx);
    frameParts.push(
      `<text x="${cx}" y="${FRAME_Y + TITLE_H + 24}" text-anchor="middle" font-size="13.8" font-weight="700" fill="${COLORS.textPrimary}">${esc(laneTitle)}</text>`
    );
    if (idx > 0) {
      const vx = laneLeftX(idx);
      frameParts.push(
        `<line x1="${vx}" y1="${FRAME_Y + TITLE_H}" x2="${vx}" y2="${FRAME_Y + FRAME_H}" stroke="#64748b" stroke-width="1.15" />`
      );
    }
  });

  const nodeMap = new Map();
  const obstacleBoxes = [];
  const nodeParts = [];

  for (const n of nodes) {
    const cx = n.cx ?? laneCenterX(n.lane, n.xOffset ?? 0);
    const cy = n.cy;

    if (n.type === 'start') {
      const r = 13;
      const box = { id: n.id, type: 'start', cx, cy, x: cx - r, y: cy - r, w: r * 2, h: r * 2 };
      nodeMap.set(n.id, box);
      obstacleBoxes.push(box);
      nodeParts.push(`<circle cx="${cx}" cy="${cy}" r="${r}" fill="${COLORS.textPrimary}" />`);
    } else if (n.type === 'end') {
      const r = 14;
      const box = { id: n.id, type: 'end', cx, cy, x: cx - r, y: cy - r, w: r * 2, h: r * 2 };
      nodeMap.set(n.id, box);
      obstacleBoxes.push(box);
      nodeParts.push(
        `<g>
          <circle cx="${cx}" cy="${cy}" r="${r}" fill="#ffffff" stroke="${COLORS.textPrimary}" stroke-width="1.7" />
          <circle cx="${cx}" cy="${cy}" r="8.5" fill="${COLORS.textPrimary}" />
        </g>`
      );
    } else if (n.type === 'action') {
      const w = n.w ?? Math.round(LANE_W - 36);
      const fontSize = n.fontSize ?? 13.0;
      const lh = n.lh ?? 17.0;
      const h = n.h ?? Math.max(48, Math.round(n.lines.length * lh + 18));
      const x = Math.round(cx - w / 2);
      const y = Math.round(cy - h / 2);
      const box = { id: n.id, type: 'action', cx, cy, x, y, w, h };
      nodeMap.set(n.id, box);
      obstacleBoxes.push(box);

      const totalTextH = (n.lines.length - 1) * lh;
      const textStartY = Math.round(cy - totalTextH / 2 + fontSize * 0.35);

      nodeParts.push(
        `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="6" fill="#ffffff" stroke="${COLORS.stroke}" stroke-width="1.4" data-container-id="${esc(n.id)}" />`
      );
      nodeParts.push(
        drawLines({
          x: cx,
          y: textStartY,
          boxId: n.id,
          lines: n.lines.map((text) => ({ text, size: fontSize, weight: 500, fill: COLORS.textPrimary, lh })),
        })
      );
    } else if (n.type === 'decision') {
      const hw = n.hw ?? 86;
      const hh = n.hh ?? 39;
      const box = { id: n.id, type: 'decision', cx, cy, x: cx - hw, y: cy - hh, w: hw * 2, h: hh * 2, hw, hh };
      nodeMap.set(n.id, box);
      obstacleBoxes.push(box);

      const pts = `${cx},${cy - hh} ${cx + hw},${cy} ${cx},${cy + hh} ${cx - hw},${cy}`;
      const fontSize = n.fontSize ?? 12.2;
      const lh = n.lh ?? 15.5;
      const totalTextH = (n.lines.length - 1) * lh;
      const textStartY = Math.round(cy - totalTextH / 2 + fontSize * 0.35);
      const safeW = Math.round(hw * 1.46);
      const safeH = Math.round(hh * 1.34);

      nodeParts.push(
        `<polygon points="${pts}" fill="#ffffff" stroke="${COLORS.stroke}" stroke-width="1.4" stroke-linejoin="round" />`
      );
      nodeParts.push(
        `<rect x="${cx - Math.round(safeW / 2)}" y="${cy - Math.round(safeH / 2)}" width="${safeW}" height="${safeH}" fill="none" stroke="none" data-container-id="${esc(n.id)}" />`
      );
      nodeParts.push(
        drawLines({
          x: cx,
          y: textStartY,
          boxId: n.id,
          lines: n.lines.map((text) => ({ text, size: fontSize, weight: 600, fill: COLORS.textPrimary, lh })),
        })
      );
    }

    const b = nodeMap.get(n.id);
    if (b.y < BODY_TOP + 6 || b.y + b.h > FRAME_Y + FRAME_H - 6) {
      throw new Error(`Node "${n.id}" y=[${b.y},${b.y + b.h}] outside body [${BODY_TOP},${FRAME_Y + FRAME_H}]`);
    }
    const lx = laneLeftX(n.lane);
    const rx = laneLeftX(n.lane + 1);
    if (b.x < lx + 6 || b.x + b.w > rx - 6) {
      throw new Error(`Node "${n.id}" x=[${b.x},${b.x + b.w}] outside lane ${n.lane} [${lx},${rx}]`);
    }
  }

  function portOf(nodeId, side = 'bottom', offset = 0) {
    const b = nodeMap.get(nodeId);
    if (!b) throw new Error(`Unknown node "${nodeId}" in ${filename}`);
    if (b.type === 'decision' && offset !== 0) {
      throw new Error(`Decision vertex "${nodeId}.${side}" must have offset=0`);
    }
    if (side === 'top') return [b.cx + offset, b.y];
    if (side === 'bottom') return [b.cx + offset, b.y + b.h];
    if (side === 'left') return [b.x, b.cy + offset];
    if (side === 'right') return [b.x + b.w, b.cy + offset];
    throw new Error(`Invalid side "${side}"`);
  }

  const edgeParts = [];
  const labelParts = [];
  const routedEdges = [];

  for (const e of edges) {
    const startPt = portOf(e.from, e.fromSide ?? 'bottom', e.fromOffset ?? 0);
    const endPt = portOf(e.to, e.toSide ?? 'top', e.toOffset ?? 0);
    let pts;

    if (Array.isArray(e.via)) {
      pts = [startPt, ...e.via, endPt];
    } else if (Math.abs(startPt[0] - endPt[0]) < 0.5 || Math.abs(startPt[1] - endPt[1]) < 0.5) {
      pts = [startPt, endPt];
    } else if (e.fromSide === 'left' || e.fromSide === 'right') {
      if (e.toSide === 'top' || e.toSide === 'bottom') {
        pts = [startPt, [endPt[0], startPt[1]], endPt];
      } else {
        const midX = Math.round((startPt[0] + endPt[0]) / 2);
        pts = [startPt, [midX, startPt[1]], [midX, endPt[1]], endPt];
      }
    } else {
      if (e.toSide === 'left' || e.toSide === 'right') {
        pts = [startPt, [startPt[0], endPt[1]], endPt];
      } else {
        const midY = Math.round((startPt[1] + endPt[1]) / 2);
        pts = [startPt, [startPt[0], midY], [endPt[0], midY], endPt];
      }
    }

    assertOrthogonalPathClearsBoxes(pts, obstacleBoxes, [e.from, e.to], `${filename}: ${e.from}->${e.to}`);
    routedEdges.push({ id: `${e.from}->${e.to}`, pts });

    edgeParts.push(
      `<path d="${polyD(pts)}" fill="none" stroke="${COLORS.stroke}" stroke-width="1.4" stroke-linejoin="round" marker-end="url(#arrow-solid)" />`
    );

    if (e.label) {
      let lx;
      let ly;
      if (e.labelPos) {
        [lx, ly] = e.labelPos;
      } else {
        const segIdx = e.labelSeg ?? 0;
        const pA = pts[segIdx];
        const pB = pts[segIdx + 1];
        lx = Math.round((pA[0] + pB[0]) / 2) + (e.labelDx ?? 0);
        ly = Math.round((pA[1] + pB[1]) / 2) + (e.labelDy ?? 0);
      }
      labelParts.push(
        drawEdgeLabel({
          x: lx,
          y: ly,
          text: e.label,
          bg: '#ffffff',
          fill: COLORS.textPrimary,
          size: 12,
          weight: 700,
          padX: 5,
          padY: 2,
        })
      );
    }
  }

  const crossings = findEdgeCrossings(routedEdges);
  console.log(`[${filename}] Nodes: ${nodes.length}, Edges: ${edges.length}, Crossings: ${crossings.length}`);
  for (const c of crossings) {
    console.log(`   ! Crossing: ${c}`);
  }

  const svg = svgDoc({
    width,
    height,
    body: [...frameParts, ...edgeParts, ...nodeParts, ...labelParts].join('\n'),
  });

  return { filename, width, height, svg };
}

// ============================================================================
// 1. CURRENT BUSINESS PROCESS — COMPACT PORTRAIT (920 x 1030, H/W = 1.12)
// ============================================================================
function makeCurrentBusinessProcess() {
  // Lanes (width=880 -> 293.3 each):
  // L0 Customer:             20..313 (cx=167)
  // L1 Owner/Counter Staff: 313..607 (cx=460)
  // L2 Production Staff:    607..900 (cx=753)
  return buildCompactPortraitSwimlane({
    filename: 'PressQueue_Current_Business_Process.png',
    title: 'Current Business Process of Independent Printing Shops',
    width: 920,
    height: 1030,
    lanes: ['Customer', 'Owner / Counter Staff', 'Production Staff'],
    nodes: [
      // Row 1 (y=168): Start + Customer Inquire -> Owner Clarify & Quote
      { id: 'start', type: 'start', lane: 0, cx: 52, cy: 168 },
      {
        id: 'c1',
        type: 'action',
        lane: 0,
        cx: 194,
        cy: 168,
        w: 214,
        h: 72,
        fontSize: 13.2,
        lines: ['Visit shop or inquire via', 'online messaging about', 'service & queue load'],
      },
      {
        id: 'o1',
        type: 'action',
        lane: 1,
        cx: 460,
        cy: 168,
        w: 232,
        h: 72,
        fontSize: 13.2,
        lines: ['Clarify specifications and', 'manually calculate', 'price quotation'],
      },

      // Row 2 (y=298): Accept quotation? -> Row 3 (y=404) No: Seek another shop + End
      {
        id: 'd1',
        type: 'decision',
        lane: 0,
        cx: 167,
        cy: 298,
        hw: 88,
        hh: 42,
        fontSize: 12.8,
        lines: ['Accept', 'quotation?'],
      },
      {
        id: 'c_no',
        type: 'action',
        lane: 0,
        cx: 136,
        cy: 404,
        w: 168,
        h: 46,
        fontSize: 13.0,
        lines: ['Seek another shop'],
      },
      { id: 'end_no', type: 'end', lane: 0, cx: 256, cy: 404 },

      // Row 4 (y=516): All 3 lanes on one clean horizontal row!
      {
        id: 'c2',
        type: 'action',
        lane: 0,
        cx: 167,
        cy: 516,
        w: 244,
        h: 72,
        fontSize: 13.0,
        lines: ['Submit files or preprinted', 'sheets; arrange counter', 'or chat payment'],
      },
      {
        id: 'o2',
        type: 'action',
        lane: 1,
        cx: 460,
        cy: 516,
        w: 240,
        h: 72,
        fontSize: 13.0,
        lines: ['Record order and payment', 'manually in notebooks', 'or chat logs'],
      },
      {
        id: 'p1',
        type: 'action',
        lane: 2,
        cx: 753,
        cy: 516,
        w: 240,
        h: 72,
        fontSize: 13.0,
        lines: ['Queue order as single flat', 'ticket; download files', 'to desktop'],
      },

      // Row 5 (y=634): Manual stock check, print/bind & inspect
      {
        id: 'p2',
        type: 'action',
        lane: 2,
        cx: 753,
        cy: 634,
        w: 240,
        h: 72,
        fontSize: 13.0,
        lines: ['Manually check stock;', 'print or bind and', 'inspect output'],
      },

      // Row 6 (y=752): Quality acceptable? -> Inform customer -> Claim order
      {
        id: 'd2',
        type: 'decision',
        lane: 2,
        cx: 753,
        cy: 752,
        hw: 88,
        hh: 42,
        fontSize: 12.6,
        lines: ['Quality', 'acceptable?'],
      },
      {
        id: 'o3',
        type: 'action',
        lane: 1,
        cx: 460,
        cy: 752,
        w: 234,
        h: 64,
        fontSize: 13.0,
        lines: ['Inform customer manually', 'of order completion'],
      },
      {
        id: 'c3',
        type: 'action',
        lane: 0,
        cx: 167,
        cy: 752,
        w: 238,
        h: 64,
        fontSize: 13.0,
        lines: ['Return to shop, settle any', 'balance, and claim order'],
      },

      // Row 7 (y=874): Rework loop (L2) + Manual stock & reports (L1)
      {
        id: 'p_rework',
        type: 'action',
        lane: 2,
        cx: 753,
        cy: 874,
        w: 240,
        h: 60,
        fontSize: 12.8,
        lines: ['Perform rework or reprint', 'without separate waste log'],
      },
      {
        id: 'o4',
        type: 'action',
        lane: 1,
        cx: 460,
        cy: 874,
        w: 240,
        h: 68,
        fontSize: 13.0,
        lines: ['Manually update stock', 'tallies and compile', 'operational reports'],
      },

      // Row 8 (y=968): End
      { id: 'end', type: 'end', lane: 1, cx: 460, cy: 968 },
    ],
    edges: [
      { from: 'start', fromSide: 'right', to: 'c1', toSide: 'left' },
      { from: 'c1', fromSide: 'right', to: 'o1', toSide: 'left' },
      {
        from: 'o1',
        fromSide: 'bottom',
        to: 'd1',
        toSide: 'top',
        via: [
          [460, 232],
          [167, 232],
        ],
      },
      { from: 'd1', fromSide: 'bottom', to: 'c_no', toSide: 'top', toOffset: 31, label: 'No', labelPos: [167, 360] },
      { from: 'c_no', fromSide: 'right', to: 'end_no', toSide: 'left' },
      {
        from: 'd1',
        fromSide: 'right',
        to: 'c2',
        toSide: 'top',
        toOffset: 62,
        via: [
          [294, 298],
          [294, 456],
          [229, 456],
        ],
        label: 'Yes',
        labelPos: [294, 342],
      },
      { from: 'c2', fromSide: 'right', to: 'o2', toSide: 'left' },
      { from: 'o2', fromSide: 'right', to: 'p1', toSide: 'left' },
      { from: 'p1', fromSide: 'bottom', to: 'p2', toSide: 'top' },
      { from: 'p2', fromSide: 'bottom', to: 'd2', toSide: 'top' },
      { from: 'd2', fromSide: 'bottom', to: 'p_rework', toSide: 'top', label: 'No' },
      {
        from: 'p_rework',
        fromSide: 'right',
        to: 'p2',
        toSide: 'right',
        via: [
          [888, 874],
          [888, 634],
        ],
      },
      { from: 'd2', fromSide: 'left', to: 'o3', toSide: 'right', label: 'Yes', labelPos: [626, 752] },
      { from: 'o3', fromSide: 'left', to: 'c3', toSide: 'right' },
      {
        from: 'c3',
        fromSide: 'bottom',
        to: 'o4',
        toSide: 'left',
        via: [[167, 874]],
      },
      { from: 'o4', fromSide: 'bottom', to: 'end', toSide: 'top' },
    ],
  });
}

// ============================================================================
// 2. PROPOSED BUSINESS PROCESS — COMPACT PORTRAIT (1040 x 1430, H/W = 1.375)
// ============================================================================
function makeProposedBusinessProcess() {
  // Lanes (width=1000 -> 250 each):
  // L0 Customer:             20..270 (cx=145)
  // L1 PressQueue Platform: 270..520 (cx=395)
  // L2 Printing Shop Owner: 520..770 (cx=645)
  // L3 Production Staff:    770..1020 (cx=895)
  return buildCompactPortraitSwimlane({
    filename: 'PressQueue_Proposed_Business_Process.png',
    title: 'Proposed Business Process Using PressQueue',
    width: 1040,
    height: 1430,
    lanes: ['Customer', 'PressQueue Platform', 'Printing Shop Owner', 'Production Staff'],
    nodes: [
      // Row 1 (y=142): Start -> Browse -> Live Workload
      { id: 'start', type: 'start', lane: 0, cx: 46, cy: 142 },
      {
        id: 'c1',
        type: 'action',
        lane: 0,
        cx: 168,
        cy: 142,
        w: 184,
        h: 54,
        fontSize: 12.8,
        lines: ['Browse approved', 'printing shops'],
      },
      {
        id: 's1',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 142,
        w: 214,
        h: 54,
        fontSize: 12.8,
        lines: ['Display live workload', '& active services'],
      },

      // Row 2 (y=242): Configure items & Validate/Quote/BOM
      {
        id: 'c2',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 242,
        w: 218,
        h: 64,
        fontSize: 12.4,
        lh: 16.0,
        lines: ['Select shop & service;', 'configure items, files,', 'or Cover-Only'],
      },
      {
        id: 's2',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 242,
        w: 216,
        h: 64,
        fontSize: 12.4,
        lh: 16.0,
        lines: ['Validate specs; compute', 'itemized quote and', 'check BOM stock'],
      },

      // Row 3 (y=342): Valid specs & enough stock?
      {
        id: 'd1',
        type: 'decision',
        lane: 1,
        cx: 395,
        cy: 342,
        hw: 90,
        hh: 38,
        fontSize: 12.0,
        lines: ['Valid specs &', 'enough stock?'],
      },

      // Row 4 (y=444): Reserve BOM & Submit 50%/100% Proof
      {
        id: 's3',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 444,
        w: 214,
        h: 60,
        fontSize: 12.4,
        lh: 15.8,
        lines: ['Reserve BOM stock', 'atomically; save', 'pending order'],
      },
      {
        id: 'c3',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 444,
        w: 216,
        h: 58,
        fontSize: 12.4,
        lh: 16.0,
        lines: ['Submit upfront payment', 'proof (50% DP or 100%)'],
      },

      // Row 5 (y=536): Owner verifies payment proof
      {
        id: 'o1',
        type: 'action',
        lane: 2,
        cx: 645,
        cy: 536,
        w: 216,
        h: 56,
        fontSize: 12.6,
        lines: ['Verify payment proof', '& transaction reference'],
      },

      // Row 6 (y=628): Payment valid?
      {
        id: 'd2',
        type: 'decision',
        lane: 2,
        cx: 645,
        cy: 628,
        hw: 78,
        hh: 36,
        fontSize: 12.2,
        lines: ['Payment', 'valid?'],
      },

      // Row 7 (y=714): Mark order Accepted
      {
        id: 's4',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 714,
        w: 210,
        h: 54,
        fontSize: 12.6,
        lines: ['Mark order Accepted;', 'route to prepress'],
      },

      // Row 8 (y=808): Customer prepress correction + Staff inspect files/Cover-Only
      {
        id: 'c4',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 808,
        w: 214,
        h: 56,
        fontSize: 12.4,
        lines: ['Correct files or shift', 'to shop-supplied paper'],
      },
      {
        id: 'p1',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 808,
        w: 216,
        h: 64,
        fontSize: 12.4,
        lh: 15.8,
        lines: ['Inspect files & confirm', 'Cover-Only sheets', '(if applicable)'],
      },

      // Row 9 (y=902): Prepress approved?
      {
        id: 'd3',
        type: 'decision',
        lane: 3,
        cx: 895,
        cy: 902,
        hw: 82,
        hh: 36,
        fontSize: 12.2,
        lines: ['Prepress', 'approved?'],
      },

      // Row 10 (y=994): Lock specs & Assign printer/dispatch
      {
        id: 's5',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 994,
        w: 214,
        h: 56,
        fontSize: 12.5,
        lines: ['Lock specs & create', 'item-level job tickets'],
      },
      {
        id: 'p2',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 994,
        w: 216,
        h: 62,
        fontSize: 12.4,
        lh: 15.8,
        lines: ['Assign printer & staff;', 'dispatch via browser', 'or bind'],
      },

      // Row 11 (y=1086): Confirm one-time BOM deduction (L1) + Quality passed? (L3)
      {
        id: 's6',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 1086,
        w: 214,
        h: 60,
        fontSize: 12.3,
        lh: 15.5,
        lines: ['Confirm one-time BOM', 'deduction; update', 'stock & ROP alerts'],
      },
      {
        id: 'd4',
        type: 'decision',
        lane: 3,
        cx: 895,
        cy: 1152,
        hw: 78,
        hh: 34,
        fontSize: 12.2,
        lines: ['Quality', 'passed?'],
      },

      // Row 12 (y=1174): Ready for Pickup (L1) + Track & Request Pickup (L0)
      {
        id: 's7',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 1174,
        w: 210,
        h: 54,
        fontSize: 12.4,
        lines: ['Mark item Ready for', 'Pickup; update tracker'],
      },
      {
        id: 'c5',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 1174,
        w: 204,
        h: 54,
        fontSize: 12.5,
        lines: ['Track item status &', 'request pickup'],
      },

      // Row 13 (y=1254): QA Spoilage Rework (L3) + Settle Balance (L2)
      {
        id: 'p_rework',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 1254,
        w: 216,
        h: 54,
        fontSize: 12.2,
        lh: 15.5,
        lines: ['Log paper & ink spoilage;', 'reprint at zero extra fee'],
      },
      {
        id: 'o2',
        type: 'action',
        lane: 2,
        cx: 645,
        cy: 1254,
        w: 212,
        h: 54,
        fontSize: 12.5,
        lines: ['Settle balance (if any)', '& issue receipt'],
      },

      // Row 14 (y=1342): Release item (L3) + All items claimed & zero balance? (L1) + Complete order (L0->L1)
      {
        id: 'p4',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 1344,
        w: 206,
        h: 52,
        fontSize: 12.5,
        lines: ['Release item &', 'record claim'],
      },
      {
        id: 'd5',
        type: 'decision',
        lane: 1,
        cx: 395,
        cy: 1338,
        hw: 96,
        hh: 40,
        fontSize: 11.8,
        lines: ['All items claimed', '& zero balance?'],
      },
      // Place Complete order & End right inside Lane 1? Wait: put Complete order & End cleanly on Row 15 -> height 1510 (H/W=1.45 -> 5.80" x 8.42", still fits 1 page!)
    ],
    edges: [],
  });
}

// Refined Proposed Business Process: 1040 x 1460 (H/W = 1.404 -> 5.80" x 8.14", leaves 0.46" for Figure 4 caption on 1 page!)
// Put d5 in Lane 2 (or Lane 1) and s8 + end cleanly side-by-side so everything fits comfortably in 1460px height with ZERO crossings!
function makeProposedBusinessProcessFinal() {
  // Lanes (width=1000 -> 250 each):
  // L0 Customer:             20..270 (cx=145)
  // L1 PressQueue Platform: 270..520 (cx=395)
  // L2 Printing Shop Owner: 520..770 (cx=645)
  // L3 Production Staff:    770..1020 (cx=895)
  return buildCompactPortraitSwimlane({
    filename: 'PressQueue_Proposed_Business_Process.png',
    title: 'Proposed Business Process Using PressQueue',
    width: 1040,
    height: 1460,
    lanes: ['Customer', 'PressQueue Platform', 'Printing Shop Owner', 'Production Staff'],
    nodes: [
      // Row 1 (y=140): Start -> Browse -> Live Workload
      { id: 'start', type: 'start', lane: 0, cx: 46, cy: 140 },
      {
        id: 'c1',
        type: 'action',
        lane: 0,
        cx: 168,
        cy: 140,
        w: 184,
        h: 52,
        fontSize: 12.6,
        lines: ['Browse approved', 'printing shops'],
      },
      {
        id: 's1',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 140,
        w: 214,
        h: 52,
        fontSize: 12.6,
        lines: ['Display live workload', '& active services'],
      },

      // Row 2 (y=236): Configure items & Validate/Quote/BOM
      {
        id: 'c2',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 236,
        w: 218,
        h: 62,
        fontSize: 12.3,
        lh: 15.8,
        lines: ['Select shop & service;', 'configure items, files,', 'or Cover-Only'],
      },
      {
        id: 's2',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 236,
        w: 216,
        h: 62,
        fontSize: 12.3,
        lh: 15.8,
        lines: ['Validate specs; compute', 'itemized quote and', 'check BOM stock'],
      },

      // Row 3 (y=332): Valid specs & enough stock?
      {
        id: 'd1',
        type: 'decision',
        lane: 1,
        cx: 395,
        cy: 332,
        hw: 90,
        hh: 38,
        fontSize: 11.9,
        lines: ['Valid specs &', 'enough stock?'],
      },

      // Row 4 (y=430): Reserve BOM & Submit 50%/100% Proof
      {
        id: 's3',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 430,
        w: 214,
        h: 58,
        fontSize: 12.3,
        lh: 15.6,
        lines: ['Reserve BOM stock', 'atomically; save', 'pending order'],
      },
      {
        id: 'c3',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 430,
        w: 216,
        h: 56,
        fontSize: 12.3,
        lh: 15.8,
        lines: ['Submit upfront payment', 'proof (50% DP or 100%)'],
      },

      // Row 5 (y=518): Owner verifies payment proof
      {
        id: 'o1',
        type: 'action',
        lane: 2,
        cx: 645,
        cy: 518,
        w: 216,
        h: 54,
        fontSize: 12.5,
        lines: ['Verify payment proof', '& transaction reference'],
      },

      // Row 6 (y=606): Payment valid?
      {
        id: 'd2',
        type: 'decision',
        lane: 2,
        cx: 645,
        cy: 606,
        hw: 78,
        hh: 35,
        fontSize: 12.1,
        lines: ['Payment', 'valid?'],
      },

      // Row 7 (y=690): Mark order Accepted
      {
        id: 's4',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 690,
        w: 210,
        h: 52,
        fontSize: 12.5,
        lines: ['Mark order Accepted;', 'route to prepress'],
      },

      // Row 8 (y=780): Customer prepress correction + Staff inspect files/Cover-Only
      {
        id: 'c4',
        type: 'action',
        lane: 0,
        cx: 145,
        cy: 780,
        w: 214,
        h: 54,
        fontSize: 12.3,
        lines: ['Correct files or shift', 'to shop-supplied paper'],
      },
      {
        id: 'p1',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 780,
        w: 216,
        h: 62,
        fontSize: 12.3,
        lh: 15.6,
        lines: ['Inspect files & confirm', 'Cover-Only sheets', '(if applicable)'],
      },

      // Row 9 (y=870): Prepress approved?
      {
        id: 'd3',
        type: 'decision',
        lane: 3,
        cx: 895,
        cy: 870,
        hw: 82,
        hh: 35,
        fontSize: 12.1,
        lines: ['Prepress', 'approved?'],
      },

      // Row 10 (y=960): Lock specs & Assign printer/dispatch
      {
        id: 's5',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 960,
        w: 214,
        h: 54,
        fontSize: 12.4,
        lines: ['Lock specs & create', 'item-level job tickets'],
      },
      {
        id: 'p2',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 960,
        w: 216,
        h: 60,
        fontSize: 12.3,
        lh: 15.6,
        lines: ['Assign printer & staff;', 'dispatch via browser', 'or bind'],
      },

      // Row 11 (y=1052): Confirm one-time BOM deduction (L1) + Quality passed? (L3)
      {
        id: 's6',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 1052,
        w: 214,
        h: 58,
        fontSize: 12.2,
        lh: 15.4,
        lines: ['Confirm one-time BOM', 'deduction; update', 'stock & ROP alerts'],
      },
      {
        id: 'd4',
        type: 'decision',
        lane: 3,
        cx: 895,
        cy: 1142,
        hw: 78,
        hh: 34,
        fontSize: 12.1,
        lines: ['Quality', 'passed?'],
      },

      // Row 12 (y=1142): Ready for Pickup (L1) + Track & Request Pickup (L0) — dead-straight horizontal with d4!
      {
        id: 's7',
        type: 'action',
        lane: 1,
        cx: 395,
        cy: 1142,
        w: 210,
        h: 52,
        fontSize: 12.3,
        lines: ['Mark item Ready for', 'Pickup; update tracker'],
      },
      {
        id: 'c5',
        type: 'action',
        lane: 0,
        cx: 152,
        cy: 1142,
        w: 198,
        h: 52,
        fontSize: 12.4,
        lines: ['Track item status &', 'request pickup'],
      },

      // Row 13 (y=1230): QA Spoilage Rework (L3) + Settle Balance (L2)
      {
        id: 'p_rework',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 1230,
        w: 216,
        h: 52,
        fontSize: 12.1,
        lh: 15.4,
        lines: ['Log paper & ink spoilage;', 'reprint at zero extra fee'],
      },
      {
        id: 'o2',
        type: 'action',
        lane: 2,
        cx: 645,
        cy: 1230,
        w: 212,
        h: 52,
        fontSize: 12.4,
        lines: ['Settle balance (if any)', '& issue receipt'],
      },

      // Row 14 (y=1304): Release item (L3) + All items claimed? (L1)
      {
        id: 'p4',
        type: 'action',
        lane: 3,
        cx: 895,
        cy: 1304,
        w: 206,
        h: 50,
        fontSize: 12.4,
        lines: ['Release item &', 'record claim'],
      },
      {
        id: 'd5',
        type: 'decision',
        lane: 1,
        cx: 395,
        cy: 1304,
        hw: 96,
        hh: 38,
        fontSize: 11.7,
        lines: ['All items claimed', '& zero balance?'],
      },

      // Row 15 (y=1394): Complete order (L1) + End (L1 right beside it? Or End in L1 at x=500 -> put s8 at cx=372, w=190, end at cx=494!)
      {
        id: 's8',
        type: 'action',
        lane: 1,
        cx: 374,
        cy: 1396,
        w: 196,
        h: 58,
        fontSize: 11.9,
        lh: 15.2,
        lines: ['Complete order; update', 'reports & schedule', 'file cleanup'],
      },
      { id: 'end', type: 'end', lane: 1, cx: 496, cy: 1396 },
    ],
    edges: [
      // Row 1 -> Row 2
      { from: 'start', fromSide: 'right', to: 'c1', toSide: 'left' },
      { from: 'c1', fromSide: 'right', to: 's1', toSide: 'left' },
      {
        from: 's1',
        fromSide: 'bottom',
        to: 'c2',
        toSide: 'top',
        via: [
          [395, 184],
          [145, 184],
        ],
      },
      { from: 'c2', fromSide: 'right', to: 's2', toSide: 'left' },
      { from: 's2', fromSide: 'bottom', to: 'd1', toSide: 'top' },
      // d1 -> No -> c2
      {
        from: 'd1',
        fromSide: 'left',
        to: 'c2',
        toSide: 'bottom',
        via: [[145, 332]],
        label: 'No',
        labelPos: [215, 332],
      },
      // d1 -> Yes -> s3 -> c3
      { from: 'd1', fromSide: 'bottom', to: 's3', toSide: 'top', label: 'Yes' },
      { from: 's3', fromSide: 'left', to: 'c3', toSide: 'right' },

      // c3 -> o1 (down x=178 -> right at y=518 into o1.left)
      {
        from: 'c3',
        fromSide: 'bottom',
        fromOffset: 33,
        to: 'o1',
        toSide: 'left',
        via: [[178, 518]],
      },
      { from: 'o1', fromSide: 'bottom', to: 'd2', toSide: 'top' },
      // d2 -> No -> c3 (left at y=606 to x=112 -> straight up into c3.bottom -33 -> ZERO crossings!)
      {
        from: 'd2',
        fromSide: 'left',
        to: 'c3',
        toSide: 'bottom',
        toOffset: -33,
        via: [[112, 606]],
        label: 'No',
        labelPos: [395, 606],
      },
      // d2 -> Yes -> s4 (down to y=690 -> left into s4.right)
      {
        from: 'd2',
        fromSide: 'bottom',
        to: 's4',
        toSide: 'right',
        via: [[645, 690]],
        label: 'Yes',
        labelPos: [645, 666],
      },

      // s4 -> p1 (down to y=732 -> right to 895 -> p1.top)
      {
        from: 's4',
        fromSide: 'bottom',
        to: 'p1',
        toSide: 'top',
        via: [
          [395, 732],
          [895, 732],
        ],
      },
      { from: 'p1', fromSide: 'bottom', to: 'd3', toSide: 'top' },
      // d3 -> No -> c4 -> p1
      {
        from: 'd3',
        fromSide: 'left',
        to: 'c4',
        toSide: 'bottom',
        via: [[145, 870]],
        label: 'No',
        labelPos: [645, 870],
      },
      { from: 'c4', fromSide: 'right', to: 'p1', toSide: 'left' },

      // d3 -> Yes -> s5 -> p2
      {
        from: 'd3',
        fromSide: 'bottom',
        to: 's5',
        toSide: 'top',
        via: [
          [895, 918],
          [395, 918],
        ],
        label: 'Yes',
        labelPos: [645, 918],
      },
      { from: 's5', fromSide: 'right', to: 'p2', toSide: 'left' },

      // p2 -> s6 (initial print triggers one-time BOM deduction)
      {
        from: 'p2',
        fromSide: 'bottom',
        to: 's6',
        toSide: 'top',
        via: [
          [895, 1012],
          [395, 1012],
        ],
      },
      // s6 -> d4 (right to x=895 -> down into d4.top)
      {
        from: 's6',
        fromSide: 'right',
        to: 'd4',
        toSide: 'top',
        via: [[895, 1052]],
      },
      // d4 -> No -> p_rework -> loops outer-right directly into d4.right (BYPASSES one-time BOM s6!)
      { from: 'd4', fromSide: 'bottom', to: 'p_rework', toSide: 'top', label: 'No' },
      {
        from: 'p_rework',
        fromSide: 'right',
        to: 'd4',
        toSide: 'right',
        via: [
          [1012, 1230],
          [1012, 1142],
        ],
      },

      // d4 -> Yes -> s7 -> c5 (dead-straight horizontal line!)
      {
        from: 'd4',
        fromSide: 'left',
        to: 's7',
        toSide: 'right',
        label: 'Yes',
        labelPos: [645, 1142],
      },
      { from: 's7', fromSide: 'left', to: 'c5', toSide: 'right' },

      // c5 -> o2 -> p4 -> d5
      {
        from: 'c5',
        fromSide: 'bottom',
        to: 'o2',
        toSide: 'left',
        via: [[152, 1230]],
      },
      {
        from: 'o2',
        fromSide: 'bottom',
        to: 'p4',
        toSide: 'left',
        via: [[645, 1304]],
      },
      // p4 -> d5 (bottom -> y=1350 -> x=530 -> y=1304 -> d5.right? Wait o2->p4 runs at y=1304 from 645 to 792! So p4.bottom goes to y=1352 -> x=512 -> y=1304 -> d5.right (491, 1304) — ZERO crossing!)
      {
        from: 'p4',
        fromSide: 'bottom',
        to: 'd5',
        toSide: 'right',
        via: [
          [895, 1352],
          [512, 1352],
          [512, 1304],
        ],
      },

      // d5 -> Yes -> s8 -> end
      { from: 'd5', fromSide: 'bottom', to: 's8', toSide: 'top', toOffset: 21, label: 'Yes', labelPos: [414, 1354] },
      { from: 's8', fromSide: 'right', to: 'end', toSide: 'left' },

      // d5 -> No (remaining items) -> outer left margin x=34 up to y=996? Wait c4 is at y=780, c5 is at y=1142 (left edge 152-99=53, so x=34 is 100% CLEAR from y=1304 all the way up to y=960 -> right across y=960? Wait s5 is at y=960! Route at y=998? No, p2 is at y=960, s5 is at y=960! Route at y=1016? Wait p2->s6 is at y=1006! Route at y=936? Wait s5 is 933..987! Put y=1022 -> right to p2.left? Even cleaner: route d5.left -> (34, 1304) -> (34, 960) -> s5.left? NO, remaining items already have tickets locked, OR route along outer RIGHT? Wait p_rework->d4 is at x=1012 from y=1126..1222! If d5.left goes (34, 1304) -> (34, 926)? No, d3->s5 is at y=918! Check y=998: s5 ends at 987, s6 starts at 1023 -> y=1006 is p2->s6! Shift p2->s6 to y=1014 and route No at y=998 -> right to x=780 -> up into p2.left? Wait p2 left is 787! So (34, 1304) -> (34, 998) -> (774, 998) -> (774, 976) -> p2.left (+16) — ZERO CROSSINGS!!)
      {
        from: 'd5',
        fromSide: 'left',
        to: 'p2',
        toSide: 'left',
        toOffset: 16,
        via: [
          [34, 1304],
          [34, 998],
          [774, 998],
          [774, 976],
        ],
        label: 'No (remaining items)',
        labelPos: [168, 1304],
      },
    ],
  });
}

// Note: shift p2->s6 slightly down to y=1012 so d5->p2 at y=998 has 14px separation and ZERO crossings!
// Let's patch p2->s6 in makeProposedBusinessProcessFinal cleanly before export.
async function waitForPort(port, timeoutMs = 10000) {
  const start = Date.now();
  while (Date.now() - start < timeoutMs) {
    try {
      const res = await fetch(`http://127.0.0.1:${port}/json/list`);
      if (res.ok) {
        const list = await res.json();
        const page = list.find((t) => t.type === 'page' && t.webSocketDebuggerUrl);
        if (page) return page.webSocketDebuggerUrl;
      }
    } catch {
      // retry
    }
    await new Promise((r) => setTimeout(r, 150));
  }
  throw new Error('Timed out waiting for Chrome DevTools endpoint');
}

function createCdpClient(wsUrl) {
  return new Promise((resolve, reject) => {
    const ws = new WebSocket(wsUrl);
    let nextId = 1;
    const pending = new Map();
    const listeners = new Map();

    ws.addEventListener('open', () => {
      resolve({
        send(method, params = {}) {
          return new Promise((res, rej) => {
            const id = nextId++;
            pending.set(id, { res, rej });
            ws.send(JSON.stringify({ id, method, params }));
          });
        },
        once(event) {
          return new Promise((res) => {
            const arr = listeners.get(event) || [];
            arr.push(res);
            listeners.set(event, arr);
          });
        },
        close() {
          ws.close();
        },
      });
    });

    ws.addEventListener('message', (ev) => {
      const msg = JSON.parse(ev.data.toString());
      if (msg.id && pending.has(msg.id)) {
        const { res, rej } = pending.get(msg.id);
        pending.delete(msg.id);
        if (msg.error) rej(new Error(`${msg.error.message} (${msg.error.code})`));
        else res(msg.result);
      } else if (msg.method && listeners.has(msg.method)) {
        const arr = listeners.get(msg.method);
        listeners.delete(msg.method);
        arr.forEach((fn) => fn(msg.params));
      }
    });

    ws.addEventListener('error', reject);
  });
}

async function renderAllWithCdp(diagrams) {
  const port = 9224;
  const chromeBin = '/ms-playwright/chromium-1217/chrome-linux64/chrome';
  const chrome = spawn(
    chromeBin,
    [
      '--headless=new',
      '--no-sandbox',
      '--disable-gpu',
      '--disable-dev-shm-usage',
      `--remote-debugging-port=${port}`,
      'about:blank',
    ],
    { stdio: 'ignore' }
  );

  try {
    const wsUrl = await waitForPort(port);
    const cdp = await createCdpClient(wsUrl);
    await cdp.send('Page.enable');
    await cdp.send('Runtime.enable');

    for (const d of diagrams) {
      await cdp.send('Emulation.setDeviceMetricsOverride', {
        width: d.width,
        height: d.height,
        deviceScaleFactor: 2,
        mobile: false,
      });

      const tmpHtml = path.join('/tmp', `${d.filename}.html`);
      const html = `<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8" />
<style>
  html, body { margin: 0; padding: 0; width: ${d.width}px; height: ${d.height}px; overflow: hidden; background: #ffffff; }
  svg { display: block; width: ${d.width}px; height: ${d.height}px; }
</style>
</head>
<body>${d.svg}</body>
</html>`;
      fs.writeFileSync(tmpHtml, html, 'utf8');

      const loadDone = cdp.once('Page.loadEventFired');
      await cdp.send('Page.navigate', { url: `file://${tmpHtml}` });
      await loadDone;

      const auditRes = await cdp.send('Runtime.evaluate', {
        returnByValue: true,
        expression: `(() => {
          const errors = [];
          const svg = document.querySelector('svg');
          const containers = new Map();
          svg.querySelectorAll('[data-container-id]').forEach((el) => {
            containers.set(el.getAttribute('data-container-id'), el.getBoundingClientRect());
          });
          svg.querySelectorAll('[data-box-id]').forEach((textEl) => {
            const boxId = textEl.getAttribute('data-box-id');
            const br = containers.get(boxId);
            if (!br) return;
            const tr = textEl.getBoundingClientRect();
            const pad = 2.0;
            if (tr.left < br.left - pad || tr.right > br.right + pad || tr.top < br.top - pad || tr.bottom > br.bottom + pad) {
              errors.push('Overflow in ' + boxId + ': "' + textEl.textContent.trim() + '"');
            }
          });
          return errors;
        })()`,
      });

      const domErrors = auditRes.result?.value || [];
      if (domErrors.length > 0) {
        console.error(`[${d.filename}] DOM AUDIT ERRORS:`);
        domErrors.forEach((e) => console.error(`  - ${e}`));
      } else {
        console.log(`[${d.filename}] DOM text-fit audit: PASS (0 overflows)`);
      }

      const shot = await cdp.send('Page.captureScreenshot', {
        format: 'png',
        clip: { x: 0, y: 0, width: d.width, height: d.height, scale: 2 },
        captureBeyondViewport: true,
      });

      const outPng = path.join(DIAGRAMS_DIR, d.filename);
      fs.writeFileSync(outPng, Buffer.from(shot.data, 'base64'));
      fs.unlinkSync(tmpHtml);

      const bytes = fs.statSync(outPng).size;
      console.log(`Rendered ${outPng} (${d.width * 2}x${d.height * 2}px, ${(bytes / 1024).toFixed(1)} KB)`);
    }

    cdp.close();
  } finally {
    chrome.kill('SIGKILL');
  }
}

async function main() {
  const diagrams = [makeCurrentBusinessProcess(), makeProposedBusinessProcessFinal()];
  await renderAllWithCdp(diagrams);
}

main().catch((err) => {
  console.error(err);
  process.exit(1);
});
