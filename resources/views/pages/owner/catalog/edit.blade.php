<?php

use App\Models\CatalogProduct;
use App\Models\CatalogProductAddon;
use App\Models\CatalogProductBom;
use App\Models\CatalogProductFormField;
use App\Models\CatalogProductOptionGroup;
use App\Models\CatalogProductVariant;
use App\Models\PrintShop;
use App\Services\CatalogProductPricingService;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Product Setup Workbench')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Locked]
    public int $productId;

    public string $active_tab = 'general';

    // Tab 1: General
    public string $name = '';

    public string $category = 'Custom Printing';

    public string $description = '';

    public int $lead_time_days = 2;

    public int $sort_order = 0;

    public bool $is_active = true;

    public string $unit_label = 'piece';

    // Tab 2: Pricing & Variants
    public string $pricing_mode = CatalogProduct::PRICING_FIXED;

    public float $min_area_units = 1.0;

    /** @var array<int, array{min_qty: int, unit_price: float}> */
    public array $bulk_tiers = [];

    public int $new_tier_qty = 10;

    public float $new_tier_price = 0.0;

    public string $variant_name = '';

    public string $variant_sku = '';

    public float $variant_cost = 0.0;

    public float $variant_price = 0.0;

    public string $variant_unit = 'piece';

    public bool $variant_is_default = false;

    // Live Price Simulator
    public ?int $sim_variant_id = null;

    public int $sim_qty = 1;

    public float $sim_width = 2.0;

    public float $sim_height = 3.0;

    // Tab 3: Options
    public string $group_name = '';

    public string $group_selection_type = CatalogProductOptionGroup::SELECT_RADIO;

    public string $group_pricing_type = CatalogProductOptionGroup::PRICE_PER_UNIT;

    public bool $group_is_required = false;

    public string $new_choice_label = '';

    public float $new_choice_delta = 0.0;

    // Tab 4: Add-ons
    public string $addon_name = '';

    public float $addon_price = 0.0;

    public float $addon_cost = 0.0;

    public ?int $addon_inventory_item_id = null;

    public bool $addon_is_required = false;

    public bool $addon_allow_multiple = false;

    // Tab 5: Composite BOM
    public ?int $bom_variant_id = null;

    public ?int $bom_inventory_item_id = null;

    public string $bom_component_name = '';

    public string $bom_usage_type = CatalogProductBom::USAGE_PER_UNIT;

    public float $bom_usage_qty = 1.0;

    public string $bom_condition_option = '';

    // Tab 6: Order Form & Artwork
    public string $requires_artwork = CatalogProduct::ARTWORK_OPTIONAL;

    public string $allowed_file_types_input = 'pdf,png,jpg,jpeg,webp';

    public string $field_section = 'Order Specifications';

    public string $field_label = '';

    public string $field_type = CatalogProductFormField::TYPE_TEXT;

    public bool $field_required = false;

    public string $field_placeholder = '';

    public string $field_options_csv = '';

    public function mount(int $product): void
    {
        $shop = $this->shop;
        abort_unless($shop !== null, 403);

        $record = CatalogProduct::where('print_shop_id', $shop->id)->with('variants')->findOrFail($product);
        $this->productId = $record->id;
        $this->fillFromProduct($record);
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function getProductProperty(): CatalogProduct
    {
        $shop = $this->shop;
        abort_unless($shop !== null, 403);

        return CatalogProduct::where('print_shop_id', $shop->id)
            ->with(['variants', 'optionGroups', 'addons.inventoryItem', 'formFields', 'bomItems.inventoryItem', 'bomItems.variant'])
            ->findOrFail($this->productId);
    }

    protected function fillFromProduct(CatalogProduct $record): void
    {
        $this->name = $record->name;
        $this->category = $record->category;
        $this->description = (string) ($record->description ?? '');
        $this->lead_time_days = (int) $record->lead_time_days;
        $this->sort_order = (int) $record->sort_order;
        $this->is_active = (bool) $record->is_active;
        $this->unit_label = $record->unit_label;
        $this->pricing_mode = $record->pricing_mode;
        $this->min_area_units = (float) $record->min_area_units;
        $this->bulk_tiers = is_array($record->bulk_tiers) ? $record->bulk_tiers : [];
        $this->requires_artwork = $record->requires_artwork;
        $this->allowed_file_types_input = implode(',', is_array($record->allowed_file_types) ? $record->allowed_file_types : ['pdf', 'png', 'jpg', 'jpeg', 'webp']);
        $this->variant_unit = $record->unit_label;
        $this->sim_variant_id = $record->variants->where('is_active', true)->first()?->id;
    }

    public function saveGeneral(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit_label' => ['required', 'string', 'max:40'],
            'lead_time_days' => ['required', 'integer', 'min:1', 'max:90'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        $product = $this->product;
        $product->update([
            'name' => trim($this->name),
            'category' => trim($this->category),
            'description' => trim($this->description) !== '' ? trim($this->description) : null,
            'unit_label' => trim($this->unit_label),
            'lead_time_days' => $this->lead_time_days,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ]);

        Flux::toast(text: 'Product general settings saved.', heading: 'Saved', variant: 'success');
    }

    public function savePricingConfig(): void
    {
        $this->validate([
            'pricing_mode' => ['required', 'in:fixed,area_formula,tiered'],
            'min_area_units' => ['required', 'numeric', 'min:0.1', 'max:1000'],
        ]);

        $tiers = collect($this->bulk_tiers)
            ->map(fn (array $t): array => ['min_qty' => max(1, (int) $t['min_qty']), 'unit_price' => max(0.0, round((float) $t['unit_price'], 2))])
            ->sortBy('min_qty')
            ->values()
            ->all();

        $this->bulk_tiers = $tiers;
        $this->product->update([
            'pricing_mode' => $this->pricing_mode,
            'min_area_units' => $this->min_area_units,
            'bulk_tiers' => $tiers,
        ]);

        Flux::toast(text: 'Pricing rules updated.', heading: 'Pricing Saved', variant: 'success');
    }

    public function addBulkTier(): void
    {
        $this->validate([
            'new_tier_qty' => ['required', 'integer', 'min:1'],
            'new_tier_price' => ['required', 'numeric', 'min:0.01'],
        ]);

        $this->bulk_tiers[] = [
            'min_qty' => $this->new_tier_qty,
            'unit_price' => round($this->new_tier_price, 2),
        ];
        usort($this->bulk_tiers, fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);
        $this->savePricingConfig();
    }

    public function removeBulkTier(int $index): void
    {
        if (isset($this->bulk_tiers[$index])) {
            array_splice($this->bulk_tiers, $index, 1);
            $this->savePricingConfig();
        }
    }

    public function addVariant(): void
    {
        $this->validate([
            'variant_name' => ['required', 'string', 'max:160'],
            'variant_price' => ['required', 'numeric', 'min:0.01'],
            'variant_cost' => ['nullable', 'numeric', 'min:0'],
            'variant_unit' => ['required', 'string', 'max:40'],
        ]);

        $product = $this->product;
        $makeDefault = $this->variant_is_default || $product->variants->isEmpty();
        if ($makeDefault) {
            $product->variants()->update(['is_default' => false]);
        }

        $created = CatalogProductVariant::create([
            'catalog_product_id' => $product->id,
            'name' => trim($this->variant_name),
            'sku' => trim($this->variant_sku) !== '' ? trim($this->variant_sku) : null,
            'cost_price' => round($this->variant_cost, 2),
            'selling_price' => round($this->variant_price, 2),
            'unit_label' => trim($this->variant_unit),
            'is_default' => $makeDefault,
            'is_active' => true,
            'sort_order' => (int) $product->variants()->max('sort_order') + 1,
        ]);

        $this->variant_name = '';
        $this->variant_sku = '';
        $this->variant_cost = 0.0;
        $this->variant_price = 0.0;
        $this->variant_is_default = false;
        $this->sim_variant_id ??= $created->id;

        Flux::toast(text: "Variant {$created->name} added.", heading: 'Variant Added', variant: 'success');
    }

    public function toggleVariant(int $variantId): void
    {
        $variant = CatalogProductVariant::where('catalog_product_id', $this->product->id)->findOrFail($variantId);
        $variant->update(['is_active' => ! $variant->is_active]);
    }

    public function deleteVariant(int $variantId): void
    {
        CatalogProductVariant::where('catalog_product_id', $this->product->id)->whereKey($variantId)->delete();
        Flux::toast(text: 'Variant removed.', heading: 'Variant Deleted', variant: 'warning');
    }

    public function addOptionGroup(): void
    {
        $this->validate([
            'group_name' => ['required', 'string', 'max:120'],
            'group_selection_type' => ['required', 'in:radio,checkbox,select'],
            'group_pricing_type' => ['required', 'in:fixed,per_unit,per_area'],
        ]);

        CatalogProductOptionGroup::create([
            'catalog_product_id' => $this->product->id,
            'name' => trim($this->group_name),
            'selection_type' => $this->group_selection_type,
            'pricing_type' => $this->group_pricing_type,
            'is_required' => $this->group_is_required,
            'choices' => [],
            'sort_order' => (int) $this->product->optionGroups()->max('sort_order') + 1,
        ]);

        $this->group_name = '';
        $this->group_is_required = false;
        Flux::toast(text: 'Option group created. Now add choices to it.', heading: 'Option Group Added', variant: 'success');
    }

    public function addChoiceToGroup(int $groupId): void
    {
        $this->validate([
            'new_choice_label' => ['required', 'string', 'max:100'],
            'new_choice_delta' => ['required', 'numeric'],
        ]);

        $group = CatalogProductOptionGroup::where('catalog_product_id', $this->product->id)->findOrFail($groupId);
        $choices = is_array($group->choices) ? $group->choices : [];
        $choices[] = [
            'label' => trim($this->new_choice_label),
            'price_delta' => round($this->new_choice_delta, 2),
        ];
        $group->update(['choices' => $choices]);

        $this->new_choice_label = '';
        $this->new_choice_delta = 0.0;
        Flux::toast(text: 'Choice added.', heading: 'Option Updated', variant: 'success');
    }

    public function removeChoiceFromGroup(int $groupId, int $index): void
    {
        $group = CatalogProductOptionGroup::where('catalog_product_id', $this->product->id)->findOrFail($groupId);
        $choices = is_array($group->choices) ? $group->choices : [];
        if (isset($choices[$index])) {
            array_splice($choices, $index, 1);
            $group->update(['choices' => array_values($choices)]);
        }
    }

    public function deleteOptionGroup(int $groupId): void
    {
        CatalogProductOptionGroup::where('catalog_product_id', $this->product->id)->whereKey($groupId)->delete();
    }

    public function addAddon(): void
    {
        $this->validate([
            'addon_name' => ['required', 'string', 'max:120'],
            'addon_price' => ['required', 'numeric', 'min:0'],
            'addon_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $shop = $this->shop;
        $invId = null;
        if ($shop && $this->addon_inventory_item_id) {
            $invId = $shop->inventoryItems()->whereKey($this->addon_inventory_item_id)->value('id');
        }

        CatalogProductAddon::create([
            'catalog_product_id' => $this->product->id,
            'inventory_item_id' => $invId,
            'name' => trim($this->addon_name),
            'selling_price' => round($this->addon_price, 2),
            'cost_price' => round($this->addon_cost, 2),
            'is_required' => $this->addon_is_required,
            'allow_multiple' => $this->addon_allow_multiple,
            'is_active' => true,
            'sort_order' => (int) $this->product->addons()->max('sort_order') + 1,
        ]);

        $this->addon_name = '';
        $this->addon_price = 0.0;
        $this->addon_cost = 0.0;
        $this->addon_inventory_item_id = null;
        $this->addon_is_required = false;
        $this->addon_allow_multiple = false;
        Flux::toast(text: 'Add-on saved.', heading: 'Add-on Added', variant: 'success');
    }

    public function deleteAddon(int $addonId): void
    {
        CatalogProductAddon::where('catalog_product_id', $this->product->id)->whereKey($addonId)->delete();
    }

    public function addBomItem(): void
    {
        $this->validate([
            'bom_inventory_item_id' => ['required', 'integer'],
            'bom_usage_type' => ['required', 'in:per_unit,per_area,fixed'],
            'bom_usage_qty' => ['required', 'numeric', 'min:0.0001'],
        ]);

        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $inv = $shop->inventoryItems()->findOrFail($this->bom_inventory_item_id);
        $variantId = null;
        if ($this->bom_variant_id) {
            $variantId = CatalogProductVariant::where('catalog_product_id', $this->product->id)
                ->whereKey($this->bom_variant_id)
                ->value('id');
        }

        CatalogProductBom::create([
            'catalog_product_id' => $this->product->id,
            'catalog_product_variant_id' => $variantId,
            'inventory_item_id' => $inv->id,
            'component_name' => trim($this->bom_component_name) !== '' ? trim($this->bom_component_name) : $inv->name,
            'usage_type' => $this->bom_usage_type,
            'usage_qty' => round($this->bom_usage_qty, 4),
            'unit' => $inv->unit,
            'condition_option_label' => trim($this->bom_condition_option) !== '' ? trim($this->bom_condition_option) : null,
        ]);

        $this->bom_component_name = '';
        $this->bom_usage_qty = 1.0;
        $this->bom_condition_option = '';
        Flux::toast(text: "Linked {$inv->name} to composite BOM.", heading: 'BOM Rule Added', variant: 'success');
    }

    public function deleteBomItem(int $bomId): void
    {
        CatalogProductBom::where('catalog_product_id', $this->product->id)->whereKey($bomId)->delete();
    }

    public function saveArtworkRules(): void
    {
        $this->validate([
            'requires_artwork' => ['required', 'in:required,optional,none'],
        ]);

        $mimes = array_values(array_filter(array_map(
            static fn (string $m): string => strtolower(trim($m)),
            explode(',', $this->allowed_file_types_input),
        )));
        if ($mimes === []) {
            $mimes = ['pdf', 'png', 'jpg', 'jpeg', 'webp'];
        }

        $this->product->update([
            'requires_artwork' => $this->requires_artwork,
            'allowed_file_types' => $mimes,
        ]);

        Flux::toast(text: 'Artwork upload rules saved.', heading: 'Saved', variant: 'success');
    }

    public function addFormField(): void
    {
        $this->validate([
            'field_label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', 'in:text,textarea,number,select'],
        ]);

        $key = Str::slug($this->field_label, '_') ?: 'field_'.time();
        $options = $this->field_type === 'select'
            ? array_values(array_filter(array_map('trim', explode(',', $this->field_options_csv))))
            : null;

        CatalogProductFormField::create([
            'catalog_product_id' => $this->product->id,
            'section_name' => trim($this->field_section) !== '' ? trim($this->field_section) : 'Order Specifications',
            'field_key' => $key,
            'label' => trim($this->field_label),
            'field_type' => $this->field_type,
            'is_required' => $this->field_required,
            'placeholder' => trim($this->field_placeholder) !== '' ? trim($this->field_placeholder) : null,
            'options' => $options,
            'sort_order' => (int) $this->product->formFields()->max('sort_order') + 1,
        ]);

        $this->field_label = '';
        $this->field_placeholder = '';
        $this->field_options_csv = '';
        $this->field_required = false;
        Flux::toast(text: 'Order form field added.', heading: 'Field Added', variant: 'success');
    }

    public function deleteFormField(int $fieldId): void
    {
        CatalogProductFormField::where('catalog_product_id', $this->product->id)->whereKey($fieldId)->delete();
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        $product = $this->product;
        $inventoryItems = $shop ? $shop->inventoryItems()->orderBy('name')->get() : collect();
        $activeVariantsCount = $product->variants->where('is_active', true)->count();

        $simResult = null;
        if ($shop && $activeVariantsCount > 0) {
            try {
                $simResult = app(CatalogProductPricingService::class)->calculate($shop, $product, [
                    'variant_id' => $this->sim_variant_id,
                    'copies_count' => max(1, $this->sim_qty),
                    'width' => max(0.1, $this->sim_width),
                    'height' => max(0.1, $this->sim_height),
                ], validateRequired: false);
            } catch (ValidationException) {
                $simResult = null;
            }
        }

        $tabs = [
            'general' => ['label' => '1. General', 'count' => null],
            'variants' => ['label' => '2. Variants & Pricing', 'count' => $product->variants->count()],
            'options' => ['label' => '3. Options', 'count' => $product->optionGroups->count()],
            'addons' => ['label' => '4. Add-ons', 'count' => $product->addons->count()],
            'bom' => ['label' => '5. BOM & Stock', 'count' => $product->bomItems->count()],
            'form' => ['label' => '6. Order Form & Artwork', 'count' => $product->formFields->count()],
        ];
    @endphp

    <x-workspace-header
        :title="$product->name"
        :subtitle="$product->category.' · '.$product->pricingModeLabel()"
        :badge="$activeVariantsCount > 0 ? 'Ready' : 'Setup Required'"
        icon="squares-plus"
        icon-classes="border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300"
        :back-url="route('owner.catalog.index')"
        back-label="Product Catalog"
        :full-width="true"
    >
        @if ($shop && $shop->isApproved() && $product->isReadyForSale())
            <a href="{{ route('shops.show', $shop->id) }}" wire:navigate class="hidden sm:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 transition-colors">
                <flux:icon name="globe-alt" class="size-4" />
                <span>View on Storefront</span>
            </a>
        @endif
        <x-user-header-controls :user="$user" profile-subtitle="Owner" />
    </x-workspace-header>

    <main class="w-full max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-5 flex-1">
        <!-- Readiness Banner (inspired by PakiPrint setup guard) -->
        @if ($activeVariantsCount === 0)
            <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 flex flex-wrap items-center justify-between gap-3 text-xs dark:border-amber-600/50 dark:bg-amber-950/30">
                <div class="flex items-center gap-2 text-amber-900 dark:text-amber-200">
                    <flux:icon name="exclamation-triangle" class="size-4 shrink-0" />
                    <span><strong>Setup Required:</strong> Add at least one active variant before customers can order this product.</span>
                </div>
                <button type="button" wire:click="$set('active_tab', 'variants')" class="font-bold text-amber-800 underline dark:text-amber-300 cursor-pointer">
                    Add Variant &rarr;
                </button>
            </div>
        @endif

        <!-- 6-Tab Setup Bar -->
        <nav class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
            @foreach ($tabs as $tabKey => $tabMeta)
                <button
                    type="button"
                    wire:click="$set('active_tab', '{{ $tabKey }}')"
                    class="inline-flex min-h-10 items-center gap-2 rounded-xl border px-3.5 text-xs font-bold transition-colors cursor-pointer {{ $active_tab === $tabKey ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' }}"
                >
                    <span>{{ $tabMeta['label'] }}</span>
                    @if ($tabMeta['count'] !== null)
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] tabular-nums {{ $active_tab === $tabKey ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">{{ $tabMeta['count'] }}</span>
                    @endif
                </button>
            @endforeach
        </nav>

        <!-- TAB 1: GENERAL -->
        @if ($active_tab === 'general')
            <section class="pq-card p-6 space-y-5">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">General Information</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Basic name, category, unit label, visibility, and storefront lead time.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="name" label="Product Name" required />
                    <flux:input wire:model="category" label="Category" required />
                    <div class="sm:col-span-2">
                        <flux:textarea wire:model="description" label="Description" rows="3" placeholder="Shown to customers on your shop storefront..." />
                    </div>
                    <flux:input wire:model="unit_label" label="Unit Label" placeholder="piece, sheet, box, sq.ft." required />
                    <flux:input wire:model="lead_time_days" type="number" min="1" max="90" label="Standard Lead Time (days)" required />
                    <flux:input wire:model="sort_order" type="number" min="0" label="Storefront Sort Order" />
                    <label class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs font-bold text-slate-800 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-200 cursor-pointer self-end">
                        <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-blue-600" />
                        <span>Active (Available for customer orders)</span>
                    </label>
                </div>

                <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800">
                    <flux:button wire:click="saveGeneral" variant="primary" class="!bg-blue-600 hover:!bg-blue-700 !text-white">Save General Settings</flux:button>
                </div>
            </section>
        @endif

        <!-- TAB 2: VARIANTS & PRICING CALCULATOR -->
        @if ($active_tab === 'variants')
            <div class="grid gap-5 lg:grid-cols-3 items-start">
                <div class="lg:col-span-2 space-y-5">
                    <!-- Pricing Mode & Bulk Tiers -->
                    <section class="pq-card p-6 space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Pricing Mode &amp; Formula</h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Choose fixed per-unit, area formula (W x H), or bulk quantity discount tiers.</p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:select wire:model.live="pricing_mode" label="Pricing Mode">
                                <option value="fixed">Fixed / Per Unit</option>
                                <option value="area_formula">Area Formula (Width x Height x Rate)</option>
                                <option value="tiered">Bulk Quantity Tiers</option>
                            </flux:select>

                            @if ($pricing_mode === 'area_formula')
                                <flux:input wire:model="min_area_units" type="number" step="0.1" min="0.1" label="Minimum Billable Area" />
                            @endif
                        </div>

                        @if ($pricing_mode === 'tiered')
                            <div class="pq-well p-4 space-y-3">
                                <p class="text-xs font-bold text-slate-800 dark:text-slate-200">Bulk Discount Tiers</p>
                                @if ($bulk_tiers !== [])
                                    <div class="space-y-1.5">
                                        @foreach ($bulk_tiers as $idx => $tier)
                                            <div wire:key="tier-{{ $idx }}" class="flex items-center justify-between rounded-lg bg-white px-3 py-2 text-xs border border-slate-200 dark:bg-slate-900 dark:border-slate-700 tabular-nums">
                                                <span class="font-bold">{{ $tier['min_qty'] }}+ units &rarr; ₱{{ number_format((float) $tier['unit_price'], 2) }} / unit</span>
                                                <button type="button" wire:click="removeBulkTier({{ $idx }})" class="text-rose-600 font-bold hover:underline cursor-pointer">Remove</button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                                <div class="grid grid-cols-3 gap-2">
                                    <flux:input wire:model="new_tier_qty" type="number" min="1" placeholder="Min Qty" />
                                    <flux:input wire:model="new_tier_price" type="number" step="0.01" min="0.01" placeholder="Unit Price" />
                                    <flux:button wire:click="addBulkTier" variant="filled">Add Tier</flux:button>
                                </div>
                            </div>
                        @endif

                        <div class="flex justify-end">
                            <flux:button wire:click="savePricingConfig" variant="primary" size="sm" class="!bg-blue-600 !text-white">Save Pricing Mode</flux:button>
                        </div>
                    </section>

                    <!-- Sellable Variants -->
                    <section class="pq-card p-6 space-y-4">
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Product Variants</h2>

                        <div class="space-y-2">
                            @forelse ($product->variants as $variant)
                                <div wire:key="variant-{{ $variant->id }}" class="pq-well p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-extrabold text-slate-900 dark:text-white">{{ $variant->name }}</span>
                                            @if ($variant->is_default)
                                                <span class="pq-badge-brand text-[10px]">Default</span>
                                            @endif
                                            @if ($variant->sku)
                                                <span class="font-mono text-[10px] text-slate-500">{{ $variant->sku }}</span>
                                            @endif
                                        </div>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-400 tabular-nums mt-0.5">
                                            Sell: <strong>₱{{ number_format((float) $variant->selling_price, 2) }}</strong> / {{ $variant->unit_label }}
                                            &bull; Cost: ₱{{ number_format((float) $variant->cost_price, 2) }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" wire:click="toggleVariant({{ $variant->id }})" class="px-2.5 py-1 rounded-lg border text-[10px] font-bold cursor-pointer {{ $variant->is_active ? 'pq-badge-success' : 'pq-badge-neutral' }}">{{ $variant->is_active ? 'Active' : 'Off' }}</button>
                                        <button type="button" wire:click="deleteVariant({{ $variant->id }})" class="text-rose-600 font-bold hover:underline cursor-pointer">Delete</button>
                                    </div>
                                </div>
                            @empty
                                <p class="text-xs text-slate-500 dark:text-slate-400 py-3">No variants yet. Add your first sellable version below.</p>
                            @endforelse
                        </div>

                        <div class="border-t border-slate-200 pt-4 dark:border-slate-800 space-y-3">
                            <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Add New Variant</h3>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <flux:input wire:model="variant_name" label="Variant Name" placeholder="e.g. Standard CR80, 3mm Sintra" />
                                <flux:input wire:model="variant_sku" label="SKU (Optional)" placeholder="PVC-CR80" />
                                <flux:input wire:model="variant_price" type="number" step="0.01" label="Selling Price (₱)" />
                                <flux:input wire:model="variant_cost" type="number" step="0.01" label="Unit Cost (₱)" />
                                <flux:input wire:model="variant_unit" label="Unit" placeholder="piece, sq.ft., box" />
                                <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300 self-end pb-2 cursor-pointer">
                                    <input type="checkbox" wire:model="variant_is_default" class="rounded border-slate-300 text-blue-600" />
                                    <span>Set as default variant</span>
                                </label>
                            </div>
                            <flux:button wire:click="addVariant" variant="primary" size="sm" class="!bg-blue-600 !text-white">Add Variant</flux:button>
                        </div>
                    </section>
                </div>

                <!-- Live Price Simulator -->
                <aside class="pq-card p-5 space-y-4 sticky top-24">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Live Price Simulator</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Preview server-authoritative pricing before publishing.</p>
                    </div>
                    <div class="space-y-3 text-xs">
                        <flux:select wire:model.live="sim_variant_id" label="Variant">
                            @foreach ($product->variants->where('is_active', true) as $sv)
                                <option value="{{ $sv->id }}">{{ $sv->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:input wire:model.live="sim_qty" type="number" min="1" label="Quantity" />
                        @if ($pricing_mode === 'area_formula')
                            <div class="grid grid-cols-2 gap-2">
                                <flux:input wire:model.live="sim_width" type="number" step="0.1" min="0.1" label="Width" />
                                <flux:input wire:model.live="sim_height" type="number" step="0.1" min="0.1" label="Height" />
                            </div>
                        @endif
                    </div>

                    @if ($simResult)
                        <div class="pq-well p-4 space-y-2 text-xs tabular-nums">
                            @if ($pricing_mode === 'area_formula')
                                <div class="flex justify-between"><span class="text-slate-500">Billable Area</span><strong>{{ $simResult['billable_area'] }} {{ $product->unit_label }}</strong></div>
                            @endif
                            <div class="flex justify-between"><span class="text-slate-500">Effective Rate</span><strong>₱{{ number_format($simResult['effective_unit_rate'], 2) }}</strong></div>
                            <div class="flex justify-between border-t border-slate-200 pt-2 dark:border-slate-700 text-sm">
                                <span class="font-bold">Simulated Total</span>
                                <strong class="text-blue-700 dark:text-blue-400">₱{{ number_format($simResult['total_price'], 2) }}</strong>
                            </div>
                        </div>
                    @else
                        <p class="text-[11px] text-slate-500">Add an active variant to preview pricing.</p>
                    @endif
                </aside>
            </div>
        @endif

        <!-- TAB 3: OPTIONS -->
        @if ($active_tab === 'options')
            <div class="space-y-5">
                <section class="pq-card p-6 space-y-4">
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Create Option Group</h2>
                    <div class="grid gap-3 sm:grid-cols-4 items-end">
                        <flux:input wire:model="group_name" label="Group Name" placeholder="e.g. Cut Style, Folding" />
                        <flux:select wire:model="group_selection_type" label="Selection UI">
                            <option value="radio">Radio (pick one)</option>
                            <option value="checkbox">Checkbox (pick many)</option>
                            <option value="select">Dropdown</option>
                        </flux:select>
                        <flux:select wire:model="group_pricing_type" label="Pricing Scope">
                            <option value="fixed">Fixed Amount</option>
                            <option value="per_unit">Per Unit</option>
                            <option value="per_area">Per Area</option>
                        </flux:select>
                        <label class="flex items-center gap-2 text-xs font-semibold pb-2.5 cursor-pointer">
                            <input type="checkbox" wire:model="group_is_required" class="rounded border-slate-300 text-blue-600" />
                            <span>Required</span>
                        </label>
                    </div>
                    <flux:button wire:click="addOptionGroup" variant="primary" size="sm" class="!bg-blue-600 !text-white">Create Option Group</flux:button>
                </section>

                @forelse ($product->optionGroups as $group)
                    <section wire:key="opt-group-{{ $group->id }}" class="pq-card p-5 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">{{ $group->name }}</h3>
                                <span class="pq-badge-neutral text-[10px]">{{ ucfirst($group->selection_type) }}</span>
                                <span class="pq-badge-info text-[10px]">{{ str_replace('_', ' ', $group->pricing_type) }}</span>
                                @if ($group->is_required)
                                    <span class="pq-badge-warning text-[10px]">Required</span>
                                @endif
                            </div>
                            <button type="button" wire:click="deleteOptionGroup({{ $group->id }})" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Delete Group</button>
                        </div>

                        <div class="space-y-1.5">
                            @foreach (($group->choices ?? []) as $cIdx => $choice)
                                <div wire:key="choice-{{ $group->id }}-{{ $cIdx }}" class="pq-well px-3 py-2 flex items-center justify-between text-xs tabular-nums">
                                    <span class="font-semibold">{{ $choice['label'] }}</span>
                                    <div class="flex items-center gap-3">
                                        <span class="font-bold text-blue-700 dark:text-blue-400">+₱{{ number_format((float) $choice['price_delta'], 2) }}</span>
                                        <button type="button" wire:click="removeChoiceFromGroup({{ $group->id }}, {{ $cIdx }})" class="text-rose-600 font-bold cursor-pointer">Remove</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 pt-2">
                            <flux:input wire:model="new_choice_label" placeholder="Choice label (e.g. Matte)" />
                            <flux:input wire:model="new_choice_delta" type="number" step="0.01" placeholder="Price delta (₱)" />
                            <flux:button wire:click="addChoiceToGroup({{ $group->id }})" size="sm">Add Choice</flux:button>
                        </div>
                    </section>
                @empty
                    <div class="pq-card border-dashed p-10 text-center text-xs text-slate-500">No option groups configured yet.</div>
                @endforelse
            </div>
        @endif

        <!-- TAB 4: ADD-ONS -->
        @if ($active_tab === 'addons')
            <section class="pq-card p-6 space-y-5">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Optional Add-ons</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Offer extras like gift boxes, lanyards, velvet cases, or lamination with optional inventory tracking.</p>
                </div>

                <div class="space-y-2">
                    @forelse ($product->addons as $addon)
                        <div wire:key="addon-{{ $addon->id }}" class="pq-well p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <div>
                                <div class="font-extrabold text-slate-900 dark:text-white">{{ $addon->name }}</div>
                                <div class="text-[11px] text-slate-500 tabular-nums">
                                    Price: ₱{{ number_format((float) $addon->selling_price, 2) }}
                                    &bull; Cost: ₱{{ number_format((float) $addon->cost_price, 2) }}
                                    @if ($addon->inventoryItem)
                                        &bull; Stock Link: <strong>{{ $addon->inventoryItem->name }}</strong>
                                    @endif
                                </div>
                            </div>
                            <button type="button" wire:click="deleteAddon({{ $addon->id }})" class="text-rose-600 font-bold hover:underline cursor-pointer">Delete</button>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 py-2">No add-ons added yet.</p>
                    @endforelse
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800 grid gap-3 sm:grid-cols-2 lg:grid-cols-4 items-end">
                    <flux:input wire:model="addon_name" label="Add-on Name" placeholder="e.g. Velvet Box" />
                    <flux:input wire:model="addon_price" type="number" step="0.01" label="Selling Price (₱)" />
                    <flux:input wire:model="addon_cost" type="number" step="0.01" label="Cost (₱)" />
                    <flux:select wire:model="addon_inventory_item_id" label="Link Inventory (Optional)">
                        <option value="">No stock tracking</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                        @endforeach
                    </flux:select>
                    <label class="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                        <input type="checkbox" wire:model="addon_allow_multiple" class="rounded border-slate-300 text-blue-600" />
                        <span>Allow multiple qty</span>
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                        <input type="checkbox" wire:model="addon_is_required" class="rounded border-slate-300 text-blue-600" />
                        <span>Required</span>
                    </label>
                    <div class="sm:col-span-2 flex justify-end">
                        <flux:button wire:click="addAddon" variant="primary" size="sm" class="!bg-blue-600 !text-white">Add Add-on</flux:button>
                    </div>
                </div>
            </section>
        @endif

        <!-- TAB 5: MULTI-MATERIAL BOM & STOCK (PressQueue Exclusive) -->
        @if ($active_tab === 'bom')
            <section class="pq-card p-6 space-y-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Composite Multi-Material BOM &amp; ACID Stock Reservation</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Every order reserves these materials atomically via PostgreSQL row locking (<code>lockForUpdate()</code>). Unlike flat SKU counters, one product can consume multiple raw materials at once.</p>
                    </div>
                    <span class="pq-badge-brand">PressQueue Engine</span>
                </div>

                <div class="space-y-2">
                    @forelse ($product->bomItems as $bom)
                        <div wire:key="bom-{{ $bom->id }}" class="pq-well p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-extrabold text-slate-900 dark:text-white">{{ $bom->component_name }}</span>
                                    <span class="pq-badge-info text-[10px]">{{ $bom->usage_qty }} {{ $bom->unit }} / {{ str_replace('per_', '', $bom->usage_type) }}</span>
                                    @if ($bom->variant)
                                        <span class="pq-badge-neutral text-[10px]">Variant: {{ $bom->variant->name }}</span>
                                    @else
                                        <span class="pq-badge-neutral text-[10px]">All Variants</span>
                                    @endif
                                    @if ($bom->condition_option_label)
                                        <span class="pq-badge-warning text-[10px]">If Option: {{ $bom->condition_option_label }}</span>
                                    @endif
                                </div>
                                @if ($bom->inventoryItem)
                                    <p class="text-[11px] text-slate-500 mt-0.5 tabular-nums">
                                        Available in Inventory Hub: <strong>{{ $bom->inventoryItem->availableQty() }} {{ $bom->inventoryItem->unit }}</strong>
                                    </p>
                                @endif
                            </div>
                            <button type="button" wire:click="deleteBomItem({{ $bom->id }})" class="text-rose-600 font-bold hover:underline cursor-pointer">Remove</button>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 py-3">No BOM materials linked yet. Attach raw materials below to enable automatic stock reservation and deduction.</p>
                    @endforelse
                </div>

                <div class="border-t border-slate-200 pt-4 dark:border-slate-800 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 items-end">
                    <flux:select wire:model="bom_inventory_item_id" label="Inventory Material">
                        <option value="">Select material...</option>
                        @foreach ($inventoryItems as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->name }} ({{ $inv->availableQty() }} {{ $inv->unit }})</option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="bom_variant_id" label="Applies To Variant">
                        <option value="">All Variants</option>
                        @foreach ($product->variants as $v)
                            <option value="{{ $v->id }}">{{ $v->name }}</option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="bom_usage_type" label="Deduction Formula">
                        <option value="per_unit">Per Unit / Copy</option>
                        <option value="per_area">Per Area (W x H x Qty)</option>
                        <option value="fixed">Fixed Per Line Item</option>
                    </flux:select>
                    <flux:input wire:model="bom_usage_qty" type="number" step="0.01" min="0.0001" label="Qty Consumed" />
                    <flux:input wire:model="bom_component_name" label="Component Label (Optional)" placeholder="e.g. Sublimation Ink Sheet" />
                    <flux:input wire:model="bom_condition_option" label="Only When Option Selected (Optional)" placeholder="Exact option label" />
                    <div class="sm:col-span-2 lg:col-span-3 flex justify-end">
                        <flux:button wire:click="addBomItem" variant="primary" size="sm" class="!bg-blue-600 !text-white">Link BOM Material</flux:button>
                    </div>
                </div>
            </section>
        @endif

        <!-- TAB 6: ORDER FORM & ARTWORK RULES -->
        @if ($active_tab === 'form')
            <div class="space-y-5">
                <section class="pq-card p-6 space-y-4">
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Artwork Upload Policy</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:select wire:model="requires_artwork" label="Customer Artwork Upload">
                            <option value="required">Required before checkout</option>
                            <option value="optional">Optional (or walk-in counter file)</option>
                            <option value="none">No artwork upload needed</option>
                        </flux:select>
                        <flux:input wire:model="allowed_file_types_input" label="Allowed File Extensions (comma-separated)" placeholder="pdf,png,jpg,jpeg,webp" />
                    </div>
                    <div class="flex justify-end">
                        <flux:button wire:click="saveArtworkRules" variant="primary" size="sm" class="!bg-blue-600 !text-white">Save Upload Policy</flux:button>
                    </div>
                </section>

                <section class="pq-card p-6 space-y-4">
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Custom Intake Form Fields</h2>
                    <div class="space-y-2">
                        @forelse ($product->formFields as $field)
                            <div wire:key="form-field-{{ $field->id }}" class="pq-well p-3 flex items-center justify-between gap-3 text-xs">
                                <div>
                                    <span class="font-extrabold text-slate-900 dark:text-white">{{ $field->label }}</span>
                                    <span class="ml-1.5 pq-badge-neutral text-[10px]">{{ $field->field_type }}</span>
                                    @if ($field->is_required)
                                        <span class="ml-1 pq-badge-warning text-[10px]">Required</span>
                                    @endif
                                    <p class="text-[11px] text-slate-500">Section: {{ $field->section_name }}</p>
                                </div>
                                <button type="button" wire:click="deleteFormField({{ $field->id }})" class="text-rose-600 font-bold hover:underline cursor-pointer">Delete</button>
                            </div>
                        @empty
                            <p class="text-xs text-slate-500">No custom form fields yet.</p>
                        @endforelse
                    </div>

                    <div class="border-t border-slate-200 pt-4 dark:border-slate-800 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 items-end">
                        <flux:input wire:model="field_section" label="Section Name" placeholder="Order Specifications" />
                        <flux:input wire:model="field_label" label="Field Label" placeholder="e.g. Recipient Name" />
                        <flux:select wire:model.live="field_type" label="Field Type">
                            <option value="text">Single-line Text</option>
                            <option value="textarea">Multi-line Textarea</option>
                            <option value="number">Number</option>
                            <option value="select">Dropdown Select</option>
                        </flux:select>
                        <flux:input wire:model="field_placeholder" label="Placeholder (Optional)" />
                        @if ($field_type === 'select')
                            <flux:input wire:model="field_options_csv" label="Choices (comma-separated)" placeholder="Option A, Option B" />
                        @endif
                        <label class="flex items-center gap-2 text-xs font-semibold pb-2 cursor-pointer">
                            <input type="checkbox" wire:model="field_required" class="rounded border-slate-300 text-blue-600" />
                            <span>Required field</span>
                        </label>
                        <div class="sm:col-span-2 lg:col-span-3 flex justify-end">
                            <flux:button wire:click="addFormField" variant="primary" size="sm" class="!bg-blue-600 !text-white">Add Form Field</flux:button>
                        </div>
                    </div>
                </section>
            </div>
        @endif
    </main>
</div>
