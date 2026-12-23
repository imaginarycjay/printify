<?php

use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use App\Models\ShopService;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Rush ID & Photo Printing Configuration')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public string $active_tab = 'packages'; // packages, photos, boq, studio

    public bool $is_active = true;

    /** @var array<int, array{key: string, name: string, subtitle: string, sheet_size: string, slot_1x1: int, slot_1_5x1_5: int, slot_2x2: int, slot_passport: int, price: float, cost: float, is_active: bool}> */
    public array $id_packages = [];

    /** @var array<int, array{key: string, name: string, width_in: float, height_in: float, sheet_size: string, units_per_sheet: int, price: float, cost: float, is_active: bool}> */
    public array $photo_sizes = [];

    /** @var array<int, array{key: string, name: string, gsm: int, surcharge_per_sheet: float, inventory_item_id_4r: int|null, inventory_item_id_5r: int|null, inventory_item_id_a4: int|null}> */
    public array $paper_finishes = [];

    /** @var array<int, array{min_qty: int, discount_percent: float}> */
    public array $bulk_tiers = [];

    public float $bg_change_fee = 15.0;

    public float $formal_attire_fee = 30.0;

    public float $nametag_fee = 10.0;

    public float $softcopy_fee = 20.0;

    public float $cutting_fee = 0.0;

    public float $rush_fee = 30.0;

    public int $min_recommended_dpi = 240;

    public int $min_photo_order_qty = 1;

    public int $standard_lead_time_days = 1;

    public bool $allow_custom_mix = true;

    public float $custom_mix_base_4r_price = 55.0;

    public float $custom_mix_base_a4_price = 95.0;

    public bool $auto_deduct_inventory = true;

    public ?int $bom_ink_item_id = null;

    public float $bom_ink_ml_per_4r_sheet = 0.8;

    public float $bom_ink_ml_per_a4_sheet = 2.5;

    public ?int $bom_pouch_item_id = null;

    public function mount(): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $config = RushIdPhotoConfig::firstOrCreate(
            ['print_shop_id' => $shop->id],
            [
                'is_active' => true,
                'id_packages' => RushIdPhotoConfig::defaultIdPackages(),
                'photo_sizes' => RushIdPhotoConfig::defaultPhotoSizes(),
                'paper_finishes' => RushIdPhotoConfig::defaultPaperFinishes(),
                'bulk_tiers' => RushIdPhotoConfig::defaultBulkTiers(),
                'bg_change_fee' => 15.00,
                'formal_attire_fee' => 30.00,
                'nametag_fee' => 10.00,
                'softcopy_fee' => 20.00,
                'cutting_fee' => 0.00,
                'rush_fee' => 30.00,
                'min_recommended_dpi' => 240,
                'min_photo_order_qty' => 1,
                'standard_lead_time_days' => 1,
                'allow_custom_mix' => true,
                'custom_mix_base_4r_price' => 55.00,
                'custom_mix_base_a4_price' => 95.00,
                'auto_deduct_inventory' => true,
                'bom_ink_ml_per_4r_sheet' => 0.80,
                'bom_ink_ml_per_a4_sheet' => 2.50,
            ]
        );

        $this->hydrateFromConfig($config);
    }

    protected function hydrateFromConfig(RushIdPhotoConfig $config): void
    {
        $this->is_active = (bool) $config->is_active;
        $this->bg_change_fee = (float) $config->bg_change_fee;
        $this->formal_attire_fee = (float) $config->formal_attire_fee;
        $this->nametag_fee = (float) $config->nametag_fee;
        $this->softcopy_fee = (float) $config->softcopy_fee;
        $this->cutting_fee = (float) $config->cutting_fee;
        $this->rush_fee = (float) $config->rush_fee;
        $this->min_recommended_dpi = (int) $config->min_recommended_dpi;
        $this->min_photo_order_qty = (int) $config->min_photo_order_qty;
        $this->standard_lead_time_days = (int) $config->standard_lead_time_days;
        $this->allow_custom_mix = (bool) $config->allow_custom_mix;
        $this->custom_mix_base_4r_price = (float) $config->custom_mix_base_4r_price;
        $this->custom_mix_base_a4_price = (float) $config->custom_mix_base_a4_price;
        $this->auto_deduct_inventory = (bool) $config->auto_deduct_inventory;
        $this->bom_ink_item_id = $config->bom_ink_item_id;
        $this->bom_ink_ml_per_4r_sheet = (float) $config->bom_ink_ml_per_4r_sheet;
        $this->bom_ink_ml_per_a4_sheet = (float) $config->bom_ink_ml_per_a4_sheet;
        $this->bom_pouch_item_id = $config->bom_pouch_item_id;

        $this->id_packages = array_map(static fn (array $p): array => [
            'key' => (string) $p['key'],
            'name' => (string) $p['name'],
            'subtitle' => (string) $p['subtitle'],
            'sheet_size' => (string) $p['sheet_size'],
            'slot_1x1' => (int) ($p['slots']['1x1'] ?? 0),
            'slot_1_5x1_5' => (int) ($p['slots']['1.5x1.5'] ?? 0),
            'slot_2x2' => (int) ($p['slots']['2x2'] ?? 0),
            'slot_passport' => (int) ($p['slots']['passport_35x45'] ?? 0),
            'price' => (float) $p['price'],
            'cost' => (float) $p['cost'],
            'is_active' => (bool) $p['is_active'],
        ], $config->resolvedIdPackages());

        $this->photo_sizes = $config->resolvedPhotoSizes();
        $this->paper_finishes = $config->resolvedPaperFinishes();
        $this->bulk_tiers = $config->resolvedBulkTiers();
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function addIdPackage(): void
    {
        $idx = count($this->id_packages) + 1;
        $this->id_packages[] = [
            'key' => 'pkg_custom_'.$idx,
            'name' => 'Custom Package '.$idx,
            'subtitle' => '4 pcs 2x2 + 4 pcs 1x1',
            'sheet_size' => '4R',
            'slot_1x1' => 4,
            'slot_1_5x1_5' => 0,
            'slot_2x2' => 4,
            'slot_passport' => 0,
            'price' => 60.00,
            'cost' => 10.00,
            'is_active' => true,
        ];
    }

    public function removeIdPackage(int $index): void
    {
        if (count($this->id_packages) <= 1) {
            Flux::toast(text: 'Keep at least one Rush ID package.', heading: 'Required', variant: 'warning');

            return;
        }
        unset($this->id_packages[$index]);
        $this->id_packages = array_values($this->id_packages);
    }

    public function addBulkTier(): void
    {
        $this->bulk_tiers[] = ['min_qty' => 50, 'discount_percent' => 25.0];
    }

    public function removeBulkTier(int $index): void
    {
        unset($this->bulk_tiers[$index]);
        $this->bulk_tiers = array_values($this->bulk_tiers);
    }

    public function resetPackagesToPhDefaults(): void
    {
        $this->id_packages = array_map(static fn (array $p): array => [
            'key' => (string) $p['key'],
            'name' => (string) $p['name'],
            'subtitle' => (string) $p['subtitle'],
            'sheet_size' => (string) $p['sheet_size'],
            'slot_1x1' => (int) ($p['slots']['1x1'] ?? 0),
            'slot_1_5x1_5' => (int) ($p['slots']['1.5x1.5'] ?? 0),
            'slot_2x2' => (int) ($p['slots']['2x2'] ?? 0),
            'slot_passport' => (int) ($p['slots']['passport_35x45'] ?? 0),
            'price' => (float) $p['price'],
            'cost' => (float) $p['cost'],
            'is_active' => (bool) $p['is_active'],
        ], RushIdPhotoConfig::defaultIdPackages());

        Flux::toast(text: 'Loaded standard Philippine Rush ID Packages (A-F). Click Save to persist.', heading: 'Defaults Loaded', variant: 'success');
    }

    public function saveSettings(): void
    {
        $this->validate([
            'bg_change_fee' => ['required', 'numeric', 'min:0'],
            'formal_attire_fee' => ['required', 'numeric', 'min:0'],
            'nametag_fee' => ['required', 'numeric', 'min:0'],
            'softcopy_fee' => ['required', 'numeric', 'min:0'],
            'cutting_fee' => ['required', 'numeric', 'min:0'],
            'rush_fee' => ['required', 'numeric', 'min:0'],
            'min_recommended_dpi' => ['required', 'integer', 'min:100', 'max:600'],
            'min_photo_order_qty' => ['required', 'integer', 'min:1', 'max:100'],
            'standard_lead_time_days' => ['required', 'integer', 'min:1', 'max:14'],
            'custom_mix_base_4r_price' => ['required', 'numeric', 'min:1'],
            'custom_mix_base_a4_price' => ['required', 'numeric', 'min:1'],
            'bom_ink_ml_per_4r_sheet' => ['required', 'numeric', 'min:0', 'max:25'],
            'bom_ink_ml_per_a4_sheet' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);

        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $shopItemIds = $shop->inventoryItems()->pluck('id')->all();

        $normalizedPackages = [];
        foreach ($this->id_packages as $idx => $pkg) {
            $name = trim((string) ($pkg['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slots = [];
            if ((int) ($pkg['slot_2x2'] ?? 0) > 0) {
                $slots['2x2'] = max(0, min(60, (int) $pkg['slot_2x2']));
            }
            if ((int) ($pkg['slot_1x1'] ?? 0) > 0) {
                $slots['1x1'] = max(0, min(60, (int) $pkg['slot_1x1']));
            }
            if ((int) ($pkg['slot_1_5x1_5'] ?? 0) > 0) {
                $slots['1.5x1.5'] = max(0, min(60, (int) $pkg['slot_1_5x1_5']));
            }
            if ((int) ($pkg['slot_passport'] ?? 0) > 0) {
                $slots['passport_35x45'] = max(0, min(60, (int) $pkg['slot_passport']));
            }
            if ($slots === []) {
                $slots['2x2'] = 4;
            }

            $key = trim((string) ($pkg['key'] ?? '')) ?: 'pkg_'.($idx + 1);
            $sheet = in_array(strtoupper((string) ($pkg['sheet_size'] ?? '4R')), ['4R', 'A4'], true)
                ? strtoupper((string) $pkg['sheet_size'])
                : '4R';

            $normalizedPackages[] = [
                'key' => $key,
                'name' => $name,
                'subtitle' => trim((string) ($pkg['subtitle'] ?? '')) ?: "{$sheet} Gang Sheet",
                'sheet_size' => $sheet,
                'slots' => $slots,
                'price' => round(max(1.0, (float) ($pkg['price'] ?? 50.0)), 2),
                'cost' => round(max(0.0, (float) ($pkg['cost'] ?? 8.0)), 2),
                'is_active' => (bool) ($pkg['is_active'] ?? true),
            ];
        }

        if ($normalizedPackages === []) {
            $normalizedPackages = RushIdPhotoConfig::defaultIdPackages();
        }

        $normalizedPhotoSizes = [];
        foreach ($this->photo_sizes as $size) {
            $normalizedPhotoSizes[] = [
                'key' => (string) $size['key'],
                'name' => trim((string) $size['name']) ?: (string) $size['key'],
                'width_in' => round(max(1.0, (float) $size['width_in']), 2),
                'height_in' => round(max(1.0, (float) $size['height_in']), 2),
                'sheet_size' => in_array(strtoupper((string) $size['sheet_size']), ['4R', '5R', 'A4'], true) ? strtoupper((string) $size['sheet_size']) : '4R',
                'units_per_sheet' => max(1, min(16, (int) $size['units_per_sheet'])),
                'price' => round(max(1.0, (float) $size['price']), 2),
                'cost' => round(max(0.0, (float) $size['cost']), 2),
                'is_active' => (bool) $size['is_active'],
            ];
        }

        $normalizedFinishes = [];
        foreach ($this->paper_finishes as $finish) {
            $id4r = is_numeric($finish['inventory_item_id_4r'] ?? null) ? (int) $finish['inventory_item_id_4r'] : null;
            $id5r = is_numeric($finish['inventory_item_id_5r'] ?? null) ? (int) $finish['inventory_item_id_5r'] : null;
            $idA4 = is_numeric($finish['inventory_item_id_a4'] ?? null) ? (int) $finish['inventory_item_id_a4'] : null;

            $normalizedFinishes[] = [
                'key' => (string) $finish['key'],
                'name' => trim((string) $finish['name']) ?: 'Photo Paper',
                'gsm' => max(120, min(400, (int) ($finish['gsm'] ?? 260))),
                'surcharge_per_sheet' => round(max(0.0, (float) ($finish['surcharge_per_sheet'] ?? 0.0)), 2),
                'inventory_item_id_4r' => ($id4r !== null && in_array($id4r, $shopItemIds, true)) ? $id4r : null,
                'inventory_item_id_5r' => ($id5r !== null && in_array($id5r, $shopItemIds, true)) ? $id5r : null,
                'inventory_item_id_a4' => ($idA4 !== null && in_array($idA4, $shopItemIds, true)) ? $idA4 : null,
            ];
        }

        $normalizedTiers = [];
        foreach ($this->bulk_tiers as $tier) {
            $minQty = max(2, (int) ($tier['min_qty'] ?? 0));
            $pct = round(max(0.0, min(80.0, (float) ($tier['discount_percent'] ?? 0.0))), 1);
            if ($pct > 0.0) {
                $normalizedTiers[] = ['min_qty' => $minQty, 'discount_percent' => $pct];
            }
        }
        usort($normalizedTiers, static fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);

        $inkId = $this->bom_ink_item_id !== null && in_array($this->bom_ink_item_id, $shopItemIds, true) ? $this->bom_ink_item_id : null;
        $pouchId = $this->bom_pouch_item_id !== null && in_array($this->bom_pouch_item_id, $shopItemIds, true) ? $this->bom_pouch_item_id : null;

        RushIdPhotoConfig::updateOrCreate(
            ['print_shop_id' => $shop->id],
            [
                'is_active' => $this->is_active,
                'id_packages' => $normalizedPackages,
                'photo_sizes' => $normalizedPhotoSizes,
                'paper_finishes' => $normalizedFinishes,
                'bulk_tiers' => $normalizedTiers,
                'bg_change_fee' => $this->bg_change_fee,
                'formal_attire_fee' => $this->formal_attire_fee,
                'nametag_fee' => $this->nametag_fee,
                'softcopy_fee' => $this->softcopy_fee,
                'cutting_fee' => $this->cutting_fee,
                'rush_fee' => $this->rush_fee,
                'min_recommended_dpi' => $this->min_recommended_dpi,
                'min_photo_order_qty' => $this->min_photo_order_qty,
                'standard_lead_time_days' => $this->standard_lead_time_days,
                'allow_custom_mix' => $this->allow_custom_mix,
                'custom_mix_base_4r_price' => $this->custom_mix_base_4r_price,
                'custom_mix_base_a4_price' => $this->custom_mix_base_a4_price,
                'auto_deduct_inventory' => $this->auto_deduct_inventory,
                'bom_ink_item_id' => $inkId,
                'bom_ink_ml_per_4r_sheet' => $this->bom_ink_ml_per_4r_sheet,
                'bom_ink_ml_per_a4_sheet' => $this->bom_ink_ml_per_a4_sheet,
                'bom_pouch_item_id' => $pouchId,
            ]
        );

        ShopService::updateOrCreate(
            ['print_shop_id' => $shop->id, 'service_key' => 'rush_id_photo'],
            ['is_active' => $this->is_active]
        );

        Flux::toast(text: 'Rush ID & Photo Printing configuration saved.', heading: 'Saved', variant: 'success');
    }
}; ?>

@php
    $shop = $this->shop;
    $inventoryItems = $shop ? $shop->inventoryItems()->orderBy('name')->get() : collect();
    $standards = App\Models\RushIdPhotoConfig::standardIdSizes();
@endphp

<div class="pq-page flex flex-col">
    <x-workspace-header
        title="Rush ID & Photo Printing"
        subtitle="Configure PH Rush ID packages, 2R–A4 photo print rates, RC photo paper BOQ, and studio edit fees."
        badge="Tier 1 Flagship"
        icon="camera"
        icon-classes="border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a href="{{ route('owner.rush-id-studio') }}" wire:navigate class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors inline-flex items-center gap-1.5">
            <flux:icon name="viewfinder-circle" class="size-4" />
            <span>Open Counter Studio</span>
        </a>
        <button type="button" wire:click="saveSettings" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="check" class="size-4" />
            <span>Save Configuration</span>
        </button>
    </x-workspace-header>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 flex-1">

    <div class="pq-card p-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ([
                'packages' => ['label' => '1. ID Packages', 'icon' => 'identification'],
                'photos' => ['label' => '2. Photo Print Sizes & Bulk', 'icon' => 'photo'],
                'boq' => ['label' => '3. Photo Paper & BOQ', 'icon' => 'cube'],
                'studio' => ['label' => '4. Studio Edits & DPI', 'icon' => 'adjustments-horizontal'],
            ] as $tabKey => $tabMeta)
                <button
                    type="button"
                    wire:click="$set('active_tab', '{{ $tabKey }}')"
                    class="px-3.5 py-2 rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition-colors cursor-pointer {{ $active_tab === $tabKey ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700' }}"
                >
                    <flux:icon name="{{ $tabMeta['icon'] }}" class="size-3.5" />
                    <span>{{ $tabMeta['label'] }}</span>
                </button>
            @endforeach
        </div>
        <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
            <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
            <span>Accept Online &amp; POS Orders</span>
        </label>
    </div>

    {{-- TAB 1: RUSH ID PACKAGES --}}
    @if ($active_tab === 'packages')
        <div class="pq-card p-6 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Philippine Rush ID Packages (4R &amp; A4 Gang Sheets)</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Customers pick a pre-arranged ID package or build a custom mix. Our 300 DPI studio automatically packs every piece onto the chosen photo sheet.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" wire:click="resetPackagesToPhDefaults" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer">Reset PH Defaults</button>
                    <button type="button" wire:click="addIdPackage" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer">+ Add Package</button>
                </div>
            </div>

            <div class="space-y-3">
                @foreach ($id_packages as $idx => $pkg)
                    @php
                        $margin = max(0, (float) $pkg['price'] - (float) $pkg['cost']);
                    @endphp
                    <div wire:key="pkg-row-{{ $idx }}" class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/60 space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Package Name</label>
                                <input type="text" wire:model="id_packages.{{ $idx }}.name" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-900 dark:text-white" />
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Summary / Subtitle</label>
                                <input type="text" wire:model="id_packages.{{ $idx }}.subtitle" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white" />
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Sheet Size</label>
                                <select wire:model="id_packages.{{ $idx }}.sheet_size" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold text-slate-900 dark:text-white">
                                    <option value="4R">4R (4x6")</option>
                                    <option value="A4">A4 Sheet</option>
                                </select>
                            </div>
                            <div class="md:col-span-2 flex items-center justify-end gap-2">
                                <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-300">
                                    <input type="checkbox" wire:model="id_packages.{{ $idx }}.is_active" class="rounded border-slate-300 text-blue-600" />
                                    <span>Active</span>
                                </label>
                                <button type="button" wire:click="removeIdPackage({{ $idx }})" class="p-2 rounded-xl text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer" title="Remove package">
                                    <flux:icon name="trash" class="size-4" />
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-7 gap-3 items-end pt-2 border-t border-slate-200/80 dark:border-slate-800">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">2x2 pcs</label>
                                <input type="number" min="0" max="60" wire:model="id_packages.{{ $idx }}.slot_2x2" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">1x1 pcs</label>
                                <input type="number" min="0" max="60" wire:model="id_packages.{{ $idx }}.slot_1x1" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Passport pcs</label>
                                <input type="number" min="0" max="60" wire:model="id_packages.{{ $idx }}.slot_passport" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">1.5x1.5 pcs</label>
                                <input type="number" min="0" max="60" wire:model="id_packages.{{ $idx }}.slot_1_5x1_5" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Retail Price (₱)</label>
                                <input type="number" step="0.50" min="1" wire:model="id_packages.{{ $idx }}.price" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-bold tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Est. Cost (₱)</label>
                                <input type="number" step="0.50" min="0" wire:model="id_packages.{{ $idx }}.cost" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div class="text-right">
                                <span class="pq-badge-success tabular-nums">+₱{{ number_format($margin, 2) }} margin</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
                <label class="inline-flex items-center gap-2.5 text-xs font-bold text-slate-800 dark:text-slate-200 cursor-pointer">
                    <input type="checkbox" wire:model="allow_custom_mix" class="rounded border-slate-300 text-blue-600" />
                    <span>Allow Custom Mix Gang Sheets (Customer Picks Exact Counts)</span>
                </label>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Custom Mix Base Rate — per 4R Sheet (₱)</label>
                    <input type="number" step="0.50" min="1" wire:model="custom_mix_base_4r_price" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Custom Mix Base Rate — per A4 Sheet (₱)</label>
                    <input type="number" step="0.50" min="1" wire:model="custom_mix_base_a4_price" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 2: STANDARD PHOTO PRINT SIZES & BULK TIERS --}}
    @if ($active_tab === 'photos')
        <div class="pq-card p-6 space-y-6">
            <div>
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Standard Photo Print Sizes (2R Wallet to A4)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Multi-up imposition (e.g., 2 Wallet photos per 4R sheet, 4 Polaroids per A4 sheet) automatically minimizes your shop's photo paper consumption.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-[11px] uppercase tracking-wider text-slate-500">
                            <th class="py-2 pr-3">Photo Size</th>
                            <th class="py-2 px-2">Print Sheet</th>
                            <th class="py-2 px-2">Units / Sheet</th>
                            <th class="py-2 px-2">Retail / pc (₱)</th>
                            <th class="py-2 px-2">Est. Cost (₱)</th>
                            <th class="py-2 pl-2 text-right">Active</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($photo_sizes as $idx => $size)
                            <tr wire:key="photo-size-{{ $idx }}">
                                <td class="py-2.5 pr-3">
                                    <input type="text" wire:model="photo_sizes.{{ $idx }}.name" class="w-full min-w-[200px] rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-semibold" />
                                </td>
                                <td class="py-2.5 px-2">
                                    <select wire:model="photo_sizes.{{ $idx }}.sheet_size" class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1.5 text-xs font-bold">
                                        <option value="4R">4R</option>
                                        <option value="5R">5R</option>
                                        <option value="A4">A4</option>
                                    </select>
                                </td>
                                <td class="py-2.5 px-2">
                                    <input type="number" min="1" max="16" wire:model="photo_sizes.{{ $idx }}.units_per_sheet" class="w-20 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1.5 text-xs tabular-nums" />
                                </td>
                                <td class="py-2.5 px-2">
                                    <input type="number" step="0.50" min="1" wire:model="photo_sizes.{{ $idx }}.price" class="w-24 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1.5 text-xs font-bold tabular-nums" />
                                </td>
                                <td class="py-2.5 px-2">
                                    <input type="number" step="0.50" min="0" wire:model="photo_sizes.{{ $idx }}.cost" class="w-24 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1.5 text-xs tabular-nums" />
                                </td>
                                <td class="py-2.5 pl-2 text-right">
                                    <input type="checkbox" wire:model="photo_sizes.{{ $idx }}.is_active" class="rounded border-slate-300 text-blue-600" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Bulk Photo Print Discount Tiers</h3>
                        <button type="button" wire:click="addBulkTier" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:border-blue-600 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer">+ Add Tier</button>
                    </div>
                    @foreach ($bulk_tiers as $tIdx => $tier)
                        <div wire:key="bulk-tier-{{ $tIdx }}" class="flex items-center gap-3">
                            <div class="flex-1">
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Min Prints (pcs)</label>
                                <input type="number" min="2" wire:model="bulk_tiers.{{ $tIdx }}.min_qty" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs tabular-nums" />
                            </div>
                            <div class="flex-1">
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Discount (%)</label>
                                <input type="number" step="0.5" min="1" max="80" wire:model="bulk_tiers.{{ $tIdx }}.discount_percent" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs tabular-nums" />
                            </div>
                            <button type="button" wire:click="removeBulkTier({{ $tIdx }})" class="mt-4 p-2 rounded-xl text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer">
                                <flux:icon name="trash" class="size-4" />
                            </button>
                        </div>
                    @endforeach
                </div>

                <div class="space-y-3">
                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Online Minimum Order Policy</h3>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 mb-1">Minimum Photo Prints per Order (pcs)</label>
                        <input type="number" min="1" max="100" wire:model="min_photo_order_qty" class="w-40 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                        <p class="mt-1 text-[11px] text-slate-500">Set to 1 for single prints or 3–5 to enforce a minimum batch for online photo printing.</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 3: PAPER FINISHES & MULTI-MATERIAL BOQ --}}
    @if ($active_tab === 'boq')
        <div class="pq-card p-6 space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Photo Paper Finishes &amp; Atomic 3-Part BOQ</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Every Rush ID &amp; Photo order atomically reserves exact consumed 4R/5R/A4 photo paper sheets, Epson photo ink (ml), and ID packaging pouches via lockForUpdate().</p>
                </div>
                <label class="inline-flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-200 cursor-pointer">
                    <input type="checkbox" wire:model="auto_deduct_inventory" class="rounded border-slate-300 text-blue-600" />
                    <span>Auto-Reserve &amp; Deduct Stock</span>
                </label>
            </div>

            <div class="space-y-4">
                @foreach ($paper_finishes as $fIdx => $finish)
                    <div wire:key="finish-{{ $fIdx }}" class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/60 space-y-3">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Paper Finish Name</label>
                                <input type="text" wire:model="paper_finishes.{{ $fIdx }}.name" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Paper Weight (GSM)</label>
                                <input type="number" min="120" max="400" wire:model="paper_finishes.{{ $fIdx }}.gsm" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs tabular-nums" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">Surcharge per Sheet (₱)</label>
                                <input type="number" step="0.50" min="0" wire:model="paper_finishes.{{ $fIdx }}.surcharge_per_sheet" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-2 border-t border-slate-200/80 dark:border-slate-800">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">4R Photo Paper Inventory SKU</label>
                                <select wire:model="paper_finishes.{{ $fIdx }}.inventory_item_id_4r" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                                    <option value="">— Not Linked —</option>
                                    @foreach ($inventoryItems as $inv)
                                        <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">5R Photo Paper Inventory SKU</label>
                                <select wire:model="paper_finishes.{{ $fIdx }}.inventory_item_id_5r" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                                    <option value="">— Not Linked —</option>
                                    @foreach ($inventoryItems as $inv)
                                        <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-500 mb-1">A4 Photo Paper Inventory SKU</label>
                                <select wire:model="paper_finishes.{{ $fIdx }}.inventory_item_id_a4" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                                    <option value="">— Not Linked —</option>
                                    @foreach ($inventoryItems as $inv)
                                        <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="pt-4 border-t border-slate-200 dark:border-slate-800 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Photo Dye / Pigment Ink SKU</label>
                    <select wire:model="bom_ink_item_id" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                        <option value="">— Not Linked —</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Ink ml per 4R / 5R Sheet</label>
                    <input type="number" step="0.05" min="0" wire:model="bom_ink_ml_per_4r_sheet" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs tabular-nums" />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Ink ml per A4 Sheet</label>
                    <input type="number" step="0.05" min="0" wire:model="bom_ink_ml_per_a4_sheet" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs tabular-nums" />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">ID / Photo Packaging Pouch SKU</label>
                    <select wire:model="bom_pouch_item_id" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                        <option value="">— Not Linked —</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 4: STUDIO EDITS, DPI & COMPLIANCE --}}
    @if ($active_tab === 'studio')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="pq-card p-6 space-y-4">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Studio Retouching, Add-Ons &amp; Quality Rules</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Configure pricing for staff retouching services (background replacement, formal attire overlay, nametags, and digital softcopies).</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Background Change Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="bg_change_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Formal Attire Overlay Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="formal_attire_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Nametag Strip Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="nametag_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">300 DPI Softcopy Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="softcopy_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Cut-to-Size Trimming Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="cutting_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Express / Rush Fee (₱)</label>
                        <input type="number" step="1" min="0" wire:model="rush_fee" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Recommended Min DPI</label>
                        <input type="number" min="100" max="600" wire:model="min_recommended_dpi" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1">Standard Lead Time (Days)</label>
                        <input type="number" min="1" max="14" wire:model="standard_lead_time_days" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold tabular-nums" />
                    </div>
                </div>
            </div>

            <div class="pq-card p-6 space-y-4">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">PH &amp; International ID Dimension Reference</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Built directly into your Counter Layout Studio and Customer Order Wizard at exact 300 DPI print scale.</p>
                </div>

                <div class="space-y-2.5">
                    @foreach ($standards as $std)
                        <div class="p-3 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/60 flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $std['label'] }}</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $std['usage'] }}</p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-[11px] font-mono font-bold text-blue-700 dark:text-blue-400">{{ $std['width_mm'] }} x {{ $std['height_mm'] }} mm</p>
                                <p class="text-[10px] font-mono text-slate-500">{{ $std['px_300dpi_w'] }} x {{ $std['px_300dpi_h'] }} px @ 300 DPI</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
    </main>
</div>
