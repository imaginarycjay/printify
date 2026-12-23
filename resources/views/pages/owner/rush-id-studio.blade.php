<?php

use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Counter Rush ID & Photo Layout Studio')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public function mount(): void
    {
        $shop = $this->shop;
        abort_unless($shop instanceof PrintShop, 403, 'A linked print shop workspace is required to open the Rush ID Studio.');
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }
}; ?>

@php
    $shop = $this->shop;
    $config = $shop ? App\Models\RushIdPhotoConfig::where('print_shop_id', $shop->id)->first() : null;
    $packages = $config ? $config->resolvedIdPackages() : App\Models\RushIdPhotoConfig::defaultIdPackages();
    $activePackages = array_values(array_filter($packages, static fn (array $p): bool => (bool) $p['is_active']));
    if ($activePackages === []) {
        $activePackages = App\Models\RushIdPhotoConfig::defaultIdPackages();
    }
    $activePackages = array_map(static function (array $pkg): array {
        $pkg['slots_summary'] = App\Models\RushIdPhotoConfig::formatSlotsSummary($pkg['slots']);

        return $pkg;
    }, $activePackages);

    $photoSizes = $config ? $config->resolvedPhotoSizes() : App\Models\RushIdPhotoConfig::defaultPhotoSizes();
    $activePhotoSizes = array_values(array_filter($photoSizes, static fn (array $s): bool => (bool) $s['is_active']));
    if ($activePhotoSizes === []) {
        $activePhotoSizes = App\Models\RushIdPhotoConfig::defaultPhotoSizes();
    }
    $finishes = $config ? $config->resolvedPaperFinishes() : App\Models\RushIdPhotoConfig::defaultPaperFinishes();
    $isOwner = auth()->user()?->isOwner() ?? false;
    $posUrl = $isOwner ? route('owner.pos') : null;
@endphp

