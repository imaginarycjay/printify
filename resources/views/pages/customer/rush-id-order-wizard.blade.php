<?php

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use App\Services\OrderCheckoutService;
use App\Services\RushIdPhotoPricingService;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Order Rush ID & Photo Printing')] class extends Component
{
    use WithFileUploads;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Locked]
    public int $shopId;

    public string $order_mode = RushIdPhotoConfig::MODE_ID_PACKAGE;

    public string $package_key = 'pkg_a';

    public string $photo_size_key = 'size_4r';

    public string $sheet_size = '4R';

    public int $slot_2x2 = 4;

    public int $slot_1x1 = 4;

    public int $slot_1_5x1_5 = 0;

    public int $slot_passport = 0;

    public string $paper_finish = 'glossy';

    public string $fit_mode = 'fill';

    public int $copies_count = 1;

    public string $background_color = 'keep_original';

    public bool $needs_formal_attire = false;

    public string $attire_style = 'coat_tie';

    public bool $include_nametag = false;

    public string $nametag_text = '';

    public bool $include_softcopy = false;

    public bool $include_cutting = true;

    public bool $is_rush = false;

    public string $payment_option = Order::PAYMENT_OPTION_FULL_100;

    public string $notes = '';

    public mixed $artwork_file = null;

    public ?int $image_width_px = null;

    public ?int $image_height_px = null;

    public bool $sheet_rendered_client = false;

    public ?string $errorBanner = null;

    public function mount(int $shop): void
    {
        $record = PrintShop::publiclyListed()->findOrFail($shop);
        $offering = $record->services()->where('service_key', 'rush_id_photo')->first();
        abort_unless($offering !== null && $offering->acceptsOrders(), 404, 'Rush ID & Photo Printing is currently unavailable at this shop.');

        $this->shopId = $record->id;
        $config = RushIdPhotoConfig::where('print_shop_id', $record->id)->first();
        $packages = $config ? $config->resolvedIdPackages() : RushIdPhotoConfig::defaultIdPackages();
        $activePkgs = array_values(array_filter($packages, static fn (array $p): bool => (bool) $p['is_active']));
        if ($activePkgs !== []) {
            $this->package_key = (string) $activePkgs[0]['key'];
            $this->sheet_size = (string) $activePkgs[0]['sheet_size'];
        }

        $finishes = $config ? $config->resolvedPaperFinishes() : RushIdPhotoConfig::defaultPaperFinishes();
        if ($finishes !== []) {
            $this->paper_finish = (string) $finishes[0]['key'];
        }

        $sizes = $config ? $config->resolvedPhotoSizes() : RushIdPhotoConfig::defaultPhotoSizes();
        $activeSizes = array_values(array_filter($sizes, static fn (array $s): bool => (bool) $s['is_active']));
        foreach ($activeSizes as $sz) {
            if ($sz['key'] === 'size_4r') {
                $this->photo_size_key = 'size_4r';
                break;
            }
        }
        if ($activeSizes !== [] && $this->photo_size_key === '') {
            $this->photo_size_key = (string) $activeSizes[0]['key'];
        }
    }

    public function setImageMetadata(int $widthPx, int $heightPx, bool $renderedSheet = false): void
    {
        $this->image_width_px = $widthPx > 0 ? $widthPx : null;
        $this->image_height_px = $heightPx > 0 ? $heightPx : null;
        $this->sheet_rendered_client = $renderedSheet;
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCalculationPayload(): array
    {
        return [
            'service_key' => 'rush_id_photo',
            'order_mode' => $this->order_mode,
            'package_key' => $this->package_key,
            'photo_size_key' => $this->photo_size_key,
            'sheet_size' => $this->sheet_size,
            'slots' => [
                '2x2' => max(0, $this->slot_2x2),
                '1x1' => max(0, $this->slot_1x1),
                '1.5x1.5' => max(0, $this->slot_1_5x1_5),
                'passport_35x45' => max(0, $this->slot_passport),
            ],
            'paper_finish' => $this->paper_finish,
            'fit_mode' => $this->fit_mode,
            'copies_count' => max(1, $this->copies_count),
            'background_color' => $this->background_color,
            'needs_bg_removal' => $this->background_color !== 'keep_original',
            'needs_formal_attire' => $this->needs_formal_attire,
            'attire_style' => $this->attire_style,
            'include_nametag' => $this->include_nametag,
            'nametag_text' => $this->nametag_text,
            'include_softcopy' => $this->include_softcopy,
            'include_cutting' => $this->include_cutting,
            'image_width_px' => $this->image_width_px,
            'image_height_px' => $this->image_height_px,
            'sheet_rendered_client' => $this->sheet_rendered_client,
        ];
    }

    public function placeOrder(): void
    {
        $this->errorBanner = null;
        $shop = PrintShop::publiclyListed()->findOrFail($this->shopId);
        $customer = auth()->user();
        if (! $customer) {
            return;
        }

        try {
            $itemPayload = $this->buildCalculationPayload();
            $itemPayload['document_file'] = $this->artwork_file;

            $order = app(OrderCheckoutService::class)->placeOrder(
                shop: $shop,
                customer: $customer,
                cartItems: [$itemPayload],
                isRush: $this->is_rush,
                paymentOption: $this->payment_option,
                notes: trim($this->notes) !== '' ? trim($this->notes) : null,
            );

            Flux::toast(
                text: "Rush ID & Photo order {$order->order_number} placed. Tracking Code: {$order->tracking_code}",
                heading: 'Order Placed',
                variant: 'success'
            );

            $this->redirect(route('customer.dashboard', ['tab' => 'orders']), navigate: true);
        } catch (InsufficientStockException $e) {
            $this->errorBanner = $e->getMessage();
        } catch (ValidationException $e) {
            $this->errorBanner = (string) (collect($e->errors())->flatten()->first() ?? 'Please verify your ID package or photo selections.');
        }
    }
}; ?>

