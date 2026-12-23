/**
 * PressQueue v2 — Shared 300 DPI Rush ID & Photo Gang-Sheet Studio Engine
 * Zero-dependency HTML5 Canvas cropper, face guide, shelf-packer, and 1:1 physical print exporter.
 */

const DPI = 300;

export const STANDARD_ID_SIZES = {
    '1x1': { key: '1x1', label: '1x1"', wIn: 1.0, hIn: 1.0 },
    '1.5x1.5': { key: '1.5x1.5', label: '1.5x1.5"', wIn: 1.5, hIn: 1.5 },
    '2x2': { key: '2x2', label: '2x2"', wIn: 2.0, hIn: 2.0 },
    'passport_35x45': { key: 'passport_35x45', label: 'Passport 35x45mm', wIn: 1.38, hIn: 1.77 },
};

export const SHEET_SPECS = {
    '4R': { key: '4R', label: '4R (4" x 6")', wIn: 4.0, hIn: 6.0, cssPage: '4in 6in', marginIn: 0.0, gapIn: 0.0 },
    '5R': { key: '5R', label: '5R (5" x 7")', wIn: 5.0, hIn: 7.0, cssPage: '5in 7in', marginIn: 0.0, gapIn: 0.0 },
    'A4': { key: 'A4', label: 'A4 (8.27" x 11.69")', wIn: 8.27, hIn: 11.69, cssPage: '210mm 297mm', marginIn: 0.15, gapIn: 0.08 },
};

const BG_SWATCHES = {
    keep_original: null,
    white: '#ffffff',
    royal_blue: '#1d4ed8',
    red: '#dc2626',
    light_grey: '#e2e8f0',
};

/**
 * Draw the cropped/adjusted portrait onto a target canvas rect with exact aspect ratio.
 */
