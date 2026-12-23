<?php

use App\Models\Printer;
use App\Models\PrintShop;
use App\Models\ShopService;
use App\Models\TarpaulinConfig;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tarpaulin & Large-Format Configuration')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public string $active_tab = 'media'; // media, finishing, boq, dpi

    public bool $is_active = true;

    /** @var array<int, array{key: string, name: string, price_per_sqft: float, cost_per_sqft: float, roll_widths_csv: string, inventory_item_id: int|null}> */
    public array $materials = [];

    public float $min_sqft = 6.0;

    public float $rush_fee = 100.0;

    public int $standard_lead_time_days = 1;

    public float $eyelets_per_corner_price = 0.0;

    public float $eyelets_per_ft_price = 10.0;

    public float $seaming_fee_per_ft = 5.0;

    public float $dowel_wood_price = 45.0;

    public float $dowel_pvc_price = 75.0;

    public int $min_recommended_dpi = 150;

    public bool $auto_deduct_inventory = true;

    public ?int $bom_ink_item_id = null;

    public float $bom_ink_ml_per_sqft = 1.2;

    public ?int $bom_eyelet_item_id = null;

    public ?int $bom_dowel_item_id = null;

    public function mount(): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $config = TarpaulinConfig::firstOrCreate(
            ['print_shop_id' => $shop->id],
            [
                'is_active' => true,
                'materials' => TarpaulinConfig::defaultMaterials(),
                'min_sqft' => 6.0,
                'rush_fee' => 100.0,
                'eyelets_per_corner_price' => 0.0,
                'eyelets_per_ft_price' => 10.0,
                'seaming_fee_per_ft' => 5.0,
                'dowel_wood_price' => 45.0,
                'dowel_pvc_price' => 75.0,
                'min_recommended_dpi' => 150,
                'standard_lead_time_days' => 1,
                'auto_deduct_inventory' => true,
                'bom_ink_ml_per_sqft' => 1.2,
            ]
        );

        $this->is_active = (bool) $config->is_active;
        $this->min_sqft = (float) $config->min_sqft;
        $this->rush_fee = (float) $config->rush_fee;
        $this->standard_lead_time_days = (int) $config->standard_lead_time_days;
        $this->eyelets_per_corner_price = (float) $config->eyelets_per_corner_price;
        $this->eyelets_per_ft_price = (float) $config->eyelets_per_ft_price;
        $this->seaming_fee_per_ft = (float) $config->seaming_fee_per_ft;
        $this->dowel_wood_price = (float) $config->dowel_wood_price;
        $this->dowel_pvc_price = (float) $config->dowel_pvc_price;
        $this->min_recommended_dpi = (int) $config->min_recommended_dpi;
        $this->auto_deduct_inventory = (bool) $config->auto_deduct_inventory;
        $this->bom_ink_item_id = $config->bom_ink_item_id;
        $this->bom_ink_ml_per_sqft = (float) $config->bom_ink_ml_per_sqft;
        $this->bom_eyelet_item_id = $config->bom_eyelet_item_id;
        $this->bom_dowel_item_id = $config->bom_dowel_item_id;

        $this->materials = array_map(static fn (array $m): array => [
            'key' => (string) $m['key'],
            'name' => (string) $m['name'],
            'price_per_sqft' => (float) $m['price_per_sqft'],
            'cost_per_sqft' => (float) $m['cost_per_sqft'],
            'roll_widths_csv' => implode(', ', array_map(static fn (float $w): string => rtrim(rtrim(number_format($w, 1), '0'), '.'), $m['roll_widths_ft'])),
            'inventory_item_id' => $m['inventory_item_id'],
        ], $config->resolvedMaterials());
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function saveSettings(): void
    {
        $this->validate([
            'min_sqft' => ['required', 'numeric', 'min:1', 'max:500'],
            'rush_fee' => ['required', 'numeric', 'min:0'],
            'standard_lead_time_days' => ['required', 'integer', 'min:1', 'max:30'],
            'eyelets_per_corner_price' => ['required', 'numeric', 'min:0'],
            'eyelets_per_ft_price' => ['required', 'numeric', 'min:0'],
            'seaming_fee_per_ft' => ['required', 'numeric', 'min:0'],
            'dowel_wood_price' => ['required', 'numeric', 'min:0'],
            'dowel_pvc_price' => ['required', 'numeric', 'min:0'],
            'min_recommended_dpi' => ['required', 'integer', 'min:36', 'max:600'],
            'bom_ink_ml_per_sqft' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);

        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $normalizedMaterials = [];
        foreach ($this->materials as $m) {
            $widths = array_values(array_filter(array_map(
                static fn (string $token): float => (float) trim($token),
                explode(',', $m['roll_widths_csv']),
            ), static fn (float $val): bool => $val > 0.0));
            sort($widths, SORT_NUMERIC);
            if ($widths === []) {
                $widths = [2.0, 3.0, 4.0, 5.0, 6.0, 8.0];
            }

            $invId = is_numeric($m['inventory_item_id']) && (int) $m['inventory_item_id'] > 0
                ? $shop->inventoryItems()->whereKey((int) $m['inventory_item_id'])->value('id')
                : null;

            $normalizedMaterials[] = [
                'key' => $m['key'],
                'name' => trim($m['name']) !== '' ? trim($m['name']) : $m['key'],
                'price_per_sqft' => max(1.0, round((float) $m['price_per_sqft'], 2)),
                'cost_per_sqft' => max(0.0, round((float) $m['cost_per_sqft'], 2)),
                'roll_widths_ft' => $widths,
                'inventory_item_id' => $invId,
            ];
        }

        $inkId = $this->bom_ink_item_id ? $shop->inventoryItems()->whereKey($this->bom_ink_item_id)->value('id') : null;
        $eyeletId = $this->bom_eyelet_item_id ? $shop->inventoryItems()->whereKey($this->bom_eyelet_item_id)->value('id') : null;
        $dowelId = $this->bom_dowel_item_id ? $shop->inventoryItems()->whereKey($this->bom_dowel_item_id)->value('id') : null;

        TarpaulinConfig::updateOrCreate(
            ['print_shop_id' => $shop->id],
            [
                'is_active' => $this->is_active,
                'materials' => $normalizedMaterials,
                'min_sqft' => round($this->min_sqft, 2),
                'rush_fee' => round($this->rush_fee, 2),
                'eyelets_per_corner_price' => round($this->eyelets_per_corner_price, 2),
                'eyelets_per_ft_price' => round($this->eyelets_per_ft_price, 2),
                'seaming_fee_per_ft' => round($this->seaming_fee_per_ft, 2),
                'dowel_wood_price' => round($this->dowel_wood_price, 2),
                'dowel_pvc_price' => round($this->dowel_pvc_price, 2),
                'min_recommended_dpi' => $this->min_recommended_dpi,
                'standard_lead_time_days' => $this->standard_lead_time_days,
                'auto_deduct_inventory' => $this->auto_deduct_inventory,
                'bom_ink_item_id' => $inkId,
                'bom_ink_ml_per_sqft' => round($this->bom_ink_ml_per_sqft, 3),
                'bom_eyelet_item_id' => $eyeletId,
                'bom_dowel_item_id' => $dowelId,
            ]
        );

        ShopService::updateOrCreate(
            ['print_shop_id' => $shop->id, 'service_key' => 'tarpaulin'],
            ['is_active' => $this->is_active]
        );

        Flux::toast(
            text: 'Tarpaulin roll grades, finishing prices, and 4-part BOQ mappings saved.',
            heading: 'Tarpaulin Settings Saved',
            variant: 'success'
        );
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        $inventoryItems = $shop ? $shop->inventoryItems()->orderBy('name')->get() : collect();
        $wideFormatPrinters = $shop ? $shop->printers()->where('is_wide_format', true)->get() : collect();
    @endphp

    <x-workspace-header
        title="Tarpaulin & Large-Format Printing"
        :subtitle="($shop ? $shop->name : 'PressQueue').' · Roll-Width Constraints, Image DPI Preflight & Coupled 4-Part BOQ'"
        icon="photo"
        icon-classes="border-purple-200 bg-purple-50 text-purple-700 dark:border-purple-800 dark:bg-purple-950/60 dark:text-purple-300"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a href="{{ route('owner.inventory-hub') }}" wire:navigate class="hidden sm:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
            <flux:icon name="archive-box" class="size-4" />
            <span>Inventory</span>
        </a>
        <button type="button" wire:click="saveSettings" class="min-h-10 px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white inline-flex items-center gap-1.5 cursor-pointer">
            <flux:icon name="check" class="size-3.5" />
            <span>Save Configuration</span>
        </button>
        <x-user-header-controls :user="$user" profile-subtitle="Owner" />
    </x-workspace-header>

    <main class="flex-1 w-full max-w-5xl mx-auto px-4 sm:px-8 py-8 space-y-6">
        <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 dark:border-slate-800 pb-3">
            @foreach (['media' => '1. Roll Media & Rates', 'finishing' => '2. Finishing & Hardware', 'boq' => '3. Multi-Material BOQ', 'dpi' => '4. DPI & Wide-Format Rules'] as $tabKey => $tabLabel)
                <button
                    type="button"
                    wire:click="$set('active_tab', '{{ $tabKey }}')"
                    class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors cursor-pointer {{ $active_tab === $tabKey ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' }}"
                >
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>

        @if ($active_tab === 'media')
            <section class="pq-card p-6 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Tarpaulin Roll Grades &amp; Sq.Ft. Pricing</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Configure rates per sq.ft. and available roll widths (ft) used to validate orders and calculate trim waste.</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-bold cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-blue-600" />
                        <span>Active on Storefront</span>
                    </label>
                </div>

                <div class="space-y-3">
                    @foreach ($materials as $idx => $mat)
                        <div wire:key="tarp-mat-{{ $mat['key'] }}" class="pq-well p-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <flux:input wire:model="materials.{{ $idx }}.name" label="Material Grade" />
                            <flux:input wire:model="materials.{{ $idx }}.price_per_sqft" type="number" step="0.50" label="Rate / sq.ft. (₱)" />
                            <flux:input wire:model="materials.{{ $idx }}.cost_per_sqft" type="number" step="0.50" label="Cost / sq.ft. (₱)" />
                            <flux:input wire:model="materials.{{ $idx }}.roll_widths_csv" label="Roll Widths (ft)" placeholder="2, 3, 4, 5, 6, 8" />
                        </div>
                    @endforeach
                </div>

                <div class="grid gap-4 sm:grid-cols-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <flux:input wire:model="min_sqft" type="number" step="0.5" min="1" label="Minimum Chargeable Area (sq.ft.)" />
                    <flux:input wire:model="rush_fee" type="number" step="1" min="0" label="Rush Turnaround Fee (₱)" />
                    <flux:input wire:model="standard_lead_time_days" type="number" min="1" max="30" label="Standard Lead Time (days)" />
                </div>
            </section>
        @endif

        @if ($active_tab === 'finishing')
            <section class="pq-card p-6 space-y-4">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Banner Finishing &amp; Hardware Fees</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Pricing for metal eyelets/grommets, reinforced edge seaming, and hanging dowels.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <flux:input wire:model="eyelets_per_corner_price" type="number" step="1" min="0" label="4 Corner Eyelets Fee (₱ / banner)" />
                    <flux:input wire:model="eyelets_per_ft_price" type="number" step="0.5" min="0" label="Perimeter Eyelets (₱ / ft)" />
                    <flux:input wire:model="seaming_fee_per_ft" type="number" step="0.5" min="0" label="Edge Seaming / Hemming (₱ / ft)" />
                    <flux:input wire:model="dowel_wood_price" type="number" step="1" min="0" label="Wooden Dowels Set (₱ / banner)" />
                    <flux:input wire:model="dowel_pvc_price" type="number" step="1" min="0" label="PVC Pipe Dowels Set (₱ / banner)" />
                </div>
            </section>
        @endif

        @if ($active_tab === 'boq')
            <section class="pq-card p-6 space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Coupled 4-Part Multi-Material BOQ Mapping</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Every tarpaulin order reserves actual roll media (including trim width), eco-solvent ink, metal eyelets, and dowels atomically.</p>
                    </div>
                    <label class="flex items-center gap-2 text-xs font-bold cursor-pointer">
                        <input type="checkbox" wire:model="auto_deduct_inventory" class="rounded border-slate-300 text-blue-600" />
                        <span>Auto-reserve &amp; deduct stock</span>
                    </label>
                </div>

                <div class="space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">1. Roll Media Links</h3>
                    @foreach ($materials as $idx => $mat)
                        <div wire:key="boq-mat-{{ $mat['key'] }}" class="pq-well p-3.5 grid gap-3 sm:grid-cols-2 items-center">
                            <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $mat['name'] }}</span>
                            <flux:select wire:model="materials.{{ $idx }}.inventory_item_id">
                                <option value="">Not linked</option>
                                @foreach ($inventoryItems as $inv)
                                    <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                                @endforeach
                            </flux:select>
                        </div>
                    @endforeach
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800 grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model="bom_ink_item_id" label="2. Eco-Solvent Ink Supply">
                        <option value="">Not linked</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="bom_ink_ml_per_sqft" type="number" step="0.1" min="0" label="Ink Consumption (ml / sq.ft.)" />
                    <flux:select wire:model="bom_eyelet_item_id" label="3. Metal Eyelets / Grommets">
                        <option value="">Not linked</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="bom_dowel_item_id" label="4. Hanging Dowels (Wood / PVC)">
                        <option value="">Not linked</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                        @endforeach
                    </flux:select>
                </div>
            </section>
        @endif

        @if ($active_tab === 'dpi')
            <section class="pq-card p-6 space-y-5">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Image DPI Preflight &amp; Wide-Format RIP Printers</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Customers receive an automatic low-resolution warning before ordering if uploaded image pixel density falls below this threshold.</p>
                </div>

                <div class="max-w-xs">
                    <flux:input wire:model="min_recommended_dpi" type="number" min="36" max="600" label="Minimum Recommended Print DPI" />
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Registered Wide-Format Plotters</h3>
                        <a href="{{ route('owner.platform') }}#printers" wire:navigate class="text-xs font-bold text-blue-700 hover:underline dark:text-blue-400">Manage Printers &rarr;</a>
                    </div>

                    @forelse ($wideFormatPrinters as $plotter)
                        <div wire:key="wf-printer-{{ $plotter->id }}" class="pq-well p-3 flex items-center justify-between text-xs">
                            <span class="font-bold text-slate-900 dark:text-white">{{ $plotter->name }}</span>
                            <span class="{{ $plotter->status === Printer::STATUS_ONLINE ? 'pq-badge-success' : 'pq-badge-warning' }} text-[10px]">{{ ucfirst($plotter->status) }} &bull; RIP Export</span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500">No wide-format printers flagged yet. Enable "Wide-Format Plotter" inside Shop Settings &amp; Printers to route RIP exports.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </main>
</div>