<div
    class="pq-page flex flex-col"
    x-data="{
        packages: @js($activePackages),
        photoSizes: @js($activePhotoSizes),
        finishes: @js($finishes),
        posUrl: @js($posUrl),
        orderMode: 'rush_id_package',
        packageKey: @js($activePackages[0]['key'] ?? 'pkg_a'),
        photoSizeKey: @js($activePhotoSizes[3]['key'] ?? $activePhotoSizes[0]['key'] ?? 'size_4r'),
        paperFinish: @js($finishes[0]['key'] ?? 'glossy'),
        sheetSize: '4R',
        copiesCount: 1,
        fitMode: 'fill',
        slots: { '2x2': 4, '1x1': 4, '1.5x1.5': 0, 'passport_35x45': 0 },
        backgroundColor: 'keep_original',
        includeNametag: false,
        nametagText: '',
        showCutMarks: true,
        showFaceGuide: true,
        zoom: 1.0,
        panX: 0,
        panY: 0,
        baseRotateDeg: 0,
        fineRotateDeg: 0,
        brightness: 100,
        contrast: 100,
        autoBrightActive: false,
        dragging: false,
        dropActive: false,
        dragStartX: 0,
        dragStartY: 0,
        loadedImg: null,
        imgWidthPx: 0,
        imgHeightPx: 0,
        sheetInfo: { sheetsCount: 1, totalPlaced: 8, sheetSize: '4R', utilizationPct: 83 },
        cameraActive: false,
        cameraStream: null,
        cameraError: '',
        statusMessage: '',
        init() {
            this.syncPackage();
            const doRedraw = () => this.$nextTick(() => this.redraw());
            if (window.PressQueueRushIdStudio) {
                doRedraw();
            } else {
                window.addEventListener('pq-rush-id-ready', doRedraw, { once: true });
            }
        },
        get totalRotateDeg() {
            return Number(this.baseRotateDeg) + Number(this.fineRotateDeg);
        },
        get currentPackage() {
            return this.packages.find((p) => p.key === this.packageKey) || this.packages[0] || null;
        },
        get currentPhotoSpec() {
            return this.photoSizes.find((s) => s.key === this.photoSizeKey) || this.photoSizes[0] || null;
        },
        get activeSlots() {
            if (this.orderMode === 'rush_id_package' && this.currentPackage) {
                return this.currentPackage.slots || {};
            }
            return this.slots;
        },
        shortPresetLabel(pkg, idx) {
            const match = String(pkg.name || '').match(/^(Package\s+[A-Z0-9]+)/i);
            if (match) {
                return match[1].replace(/^Package\s+/i, 'Pkg ');
            }
            const name = String(pkg.name || `Pkg ${idx + 1}`);
            return name.length > 16 ? name.slice(0, 15) + '…' : name;
        },
        get dpiStats() {
            if (!this.imgWidthPx || !this.imgHeightPx) {
                return { dpi: null, label: 'Drop, Paste (Ctrl+V), or Upload', tone: 'neutral' };
            }
            let wIn = 2.0;
            let hIn = 2.0;
            if (this.orderMode === 'photo_print' && this.currentPhotoSpec) {
                wIn = Number(this.currentPhotoSpec.width_in) || 4.0;
                hIn = Number(this.currentPhotoSpec.height_in) || 6.0;
            }
            const dpiNormal = Math.min(this.imgWidthPx / wIn, this.imgHeightPx / hIn);
            const dpiRot = Math.min(this.imgWidthPx / hIn, this.imgHeightPx / wIn);
            const dpi = Math.round(Math.max(dpiNormal, dpiRot));
            if (dpi >= 240) {
                return { dpi, label: `${dpi} DPI · Crisp`, tone: 'success' };
            }
            if (dpi >= 150) {
                return { dpi, label: `${dpi} DPI · Acceptable`, tone: 'warning' };
            }
            return { dpi, label: `${dpi} DPI · Low Res`, tone: 'danger' };
        },
        selectPreset(pkgKey) {
            this.orderMode = 'rush_id_package';
            this.packageKey = pkgKey;
            this.syncPackage();
        },
        syncPackage() {
            if (this.orderMode === 'rush_id_package' && this.currentPackage) {
                this.sheetSize = this.currentPackage.sheet_size || '4R';
            } else if (this.orderMode === 'photo_print' && this.currentPhotoSpec) {
                this.sheetSize = this.currentPhotoSpec.sheet_size || '4R';
            }
            this.redraw();
        },
        adjustSlot(key, delta) {
            const next = Math.max(0, Math.min(60, (parseInt(this.slots[key], 10) || 0) + delta));
            this.slots[key] = next;
            this.redraw();
        },
        loadImageFile(file, sourceLabel = 'Uploaded') {
            if (!file || !String(file.type || '').startsWith('image/')) {
                return;
            }
            const reader = new FileReader();
            reader.onload = (e) => {
                const img = new Image();
                img.onload = () => {
                    this.loadedImg = img;
                    this.imgWidthPx = img.naturalWidth;
                    this.imgHeightPx = img.naturalHeight;
                    this.zoom = 1.0;
                    this.panX = 0;
                    this.panY = 0;
                    this.baseRotateDeg = 0;
                    this.fineRotateDeg = 0;
                    this.statusMessage = `${sourceLabel} portrait (${img.naturalWidth} × ${img.naturalHeight} px).`;
                    this.redraw();
                };
                img.src = e.target.result;
            };
            reader.readAsDataURL(file);
        },
        handleFile(event) {
            const file = event.target.files?.[0];
            if (file) {
                this.loadImageFile(file, 'Loaded');
            }
        },
        handleDrop(event) {
            this.dropActive = false;
            const file = event.dataTransfer?.files?.[0];
            if (file) {
                this.loadImageFile(file, 'Dropped');
            }
        },
        handlePaste(event) {
            const activeTag = document.activeElement?.tagName?.toLowerCase();
            const items = event.clipboardData?.items;
            if (!items) return;
            for (const item of items) {
                if (item.type && item.type.startsWith('image/')) {
                    const file = item.getAsFile();
                    if (file) {
                        event.preventDefault();
                        this.loadImageFile(file, 'Pasted from clipboard');
                        return;
                    }
                }
            }
            if (activeTag === 'input' || activeTag === 'textarea') {
                return;
            }
        },
        async toggleCamera() {
            this.cameraError = '';
            if (this.cameraActive) {
                this.stopCamera();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraError = 'Camera capture is not available in this browser.';
                return;
            }
            try {
                this.cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } } });
                this.cameraActive = true;
                this.$nextTick(() => {
                    if (this.$refs.cameraVideo) {
                        this.$refs.cameraVideo.srcObject = this.cameraStream;
                    }
                });
            } catch (err) {
                this.cameraError = 'Unable to access webcam. Check browser camera permissions.';
            }
        },
        captureSnapshot() {
            const video = this.$refs.cameraVideo;
            if (!video || !video.videoWidth) return;
            const snapCanvas = document.createElement('canvas');
            snapCanvas.width = video.videoWidth;
            snapCanvas.height = video.videoHeight;
            snapCanvas.getContext('2d').drawImage(video, 0, 0);
            const img = new Image();
            img.onload = () => {
                this.loadedImg = img;
                this.imgWidthPx = img.naturalWidth;
                this.imgHeightPx = img.naturalHeight;
                this.zoom = 1.0;
                this.panX = 0;
                this.panY = 0;
                this.baseRotateDeg = 0;
                this.fineRotateDeg = 0;
                this.stopCamera();
                this.statusMessage = `Captured webcam portrait (${img.naturalWidth} × ${img.naturalHeight} px).`;
                this.redraw();
            };
            img.src = snapCanvas.toDataURL('image/png');
        },
        stopCamera() {
            if (this.cameraStream) {
                this.cameraStream.getTracks().forEach((t) => t.stop());
                this.cameraStream = null;
            }
            this.cameraActive = false;
        },
        startDrag(e) {
            this.dragging = true;
            this.dragStartX = e.clientX;
            this.dragStartY = e.clientY;
        },
        onDrag(e) {
            if (!this.dragging) return;
            const dx = e.clientX - this.dragStartX;
            const dy = e.clientY - this.dragStartY;
            this.dragStartX = e.clientX;
            this.dragStartY = e.clientY;
            this.panX = Math.max(-100, Math.min(100, this.panX + dx * 0.6));
            this.panY = Math.max(-100, Math.min(100, this.panY + dy * 0.6));
            this.redraw();
        },
        endDrag() {
            this.dragging = false;
        },
        rotate90() {
            this.baseRotateDeg = (this.baseRotateDeg + 90) % 360;
            this.redraw();
        },
        toggleAutoBrighten() {
            this.autoBrightActive = !this.autoBrightActive;
            if (this.autoBrightActive) {
                this.brightness = 110;
                this.contrast = 105;
            } else {
                this.brightness = 100;
                this.contrast = 100;
            }
            this.redraw();
        },
        resetAdjustments() {
            this.zoom = 1.0;
            this.panX = 0;
            this.panY = 0;
            this.baseRotateDeg = 0;
            this.fineRotateDeg = 0;
            this.brightness = 100;
            this.contrast = 100;
            this.autoBrightActive = false;
            this.redraw();
        },
        studioState() {
            return {
                orderMode: this.orderMode,
                activeSlots: this.activeSlots,
                activePhotoSpec: this.currentPhotoSpec,
                photoSizeKey: this.photoSizeKey,
                sheetSize: this.sheetSize,
                copiesCount: this.copiesCount,
                fitMode: this.fitMode,
                backgroundColor: this.backgroundColor,
                includeNametag: this.includeNametag,
                nametagText: this.nametagText,
                showCutMarks: this.showCutMarks,
                showFaceGuide: this.showFaceGuide,
                zoom: Number(this.zoom),
                panX: Number(this.panX),
                panY: Number(this.panY),
                rotateDeg: Number(this.totalRotateDeg),
                brightness: Number(this.brightness),
                contrast: Number(this.contrast),
            };
        },
        redraw() {
            const studio = window.PressQueueRushIdStudio;
            if (!studio) return;
            const state = this.studioState();
            studio.renderCropPreview(this.$refs.cropCanvas, this.loadedImg, state);
            this.sheetInfo = studio.renderGangSheet(this.$refs.sheetCanvas, this.loadedImg, state, 130);
        },
        async downloadPng() {
            const studio = window.PressQueueRushIdStudio;
            if (!studio) return;
            const { blob, info } = await studio.exportHighResSheetBlob(this.loadedImg, this.studioState());
            if (!blob) return;
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `pressqueue-rush-id-${info.sheetSize}-300dpi.png`;
            link.click();
            window.setTimeout(() => URL.revokeObjectURL(url), 3000);
            this.statusMessage = `Downloaded ${info.widthPx} × ${info.heightPx} px (300 DPI ${info.sheetSize}) PNG sheet.`;
        },
        async printDirect() {
            const studio = window.PressQueueRushIdStudio;
            if (!studio) return;
            await studio.printSheetExactScale(this.loadedImg, this.studioState());
            this.statusMessage = `Sent exact 1:1 ${this.sheetInfo.sheetSize} sheet to browser print dialog.`;
        },
        sendToPos() {
            if (!this.posUrl) return;
            const params = new URLSearchParams({
                mode: 'rush_id_photo',
                rid_mode: this.orderMode,
                rid_pkg: this.packageKey,
                rid_size: this.photoSizeKey,
                rid_sheet: this.sheetSize,
                rid_finish: this.paperFinish,
                rid_copies: String(this.copiesCount),
                rid_bg: this.backgroundColor,
                rid_nametag: this.includeNametag ? this.nametagText : '',
            });
            window.location.href = `${this.posUrl}?${params.toString()}`;
        }
    }"
    x-on:mouseup.window="endDrag()"
    x-on:paste.window="handlePaste($event)"