function drawCroppedFrame(ctx, img, dx, dy, dw, dh, opts) {
    const {
        zoom = 1,
        panX = 0,
        panY = 0,
        rotateDeg = 0,
        brightness = 100,
        contrast = 100,
        fitMode = 'fill',
        bgColor = null,
        nametagText = '',
        isPolaroid = false,
    } = opts;

    ctx.save();
    ctx.beginPath();
    ctx.rect(dx, dy, dw, dh);
    ctx.clip();

    ctx.fillStyle = bgColor || '#ffffff';
    ctx.fillRect(dx, dy, dw, dh);

    let padTop = 0;
    let padSide = 0;
    let padBottom = 0;
    if (isPolaroid) {
        padSide = dw * 0.07;
        padTop = dw * 0.07;
        padBottom = dh * 0.21;
    } else if (fitMode === 'white_border') {
        const b = Math.min(dw, dh) * 0.035;
        padTop = b;
        padSide = b;
        padBottom = b;
    }

    const innerX = dx + padSide;
    const innerY = dy + padTop;
    const innerW = Math.max(1, dw - padSide * 2);
    const innerH = Math.max(1, dh - padTop - padBottom);

    ctx.save();
    ctx.beginPath();
    ctx.rect(innerX, innerY, innerW, innerH);
    ctx.clip();

    if (img) {
        const imgAspect = img.naturalWidth / Math.max(1, img.naturalHeight);
        const boxAspect = innerW / Math.max(1, innerH);

        let baseW = innerW;
        let baseH = innerH;
        if (fitMode === 'fit') {
            if (imgAspect > boxAspect) {
                baseW = innerW;
                baseH = innerW / imgAspect;
            } else {
                baseH = innerH;
                baseW = innerH * imgAspect;
            }
        } else {
            if (imgAspect > boxAspect) {
                baseH = innerH;
                baseW = innerH * imgAspect;
            } else {
                baseW = innerW;
                baseH = innerW / imgAspect;
            }
        }

        const drawW = baseW * zoom;
        const drawH = baseH * zoom;
        const cx = innerX + innerW / 2 + (panX / 100) * innerW * 0.5;
        const cy = innerY + innerH / 2 + (panY / 100) * innerH * 0.5;

        ctx.filter = `brightness(${brightness}%) contrast(${contrast}%)`;
        ctx.translate(cx, cy);
        if (rotateDeg !== 0) {
            ctx.rotate((rotateDeg * Math.PI) / 180);
        }
        ctx.drawImage(img, -drawW / 2, -drawH / 2, drawW, drawH);
        ctx.filter = 'none';
    } else {
        // Placeholder silhouette for preview before image upload
        ctx.fillStyle = '#f1f5f9';
        ctx.fillRect(innerX, innerY, innerW, innerH);
        ctx.fillStyle = '#cbd5e1';
        const headR = Math.min(innerW, innerH) * 0.17;
        ctx.beginPath();
        ctx.arc(innerX + innerW / 2, innerY + innerH * 0.36, headR, 0, Math.PI * 2);
        ctx.fill();
        ctx.beginPath();
        ctx.ellipse(innerX + innerW / 2, innerY + innerH * 0.84, innerW * 0.34, innerH * 0.28, 0, Math.PI, Math.PI * 2);
        ctx.fill();
    }

    ctx.restore();

    // Optional Nametag strip (for PRC / school ID forms)
    const cleanTag = String(nametagText || '').trim().toUpperCase();
    if (cleanTag !== '' && !isPolaroid) {
        const stripH = Math.max(12, dh * 0.16);
        const stripY = dy + dh - stripH;
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(dx, stripY, dw, stripH);
        ctx.strokeStyle = '#94a3b8';
        ctx.lineWidth = Math.max(1, dw * 0.005);
        ctx.beginPath();
        ctx.moveTo(dx, stripY);
        ctx.lineTo(dx + dw, stripY);
        ctx.stroke();

        ctx.fillStyle = '#0f172a';
        const fontSize = Math.max(8, Math.min(stripH * 0.52, (dw * 0.88) / Math.max(8, cleanTag.length * 0.6)));
        ctx.font = `700 ${fontSize}px sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(cleanTag, dx + dw / 2, stripY + stripH / 2, dw * 0.92);
    }

    ctx.restore();
}

/**
 * Draw crisp corner crop marks / hairline cutting guides around a placed photo rect.
 */
function drawCutGuides(ctx, x, y, w, h, sheetScale) {
    const lineW = Math.max(0.75, 1.2 * sheetScale);
    ctx.save();
    ctx.strokeStyle = 'rgba(71, 85, 105, 0.55)';
    ctx.lineWidth = lineW;
    ctx.setLineDash([4 * sheetScale, 3 * sheetScale]);
    ctx.strokeRect(x, y, w, h);
    ctx.setLineDash([]);

    // Solid corner ticks
    const tick = Math.max(4, 14 * sheetScale);
    ctx.strokeStyle = 'rgba(15, 23, 42, 0.78)';
    ctx.lineWidth = Math.max(1, 1.6 * sheetScale);
    const corners = [
        [x, y, 1, 1],
        [x + w, y, -1, 1],
        [x, y + h, 1, -1],
        [x + w, y + h, -1, -1],
    ];
    for (const [cx, cy, sx, sy] of corners) {
        ctx.beginPath();
        ctx.moveTo(cx, cy + sy * tick);
        ctx.lineTo(cx, cy);
        ctx.lineTo(cx + sx * tick, cy);
        ctx.stroke();
    }
    ctx.restore();
}

/**
 * Deterministic shelf-packing matching RushIdPhotoPricingService::computeSheetsNeededForSlots().
 */
export function layoutSlotsOnSheets(slots, sheetSizeKey = '4R') {
    const spec = SHEET_SPECS[sheetSizeKey] || SHEET_SPECS['4R'];
    const usableW = spec.wIn - spec.marginIn * 2;
    const usableH = spec.hIn - spec.marginIn * 2;
    const rects = [];

    Object.entries(slots || {}).forEach(([sizeKey, rawQty]) => {
        const qty = Math.max(0, Math.min(60, parseInt(rawQty, 10) || 0));
        const std = STANDARD_ID_SIZES[sizeKey];
        if (!std || qty <= 0) {
            return;
        }
        for (let i = 0; i < qty; i += 1) {
            rects.push({ key: sizeKey, label: std.label, wIn: std.wIn, hIn: std.hIn });
        }
    });

    rects.sort((a, b) => (b.hIn - a.hIn) || (b.wIn - a.wIn));

    const sheets = [[]];
    let cursorX = 0;
    let cursorY = 0;
    let rowHeight = 0;

    for (const rect of rects) {
        if (cursorX > 0 && cursorX + spec.gapIn + rect.wIn > usableW + 0.02) {
            cursorX = 0;
            cursorY += rowHeight + spec.gapIn;
            rowHeight = 0;
        }
        if (cursorY > 0 && cursorY + rect.hIn > usableH + 0.02) {
            sheets.push([]);
            cursorX = 0;
            cursorY = 0;
            rowHeight = 0;
        }

        const placeX = spec.marginIn + (cursorX > 0 ? cursorX + spec.gapIn : 0);
        const placeY = spec.marginIn + cursorY;
        sheets[sheets.length - 1].push({
            ...rect,
            xIn: placeX,
            yIn: placeY,
        });

        cursorX += (cursorX > 0 ? spec.gapIn : 0) + rect.wIn;
        rowHeight = Math.max(rowHeight, rect.hIn);
    }

    return { spec, sheets, totalPlaced: rects.length };
}

/**
 * Compute exact gang-sheet utilization %, remaining 1x1 capacity on 1 sheet,
 * and overflow counts for the Owner SVG Visualizer, Counter Studio, and Customer Wizard.
 */
export function computeSheetUtilization(slots, sheetSizeKey = '4R') {
    const layout = layoutSlotsOnSheets(slots, sheetSizeKey);
    const { spec, sheets, totalPlaced } = layout;
    const sheetsCount = Math.max(1, sheets.length);
    const usableW = spec.wIn - spec.marginIn * 2;
    const usableH = spec.hIn - spec.marginIn * 2;
    const usableArea = Math.max(0.01, usableW * usableH);
    const firstSheet = sheets[0] || [];
    const placedArea = firstSheet.reduce((sum, r) => sum + r.wIn * r.hIn, 0);
    const utilizationPct = totalPlaced === 0 ? 0 : Math.min(100, Math.round((placedArea / usableArea) * 100));
    const overflowPieces = sheets.slice(1).reduce((sum, sh) => sum + sh.length, 0);

    let extra1x1Capacity = 0;
    if (sheetsCount === 1 && totalPlaced > 0) {
        const base1x1 = Math.max(0, parseInt(slots?.['1x1'], 10) || 0);
        for (let add = 1; add <= 36; add += 1) {
            const probe = layoutSlotsOnSheets({ ...(slots || {}), '1x1': base1x1 + add }, sheetSizeKey);
            if (probe.sheets.length > 1) {
                break;
            }
            extra1x1Capacity = add;
        }
    }

    return {
        spec,
        sheets,
        firstSheet,
        sheetsCount,
        totalPlaced,
        utilizationPct,
        overflowPieces,
        extra1x1Capacity,
    };
}

/**
 * Layout multi-up Standard Photo Prints on a physical sheet (e.g. 2-up Wallet on 4R, 4-up Polaroid on A4, 1-up 4R/5R/8R/A4).
 */
export function layoutPhotoPrintsOnSheet(photoSpec, copiesCount = 1) {
    const sheetKey = photoSpec?.sheet_size || '4R';
    const spec = SHEET_SPECS[sheetKey] || SHEET_SPECS['4R'];
    const unitsPerSheet = Math.max(1, parseInt(photoSpec?.units_per_sheet, 10) || 1);
    const totalCopies = Math.max(1, parseInt(copiesCount, 10) || 1);
    const sheetsCount = Math.ceil(totalCopies / unitsPerSheet);

    const wIn = Math.min(spec.wIn, parseFloat(photoSpec?.width_in) || spec.wIn);
    const hIn = Math.min(spec.hIn, parseFloat(photoSpec?.height_in) || spec.hIn);
    const countOnFirstSheet = Math.min(totalCopies, unitsPerSheet);

    const placements = [];
    if (unitsPerSheet === 1) {
        // Center single photo print on the sheet
        const xIn = Math.max(0, (spec.wIn - wIn) / 2);
        const yIn = Math.max(0, (spec.hIn - hIn) / 2);
        placements.push({
            key: photoSpec?.key || 'photo',
            label: photoSpec?.name || 'Photo',
            wIn,
            hIn,
            xIn,
            yIn,
            isPolaroid: photoSpec?.key === 'polaroid_retro',
        });
    } else {
        // Multi-up grid centered cleanly on sheet
        const cols = Math.max(1, Math.floor((spec.wIn - spec.marginIn * 2 + 0.05) / (wIn + 0.05)));
        const rows = Math.max(1, Math.ceil(countOnFirstSheet / cols));
        const gap = 0.08;
        const gridW = cols * wIn + (cols - 1) * gap;
        const gridH = rows * hIn + (rows - 1) * gap;
        const startX = Math.max(0.05, (spec.wIn - gridW) / 2);
        const startY = Math.max(0.05, (spec.hIn - gridH) / 2);

        for (let i = 0; i < countOnFirstSheet; i += 1) {
            const c = i % cols;
            const r = Math.floor(i / cols);
            placements.push({
                key: photoSpec?.key || 'photo',
                label: photoSpec?.name || 'Photo',
                wIn,
                hIn,
                xIn: startX + c * (wIn + gap),
                yIn: startY + r * (hIn + gap),
                isPolaroid: photoSpec?.key === 'polaroid_retro',
            });
        }
    }

    return { spec, placements, sheetsCount, totalPlaced: totalCopies };
}

/**
 * Render the interactive portrait cropper canvas with optional ICAO/2x2 face framing guide.
 */
export function renderCropPreview(canvas, img, state) {
    if (!canvas) {
        return;
    }
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    const w = canvas.width;
    const h = canvas.height;
    ctx.clearRect(0, 0, w, h);

    drawCroppedFrame(ctx, img, 0, 0, w, h, {
        zoom: state.zoom,
        panX: state.panX,
        panY: state.panY,
        rotateDeg: state.rotateDeg,
        brightness: state.brightness,
        contrast: state.contrast,
        fitMode: state.orderMode === 'photo_print' ? state.fitMode : 'fill',
        bgColor: BG_SWATCHES[state.backgroundColor] || '#ffffff',
        nametagText: state.orderMode !== 'photo_print' && state.includeNametag ? state.nametagText : '',
        isPolaroid: state.orderMode === 'photo_print' && state.photoSizeKey === 'polaroid_retro',
    });

    // Subtle face framing guide overlay for ID modes
    if (state.orderMode !== 'photo_print' && state.showFaceGuide) {
        ctx.save();
        ctx.strokeStyle = 'rgba(37, 99, 235, 0.7)';
        ctx.lineWidth = 1.5;
        ctx.setLineDash([5, 4]);
        // Oval head zone (center 60% height)
        ctx.beginPath();
        ctx.ellipse(w / 2, h * 0.43, w * 0.25, h * 0.3, 0, 0, Math.PI * 2);
        ctx.stroke();

        // Eye-line marker (~40% from top)
        ctx.strokeStyle = 'rgba(16, 185, 129, 0.75)';
        ctx.beginPath();
        ctx.moveTo(w * 0.14, h * 0.39);
        ctx.lineTo(w * 0.86, h * 0.39);
        ctx.stroke();
        ctx.restore();
    }
}

/**
 * Render full 300 DPI (or preview-scaled) gang-sheet canvas.
 */
export function renderGangSheet(canvas, img, state, targetDpi = 120) {
    if (!canvas) {
        return { sheetsCount: 1, totalPlaced: 0, sheetSize: '4R', widthPx: 0, heightPx: 0 };
    }
    const isPhotoMode = state.orderMode === 'photo_print';
    const layout = isPhotoMode
        ? layoutPhotoPrintsOnSheet(state.activePhotoSpec, state.copiesCount)
        : layoutSlotsOnSheets(state.activeSlots, state.sheetSize);

    const spec = layout.spec;
    const widthPx = Math.round(spec.wIn * targetDpi);
    const heightPx = Math.round(spec.hIn * targetDpi);

    canvas.width = widthPx;
    canvas.height = heightPx;

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return { sheetsCount: 1, totalPlaced: 0, sheetSize: spec.key, widthPx, heightPx };
    }

    // Paper sheet surface
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, widthPx, heightPx);

    const placements = isPhotoMode ? layout.placements : (layout.sheets[0] || []);
    const scale = targetDpi / DPI;

    for (const item of placements) {
        const dx = item.xIn * targetDpi;
        const dy = item.yIn * targetDpi;
        const dw = item.wIn * targetDpi;
        const dh = item.hIn * targetDpi;

        drawCroppedFrame(ctx, img, dx, dy, dw, dh, {
            zoom: state.zoom,
            panX: state.panX,
            panY: state.panY,
            rotateDeg: state.rotateDeg,
            brightness: state.brightness,
            contrast: state.contrast,
            fitMode: isPhotoMode ? state.fitMode : 'fill',
            bgColor: '#ffffff',
            nametagText: !isPhotoMode && state.includeNametag ? state.nametagText : '',
            isPolaroid: Boolean(item.isPolaroid),
        });

        if (state.showCutMarks) {
            drawCutGuides(ctx, dx, dy, dw, dh, scale);
        }
    }

    // Subtle footer sheet info in A4 margin (non-intrusive for trimming)
    if (spec.key === 'A4' && state.showCutMarks) {
        ctx.save();
        ctx.fillStyle = '#94a3b8';
        ctx.font = `600 ${Math.max(10, Math.round(24 * scale))}px sans-serif`;
        ctx.textAlign = 'left';
        ctx.fillText(`PressQueue 300 DPI Sheet · ${spec.label}`, spec.marginIn * targetDpi, heightPx - Math.max(8, 18 * scale));
        ctx.restore();
    }

    const usableArea = Math.max(0.01, (spec.wIn - spec.marginIn * 2) * (spec.hIn - spec.marginIn * 2));
    const placedArea = placements.reduce((sum, item) => sum + item.wIn * item.hIn, 0);
    const utilizationPct = placements.length === 0 ? 0 : Math.min(100, Math.round((placedArea / usableArea) * 100));

    return {
        sheetsCount: isPhotoMode ? layout.sheetsCount : Math.max(1, layout.sheets.length),
        totalPlaced: layout.totalPlaced,
        sheetSize: spec.key,
        widthPx,
        heightPx,
        utilizationPct,
    };
}

/**
 * Generate a 300 DPI PNG Blob ready for direct download or Livewire upload.
 */
export async function exportHighResSheetBlob(img, state) {
    const offscreen = document.createElement('canvas');
    const info = renderGangSheet(offscreen, img, state, DPI);
    const blob = await new Promise((resolve) => offscreen.toBlob((b) => resolve(b), 'image/png', 1.0));

    return { blob, info };
}

/**
 * Trigger exact 1:1 physical print window (@page matched to 4R / 5R / A4) for Epson/Inkjet photo printers.
 */
export async function printSheetExactScale(img, state) {
    const { blob, info } = await exportHighResSheetBlob(img, state);
    if (!blob) {
        return false;
    }

    const spec = SHEET_SPECS[info.sheetSize] || SHEET_SPECS['4R'];
    const objectUrl = URL.createObjectURL(blob);

    const iframe = document.createElement('iframe');
    iframe.style.position = 'fixed';
    iframe.style.right = '0';
    iframe.style.bottom = '0';
    iframe.style.width = '0';
    iframe.style.height = '0';
    iframe.style.border = '0';
    document.body.appendChild(iframe);

    const doc = iframe.contentWindow?.document;
    if (!doc) {
        URL.revokeObjectURL(objectUrl);
        iframe.remove();
        return false;
    }

    doc.open();
    doc.write(`<!doctype html>
<html>
<head>
<meta charset="utf-8" />
<title>PressQueue 300 DPI Print Sheet (${spec.key})</title>
<style>
  @page { size: ${spec.cssPage}; margin: 0; }
  html, body { margin: 0; padding: 0; width: 100%; height: 100%; background: #fff; }
  img { display: block; width: ${spec.wIn}in; height: ${spec.hIn}in; object-fit: contain; }
</style>
</head>
<body>
  <img id="pq-sheet" src="${objectUrl}" alt="300 DPI Print Sheet" />
</body>
</html>`);
    doc.close();

    const imgEl = doc.getElementById('pq-sheet');
    const triggerPrint = () => {
        iframe.contentWindow?.focus();
        iframe.contentWindow?.print();
        window.setTimeout(() => {
            URL.revokeObjectURL(objectUrl);
            iframe.remove();
        }, 4000);
    };

    if (imgEl && imgEl.complete) {
        triggerPrint();
    } else if (imgEl) {
        imgEl.addEventListener('load', triggerPrint, { once: true });
    } else {
        triggerPrint();
    }

    return true;
}

window.PressQueueRushIdStudio = {
    STANDARD_ID_SIZES,
    SHEET_SPECS,
    layoutSlotsOnSheets,
    computeSheetUtilization,
    layoutPhotoPrintsOnSheet,
    renderCropPreview,
    renderGangSheet,
    exportHighResSheetBlob,
    printSheetExactScale,
};
window.dispatchEvent(new CustomEvent('pq-rush-id-ready'));
