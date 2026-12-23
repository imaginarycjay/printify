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

    public function adjustCustomSlot(string $field, int $delta): void
    {
        if (! in_array($field, ['slot_2x2', 'slot_1x1', 'slot_passport', 'slot_1_5x1_5'], true)) {
            return;
        }
        $current = (int) $this->{$field};
        $this->{$field} = max(0, min(60, $current + $delta));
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

    $chipToneClasses = [
        'blue' => 'bg-blue-50 text-blue-800 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800',
        'emerald' => 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
        'violet' => 'bg-violet-50 text-violet-800 border-violet-200 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800',
        'sky' => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800',
    ];

    $customSlots = [
        '2x2' => max(0, $this->slot_2x2),
        '1x1' => max(0, $this->slot_1x1),
        'passport_35x45' => max(0, $this->slot_passport),
        '1.5x1.5' => max(0, $this->slot_1_5x1_5),
    ];

    $quote = null;
    $quoteError = null;
    try {
        $quote = app(App\Services\RushIdPhotoPricingService::class)->calculate($shop, $this->buildCalculationPayload());
    } catch (Illuminate\Validation\ValidationException $e) {
        $quoteError = (string) collect($e->errors())->flatten()->first();
    }

    $rushTotal = ($this->is_rush && $quote) ? (float) $quote['rush_fee'] : 0.0;
    $grandTotal = $quote ? round((float) $quote['total_price'] + $rushTotal, 2) : 0.0;
    $downpaymentDue = round($grandTotal * 0.50, 2);
@endphp

<div class="pq-page flex flex-col">
    <x-workspace-header
        title="Rush ID & Photo Printing"
        :subtitle="$shop->name.' · 300 DPI Gang-Sheet ID Packages & Photo Prints'"
        icon="camera"
        icon-classes="border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300"
        :back-url="route('shops.show', $shop->id)"
        :back-label="$shop->name"
        :full-width="true"
    />

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 flex-1">

        @if ($errorBanner || $quoteError)
            <div class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
                {{ $errorBanner ?? $quoteError }}
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- LEFT 8 COLUMNS: CONFIGURATOR + LIVE 300 DPI STUDIO --}}
            <div class="lg:col-span-8 space-y-6">
                {{-- Service Mode & Package / Mix / Photo Size Selection --}}
                <div class="pq-card p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Service Mode &amp; Selection</h2>
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">PH &amp; ICAO 300 DPI Standards Built-In</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <button
                            type="button"
                            wire:click="$set('order_mode', 'rush_id_package')"
                            class="p-3.5 rounded-xl border text-left transition-colors cursor-pointer {{ $order_mode === 'rush_id_package' ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                        >
                            <p class="text-xs font-bold text-slate-900 dark:text-white">Rush ID Packages</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Popular PH Packages on 4R / A4</p>
                        </button>

                        @if ($allowCustomMix)
                            <button
                                type="button"
                                wire:click="$set('order_mode', 'rush_id_custom_mix')"
                                class="p-3.5 rounded-xl border text-left transition-colors cursor-pointer {{ $order_mode === 'rush_id_custom_mix' ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                            >
                                <p class="text-xs font-bold text-slate-900 dark:text-white">Custom ID Mix</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Pick exact 1×1, 2×2 &amp; Passport counts</p>
                            </button>
                        @endif

                        <button
                            type="button"
                            wire:click="$set('order_mode', 'photo_print')"
                            class="p-3.5 rounded-xl border text-left transition-colors cursor-pointer {{ $order_mode === 'photo_print' ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                        >
                            <p class="text-xs font-bold text-slate-900 dark:text-white">Standard Photo Prints</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">2R Wallet, Polaroid, 3R–8R &amp; A4</p>
                        </button>
                    </div>

                    {{-- ID PACKAGES WITH AUTO-GENERATED CUT MIX CHIPS + USE-CASE TAG --}}
                    @if ($order_mode === 'rush_id_package')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            @foreach ($packages as $pkg)
                                @php
                                    $pkgChips = App\Models\RushIdPhotoConfig::slotChips($pkg['slots']);
                                @endphp
                                <button
                                    type="button"
                                    wire:key="cust-pkg-{{ $pkg['key'] }}"
                                    wire:click="$set('package_key', '{{ $pkg['key'] }}')"
                                    class="p-4 rounded-xl border text-left transition-colors flex flex-col justify-between gap-2.5 cursor-pointer {{ $package_key === $pkg['key'] ? 'border-blue-600 bg-blue-50/60 ring-1 ring-inset ring-blue-500/30 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 bg-white dark:bg-slate-900' }}"
                                >
                                    <div class="space-y-2">
                                        <div class="flex items-start justify-between gap-2">
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ $pkg['name'] }}</p>
                                                @if (trim((string) ($pkg['subtitle'] ?? '')) !== '')
                                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $pkg['subtitle'] }}</p>
                                                @endif
                                            </div>
                                            <span class="px-2 py-0.5 rounded-md border border-slate-200 bg-slate-100 text-[10px] font-bold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 shrink-0">{{ $pkg['sheet_size'] }}</span>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-1">
                                            @foreach ($pkgChips as $chip)
                                                <span class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-[10px] font-bold tabular-nums {{ $chipToneClasses[$chip['tone']] ?? $chipToneClasses['blue'] }}">
                                                    {{ $chip['label'] }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>

                                    <p class="text-sm font-extrabold tabular-nums text-blue-700 dark:text-blue-400">
                                        ₱{{ number_format((float) $pkg['price'], 2) }}
                                        <span class="text-[10px] font-semibold text-slate-500 dark:text-slate-400">/ set</span>
                                    </p>
                                </button>
                            @endforeach
                        </div>

                    {{-- CUSTOM ID MIX WITH TACTILE STEPPERS, DIMMED ZERO-STATES & LIVE SHEET-FIT INDICATOR --}}
                    @elseif ($order_mode === 'rush_id_custom_mix')
                        <div class="space-y-4 pt-1">
                            <div class="divide-y divide-slate-200 dark:divide-slate-800 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
                                @foreach ([
                                    ['field' => 'slot_2x2', 'label' => '2×2 in', 'hint' => 'US Visa / PRC / Resume', 'dot' => 'bg-blue-600'],
                                    ['field' => 'slot_1x1', 'label' => '1×1 in', 'hint' => 'School / Local IDs', 'dot' => 'bg-emerald-600'],
                                    ['field' => 'slot_passport', 'label' => 'Passport (35×45mm)', 'hint' => 'DFA / ICAO / Schengen', 'dot' => 'bg-violet-600'],
                                    ['field' => 'slot_1_5x1_5', 'label' => '1.5×1.5 in', 'hint' => 'Company / Secondary', 'dot' => 'bg-sky-600'],
                                ] as $slotMeta)
                                    @php
                                        $qty = (int) $this->{$slotMeta['field']};
                                    @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 transition-opacity {{ $qty === 0 ? 'opacity-55 hover:opacity-100' : '' }}">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="size-2.5 rounded-full shrink-0 {{ $slotMeta['dot'] }}"></span>
                                            <div>
                                                <p class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ $slotMeta['label'] }}</p>
                                                <p class="text-[10px] text-slate-500 dark:text-slate-400">{{ $slotMeta['hint'] }}</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1.5">
                                            <div class="inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950">
                                                <button
                                                    type="button"
                                                    wire:click="adjustCustomSlot('{{ $slotMeta['field'] }}', -1)"
                                                    @disabled($qty <= 0)
                                                    aria-label="Decrease {{ $slotMeta['label'] }}"
                                                    class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200/80 dark:text-slate-200 dark:hover:bg-slate-800 rounded-l-lg disabled:opacity-30 cursor-pointer"
                                                >&minus;</button>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="60"
                                                    wire:model.live.debounce.250ms="{{ $slotMeta['field'] }}"
                                                    aria-label="{{ $slotMeta['label'] }} quantity"
                                                    class="w-12 border-x border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 py-1 text-center text-xs font-extrabold tabular-nums text-slate-900 dark:text-white focus:outline-none"
                                                />
                                                <button
                                                    type="button"
                                                    wire:click="adjustCustomSlot('{{ $slotMeta['field'] }}', 1)"
                                                    aria-label="Increase {{ $slotMeta['label'] }}"
                                                    class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200/80 dark:text-slate-200 dark:hover:bg-slate-800 rounded-r-lg cursor-pointer"
                                                >+</button>
                                            </div>
                                            <button
                                                type="button"
                                                wire:click="adjustCustomSlot('{{ $slotMeta['field'] }}', 2)"
                                                class="px-2 py-1 rounded-md border border-slate-200 bg-white hover:border-blue-500 hover:text-blue-700 text-[11px] font-bold tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 cursor-pointer"
                                            >+2</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            {{-- Sheet Size Toggle + Live Sheet Fit / Utilization Bar --}}
                            <div
                                wire:key="cust-fit-{{ $sheet_size }}-{{ $slot_2x2 }}-{{ $slot_1x1 }}-{{ $slot_passport }}-{{ $slot_1_5x1_5 }}"
                                x-data="{
                                    studioReady: Boolean(window.PressQueueRushIdStudio),
                                    slots: @js($customSlots),
                                    sheetSize: @js($sheet_size),
                                    init() {
                                        if (!this.studioReady) {
                                            window.addEventListener('pq-rush-id-ready', () => { this.studioReady = true; }, { once: true });
                                        }
                                    },
                                    get fit() {
                                        const _r = this.studioReady;
                                        const studio = window.PressQueueRushIdStudio;
                                        if (!_r || !studio || !studio.computeSheetUtilization) {
                                            return { sheetsCount: 1, totalPlaced: 0, utilizationPct: 0, extra1x1Capacity: 0, overflowPieces: 0 };
                                        }
                                        return studio.computeSheetUtilization(this.slots, this.sheetSize);
                                    }
                                }"
                                class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/60 p-3.5 space-y-3"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-2">
                                        <span class="font-semibold text-slate-600 dark:text-slate-400">Print Sheet:</span>
                                        <div class="inline-flex rounded-lg bg-slate-200/70 dark:bg-slate-800 p-0.5">
                                            <button type="button" wire:click="$set('sheet_size', '4R')" class="px-3 py-1 rounded-md text-xs font-bold cursor-pointer {{ $sheet_size === '4R' ? 'bg-white text-blue-700 shadow-xs dark:bg-slate-900 dark:text-blue-400' : 'text-slate-600 dark:text-slate-400' }}">4R (4&times;6")</button>
                                            <button type="button" wire:click="$set('sheet_size', 'A4')" class="px-3 py-1 rounded-md text-xs font-bold cursor-pointer {{ $sheet_size === 'A4' ? 'bg-white text-blue-700 shadow-xs dark:bg-slate-900 dark:text-blue-400' : 'text-slate-600 dark:text-slate-400' }}">A4 Sheet</button>
                                        </div>
                                    </div>
                                    <span
                                        class="text-xs font-extrabold tabular-nums"
                                        :class="fit.sheetsCount > 1 ? 'text-rose-600 dark:text-rose-400' : (fit.utilizationPct >= 75 ? 'text-emerald-700 dark:text-emerald-400' : 'text-blue-700 dark:text-blue-400')"
                                        x-text="fit.sheetsCount > 1 ? `Spills onto ${fit.sheetsCount} sheets` : `${fit.utilizationPct}% sheet full`"
                                    ></span>
                                </div>

                                <div class="h-1.5 w-full rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all duration-200"
                                        :class="fit.sheetsCount > 1 ? 'bg-rose-600' : (fit.utilizationPct >= 75 ? 'bg-emerald-600' : 'bg-blue-600')"
                                        :style="`width: ${fit.sheetsCount > 1 ? 100 : fit.utilizationPct}%`"
                                    ></div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] tabular-nums">
                                    <span class="text-slate-600 dark:text-slate-400" x-show="fit.sheetsCount === 1">
                                        <template x-if="fit.totalPlaced === 0"><span>Select at least one ID cut above.</span></template>
                                        <template x-if="fit.totalPlaced > 0 && fit.extra1x1Capacity > 0"><span x-text="`Fits on 1× ${sheetSize} — room for ${fit.extra1x1Capacity} more 1×1s at no extra sheet cost`"></span></template>
                                        <template x-if="fit.totalPlaced > 0 && fit.extra1x1Capacity === 0"><span x-text="`Full 1× ${sheetSize} gang sheet`"></span></template>
                                    </span>
                                    <span class="font-semibold text-rose-700 dark:text-rose-300" x-show="fit.sheetsCount > 1" x-cloak x-text="`Exceeds 1× ${sheetSize} (${fit.overflowPieces} pcs spill onto sheet 2 — billed as ${fit.sheetsCount} sheets).`"></span>

                                    @if ($sheet_size === '4R')
                                        <button
                                            type="button"
                                            x-show="fit.sheetsCount > 1"
                                            x-cloak
                                            wire:click="$set('sheet_size', 'A4')"
                                            class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold cursor-pointer"
                                        >
                                            Switch to A4
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>

                    {{-- STANDARD PHOTO PRINTS --}}
                    @else
                        <div class="space-y-4 pt-1">
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2.5">
                                @foreach ($photoSizes as $sz)
                                    <button
                                        type="button"
                                        wire:key="cust-photo-{{ $sz['key'] }}"
                                        wire:click="$set('photo_size_key', '{{ $sz['key'] }}')"
                                        class="p-3.5 rounded-xl border text-left transition-colors cursor-pointer {{ $photo_size_key === $sz['key'] ? 'border-blue-600 bg-blue-50/60 ring-1 ring-inset ring-blue-500/30 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                                    >
                                        <p class="text-xs font-bold text-slate-900 dark:text-white">{{ $sz['name'] }}</p>
                                        <p class="text-sm font-extrabold tabular-nums text-blue-700 dark:text-blue-400 mt-1">₱{{ number_format((float) $sz['price'], 2) }} <span class="text-[10px] font-semibold text-slate-500">/ pc</span></p>
                                    </button>
                                @endforeach
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                                <div>
                                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Crop / Border Style</label>
                                    <select wire:model.live="fit_mode" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                        <option value="fill">Fill Frame (Borderless Print)</option>
                                        <option value="fit">Fit Entire Photo (No Cropping)</option>
                                        <option value="white_border">Classic 3mm White Border</option>
                                    </select>
                                </div>
                                @if ($bulkTiers !== [])
                                    <div class="rounded-lg bg-emerald-50/80 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 px-3.5 py-2.5">
                                        <p class="font-bold text-emerald-800 dark:text-emerald-300">Automatic Bulk Discounts</p>
                                        <p class="text-[11px] text-emerald-700 dark:text-emerald-400 mt-0.5 tabular-nums">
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

                {{-- PORTRAIT UPLOAD, LIVE CROPPER & 300 DPI GANG-SHEET PREVIEW --}}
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
                        previewInfo: { sheetsCount: 1, totalPlaced: 8, sheetSize: '4R', utilizationPct: 83 },
                        init() {
                            const doRedraw = () => this.$nextTick(() => this.redraw());
                            if (window.PressQueueRushIdStudio) {
                                doRedraw();
                            } else {
                                window.addEventListener('pq-rush-id-ready', doRedraw, { once: true });
                            }
                        },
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
                    x-effect="redraw()"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Upload Photo &amp; Live 300 DPI Sheet</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Upload a clear front-facing photo (JPG/PNG). Crop and inspect your exact print sheet before placing your order.</p>
                        </div>
                        @if ($quote && $quote['effective_dpi'] !== null)
                            <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold tabular-nums {{ $quote['dpi_status'] === 'optimal' ? 'pq-badge-success' : ($quote['dpi_status'] === 'acceptable' ? 'pq-badge-warning' : 'pq-badge-danger') }}">
                                {{ $quote['effective_dpi'] }} DPI &middot; {{ ucfirst($quote['dpi_status']) }}
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <label class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-semibold transition-colors cursor-pointer inline-flex items-center gap-1.5">
                            <flux:icon name="arrow-up-tray" class="size-4" />
                            <span>Choose Photo (JPG / PNG / WebP)</span>
                            <input type="file" wire:model="artwork_file" accept="image/png,image/jpeg,image/webp" x-on:change="handlePhoto($event)" class="hidden" />
                        </label>
                        <button
                            type="button"
                            x-show="loadedImg && !@js($needs_formal_attire) && @js($background_color) === 'keep_original'"
                            x-on:click="attachRenderedGangSheet()"
                            class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <flux:icon name="sparkles" class="size-4" />
                            <span x-text="renderedSheetReady ? '300 DPI Sheet Attached' : 'Attach Cropped 300 DPI Sheet'"></span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start pt-1">
                        <div class="space-y-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Portrait Crop &amp; Face Framing</p>
                            <div class="flex justify-center">
                                <canvas x-ref="custCropCanvas" width="210" height="210" class="rounded-xl border border-slate-300 dark:border-slate-700 bg-white"></canvas>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-[11px]">
                                <div>
                                    <span class="font-semibold text-slate-500">Zoom</span>
                                    <input type="range" min="1" max="2.5" step="0.05" x-model="zoom" x-on:input="redraw()" class="w-full accent-blue-600" />
                                </div>
                                <div>
                                    <span class="font-semibold text-slate-500">Brightness</span>
                                    <input type="range" min="80" max="130" step="1" x-model="brightness" x-on:input="redraw()" class="w-full accent-blue-600" />
                                </div>
                            </div>
                        </div>

                        <div class="space-y-3 p-4 rounded-xl bg-slate-50 dark:bg-slate-950/60 border border-slate-200 dark:border-slate-800">
                            <div class="flex items-center justify-between">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Live Print Sheet Layout</p>
                                <span class="text-[11px] font-bold tabular-nums text-blue-700 dark:text-blue-400">{{ $quote['sheet_size'] ?? $sheet_size }} Sheet</span>
                            </div>
                            <div class="flex justify-center bg-slate-200/70 dark:bg-slate-900 rounded-lg p-3">
                                <canvas x-ref="custSheetCanvas" class="bg-white shadow-md rounded max-h-56 w-auto"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- PAPER FINISH, STUDIO EDITS & QUANTITIES --}}
                <div class="pq-card p-5 space-y-5">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Photo Paper Finish &amp; Studio Edits</h2>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        @foreach ($finishes as $fin)
                            <button
                                type="button"
                                wire:key="cust-fin-{{ $fin['key'] }}"
                                wire:click="$set('paper_finish', '{{ $fin['key'] }}')"
                                class="p-3.5 rounded-xl border text-left transition-colors cursor-pointer {{ $paper_finish === $fin['key'] ? 'border-blue-600 bg-blue-50/60 ring-1 ring-inset ring-blue-500/30 dark:bg-blue-950/40 dark:border-blue-500' : 'border-slate-200 dark:border-slate-800 hover:border-slate-300' }}"
                            >
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ $fin['name'] }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5 tabular-nums">{{ $fin['gsm'] }} GSM &middot; {{ (float) $fin['surcharge_per_sheet'] > 0 ? '+₱'.number_format((float) $fin['surcharge_per_sheet'], 2).'/sheet' : 'Included' }}</p>
                            </button>
                        @endforeach
                    </div>

                    @if ($order_mode !== 'photo_print')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-3 border-t border-slate-200 dark:border-slate-800 text-xs">
                            <div>
                                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Background Color Request</label>
                                <select wire:model.live="background_color" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                    <option value="keep_original">Keep Photo Background (₱0)</option>
                                    <option value="white">Change to Plain White (DFA/PRC/NBI/US Visa +₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                    <option value="royal_blue">Change to Royal Blue (+₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                    <option value="red">Change to Red (+₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                    <option value="light_grey">Change to Light Grey (UK/Schengen +₱{{ number_format((float) ($config?->bg_change_fee ?? 15), 2) }})</option>
                                </select>
                            </div>

                            <div class="space-y-2">
                                <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                    <input type="checkbox" wire:model.live="needs_formal_attire" class="rounded border-slate-300 text-blue-600" />
                                    <span>Add Formal Attire Edit (+₱{{ number_format((float) ($config?->formal_attire_fee ?? 30), 2) }})</span>
                                </label>
                                @if ($needs_formal_attire)
                                    <select wire:model.live="attire_style" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-semibold">
                                        <option value="coat_tie">Coat &amp; Tie (Men)</option>
                                        <option value="blazer_blouse">Blazer &amp; Collared Blouse (Women)</option>
                                        <option value="barong">Barong Tagalog / Filipiniana</option>
                                        <option value="polo_collar">Collared Polo Shirt</option>
                                    </select>
                                @endif
                            </div>

                            <div class="sm:col-span-2 space-y-2">
                                <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                    <input type="checkbox" wire:model.live="include_nametag" class="rounded border-slate-300 text-blue-600" />
                                    <span>Add Printed Nametag Strip (+₱{{ number_format((float) ($config?->nametag_fee ?? 10), 2) }})</span>
                                </label>
                                @if ($include_nametag)
                                    <input type="text" wire:model.live="nametag_text" placeholder="DELA CRUZ, JUAN M." maxlength="40" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 font-bold uppercase tracking-wide" />
                                    <p class="text-[11px] text-amber-700 dark:text-amber-400">Compliance note: Civil Service Exam (CSC) requires a hand-held physical nametag with handwritten signature; printed nametags are for PRC / school forms.</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-3 border-t border-slate-200 dark:border-slate-800 text-xs items-center">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">{{ $order_mode === 'photo_print' ? 'Print Quantity (pcs)' : 'Number of Sets' }}</label>
                            <input type="number" min="1" max="200" wire:model.live="copies_count" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right font-extrabold tabular-nums" />
                        </div>
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer pt-4">
                            <input type="checkbox" wire:model.live="include_softcopy" class="rounded border-slate-300 text-blue-600" />
                            <span>Include 300 DPI Softcopy (+₱{{ number_format((float) ($config?->softcopy_fee ?? 20), 2) }})</span>
                        </label>
                        <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer pt-4">
                            <input type="checkbox" wire:model.live="is_rush" class="rounded border-slate-300 text-amber-600" />
                            <span>Express Rush (+₱{{ number_format((float) ($config?->rush_fee ?? 30), 2) }})</span>
                        </label>
                    </div>

                    <div class="text-xs">
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Special Instructions for Studio Operator (Optional)</label>
                        <textarea wire:model="notes" rows="2" placeholder="e.g., Remove stray hair, brighten face slightly, keep ears visible for visa..." class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2"></textarea>
                    </div>
                </div>
            </div>

            {{-- RIGHT 4 COLUMNS: STICKY QUOTATION & CHECKOUT --}}
            <div class="lg:col-span-4 pq-card p-6 space-y-5 lg:sticky lg:top-20">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Live Order Summary</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $quote['display_label'] ?? 'Rush ID & Photo' }}</p>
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
                    <label class="block font-semibold text-slate-700 dark:text-slate-300">Upfront Payment Option</label>
                    <div class="grid grid-cols-2 gap-2 tabular-nums">
                        <button type="button" wire:click="$set('payment_option', 'full_100')" class="p-2.5 rounded-lg border text-center font-bold cursor-pointer {{ $payment_option === 'full_100' ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : 'border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400' }}">
                            100% Full (₱{{ number_format($grandTotal, 2) }})
                        </button>
                        <button type="button" wire:click="$set('payment_option', 'downpayment_50')" class="p-2.5 rounded-lg border text-center font-bold cursor-pointer {{ $payment_option === 'downpayment_50' ? 'border-blue-600 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300' : 'border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400' }}">
                            50% DP (₱{{ number_format($downpaymentDue, 2) }})
                        </button>
                    </div>
                </div>

                <button
                    type="button"
                    wire:click="placeOrder"
                    wire:loading.attr="disabled"
                    @disabled($quote === null)
                    class="w-full py-3 rounded-lg bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-sm font-bold shadow-xs transition-colors cursor-pointer"
                >
                    <span wire:loading.remove wire:target="placeOrder">Place Rush ID / Photo Order</span>
                    <span wire:loading wire:target="placeOrder">Reserving Photo Stock...</span>
                </button>
            </div>
        </div>
    </main>
</div>