>
    <x-workspace-header
        title="Counter Rush ID Studio"
        subtitle="300 DPI gang-sheet composer with Ctrl+V clipboard paste, cut marks, and exact 1:1 Epson output."
        :badge="$shop?->name"
        icon="viewfinder-circle"
        icon-classes="border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300"
        :back-url="$isOwner ? route('owner.rush-id-photo') : route('staff.dashboard')"
        :back-label="$isOwner ? 'Rush ID & Photo' : 'Production Queue'"
        :full-width="true"
    >
        <button type="button" x-on:click="downloadPng()" class="px-3 py-2 rounded-lg border border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-semibold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="arrow-down-tray" class="size-4" />
            <span>Download 300 DPI PNG</span>
        </button>
        <button type="button" x-on:click="printDirect()" class="px-3.5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="printer" class="size-4" />
            <span>Print 1:1 Direct</span>
        </button>
        @if ($isOwner)
            <button type="button" x-on:click="sendToPos()" class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                <flux:icon name="calculator" class="size-4" />
                <span>Send to Walk-In POS</span>
            </button>
        @endif
    </x-workspace-header>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-4 space-y-4 flex-1">

        {{-- ABOVE-THE-FOLD TOP QUICK-PRESET BAR (1-CLICK COUNTER SWITCHING) --}}
        <div class="pq-card px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-1.5 overflow-x-auto max-w-full py-0.5">
                <template x-for="(pkg, idx) in packages" :key="pkg.key">
                    <button
                        type="button"
                        x-on:click="selectPreset(pkg.key)"
                        :title="pkg.name + ' (' + (pkg.slots_summary || pkg.subtitle) + ')'"
                        class="shrink-0 px-2.5 py-1.5 rounded-lg border text-xs font-bold transition-colors inline-flex items-center gap-1.5 cursor-pointer tabular-nums"
                        :class="orderMode === 'rush_id_package' && packageKey === pkg.key
                            ? 'border-blue-600 bg-blue-600 text-white shadow-xs'
                            : 'border-slate-200 bg-white text-slate-700 hover:border-blue-500 hover:text-blue-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'"
                    >
                        <span x-text="shortPresetLabel(pkg, idx)"></span>
                        <span
                            class="text-[10px] px-1 py-0.5 rounded font-bold"
                            :class="orderMode === 'rush_id_package' && packageKey === pkg.key ? 'bg-blue-500/70 text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
                            x-text="pkg.sheet_size"
                        ></span>
                        <span
                            class="text-[11px]"
                            :class="orderMode === 'rush_id_package' && packageKey === pkg.key ? 'text-blue-100' : 'text-slate-500 dark:text-slate-400'"
                            x-text="'₱' + Number(pkg.price).toFixed(0)"
                        ></span>
                    </button>
                </template>
            </div>

            <div class="flex items-center gap-1.5 shrink-0 border-t sm:border-t-0 sm:border-l border-slate-200 dark:border-slate-800 pt-2 sm:pt-0 sm:pl-2.5">
                <button
                    type="button"
                    x-on:click="orderMode = 'rush_id_custom_mix'; syncPackage()"
                    class="px-2.5 py-1.5 rounded-lg border text-xs font-bold transition-colors cursor-pointer"
                    :class="orderMode === 'rush_id_custom_mix'
                        ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-500'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'"
                >
                    Custom Mix
                </button>
                <button
                    type="button"
                    x-on:click="orderMode = 'photo_print'; syncPackage()"
                    class="px-2.5 py-1.5 rounded-lg border text-xs font-bold transition-colors cursor-pointer"
                    :class="orderMode === 'photo_print'
                        ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-500'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'"
                >
                    Photo Prints
                </button>
            </div>
        </div>

        <template x-if="statusMessage">
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2 text-xs font-semibold text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300 flex items-center justify-between gap-2">
                <span x-text="statusMessage"></span>
                <button type="button" x-on:click="statusMessage = ''" class="text-emerald-700 hover:text-emerald-900 dark:text-emerald-400 cursor-pointer" aria-label="Dismiss">
                    <flux:icon name="x-mark" class="size-3.5" />
                </button>
            </div>
        </template>

        {{-- COMPACT SPLIT WORKSPACE (BOTH CROPPER & 300 DPI SHEET ABOVE THE FOLD AT 1440x900) --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            {{-- LEFT 5 COLS: DROP/PASTE PORTRAIT CROPPER + QUICK TOOLS --}}
            <div class="lg:col-span-5 min-w-0 space-y-4">
                <div class="pq-card p-4 space-y-3.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Portrait Cropper</h2>
                        <span
                            class="px-2 py-0.5 rounded-md text-[11px] font-bold tabular-nums"
                            :class="{
                                'pq-badge-success': dpiStats.tone === 'success',
                                'pq-badge-warning': dpiStats.tone === 'warning',
                                'pq-badge-danger': dpiStats.tone === 'danger',
                                'pq-badge-neutral': dpiStats.tone === 'neutral',
                            }"
                            x-text="dpiStats.label"
                        ></span>
                    </div>

                    {{-- Source Actions: Upload, Webcam & Ctrl+V Paste Hint --}}
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex-1 text-center px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-semibold transition-colors cursor-pointer inline-flex items-center justify-center gap-1.5">
                            <flux:icon name="arrow-up-tray" class="size-3.5" />
                            <span>Upload Photo</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" x-on:change="handleFile($event)" />
                        </label>
                        <button type="button" x-on:click="toggleCamera()" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-semibold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                            <flux:icon name="camera" class="size-3.5" />
                            <span x-text="cameraActive ? 'Close' : 'Webcam'"></span>
                        </button>
                        <span class="px-2.5 py-1.5 rounded-lg border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950/60 text-[11px] font-semibold text-slate-600 dark:text-slate-400 inline-flex items-center gap-1" title="Copy any portrait from Messenger, Viber, or Facebook and press Ctrl+V anywhere">
                            <flux:icon name="clipboard-document" class="size-3.5" />
                            <span>Ctrl+V Paste</span>
                        </span>
                    </div>

                    <template x-if="cameraError">
                        <p class="text-xs font-semibold text-rose-600 dark:text-rose-400" x-text="cameraError"></p>
                    </template>

                    <template x-if="cameraActive">
                        <div class="space-y-2 p-2.5 rounded-xl bg-slate-950 text-center">
                            <video x-ref="cameraVideo" autoplay playsinline class="w-full rounded-lg max-h-48 object-cover mx-auto"></video>
                            <button type="button" x-on:click="captureSnapshot()" class="px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">
                                Capture Portrait
                            </button>
                        </div>
                    </template>

                    {{-- Drag-and-Drop + Interactive Crop Canvas --}}
                    <div
                        x-on:dragover.prevent="dropActive = true"
                        x-on:dragleave="dropActive = false"
                        x-on:drop.prevent="handleDrop($event)"
                        class="flex flex-col items-center gap-2 rounded-xl border-2 border-dashed p-3 transition-colors"
                        :class="dropActive ? 'border-blue-500 bg-blue-50/70 dark:bg-blue-950/40' : 'border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-950/50'"
                    >
                        <canvas
                            x-ref="cropCanvas"
                            width="236"
                            height="236"
                            x-on:mousedown="startDrag($event)"
                            x-on:mousemove="onDrag($event)"
                            class="rounded-xl border border-slate-300 dark:border-slate-700 shadow-xs cursor-move bg-white select-none max-w-full h-auto"
                        ></canvas>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 text-center">
                            Drag portrait to align eyes on the green guide, drop an image here, or press <kbd class="px-1 py-0.5 rounded bg-slate-200 dark:bg-slate-800 font-semibold text-[10px]">Ctrl+V</kbd>.
                        </p>
                    </div>

                    {{-- 1-Click Counter Quick Tools: Rotate 90°, Auto-Brighten (+10%), Guides, Reset --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                x-on:click="rotate90()"
                                class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                            >
                                <flux:icon name="arrow-path" class="size-3.5" />
                                <span>Rotate 90&deg;</span>
                            </button>
                            <button
                                type="button"
                                x-on:click="toggleAutoBrighten()"
                                class="px-2.5 py-1.5 rounded-lg border text-xs font-semibold inline-flex items-center gap-1 transition-colors cursor-pointer"
                                :class="autoBrightActive
                                    ? 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-300'
                                    : 'border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'"
                            >
                                <flux:icon name="sun" class="size-3.5" />
                                <span>Auto-Brighten (+10%)</span>
                            </button>
                        </div>
                        <button type="button" x-on:click="resetAdjustments()" class="text-xs font-semibold text-blue-600 hover:underline dark:text-blue-400 cursor-pointer">
                            Reset Crop
                        </button>
                    </div>

                    {{-- Fine Sliders --}}
                    <div class="grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
                        <div>
                            <div class="flex justify-between font-semibold text-slate-600 dark:text-slate-400 mb-0.5">
                                <span>Zoom</span>
                                <span class="tabular-nums" x-text="Math.round(zoom * 100) + '%'"></span>
                            </div>
                            <input type="range" min="1" max="3" step="0.05" x-model="zoom" x-on:input="redraw()" class="w-full accent-blue-600" />
                        </div>
                        <div>
                            <div class="flex justify-between font-semibold text-slate-600 dark:text-slate-400 mb-0.5">
                                <span>Straighten</span>
                                <span class="tabular-nums" x-text="totalRotateDeg + '°'"></span>
                            </div>
                            <input type="range" min="-15" max="15" step="1" x-model="fineRotateDeg" x-on:input="redraw()" class="w-full accent-blue-600" />
                        </div>
                        <div>
                            <div class="flex justify-between font-semibold text-slate-600 dark:text-slate-400 mb-0.5">
                                <span>Brightness</span>
                                <span class="tabular-nums" x-text="brightness + '%'"></span>
                            </div>
                            <input type="range" min="70" max="135" step="1" x-model="brightness" x-on:input="autoBrightActive = false; redraw()" class="w-full accent-blue-600" />
                        </div>
                        <div>
                            <div class="flex justify-between font-semibold text-slate-600 dark:text-slate-400 mb-0.5">
                                <span>Contrast</span>
                                <span class="tabular-nums" x-text="contrast + '%'"></span>
                            </div>
                            <input type="range" min="70" max="135" step="1" x-model="contrast" x-on:input="autoBrightActive = false; redraw()" class="w-full accent-blue-600" />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-slate-800 text-xs">
                        <div class="flex items-center gap-4">
                            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" x-model="showFaceGuide" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                                <span>Face Guide</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" x-model="showCutMarks" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                                <span>Cut Marks</span>
                            </label>
                        </div>

                        <label x-show="orderMode !== 'photo_print'" class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" x-model="includeNametag" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                            <span>Nametag</span>
                        </label>
                    </div>

                    <div x-show="orderMode !== 'photo_print' && includeNametag" x-cloak>
                        <input
                            type="text"
                            x-model="nametagText"
                            x-on:input="redraw()"
                            placeholder="DELA CRUZ, JUAN M."
                            maxlength="40"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs uppercase font-bold tracking-wide"
                        />
                    </div>
                </div>

                {{-- CONTEXTUAL MODE DRAWER (SHOWN FOR CUSTOM MIX OR PHOTO PRINTS) --}}
                <div x-show="orderMode === 'rush_id_custom_mix'" x-cloak class="pq-card p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Custom Mix Counts</h3>
                        <div class="inline-flex rounded-lg bg-slate-100 dark:bg-slate-800 p-0.5 text-xs font-bold">
                            <button type="button" x-on:click="sheetSize = '4R'; redraw()" class="px-2.5 py-1 rounded-md cursor-pointer" :class="sheetSize === '4R' ? 'bg-white dark:bg-slate-900 text-blue-700 dark:text-blue-400 shadow-xs' : 'text-slate-600 dark:text-slate-400'">4R</button>
                            <button type="button" x-on:click="sheetSize = 'A4'; redraw()" class="px-2.5 py-1 rounded-md cursor-pointer" :class="sheetSize === 'A4' ? 'bg-white dark:bg-slate-900 text-blue-700 dark:text-blue-400 shadow-xs' : 'text-slate-600 dark:text-slate-400'">A4</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5 text-xs">
                        @foreach ([
                            ['key' => '2x2', 'label' => '2×2 in'],
                            ['key' => '1x1', 'label' => '1×1 in'],
                            ['key' => 'passport_35x45', 'label' => 'Passport'],
                            ['key' => '1.5x1.5', 'label' => '1.5×1.5 in'],
                        ] as $slotCtrl)
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 dark:border-slate-800 px-2.5 py-1.5" :class="(slots['{{ $slotCtrl['key'] }}'] || 0) === 0 ? 'opacity-60' : ''">
                                <span class="font-bold text-slate-700 dark:text-slate-300">{{ $slotCtrl['label'] }}</span>
                                <div class="inline-flex items-center gap-1">
                                    <button type="button" x-on:click="adjustSlot('{{ $slotCtrl['key'] }}', -1)" class="size-6 rounded border border-slate-300 dark:border-slate-700 font-bold hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">&minus;</button>
                                    <span class="w-6 text-center font-extrabold tabular-nums" x-text="slots['{{ $slotCtrl['key'] }}'] || 0"></span>
                                    <button type="button" x-on:click="adjustSlot('{{ $slotCtrl['key'] }}', 1)" class="size-6 rounded border border-slate-300 dark:border-slate-700 font-bold hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">+</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div x-show="orderMode === 'photo_print'" x-cloak class="pq-card p-4 space-y-3 text-xs">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Photo Print Options</h3>
                    <div>
                        <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">Photo Size</label>
                        <select x-model="photoSizeKey" x-on:change="syncPackage()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                            <template x-for="sz in photoSizes" :key="sz.key">
                                <option :value="sz.key" x-text="sz.name + ' — ₱' + Number(sz.price).toFixed(2)"></option>
                            </template>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">Copies (pcs)</label>
                            <input type="number" min="1" max="200" x-model.number="copiesCount" x-on:input="redraw()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-right tabular-nums font-bold" />
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">Crop / Fit Mode</label>
                            <select x-model="fitMode" x-on:change="redraw()" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 font-semibold">
                                <option value="fill">Fill Frame (Borderless)</option>
                                <option value="fit">Fit Entire Image</option>
                                <option value="white_border">White Border (3mm)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- RIGHT 7 COLS: LIVE 300 DPI GANG-SHEET PREVIEW WITH UTILIZATION % --}}
            <div class="lg:col-span-7 min-w-0 pq-card p-4 sm:p-5 space-y-3.5 lg:sticky lg:top-20">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white truncate">
                            <span x-text="orderMode === 'rush_id_package' && currentPackage ? currentPackage.name : (orderMode === 'photo_print' && currentPhotoSpec ? currentPhotoSpec.name : 'Custom Gang Sheet')"></span>
                        </h2>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                            <span x-show="orderMode === 'rush_id_package' && currentPackage" x-text="currentPackage?.slots_summary || ''"></span>
                            <span x-show="orderMode !== 'rush_id_package'">Exact 300 DPI proportional print matrix ready for Epson photo output.</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold tabular-nums">
                        <span class="pq-badge-info" x-text="sheetInfo.sheetSize + ' Sheet'"></span>
                        <span class="pq-badge-neutral" x-text="sheetInfo.totalPlaced + ' pcs · ' + sheetInfo.sheetsCount + (sheetInfo.sheetsCount === 1 ? ' sheet' : ' sheets')"></span>
                        <span
                            class="px-2 py-0.5 rounded-md text-[11px] font-bold tabular-nums"
                            :class="sheetInfo.sheetsCount > 1 ? 'pq-badge-danger' : ((sheetInfo.utilizationPct || 0) >= 75 ? 'pq-badge-success' : 'pq-badge-brand')"
                            x-text="(sheetInfo.utilizationPct || 0) + '% Sheet Fill'"
                        ></span>
                    </div>
                </div>

                <div class="rounded-xl bg-slate-200/80 dark:bg-slate-950 p-4 sm:p-5 flex items-center justify-center min-h-[420px] border border-slate-300 dark:border-slate-800 overflow-auto">
                    <canvas x-ref="sheetCanvas" class="bg-white shadow-lg rounded border border-slate-300 max-w-full max-h-[540px] h-auto"></canvas>
                </div>
            </div>
        </div>
    </main>
</div>