@php
    $shop = App\Models\PrintShop::publiclyListed()->findOrFail($this->shopId);
    $config = App\Models\RushIdPhotoConfig::where('print_shop_id', $shop->id)->first();
    $packages = array_values(array_filter(
        $config ? $config->resolvedIdPackages() : App\Models\RushIdPhotoConfig::defaultIdPackages(),
        static fn (array $p): bool => (bool) $p['is_active']
    ));
    $photoSizes = array_values(array_filter(
        $config ? $config->resolvedPhotoSizes() : App\Models\RushIdPhotoConfig::defaultPhotoSizes(),
        static fn (array $s): bool => (bool) $s['is_active']
    ));
    $finishes = $config ? $config->resolvedPaperFinishes() : App\Models\RushIdPhotoConfig::defaultPaperFinishes();
    $bulkTiers = $config ? $config->resolvedBulkTiers() : App\Models\RushIdPhotoConfig::defaultBulkTiers();
    $allowCustomMix = $config ? (bool) $config->allow_custom_mix : true;

    $quote = null;
    $quoteError = null;
    try {
        $quote = app(App\Services\RushIdPhotoPricingService::class)->calculate($shop, $this->buildCalculationPayload());
    } catch (Illuminate\Validation\ValidationException $e) {
        $quoteError = (string) collect($e->errors())->flatten()->first();
    }

    $rushTotal = ($this->is_rush && $quote) ? (float) $quote['rush_fee'] : 0.0;
    $grandTotal = $quote ? round((float) $quote['total_price'] + $rushTotal, 2) : 0.0;
    $upfrontDue = $this->payment_option === App\Models\Order::PAYMENT_OPTION_DOWNPAYMENT_50 ? round($grandTotal * 0.50, 2) : $grandTotal;
@endphp

