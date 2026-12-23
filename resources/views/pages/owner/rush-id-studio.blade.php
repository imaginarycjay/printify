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
        rotateDeg: 0,
        brightness: 100,
        contrast: 100,
        dragging: false,
        dragStartX: 0,
        dragStartY: 0,
        loadedImg: null,
        imgWidthPx: 0,
        imgHeightPx: 0,
        sheetInfo: { sheetsCount: 1, totalPlaced: 8, sheetSize: '4R' },
        cameraActive: false,
        cameraStream: null,
        cameraError: '',
        statusMessage: '',
        init() {
            this.syncPackage();
            this.$nextTick(() => this.redraw());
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
        get dpiStats() {
            if (!this.imgWidthPx || !this.imgHeightPx) {
                return { dpi: null, label: 'Upload or capture photo', tone: 'neutral' };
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
                return { dpi, label: `${dpi} DPI — Crisp Print Quality`, tone: 'success' };
            }
            if (dpi >= 150) {
                return { dpi, label: `${dpi} DPI — Acceptable`, tone: 'warning' };
            }
            return { dpi, label: `${dpi} DPI — Low Resolution Warning`, tone: 'danger' };
        },
        syncPackage() {
            if (this.orderMode === 'rush_id_package' && this.currentPackage) {
                this.sheetSize = this.currentPackage.sheet_size || '4R';
            } else if (this.orderMode === 'photo_print' && this.currentPhotoSpec) {
                this.sheetSize = this.currentPhotoSpec.sheet_size || '4R';
            }
            this.redraw();
        },
        handleFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;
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
                    this.rotateDeg = 0;
                    this.redraw();
                };
                img.src = e.target.result;
            };
            reader.readAsDataURL(file);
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
                this.stopCamera();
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
        resetAdjustments() {
            this.zoom = 1.0;
            this.panX = 0;
            this.panY = 0;
            this.rotateDeg = 0;
            this.brightness = 100;
            this.contrast = 100;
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
                rotateDeg: Number(this.rotateDeg),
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
            this.statusMessage = `Downloaded ${info.widthPx} x ${info.heightPx} px (300 DPI ${info.sheetSize}) PNG sheet.`;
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
>
    <x-workspace-header
        title="Counter Rush ID & Photo Layout Studio"
        subtitle="Zero-Photoshop 300 DPI gang-sheet composer with face framing guides, cut marks, and exact 1:1 Epson photo printing."
        :badge="$shop?->name"
        icon="viewfinder-circle"
        icon-classes="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
        :back-url="$isOwner ? route('owner.rush-id-photo') : route('staff.dashboard')"
        :back-label="$isOwner ? 'Rush ID & Photo' : 'Production Queue'"
        :full-width="true"
    >
        <button type="button" x-on:click="downloadPng()" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="arrow-down-tray" class="size-4" />
            <span>Download 300 DPI PNG</span>
        </button>
        <button type="button" x-on:click="printDirect()" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="printer" class="size-4" />
            <span>Print 1:1 Direct</span>
        </button>
        @if ($isOwner)
            <button type="button" x-on:click="sendToPos()" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                <flux:icon name="calculator" class="size-4" />
                <span>Send to Walk-In POS</span>
            </button>
        @endif
    </x-workspace-header>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 flex-1">

    <template x-if="statusMessage">
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300" x-text="statusMessage"></div>
    </template>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- LEFT COLUMN: UPLOAD, WEBCAM, CROPPER & CONTROLS --}}
        <div class="lg:col-span-5 min-w-0 space-y-5">
            <div class="pq-card p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">1. Portrait / Photo Source</h2>
                    <span
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold"
                        :class="{
                            'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300': dpiStats.tone === 'success',
                            'bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/60 dark:text-amber-300': dpiStats.tone === 'warning',
                            'bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/60 dark:text-rose-300': dpiStats.tone === 'danger',
                            'bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300': dpiStats.tone === 'neutral',
                        }"
                        x-text="dpiStats.label"
                    ></span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <label class="flex-1 text-center px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer inline-flex items-center justify-center gap-1.5">
                        <flux:icon name="arrow-up-tray" class="size-4" />
                        <span>Upload Photo (JPG / PNG)</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" x-on:change="handleFile($event)" />
                    </label>
                    <button type="button" x-on:click="toggleCamera()" class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors inline-flex items-center gap-1.5 cursor-pointer">
                        <flux:icon name="camera" class="size-4" />
                        <span x-text="cameraActive ? 'Close Camera' : 'Webcam'"></span>
                    </button>
                </div>

                <template x-if="cameraError">
                    <p class="text-xs font-semibold text-rose-600 dark:text-rose-400" x-text="cameraError"></p>
                </template>

                <template x-if="cameraActive">
                    <div class="space-y-2 p-3 rounded-xl bg-slate-950 text-center">
                        <video x-ref="cameraVideo" autoplay playsinline class="w-full rounded-lg max-h-56 object-cover mx-auto"></video>
                        <button type="button" x-on:click="captureSnapshot()" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer">
                            Capture Portrait
                        </button>
                    </div>
                </template>

                {{-- Interactive Drag-Crop Canvas --}}
                <div class="flex flex-col items-center gap-3">
                    <canvas
                        x-ref="cropCanvas"
                        width="280"
                        height="280"
                        x-on:mousedown="startDrag($event)"
                        x-on:mousemove="onDrag($event)"
                        class="rounded-2xl border-2 border-slate-300 dark:border-slate-700 shadow-xs cursor-move bg-white select-none max-w-full h-auto"
                    ></canvas>
                    <p class="text-[11px] text-slate-500">Drag inside the frame to position eyes on the green guide line.</p>
                </div>

                {{-- Sliders --}}
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <div class="flex justify-between font-bold text-slate-600 dark:text-slate-400 mb-1">
                            <span>Zoom</span>
                            <span class="tabular-nums" x-text="Math.round(zoom * 100) + '%'"></span>
                        </div>
                        <input type="range" min="1" max="3" step="0.05" x-model="zoom" x-on:input="redraw()" class="w-full accent-blue-600" />
                    </div>
                    <div>
                        <div class="flex justify-between font-bold text-slate-600 dark:text-slate-400 mb-1">
                            <span>Rotate</span>
                            <span class="tabular-nums" x-text="rotateDeg + '°'"></span>
                        </div>
                        <input type="range" min="-15" max="15" step="1" x-model="rotateDeg" x-on:input="redraw()" class="w-full accent-blue-600" />
                    </div>
                    <div>
                        <div class="flex justify-between font-bold text-slate-600 dark:text-slate-400 mb-1">
                            <span>Brightness</span>
                            <span class="tabular-nums" x-text="brightness + '%'"></span>
                        </div>
                        <input type="range" min="70" max="135" step="1" x-model="brightness" x-on:input="redraw()" class="w-full accent-blue-600" />
                    </div>
                    <div>
                        <div class="flex justify-between font-bold text-slate-600 dark:text-slate-400 mb-1">
                            <span>Contrast</span>
                            <span class="tabular-nums" x-text="contrast + '%'"></span>
                        </div>
                        <input type="range" min="70" max="135" step="1" x-model="contrast" x-on:input="redraw()" class="w-full accent-blue-600" />
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-slate-800 text-xs">
                    <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="showFaceGuide" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                        <span>Face Guide</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="showCutMarks" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                        <span>Cut Marks</span>
                    </label>
                    <button type="button" x-on:click="resetAdjustments()" class="text-xs font-bold text-blue-600 hover:underline cursor-pointer">Reset Crop</button>
                </div>
            </div>

            {{-- MODE & LAYOUT CONTROLS --}}
            <div class="pq-card p-5 space-y-4">
                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">2. Gang-Sheet Layout &amp; Format</h2>

                <div class="grid grid-cols-3 gap-1.5 p-1 rounded-xl bg-slate-100 dark:bg-slate-950 text-xs font-bold">
                    <button type="button" x-on:click="orderMode = 'rush_id_package'; syncPackage()" class="py-2 rounded-lg transition-colors cursor-pointer" :class="orderMode === 'rush_id_package' ? 'bg-white dark:bg-slate-800 text-blue-700 dark:text-blue-400 shadow-xs' : 'text-slate-600 dark:text-slate-400'">ID Packages</button>
                    <button type="button" x-on:click="orderMode = 'rush_id_custom_mix'; syncPackage()" class="py-2 rounded-lg transition-colors cursor-pointer" :class="orderMode === 'rush_id_custom_mix' ? 'bg-white dark:bg-slate-800 text-blue-700 dark:text-blue-400 shadow-xs' : 'text-slate-600 dark:text-slate-400'">Custom Mix</button>
                    <button type="button" x-on:click="orderMode = 'photo_print'; syncPackage()" class="py-2 rounded-lg transition-colors cursor-pointer" :class="orderMode === 'photo_print' ? 'bg-white dark:bg-slate-800 text-blue-700 dark:text-blue-400 shadow-xs' : 'text-slate-600 dark:text-slate-400'">Photo Prints</button>
                </div>

                {{-- ID PACKAGE SELECTOR --}}
                <div x-show="orderMode === 'rush_id_package'" class="space-y-2">
                    <template x-for="pkg in packages" :key="pkg.key">
                        <button
                            type="button"
                            x-on:click="packageKey = pkg.key; syncPackage()"
                            class="w-full p-3 rounded-xl border text-left transition-colors flex items-center justify-between gap-3 cursor-pointer"
                            :class="packageKey === pkg.key ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300'"
                        >
                            <div>
                                <p class="text-xs font-extrabold text-slate-900 dark:text-white" x-text="pkg.name"></p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400" x-text="pkg.subtitle + ' · ' + pkg.sheet_size + ' Sheet'"></p>
                            </div>
                            <span class="text-xs font-extrabold tabular-nums text-blue-700 dark:text-blue-400" x-text="'₱' + Number(pkg.price).toFixed(2)"></span>
                        </button>
                    </template>
                </div>

                {{-- CUSTOM MIX COUNTS --}}
                <div x-show="orderMode === 'rush_id_custom_mix'" class="space-y-3">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">2x2 in (pcs)</label>
                            <input type="number" min="0" max="40" x-model.number="slots['2x2']" x-on:input="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 tabular-nums font-bold" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">1x1 in (pcs)</label>
                            <input type="number" min="0" max="60" x-model.number="slots['1x1']" x-on:input="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 tabular-nums font-bold" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">Passport 35x45mm</label>
                            <input type="number" min="0" max="40" x-model.number="slots['passport_35x45']" x-on:input="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 tabular-nums font-bold" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">1.5x1.5 in (pcs)</label>
                            <input type="number" min="0" max="40" x-model.number="slots['1.5x1.5']" x-on:input="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 tabular-nums font-bold" />
                        </div>
                    </div>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="font-bold text-slate-600 dark:text-slate-400">Sheet Size:</span>
                        <button type="button" x-on:click="sheetSize = '4R'; redraw()" class="px-3 py-1.5 rounded-lg font-bold cursor-pointer" :class="sheetSize === '4R' ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'">4R (4x6")</button>
                        <button type="button" x-on:click="sheetSize = 'A4'; redraw()" class="px-3 py-1.5 rounded-lg font-bold cursor-pointer" :class="sheetSize === 'A4' ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'">A4 Sheet</button>
                    </div>
                </div>

                {{-- PHOTO PRINT SELECTOR --}}
                <div x-show="orderMode === 'photo_print'" class="space-y-3 text-xs">
                    <div>
                        <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">Photo Size</label>
                        <select x-model="photoSizeKey" x-on:change="syncPackage()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold">
                            <template x-for="sz in photoSizes" :key="sz.key">
                                <option :value="sz.key" x-text="sz.name + ' — ₱' + Number(sz.price).toFixed(2)"></option>
                            </template>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">Copies (pcs)</label>
                            <input type="number" min="1" max="200" x-model.number="copiesCount" x-on:input="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 tabular-nums font-bold" />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 mb-1">Crop / Fit Mode</label>
                            <select x-model="fitMode" x-on:change="redraw()" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold">
                                <option value="fill">Fill Frame (Borderless)</option>
                                <option value="fit">Fit Entire Image</option>
                                <option value="white_border">White Border (3mm)</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- NAMETAG OVERLAY (ID MODES) --}}
                <div x-show="orderMode !== 'photo_print'" class="pt-3 border-t border-slate-200 dark:border-slate-800 space-y-2 text-xs">
                    <label class="inline-flex items-center gap-2 font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" x-model="includeNametag" x-on:change="redraw()" class="rounded border-slate-300 text-blue-600" />
                        <span>Add Nametag Strip (PRC / School Forms)</span>
                    </label>
                    <input
                        x-show="includeNametag"
                        type="text"
                        x-model="nametagText"
                        x-on:input="redraw()"
                        placeholder="DELA CRUZ, JUAN M."
                        maxlength="40"
                        class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs uppercase font-bold tracking-wide"
                    />
                </div>
            </div>
        </div>

        {{-- RIGHT COLUMN: LIVE 300 DPI GANG-SHEET PREVIEW --}}
        <div class="lg:col-span-7 min-w-0 pq-card p-4 sm:p-6 space-y-4 lg:sticky lg:top-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">Live 300 DPI Print Sheet Preview</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Exact proportional print matrix ready for Epson EcoTank / photo printer output.</p>
                </div>
                <div class="flex items-center gap-2 text-xs font-bold tabular-nums">
                    <span class="pq-badge-info" x-text="sheetInfo.sheetSize + ' Sheet'"></span>
                    <span class="pq-badge-neutral" x-text="sheetInfo.totalPlaced + ' pcs · ' + sheetInfo.sheetsCount + (sheetInfo.sheetsCount === 1 ? ' sheet' : ' sheets')"></span>
                </div>
            </div>

            <div class="rounded-2xl bg-slate-200/80 dark:bg-slate-950 p-6 flex items-center justify-center min-h-[480px] border border-slate-300 dark:border-slate-800 overflow-auto">
                <canvas x-ref="sheetCanvas" class="bg-white shadow-xl rounded border border-slate-300 max-w-full max-h-[620px] h-auto"></canvas>
            </div>
        </div>
    </div>
    </main>
</div>
