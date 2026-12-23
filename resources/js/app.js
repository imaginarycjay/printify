import './rush-id-studio';

let cleanupLandingHeader = () => {};

function initializeLandingHeader() {
    cleanupLandingHeader();
    const header = document.querySelector('body.pressqueue-landing > header');
    if (!header) {
        return;
    }

    const updateHeight = () => document.documentElement.style.setProperty(
        '--landing-header-height', `${header.getBoundingClientRect().height}px`,
    );
    updateHeight();
    const observer = typeof window.ResizeObserver === 'function' ? new window.ResizeObserver(updateHeight) : null;
    observer?.observe(header);
    window.addEventListener('resize', updateHeight);
    cleanupLandingHeader = () => {
        observer?.disconnect();
        window.removeEventListener('resize', updateHeight);
        document.documentElement.style.removeProperty('--landing-header-height');
    };
}

let cleanupLandingMotion = () => {};
function initializeLandingMotion() {
    cleanupLandingMotion();
    initializeLandingHeader();

    const sections = document.querySelectorAll('.landing-page [data-landing-reveal], .landing-page [data-landing-heading]');
    const root = document.documentElement;
    window.clearTimeout(window.landingMotionFallback);
    const preference = window.matchMedia('(prefers-reduced-motion: reduce)');

    if (sections.length === 0 || preference.matches || !('IntersectionObserver' in window) || typeof root.animate !== 'function') {
        root.classList.remove('landing-motion-enabled');
        return;
    }

    root.classList.add('landing-motion-enabled');
    const animations = new Set();
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting || entry.target.hasAttribute('data-landing-revealed')) {
                continue;
            }

            observer.unobserve(entry.target);
            entry.target.setAttribute('data-landing-revealed', '');

            if (preference.matches || entry.target.matches(':focus-within') || typeof entry.target.animate !== 'function') {
                continue;
            }

            if (!entry.target.hasAttribute('data-landing-heading')) {
                const animation = entry.target.animate(
                    [{ transform: 'translateY(16px)' }, { transform: 'translateY(0)' }],
                    { duration: 1400, delay: 180, fill: 'backwards', easing: 'cubic-bezier(0.22, 0.61, 0.36, 1)' },
                );

                animations.add(animation);
                animation.addEventListener('finish', () => animations.delete(animation), { once: true });

                continue;
            }

            entry.target.querySelectorAll('.landing-heading-word').forEach((word, index) => {
                const wordAnimation = word.animate(
                    [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'translateY(0)' }],
                    { duration: 1200, delay: 260 + Math.min(index, 8) * 90, fill: 'backwards', easing: 'cubic-bezier(0.22, 0.61, 0.36, 1)' },
                );
                animations.add(wordAnimation);
                wordAnimation.addEventListener('finish', () => animations.delete(wordAnimation), { once: true });
            });
        }
    }, { threshold: 0.18, rootMargin: '0px 0px -8% 0px' });

    const stop = () => {
        root.classList.remove('landing-motion-enabled');
        observer.disconnect();
        animations.forEach((animation) => animation.cancel());
        animations.clear();
    };

    sections.forEach((section) => {
        if (!section.hasAttribute('data-landing-revealed')) {
            observer.observe(section);
        }
    });
    preference.addEventListener('change', stop);

    cleanupLandingMotion = () => {
        stop();
        preference.removeEventListener('change', stop);
    };
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeLandingMotion, { once: true });
} else {
    initializeLandingMotion();
}

document.addEventListener('livewire:navigating', () => {
    cleanupLandingHeader();
    cleanupLandingMotion();
});
document.addEventListener('livewire:navigated', initializeLandingMotion);

/**
 * Render protected inline PDF or raster image preview streams inside the Staff Direct Browser Print modal.
 */