<div class="pq-page flex flex-col">
    <x-workspace-header
        title="Rush ID & Photo Printing"
        :subtitle="$shop->name.' · 300 DPI Gang-Sheet ID Packages & Photo Prints'"
        badge="Configure Order"
        icon="camera"
        icon-classes="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
        :back-url="route('shops.show', $shop->id)"
        :back-label="$shop->name"
        :full-width="true"
    />

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 flex-1">

    @if ($errorBanner || $quoteError)
        <div class="rounded-2xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
            {{ $errorBanner ?? $quoteError }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {{-- LEFT 8 COLUMNS: CONFIGURATOR + LIVE 300 DPI STUDIO --}}
        <div class="lg:col-span-8 space-y-6">
            {{-- Mode Selector --}}
            <div class="pq-card p-5 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">1. Choose Service Mode</h2>
                    <span class="text-[11px] font-semibold text-slate-500">PH &amp; ICAO 300 DPI Standards Built-In</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <button
                        type="button"
                        wire:click="$set('order_mode', 'rush_id_package')"
                        class="p-3.5 rounded-2xl border text-left transition-colors cursor-pointer {{ $order_mode === 'rush_id_package' ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/40 dark:border-emerald-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                    >
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">Rush ID Packages</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Popular PH Packages A–F on 4R/A4</p>
                    </button>

                    @if ($allowCustomMix)
                        <button
                            type="button"
                            wire:click="$set('order_mode', 'rush_id_custom_mix')"
                            class="p-3.5 rounded-2xl border text-left transition-colors cursor-pointer {{ $order_mode === 'rush_id_custom_mix' ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/40 dark:border-emerald-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                        >
                            <p class="text-xs font-extrabold text-slate-900 dark:text-white">Custom ID Mix</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Pick exact 1x1, 2x2 &amp; Passport counts</p>
                        </button>
                    @endif

                    <button
                        type="button"
                        wire:click="$set('order_mode', 'photo_print')"
                        class="p-3.5 rounded-2xl border text-left transition-colors cursor-pointer {{ $order_mode === 'photo_print' ? 'border-emerald-600 bg-emerald-50/70 dark:bg-emerald-950/40 dark:border-emerald-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                    >
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white">Standard Photo Prints</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">2R Wallet, Polaroid, 3R–8R &amp; A4</p>
                    </button>
                </div>

                {{-- ID PACKAGES --}}
                @if ($order_mode === 'rush_id_package')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
                        @foreach ($packages as $pkg)
                            <button
                                type="button"
                                wire:key="cust-pkg-{{ $pkg['key'] }}"
                                wire:click="$set('package_key', '{{ $pkg['key'] }}')"
                                class="p-4 rounded-2xl border text-left transition-colors flex flex-col justify-between gap-2 cursor-pointer {{ $package_key === $pkg['key'] ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                            >
                                <div>
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $pkg['name'] }}</span>
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $pkg['sheet_size'] }}</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">{{ $pkg['subtitle'] }}</p>
                                </div>
                                <p class="text-sm font-extrabold tabular-nums text-blue-700 dark:text-blue-400">₱{{ number_format((float) $pkg['price'], 2) }} <span class="text-[10px] font-semibold text-slate-500">/ set</span></p>
                            </button>
                        @endforeach
                    </div>
                @elseif ($order_mode === 'rush_id_custom_mix')
                    <div class="space-y-4 pt-2">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">2x2 in (US/PRC)</label>
                                <input type="number" min="0" max="60" wire:model.live="slot_2x2" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold tabular-nums" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">1x1 in (School)</label>
                                <input type="number" min="0" max="60" wire:model.live="slot_1x1" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold tabular-nums" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Passport 35x45mm</label>
                                <input type="number" min="0" max="60" wire:model.live="slot_passport" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold tabular-nums" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">1.5x1.5 in</label>
                                <input type="number" min="0" max="60" wire:model.live="slot_1_5x1_5" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold tabular-nums" />
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="font-bold text-slate-600 dark:text-slate-400">Print Sheet:</span>
                            <button type="button" wire:click="$set('sheet_size', '4R')" class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer {{ $sheet_size === '4R' ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">4R Sheet (4" x 6")</button>
                            <button type="button" wire:click="$set('sheet_size', 'A4')" class="px-3.5 py-1.5 rounded-xl font-bold cursor-pointer {{ $sheet_size === 'A4' ? 'bg-blue-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">A4 Sheet (8.27" x 11.69")</button>
                        </div>
                    </div>
                @else
                    <div class="space-y-4 pt-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                            @foreach ($photoSizes as $sz)
                                <button
                                    type="button"
                                    wire:key="cust-photo-{{ $sz['key'] }}"
                                    wire:click="$set('photo_size_key', '{{ $sz['key'] }}')"
                                    class="p-3.5 rounded-2xl border text-left transition-colors cursor-pointer {{ $photo_size_key === $sz['key'] ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                                >
                                    <p class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $sz['name'] }}</p>
                                    <p class="text-sm font-extrabold tabular-nums text-blue-700 dark:text-blue-400 mt-1">₱{{ number_format((float) $sz['price'], 2) }} <span class="text-[10px] font-semibold text-slate-500">/ pc</span></p>
                                </button>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Crop / Border Style</label>
                                <select wire:model.live="fit_mode" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                    <option value="fill">Fill Frame (Borderless Print)</option>
                                    <option value="fit">Fit Entire Photo (No Cropping)</option>
                                    <option value="white_border">Classic 3mm White Border</option>
                                </select>
                            </div>
                            @if ($bulkTiers !== [])
                                <div class="rounded-xl bg-emerald-50/80 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-3.5 py-2.5">
                                    <p class="font-extrabold text-emerald-800 dark:text-emerald-300">Automatic Bulk Discounts</p>
                                    <p class="text-[11px] text-emerald-700 dark:text-emerald-400 mt-0.5">
                                        @foreach ($bulkTiers as $tier)
                                            {{ $tier['min_qty'] }}+ pcs: <strong>{{ $tier['discount_percent'] }}% off</strong>@if (! $loop->last) &middot; @endif
                                        @endforeach
                                    </p>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            {{-- 2. PHOTO UPLOAD, LIVE CROPPER & GANG-SHEET PREVIEW --}}
            <div
                class="pq-card p-5 space-y-4"
                x-data="{
                    loadedImg: null,
                    zoom: 1.0,
                    panX: 0,
                    panY: 0,
                    brightness: 100,
                    contrast: 100,
                    showCutMarks: true,
                    renderedSheetReady: false,
                    previewInfo: { sheetsCount: 1, totalPlaced: 8, sheetSize: '4R' },
                    handlePhoto(event) {
                        const file = event.target.files?.[0];
                        if (!file) return;
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            const img = new Image();
                            img.onload = () => {
                                this.loadedImg = img;
                                this.zoom = 1.0;
                                this.panX = 0;
                                this.panY = 0;
                                $wire.setImageMetadata(img.naturalWidth, img.naturalHeight, false);
                                this.redraw();
                            };
                            img.src = e.target.result;
                        };
                        reader.readAsDataURL(file);
                    },
                    buildState() {
                        const mode = @js($order_mode);
                        const pkgSlots = @js($quote['slots'] ?? ['2x2' => 4, '1x1' => 4]);
                        const photoSpec = @js(collect($photoSizes)->firstWhere('key', $photo_size_key) ?? ($photoSizes[0] ?? null));
                        return {
                            orderMode: mode,
                            activeSlots: pkgSlots,
                            activePhotoSpec: photoSpec,
                            photoSizeKey: @js($photo_size_key),
                            sheetSize: @js($quote['sheet_size'] ?? $sheet_size),
                            copiesCount: @js($copies_count),
                            fitMode: @js($fit_mode),
                            backgroundColor: @js($background_color),
                            includeNametag: @js($include_nametag),
                            nametagText: @js($nametag_text),
                            showCutMarks: this.showCutMarks,
                            showFaceGuide: true,
                            zoom: Number(this.zoom),
                            panX: Number(this.panX),
                            panY: Number(this.panY),
                            rotateDeg: 0,
                            brightness: Number(this.brightness),
                            contrast: Number(this.contrast),
                        };
                    },
                    redraw() {
                        const studio = window.PressQueueRushIdStudio;
                        if (!studio) return;
                        const st = this.buildState();
                        studio.renderCropPreview(this.$refs.custCropCanvas, this.loadedImg, st);
                        this.previewInfo = studio.renderGangSheet(this.$refs.custSheetCanvas, this.loadedImg, st, 110);
                    },
                    async attachRenderedGangSheet() {
                        const studio = window.PressQueueRushIdStudio;
                        if (!studio || !this.loadedImg) return;
                        const { blob, info } = await studio.exportHighResSheetBlob(this.loadedImg, this.buildState());
                        if (!blob) return;
                        const file = new File([blob], `rush-id-sheet-${info.sheetSize}-300dpi.png`, { type: 'image/png' });
                        $wire.upload('artwork_file', file, () => {
                            this.renderedSheetReady = true;
                            $wire.setImageMetadata(this.loadedImg.naturalWidth, this.loadedImg.naturalHeight, true);
                        });
                    }
                }"
                x-init="$nextTick(() => redraw())"
                x-effect="redraw()"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">2. Upload Photo &amp; Live 300 DPI Preview</h2>
                        <p class="text-xs text-slate-500">Upload a clear front-facing photo (JPG/PNG). Crop &amp; inspect your exact print sheet before placing your order.</p>
                    </div>
                    @if ($quote && $quote['effective_dpi'] !== null)
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold tabular-nums {{ $quote['dpi_status'] === 'optimal' ? 'pq-badge-success' : ($quote['dpi_status'] === 'acceptable' ? 'pq-badge-warning' : 'pq-badge-danger') }}">
                            {{ $quote['effective_dpi'] }} DPI · {{ ucfirst($quote['dpi_status']) }}
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <label class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5">
                        <flux:icon name="arrow-up-tray" class="size-4" />
                        <span>Choose Photo (JPG / PNG / WebP)</span>
                        <input type="file" wire:model="artwork_file" accept="image/png,image/jpeg,image/webp" x-on:change="handlePhoto($event)" class="hidden" />
                    </label>
                    <button
                        type="button"
                        x-show="loadedImg && !@js($needs_formal_attire) && @js($background_color) === 'keep_original'"
                        x-on:click="attachRenderedGangSheet()"
                        class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <flux:icon name="sparkles" class="size-4" />
                        <span x-text="renderedSheetReady ? '300 DPI Sheet Attached' : 'Attach Cropped 300 DPI Sheet'"></span>
                    </button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start pt-2">
                    <div class="space-y-3 p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
                        <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Portrait Crop &amp; Face Framing</p>
                        <div class="flex justify-center">
                            <canvas x-ref="custCropCanvas" width="210" height="210" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white"></canvas>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-[11px]">
                            <div>
                                <span class="font-bold text-slate-500">Zoom</span>
                                <input type="range" min="1" max="2.5" step="0.05" x-model="zoom" x-on:input="redraw()" class="w-full accent-blue-600" />
                            </div>
                            <div>
                                <span class="font-bold text-slate-500">Brightness</span>
                                <input type="range" min="80" max="130" step="1" x-model="brightness" x-on:input="redraw()" class="w-full accent-blue-600" />
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3 p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
                        <div class="flex items-center justify-between">
                            <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Live Print Sheet Layout</p>
                            <span class="text-[11px] font-bold text-blue-700 dark:text-blue-400">{{ $quote['sheet_size'] ?? $sheet_size }} Sheet</span>
                        </div>
                        <div class="flex justify-center bg-slate-200/70 dark:bg-slate-900 rounded-xl p-3">
                            <canvas x-ref="custSheetCanvas" class="bg-white shadow-md rounded max-h-56 w-auto"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. PAPER FINISH, STUDIO EDITS & QUANTITIES --}}
            <div class="pq-card p-5 space-y-5">
                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">3. Photo Paper Finish &amp; Studio Edits</h2>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    @foreach ($finishes as $fin)
                        <button
                            type="button"
                            wire:key="cust-fin-{{ $fin['key'] }}"
                            wire:click="$set('paper_finish', '{{ $fin['key'] }}')"
                            class="p-3.5 rounded-2xl border text-left transition-colors cursor-pointer {{ $paper_finish === $fin['key'] ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                        >
                            <p class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $fin['name'] }}</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $fin['gsm'] }} GSM &middot; {{ (float) $fin['surcharge_per_sheet'] > 0 ? '+₱'.number_format((float) $fin['surcharge_per_sheet'], 2).'/sheet' : 'Included' }}</p>
                        </button>
                    @endforeach
                </div>

                @if ($order_mode !== 'photo_print')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-200 dark:border-slate-800 text-xs">
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Background Color Request</label>
                            <select wire:model.live="background_color" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                <option value="keep_original">Keep Photo Background (₱0)</option>
                                <option value="white">Change to Plain White (DFA/PRC/NBI/US Visa +₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                <option value="royal_blue">Change to Royal Blue (+₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                <option value="red">Change to Red (+₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                <option value="light_grey">Change to Light Grey (UK/Schengen +₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                            </select>
                        </div>

                        <div class="space-y-2">
                            <label class="inline-flex items-center gap-2 font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" wire:model.live="needs_formal_attire" class="rounded border-slate-300 text-blue-600" />
                                <span>Add Formal Attire Edit (+₱{{ number_format((float) ($config?->formal_attire_fee ?? 30), 2) }})</span>
                            </label>
                            @if ($needs_formal_attire)
                                <select wire:model.live="attire_style" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                    <option value="coat_tie">Coat &amp; Tie (Men)</option>
                                    <option value="blazer_blouse">Blazer &amp; Collared Blouse (Women)</option>
                                    <option value="barong">Barong Tagalog / Filipiniana</option>
                                    <option value="polo_collar">Collared Polo Shirt</option>
                                </select>
                            @endif
                        </div>

                        <div class="sm:col-span-2 space-y-2">
                            <label class="inline-flex items-center gap-2 font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" wire:model.live="include_nametag" class="rounded border-slate-300 text-blue-600" />
                                <span>Add Printed Nametag Strip (+₱{{ number_format((float) ($config?->nametag_fee ?? 10), 2) }})</span>
                            </label>
                            @if ($include_nametag)
                                <input type="text" wire:model.live="nametag_text" placeholder="DELA CRUZ, JUAN M." maxlength="40" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold uppercase tracking-wide" />
                                <p class="text-[11px] text-amber-700 dark:text-amber-400">Compliance note: Civil Service Exam (CSC) requires a hand-held physical nametag with handwritten signature; printed nametags are for PRC / school forms.</p>
                            @endif
                        </div>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2 border-t border-slate-200 dark:border-slate-800 text-xs items-center">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">{{ $order_mode === 'photo_print' ? 'Print Quantity (pcs)' : 'Number of Sets' }}</label>
                        <input type="number" min="1" max="200" wire:model.live="copies_count" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold tabular-nums" />
                    </div>
                    <label class="inline-flex items-center gap-2 font-bold text-slate-700 dark:text-slate-300 cursor-pointer pt-4">
                        <input type="checkbox" wire:model.live="include_softcopy" class="rounded border-slate-300 text-blue-600" />
                        <span>Include 300 DPI Softcopy (+₱{{ number_format((float) ($config?->softcopy_fee ?? 20), 2) }})</span>
                    </label>
                    <label class="inline-flex items-center gap-2 font-bold text-slate-700 dark:text-slate-300 cursor-pointer pt-4">
                        <input type="checkbox" wire:model.live="is_rush" class="rounded border-slate-300 text-amber-600" />
                        <span>Express Rush (+₱{{ number_format((float) ($config?->rush_fee ?? 30), 2) }})</span>
                    </label>
                </div>

                <div class="text-xs">
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Special Instructions for Studio Operator (Optional)</label>
                    <textarea wire:model="notes" rows="2" placeholder="e.g., Remove stray hair, brighten face slightly, keep ears visible for visa..." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2"></textarea>
                </div>
            </div>
        </div>

        {{-- RIGHT 4 COLUMNS: STICKY QUOTATION & CHECKOUT --}}
        <div class="lg:col-span-4 pq-card p-6 space-y-5 sticky top-6">
            <div>
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Live Order Summary</h2>
                <p class="text-xs text-slate-500">{{ $quote['display_label'] ?? 'Rush ID & Photo' }}</p>
            </div>

            @if ($quote)
                <div class="space-y-2.5 text-xs border-y border-slate-200 dark:border-slate-800 py-4 tabular-nums">
                    <div class="flex justify-between">
                        <span class="text-slate-600 dark:text-slate-400">Sheet Imposition</span>
                        <span class="font-bold text-slate-900 dark:text-white">{{ $quote['sheets_required'] }} &times; {{ $quote['sheet_size'] }} ({{ $quote['total_pieces'] }} pcs)</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-600 dark:text-slate-400">Paper Finish</span>
                        <span class="font-semibold text-slate-900 dark:text-white">{{ $quote['paper_finish_name'] }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-600 dark:text-slate-400">Base Subtotal</span>
                        <span class="font-bold">₱{{ number_format((float) $quote['base_subtotal'], 2) }}</span>
                    </div>
                    @if ((float) $quote['bulk_discount_amount'] > 0)
                        <div class="flex justify-between text-emerald-700 dark:text-emerald-400 font-bold">
                            <span>Bulk Discount ({{ $quote['bulk_discount_percent'] }}%)</span>
                            <span>-₱{{ number_format((float) $quote['bulk_discount_amount'], 2) }}</span>
                        </div>
                    @endif
                    @if ((float) $quote['finish_surcharge'] > 0)
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-400">Paper Finish Surcharge</span>
                            <span class="font-bold">+₱{{ number_format((float) $quote['finish_surcharge'], 2) }}</span>
                        </div>
                    @endif
                    @if ((float) $quote['studio_edits_subtotal'] > 0)
                        <div class="flex justify-between">
                            <span class="text-slate-600 dark:text-slate-400">Studio Edits &amp; Add-Ons</span>
                            <span class="font-bold">+₱{{ number_format((float) $quote['studio_edits_subtotal'], 2) }}</span>
                        </div>
                    @endif
                    @if ($rushTotal > 0)
                        <div class="flex justify-between text-amber-700 dark:text-amber-400 font-bold">
                            <span>Express Rush Fee</span>
                            <span>+₱{{ number_format($rushTotal, 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between pt-2 border-t border-slate-200 dark:border-slate-800 text-base font-extrabold text-slate-900 dark:text-white">
                        <span>Total</span>
                        <span>₱{{ number_format($grandTotal, 2) }}</span>
                    </div>
                </div>
            @endif

            <div class="space-y-2 text-xs">
                <label class="block font-bold text-slate-700 dark:text-slate-300">Upfront Payment Option</label>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" wire:click="$set('payment_option', 'full_100')" class="p-2.5 rounded-xl border text-center font-bold cursor-pointer {{ $payment_option === 'full_100' ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : 'border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400' }}">
                        100% Full (₱{{ number_format($grandTotal, 2) }})
                    </button>
                    <button type="button" wire:click="$set('payment_option', 'downpayment_50')" class="p-2.5 rounded-xl border text-center font-bold cursor-pointer {{ $payment_option === 'downpayment_50' ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : 'border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400' }}">
                        50% DP (₱{{ number_format($upfrontDue, 2) }})
                    </button>
                </div>
            </div>

            <button
                type="button"
                wire:click="placeOrder"
                wire:loading.attr="disabled"
                @disabled($quote === null)
                class="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-extrabold shadow-xs transition-colors cursor-pointer"
            >
                <span wire:loading.remove wire:target="placeOrder">Place Rush ID / Photo Order</span>
                <span wire:loading wire:target="placeOrder">Reserving Photo Stock...</span>
            </button>
        </div>
    </div>
    </main>
</div>