window.renderPressQueuePdfPreview = async function (url, containerEl, statusEl) {
    if (!url || !containerEl) {
        return;
    }

    containerEl.dataset.pdfRendered = 'false';
    containerEl.innerHTML = '';

    try {
        const response = await fetch(url, { credentials: 'same-origin' });
        if (!response.ok) {
            throw new Error(`Preview stream returned HTTP ${response.status}`);
        }

        const contentType = (response.headers.get('content-type') || '').toLowerCase();

        // Native high-resolution raster image preview (Rush ID 300 DPI gang-sheets, Photo Prints, PNG/JPEG artwork)
        if (contentType.startsWith('image/')) {
            const blob = await response.blob();
            const imgUrl = URL.createObjectURL(blob);
            const img = document.createElement('img');
            img.src = imgUrl;
            img.alt = 'Print-ready image preview';
            img.className = 'bg-white shadow-md rounded border border-slate-300 max-w-full h-auto max-h-[72vh] object-contain';
            img.addEventListener('load', () => {
                if (statusEl) {
                    statusEl.textContent = `${img.naturalWidth} x ${img.naturalHeight} px image ready · Inline stream locked`;
                }
                containerEl.dataset.pdfRendered = 'true';
            }, { once: true });
            containerEl.appendChild(img);
            return;
        }

        const [{ default: workerUrl }, pdfjsImport] = await Promise.all([
            import('pdfjs-dist/build/pdf.worker.min.js?url'),
            import('pdfjs-dist'),
        ]);
        const pdfjsLib = pdfjsImport.getDocument ? pdfjsImport : (pdfjsImport.default ?? window.pdfjsLib);
        pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

        const buffer = await response.arrayBuffer();
        const pdf = await pdfjsLib.getDocument({ data: new Uint8Array(buffer) }).promise;
        const pageLimit = Math.min(pdf.numPages, 10);
        const dpr = Math.min(window.devicePixelRatio || 1, 2);

        for (let pageNumber = 1; pageNumber <= pageLimit; pageNumber += 1) {
            const pdfPage = await pdf.getPage(pageNumber);
            const viewport = pdfPage.getViewport({ scale: 1.25 });

            const canvas = document.createElement('canvas');
            canvas.width = Math.floor(viewport.width * dpr);
            canvas.height = Math.floor(viewport.height * dpr);
            canvas.style.width = `${Math.floor(viewport.width)}px`;
            canvas.style.height = `${Math.floor(viewport.height)}px`;
            canvas.className = 'bg-white shadow-md rounded border border-slate-300 max-w-full h-auto';

            const ctx = canvas.getContext('2d');
            if (ctx) {
                ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                await pdfPage.render({ canvasContext: ctx, viewport }).promise;
            }
            containerEl.appendChild(canvas);
        }

        if (statusEl) {
            const pageLabel = pdf.numPages === 1 ? 'page' : 'pages';
            statusEl.textContent = `${pdf.numPages} ${pageLabel} ready · Inline stream locked`;
        }
        containerEl.dataset.pdfRendered = 'true';
    } catch (err) {
        if (statusEl) {
            statusEl.textContent = 'Preview stream unavailable';
        }
        const notice = document.createElement('p');
        notice.className = 'text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3';
        notice.textContent = `Unable to render inline preview (${err instanceof Error ? err.message : 'stream error'}). Use Print Now to dispatch directly.`;
        containerEl.appendChild(notice);
        containerEl.dataset.pdfRendered = 'error';
    }
};

function compressPageRanges(pages) {
    if (!Array.isArray(pages) || pages.length === 0) {
        return '';
    }
    const sorted = [...new Set(pages)].sort((a, b) => a - b);
    const ranges = [];
    let start = sorted[0];
    let end = sorted[0];

    for (let i = 1; i < sorted.length; i += 1) {
        if (sorted[i] === end + 1) {
            end = sorted[i];
        } else {
            ranges.push(start === end ? `${start}` : `${start}-${end}`);
            start = sorted[i];
            end = sorted[i];
        }
    }
    ranges.push(start === end ? `${start}` : `${start}-${end}`);
    return ranges.join(', ');
}

function classifyPaperSize(widthPts, heightPts) {
    const shortIn = Math.min(widthPts, heightPts) / 72;
    const longIn = Math.max(widthPts, heightPts) / 72;

    if (shortIn >= 7.8 && shortIn <= 8.9) {
        if (longIn <= 11.35) {
            return 'Letter';
        }
        if (longIn <= 12.25) {
            return 'A4';
        }
        if (longIn <= 14.5) {
            return 'Legal';
        }
    }

    return longIn > 12.25 ? 'Legal' : (longIn > 11.35 ? 'A4' : 'Letter');
}

/**
 * Client-side PDF Preflight Analyzer: detects page count, paper size mismatch,
 * and per-page Color vs. B&W chroma coverage using pdfjs-dist.
 */
window.analyzePressQueuePdf = async function (file, selectedPaperSize = 'A4') {
    if (!file || !(file.type === 'application/pdf' || /\.pdf$/i.test(file.name || ''))) {
        return null;
    }

    const [{ default: workerUrl }, pdfjsImport] = await Promise.all([
        import('pdfjs-dist/build/pdf.worker.min.js?url'),
        import('pdfjs-dist'),
    ]);
    const pdfjsLib = pdfjsImport.getDocument ? pdfjsImport : (pdfjsImport.default ?? window.pdfjsLib);
    pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

    const buffer = await file.arrayBuffer();
    const pdf = await pdfjsLib.getDocument({ data: new Uint8Array(buffer) }).promise;
    const totalPages = pdf.numPages;
    const scanLimit = Math.min(totalPages, 250);

    const canvas = document.createElement('canvas');
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const colorPages = [];
    let detectedPaperSize = 'A4';

    for (let pageNo = 1; pageNo <= scanLimit; pageNo += 1) {
        const page = await pdf.getPage(pageNo);
        const baseViewport = page.getViewport({ scale: 1 });
        if (pageNo === 1) {
            detectedPaperSize = classifyPaperSize(baseViewport.width, baseViewport.height);
        }

        if (!ctx) {
            continue;
        }

        const thumbViewport = page.getViewport({ scale: 0.18 });
        canvas.width = Math.max(1, Math.floor(thumbViewport.width));
        canvas.height = Math.max(1, Math.floor(thumbViewport.height));
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        await page.render({ canvasContext: ctx, viewport: thumbViewport }).promise;
        const { data } = ctx.getImageData(0, 0, canvas.width, canvas.height);

        let chromaticPixels = 0;
        const totalPixels = Math.max(1, canvas.width * canvas.height);

        for (let idx = 0; idx < data.length; idx += 4) {
            const r = data[idx];
            const g = data[idx + 1];
            const b = data[idx + 2];
            const maxC = Math.max(r, g, b);
            const minC = Math.min(r, g, b);
            if (minC > 240) {
                continue;
            }
            if (maxC - minC > 22) {
                chromaticPixels += 1;
            }
        }

        if ((chromaticPixels / totalPixels) > 0.0025) {
            colorPages.push(pageNo);
        }
    }

    const detectedColorCount = colorPages.length;
    const detectedBwCount = Math.max(0, totalPages - detectedColorCount);
    const normalizedSelected = String(selectedPaperSize || 'A4').toLowerCase();
    const normalizedDetected = detectedPaperSize.toLowerCase();
    const paperSizeMismatch = !(
        normalizedSelected === normalizedDetected
        || (normalizedDetected === 'letter' && normalizedSelected.includes('short'))
        || (normalizedDetected === 'legal' && (normalizedSelected.includes('long') || normalizedSelected.includes('folio')))
    );

    return {
        detected_total_pages: totalPages,
        detected_bw_pages: detectedBwCount,
        detected_color_pages: detectedColorCount,
        detected_color_page_ranges: compressPageRanges(colorPages),
        detected_paper_size: detectedPaperSize,
        paper_size_mismatch: paperSizeMismatch,
        analyzed_at: new Date().toISOString(),
    };
};
