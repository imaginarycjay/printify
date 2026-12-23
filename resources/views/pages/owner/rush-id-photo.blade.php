<?php

use App\Models\InventoryItem;
use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use App\Models\ShopService;
use App\Services\RushIdPhotoPricingService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Rush ID & Photo Printing Configuration')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public string $active_tab = 'packages'; // packages, photos, boq, studio

    public int $selected_package_index = 0;

    public ?int $confirm_delete_index = null;

    public bool $is_active = true;

    /** @var array<int, array{key: string, name: string, subtitle: string, sheet_size: string, slot_1x1: int, slot_1_5x1_5: int, slot_2x2: int, slot_passport: int, price: float, cost: float, cost_override: bool, is_active: bool}> */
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

    public string $initial_snapshot = '';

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

        $this->id_packages = array_values(array_map(static fn (array $p): array => [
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
            'cost_override' => (bool) ($p['cost_override'] ?? false),
            'is_active' => (bool) $p['is_active'],
        ], $config->resolvedIdPackages()));

        $this->photo_sizes = array_values($config->resolvedPhotoSizes());
        $this->paper_finishes = array_values($config->resolvedPaperFinishes());
        $this->bulk_tiers = array_values($config->resolvedBulkTiers());
        $this->selected_package_index = 0;
        $this->confirm_delete_index = null;
        $this->initial_snapshot = $this->snapshotPayload();
    }

    protected function snapshotPayload(): string
    {
        return (string) json_encode([
            'is_active' => $this->is_active,
            'id_packages' => array_map(static fn (array $p): array => [
                'key' => (string) ($p['key'] ?? ''),
                'name' => (string) ($p['name'] ?? ''),
                'subtitle' => (string) ($p['subtitle'] ?? ''),
                'sheet_size' => strtoupper((string) ($p['sheet_size'] ?? '4R')),
                'slot_1x1' => (int) ($p['slot_1x1'] ?? 0),
                'slot_1_5x1_5' => (int) ($p['slot_1_5x1_5'] ?? 0),
                'slot_2x2' => (int) ($p['slot_2x2'] ?? 0),
                'slot_passport' => (int) ($p['slot_passport'] ?? 0),
                'price' => round((float) ($p['price'] ?? 0), 2),
                'cost' => round((float) ($p['cost'] ?? 0), 2),
                'cost_override' => (bool) ($p['cost_override'] ?? false),
                'is_active' => (bool) ($p['is_active'] ?? true),
            ], $this->id_packages),
            'photo_sizes' => array_map(static fn (array $s): array => [
                'key' => (string) ($s['key'] ?? ''),
                'name' => (string) ($s['name'] ?? ''),
                'sheet_size' => strtoupper((string) ($s['sheet_size'] ?? '4R')),
                'units_per_sheet' => (int) ($s['units_per_sheet'] ?? 1),
                'price' => round((float) ($s['price'] ?? 0), 2),
                'cost' => round((float) ($s['cost'] ?? 0), 2),
                'is_active' => (bool) ($s['is_active'] ?? true),
            ], $this->photo_sizes),
            'paper_finishes' => array_map(static fn (array $f): array => [
                'key' => (string) ($f['key'] ?? ''),
                'name' => (string) ($f['name'] ?? ''),
                'gsm' => (int) ($f['gsm'] ?? 260),
                'surcharge_per_sheet' => round((float) ($f['surcharge_per_sheet'] ?? 0), 2),
                'inventory_item_id_4r' => is_numeric($f['inventory_item_id_4r'] ?? null) ? (int) $f['inventory_item_id_4r'] : null,
                'inventory_item_id_5r' => is_numeric($f['inventory_item_id_5r'] ?? null) ? (int) $f['inventory_item_id_5r'] : null,
                'inventory_item_id_a4' => is_numeric($f['inventory_item_id_a4'] ?? null) ? (int) $f['inventory_item_id_a4'] : null,
            ], $this->paper_finishes),
            'bulk_tiers' => array_map(static fn (array $t): array => [
                'min_qty' => (int) ($t['min_qty'] ?? 2),
                'discount_percent' => round((float) ($t['discount_percent'] ?? 0), 1),
            ], $this->bulk_tiers),
            'bg_change_fee' => round((float) $this->bg_change_fee, 2),
            'formal_attire_fee' => round((float) $this->formal_attire_fee, 2),
            'nametag_fee' => round((float) $this->nametag_fee, 2),
            'softcopy_fee' => round((float) $this->softcopy_fee, 2),
            'cutting_fee' => round((float) $this->cutting_fee, 2),
            'rush_fee' => round((float) $this->rush_fee, 2),
            'min_recommended_dpi' => (int) $this->min_recommended_dpi,
            'min_photo_order_qty' => (int) $this->min_photo_order_qty,
            'standard_lead_time_days' => (int) $this->standard_lead_time_days,
            'allow_custom_mix' => $this->allow_custom_mix,
            'custom_mix_base_4r_price' => round((float) $this->custom_mix_base_4r_price, 2),
            'custom_mix_base_a4_price' => round((float) $this->custom_mix_base_a4_price, 2),
            'auto_deduct_inventory' => $this->auto_deduct_inventory,
            'bom_ink_item_id' => $this->bom_ink_item_id,
            'bom_ink_ml_per_4r_sheet' => round((float) $this->bom_ink_ml_per_4r_sheet, 2),
            'bom_ink_ml_per_a4_sheet' => round((float) $this->bom_ink_ml_per_a4_sheet, 2),
            'bom_pouch_item_id' => $this->bom_pouch_item_id,
        ]);
    }

    public function getIsDirtyProperty(): bool
    {
        return $this->initial_snapshot !== '' && $this->snapshotPayload() !== $this->initial_snapshot;
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function toggleServiceActive(): void
    {
        $this->is_active = ! $this->is_active;
    }

    public function toggleCustomMix(): void
    {
        $this->allow_custom_mix = ! $this->allow_custom_mix;
    }

    public function toggleAutoDeduct(): void
    {
        $this->auto_deduct_inventory = ! $this->auto_deduct_inventory;
    }

    public function selectPackage(int $index): void
    {
        if (isset($this->id_packages[$index])) {
            $this->selected_package_index = $index;
            $this->confirm_delete_index = null;
        }
    }

    public function togglePackageActive(int $index): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        $this->id_packages[$index]['is_active'] = ! (bool) $this->id_packages[$index]['is_active'];
    }

    public function togglePhotoSizeActive(int $index): void
    {
        if (! isset($this->photo_sizes[$index])) {
            return;
        }
        $this->photo_sizes[$index]['is_active'] = ! (bool) $this->photo_sizes[$index]['is_active'];
    }

    public function setPackageSheetSize(int $index, string $sheetSize): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        $normalized = strtoupper($sheetSize);
        if (! in_array($normalized, ['4R', 'A4'], true)) {
            return;
        }
        $this->id_packages[$index]['sheet_size'] = $normalized;
    }

    public function adjustPackageSlot(int $index, string $field, int $delta): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        if (! in_array($field, ['slot_2x2', 'slot_1x1', 'slot_passport', 'slot_1_5x1_5'], true)) {
            return;
        }
        $current = (int) ($this->id_packages[$index][$field] ?? 0);
        $this->id_packages[$index][$field] = max(0, min(60, $current + $delta));
    }

    public function clearPackageSlot(int $index, string $field): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        if (! in_array($field, ['slot_2x2', 'slot_1x1', 'slot_passport', 'slot_1_5x1_5'], true)) {
            return;
        }
        $this->id_packages[$index][$field] = 0;
    }

    public function enablePackageCostOverride(int $index, float $autoCost): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        $this->id_packages[$index]['cost_override'] = true;
        $this->id_packages[$index]['cost'] = round(max(0.0, $autoCost), 2);
    }

    public function resetPackageCostToBoq(int $index): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        $this->id_packages[$index]['cost_override'] = false;
    }

    public function addIdPackage(): void
    {
        $idx = count($this->id_packages) + 1;
        $this->id_packages[] = [
            'key' => 'pkg_custom_'.substr(md5((string) microtime(true).$idx), 0, 6),
            'name' => 'Custom Package '.$idx,
            'subtitle' => '',
            'sheet_size' => '4R',
            'slot_1x1' => 4,
            'slot_1_5x1_5' => 0,
            'slot_2x2' => 4,
            'slot_passport' => 0,
            'price' => 60.00,
            'cost' => 8.00,
            'cost_override' => false,
            'is_active' => true,
        ];
        $this->selected_package_index = count($this->id_packages) - 1;
        $this->confirm_delete_index = null;
    }

    public function duplicateIdPackage(int $index): void
    {
        if (! isset($this->id_packages[$index])) {
            return;
        }
        $source = $this->id_packages[$index];
        $copy = $source;
        $copy['key'] = 'pkg_copy_'.substr(md5((string) microtime(true).$index), 0, 6);
        $copy['name'] = $source['name'].' (Copy)';

        array_splice($this->id_packages, $index + 1, 0, [$copy]);
        $this->id_packages = array_values($this->id_packages);
        $this->selected_package_index = $index + 1;
        $this->confirm_delete_index = null;
    }

    public function moveIdPackage(int $index, int $direction): void
    {
        $target = $index + $direction;
        if (! isset($this->id_packages[$index], $this->id_packages[$target])) {
            return;
        }

        $selectedKey = $this->id_packages[$this->selected_package_index]['key'] ?? null;
        $temp = $this->id_packages[$index];
        $this->id_packages[$index] = $this->id_packages[$target];
        $this->id_packages[$target] = $temp;

        if ($selectedKey !== null) {
            foreach ($this->id_packages as $i => $pkg) {
                if ($pkg['key'] === $selectedKey) {
                    $this->selected_package_index = $i;
                    break;
                }
            }
        }
        $this->confirm_delete_index = null;
    }

    public function reorderIdPackage(int $fromIndex, int $toIndex): void
    {
        if ($fromIndex === $toIndex || ! isset($this->id_packages[$fromIndex], $this->id_packages[$toIndex])) {
            return;
        }

        $selectedKey = $this->id_packages[$this->selected_package_index]['key'] ?? null;
        $moved = array_splice($this->id_packages, $fromIndex, 1);
        array_splice($this->id_packages, $toIndex, 0, $moved);
        $this->id_packages = array_values($this->id_packages);

        if ($selectedKey !== null) {
            foreach ($this->id_packages as $i => $pkg) {
                if ($pkg['key'] === $selectedKey) {
                    $this->selected_package_index = $i;
                    break;
                }
            }
        }
        $this->confirm_delete_index = null;
    }

    public function requestDeletePackage(int $index): void
    {
        if (count($this->id_packages) <= 1) {
            Flux::toast(text: 'Keep at least one Rush ID package.', heading: 'Required', variant: 'warning');

            return;
        }
        $this->confirm_delete_index = $index;
    }

    public function cancelDeletePackage(): void
    {
        $this->confirm_delete_index = null;
    }

    public function removeIdPackage(int $index): void
    {
        if (count($this->id_packages) <= 1) {
            Flux::toast(text: 'Keep at least one Rush ID package.', heading: 'Required', variant: 'warning');

            return;
        }
        if (! isset($this->id_packages[$index])) {
            return;
        }
        unset($this->id_packages[$index]);
        $this->id_packages = array_values($this->id_packages);
        $this->selected_package_index = max(0, min($this->selected_package_index, count($this->id_packages) - 1));
        $this->confirm_delete_index = null;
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
            'cost_override' => false,
            'is_active' => (bool) $p['is_active'],
        ], RushIdPhotoConfig::defaultIdPackages());

        $this->selected_package_index = 0;
        $this->confirm_delete_index = null;
        Flux::toast(text: 'Loaded standard Philippine Rush ID Packages (A–F). Click Save Changes to persist.', heading: 'Defaults Loaded', variant: 'success');
    }

    public function discardChanges(): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $config = RushIdPhotoConfig::where('print_shop_id', $shop->id)->first();
        if ($config) {
            $this->hydrateFromConfig($config);
        }

        Flux::toast(text: 'Reverted unsaved changes.', heading: 'Discarded', variant: 'warning');
    }

    /**
     * Compute live BOQ cost for a given sheet size using current unsaved form state + loaded shop inventory items.
     *
     * @param  Collection<int, InventoryItem>  $inventoryById
     * @return array{cost: float, breakdown: string, is_from_inventory: bool}
     */
    public function liveSheetBoqEstimate(string $sheetSize, Collection $inventoryById): array
    {
        $normalizedSheet = strtoupper($sheetSize);
        $primaryFinish = $this->paper_finishes[0] ?? null;
        $paperKey = match ($normalizedSheet) {
            'A4' => 'inventory_item_id_a4',
            '5R' => 'inventory_item_id_5r',
            default => 'inventory_item_id_4r',
        };

        $paperId = is_array($primaryFinish) && is_numeric($primaryFinish[$paperKey] ?? null)
            ? (int) $primaryFinish[$paperKey]
            : null;
        $inkId = is_numeric($this->bom_ink_item_id) ? (int) $this->bom_ink_item_id : null;
        $pouchId = is_numeric($this->bom_pouch_item_id) ? (int) $this->bom_pouch_item_id : null;
        $inkMl = $normalizedSheet === 'A4'
            ? max(0.0, (float) $this->bom_ink_ml_per_a4_sheet)
            : max(0.0, (float) $this->bom_ink_ml_per_4r_sheet);

        return RushIdPhotoConfig::estimateSheetBoqCostFromItems(
            sheetSize: $normalizedSheet,
            paperItem: $paperId !== null ? $inventoryById->get($paperId) : null,
            inkItem: $inkId !== null ? $inventoryById->get($inkId) : null,
            inkMlPerSheet: $inkMl,
            pouchItem: $pouchId !== null ? $inventoryById->get($pouchId) : null,
        );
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

        $inventoryById = $shop->inventoryItems()->get()->keyBy('id');
        $shopItemIds = $inventoryById->keys()->all();
        $pricingService = app(RushIdPhotoPricingService::class);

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
        $this->paper_finishes = $normalizedFinishes;

        $inkId = $this->bom_ink_item_id !== null && in_array($this->bom_ink_item_id, $shopItemIds, true) ? $this->bom_ink_item_id : null;
        $pouchId = $this->bom_pouch_item_id !== null && in_array($this->bom_pouch_item_id, $shopItemIds, true) ? $this->bom_pouch_item_id : null;
        $this->bom_ink_item_id = $inkId;
        $this->bom_pouch_item_id = $pouchId;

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
            $sheetsNeeded = max(1, $pricingService->computeSheetsNeededForSlots($slots, $sheet));
            $autoBoqCost = round($this->liveSheetBoqEstimate($sheet, $inventoryById)['cost'] * $sheetsNeeded, 2);
            $costOverride = (bool) ($pkg['cost_override'] ?? false);

            $normalizedPackages[] = [
                'key' => $key,
                'name' => $name,
                'subtitle' => trim((string) ($pkg['subtitle'] ?? '')),
                'sheet_size' => $sheet,
                'slots' => $slots,
                'price' => round(max(1.0, (float) ($pkg['price'] ?? 50.0)), 2),
                'cost' => $costOverride ? round(max(0.0, (float) ($pkg['cost'] ?? $autoBoqCost)), 2) : $autoBoqCost,
                'cost_override' => $costOverride,
                'is_active' => (bool) ($pkg['is_active'] ?? true),
            ];
        }

        if ($normalizedPackages === []) {
            $normalizedPackages = RushIdPhotoConfig::defaultIdPackages();
        }

        $normalizedPhotoSizes = [];
        foreach ($this->photo_sizes as $size) {
            $sheet = in_array(strtoupper((string) $size['sheet_size']), ['4R', '5R', 'A4'], true) ? strtoupper((string) $size['sheet_size']) : '4R';
            $unitsPerSheet = max(1, min(16, (int) $size['units_per_sheet']));
            $autoUnitCost = round($this->liveSheetBoqEstimate($sheet, $inventoryById)['cost'] / $unitsPerSheet, 2);

            $normalizedPhotoSizes[] = [
                'key' => (string) $size['key'],
                'name' => trim((string) $size['name']) ?: (string) $size['key'],
                'width_in' => round(max(1.0, (float) $size['width_in']), 2),
                'height_in' => round(max(1.0, (float) $size['height_in']), 2),
                'sheet_size' => $sheet,
                'units_per_sheet' => $unitsPerSheet,
                'price' => round(max(1.0, (float) $size['price']), 2),
                'cost' => $autoUnitCost,
                'is_active' => (bool) $size['is_active'],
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

        $saved = RushIdPhotoConfig::updateOrCreate(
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

        $selectedKey = $this->id_packages[$this->selected_package_index]['key'] ?? null;
        $this->hydrateFromConfig($saved);
        if ($selectedKey !== null) {
            foreach ($this->id_packages as $i => $pkg) {
                if ($pkg['key'] === $selectedKey) {
                    $this->selected_package_index = $i;
                    break;
                }
            }
        }

        Flux::toast(text: 'Rush ID & Photo Printing configuration saved.', heading: 'Saved', variant: 'success');
    }
}; ?>

@php
    $shop = $this->shop;
    $inventoryItems = $shop ? $shop->inventoryItems()->orderBy('name')->get() : collect();
    $inventoryById = $inventoryItems->keyBy('id');
    $standards = App\Models\RushIdPhotoConfig::standardIdSizes();
    $pricingService = app(App\Services\RushIdPhotoPricingService::class);

    $boq4r = $this->liveSheetBoqEstimate('4R', $inventoryById);
    $boq5r = $this->liveSheetBoqEstimate('5R', $inventoryById);
    $boqA4 = $this->liveSheetBoqEstimate('A4', $inventoryById);

    $chipToneClasses = [
        'blue' => 'bg-blue-50 text-blue-800 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800',
        'emerald' => 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
        'violet' => 'bg-violet-50 text-violet-800 border-violet-200 dark:bg-violet-950/60 dark:text-violet-300 dark:border-violet-800',
        'sky' => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800',
    ];

    $marginBadgeClass = static function (float $marginPct): string {
        if ($marginPct >= 40.0) {
            return 'pq-badge-success';
        }
        if ($marginPct >= 15.0) {
            return 'pq-badge-warning';
        }

        return 'pq-badge-danger';
    };

    $marginHealthLabel = static function (float $marginPct): string {
        if ($marginPct >= 40.0) {
            return 'Healthy Margin';
        }
        if ($marginPct >= 15.0) {
            return 'Tight Margin';
        }

        return 'Low Margin';
    };

    $selectedIndex = isset($id_packages[$selected_package_index]) ? $selected_package_index : 0;
    $selectedPkg = $id_packages[$selectedIndex] ?? null;

    $selectedSlots = $selectedPkg ? [
        '2x2' => (int) ($selectedPkg['slot_2x2'] ?? 0),
        '1x1' => (int) ($selectedPkg['slot_1x1'] ?? 0),
        'passport_35x45' => (int) ($selectedPkg['slot_passport'] ?? 0),
        '1.5x1.5' => (int) ($selectedPkg['slot_1_5x1_5'] ?? 0),
    ] : [];

    $selectedSheetSize = $selectedPkg ? strtoupper((string) ($selectedPkg['sheet_size'] ?? '4R')) : '4R';
    $selectedSheetsNeeded = $selectedPkg ? max(1, $pricingService->computeSheetsNeededForSlots($selectedSlots, $selectedSheetSize)) : 1;
    $selectedSheetBoq = $selectedSheetSize === 'A4' ? $boqA4 : $boq4r;
    $selectedAutoCost = round($selectedSheetBoq['cost'] * $selectedSheetsNeeded, 2);
    $selectedEffectiveCost = ($selectedPkg && (bool) ($selectedPkg['cost_override'] ?? false))
        ? round((float) ($selectedPkg['cost'] ?? 0.0), 2)
        : $selectedAutoCost;
    $selectedPrice = $selectedPkg ? round((float) ($selectedPkg['price'] ?? 0.0), 2) : 0.0;
    $selectedProfit = round($selectedPrice - $selectedEffectiveCost, 2);
    $selectedMarginPct = $selectedPrice > 0.0 ? round(($selectedProfit / $selectedPrice) * 100.0, 1) : 0.0;

    // Sample 4R photo print price for live bulk discount example preview
    $sample4rPrice = 15.00;
    foreach ($photo_sizes as $ps) {
        if ($ps['key'] === 'size_4r') {
            $sample4rPrice = max(1.0, (float) $ps['price']);
            break;
        }
    }
@endphp

<div class="pq-page flex flex-col">
    <x-workspace-header
        title="Rush ID & Photo Printing"
        subtitle="Manage PH ID packages, gang-sheet layouts, photo print rates, and 3-part BOQ costing."
        icon="camera"
        icon-classes="border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        {{-- Global Online & POS Service Toggle Switch --}}
        <button
            type="button"
            role="switch"
            aria-checked="{{ $is_active ? 'true' : 'false' }}"
            wire:click="toggleServiceActive"
            class="inline-flex items-center gap-2.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer {{ $is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100/80 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300' : 'border-slate-300 bg-slate-100 text-slate-700 hover:bg-slate-200/80 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300' }}"
        >
            <span class="size-2 rounded-full {{ $is_active ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
            <span>{{ $is_active ? 'Online & POS: Live' : 'Online & POS: Paused' }}</span>
            <span class="relative inline-flex h-4 w-7 shrink-0 items-center rounded-full transition-colors {{ $is_active ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-600' }}">
                <span class="inline-block size-3 rounded-full bg-white shadow-xs transition-transform {{ $is_active ? 'translate-x-3.5' : 'translate-x-0.5' }}"></span>
            </span>
        </button>

        <a
            href="{{ route('owner.rush-id-studio') }}"
            wire:navigate
            class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:border-blue-600 hover:text-blue-700 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:border-blue-500 text-xs font-semibold transition-colors inline-flex items-center gap-1.5"
        >
            <flux:icon name="viewfinder-circle" class="size-4" />
            <span>Open Counter Studio</span>
            <flux:icon name="arrow-top-right-on-square" class="size-3.5 opacity-60" />
        </a>
    </x-workspace-header>

    {{-- Clean Flat Tab Bar (No Step Numbers) --}}
    <div class="border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
        <div class="w-full max-w-7xl mx-auto px-4 sm:px-8 flex items-center gap-1 overflow-x-auto">
            @foreach ([
                'packages' => ['label' => 'ID Packages', 'icon' => 'identification'],
                'photos' => ['label' => 'Print Sizes & Bulk', 'icon' => 'photo'],
                'boq' => ['label' => 'Photo Paper & BOQ', 'icon' => 'cube'],
                'studio' => ['label' => 'Studio Edits & DPI', 'icon' => 'adjustments-horizontal'],
            ] as $tabKey => $tabMeta)
                <button
                    type="button"
                    wire:click="$set('active_tab', '{{ $tabKey }}')"
                    class="relative px-3.5 py-3 text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer border-b-2 {{ $active_tab === $tabKey ? 'border-blue-600 text-blue-700 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300 dark:text-slate-400 dark:hover:text-slate-200' }}"
                >
                    <flux:icon name="{{ $tabMeta['icon'] }}" class="size-4" />
                    <span>{{ $tabMeta['label'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6 flex-1 {{ $this->isDirty ? 'pb-28' : 'pb-10' }}">

        {{-- TAB 1: ID PACKAGES (MASTER-DETAIL SPLIT VIEW) --}}
        @if ($active_tab === 'packages')
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {{-- LEFT PANE: SCANNABLE PACKAGE MENU + CUSTOM MIX STRIP --}}
                <div
                    class="lg:col-span-6 space-y-4 min-w-0"
                    x-data="{ dragFromIndex: null, dragOverIndex: null }"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Packages</h2>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold tabular-nums bg-slate-200/80 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ count($id_packages) }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                wire:click="resetPackagesToPhDefaults"
                                class="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-200/70 dark:text-slate-400 dark:hover:text-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Reset Defaults
                            </button>
                            <button
                                type="button"
                                wire:click="addIdPackage"
                                class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300 dark:hover:bg-blue-900/60 text-xs font-semibold inline-flex items-center gap-1 transition-colors cursor-pointer"
                            >
                                <flux:icon name="plus" class="size-3.5" />
                                <span>New Package</span>
                            </button>
                        </div>
                    </div>

                    {{-- Flat Border-Divided Package List --}}
                    <div class="pq-card overflow-hidden divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($id_packages as $idx => $pkg)
                            @php
                                $rowSlots = [
                                    '2x2' => (int) ($pkg['slot_2x2'] ?? 0),
                                    '1x1' => (int) ($pkg['slot_1x1'] ?? 0),
                                    'passport_35x45' => (int) ($pkg['slot_passport'] ?? 0),
                                    '1.5x1.5' => (int) ($pkg['slot_1_5x1_5'] ?? 0),
                                ];
                                $rowChips = App\Models\RushIdPhotoConfig::slotChips($rowSlots);
                                $rowSheet = strtoupper((string) ($pkg['sheet_size'] ?? '4R'));
                                $rowSheetsNeeded = max(1, $pricingService->computeSheetsNeededForSlots($rowSlots, $rowSheet));
                                $rowAutoCost = round(($rowSheet === 'A4' ? $boqA4['cost'] : $boq4r['cost']) * $rowSheetsNeeded, 2);
                                $rowCost = (bool) ($pkg['cost_override'] ?? false) ? round((float) ($pkg['cost'] ?? 0.0), 2) : $rowAutoCost;
                                $rowPrice = round((float) ($pkg['price'] ?? 0.0), 2);
                                $rowProfit = round($rowPrice - $rowCost, 2);
                                $rowMarginPct = $rowPrice > 0.0 ? round(($rowProfit / $rowPrice) * 100.0, 0) : 0.0;
                                $isSelected = $idx === $selectedIndex;
                                $isRowActive = (bool) ($pkg['is_active'] ?? true);
                            @endphp
                            <div
                                wire:key="pkg-list-{{ $pkg['key'] }}-{{ $idx }}"
                                draggable="true"
                                x-on:dragstart="dragFromIndex = {{ $idx }}; $event.dataTransfer.effectAllowed = 'move'"
                                x-on:dragover.prevent="dragOverIndex = {{ $idx }}"
                                x-on:dragleave="if (dragOverIndex === {{ $idx }}) dragOverIndex = null"
                                x-on:drop.prevent="if (dragFromIndex !== null && dragFromIndex !== {{ $idx }}) { $wire.reorderIdPackage(dragFromIndex, {{ $idx }}); } dragFromIndex = null; dragOverIndex = null;"
                                x-on:dragend="dragFromIndex = null; dragOverIndex = null"
                                wire:click="selectPackage({{ $idx }})"
                                :class="{ 'ring-2 ring-inset ring-blue-500': dragOverIndex === {{ $idx }} && dragFromIndex !== {{ $idx }} }"
                                class="group flex items-start gap-2.5 px-3.5 py-3 transition-colors cursor-pointer {{ $isSelected ? 'bg-blue-50/70 dark:bg-blue-950/35 ring-1 ring-inset ring-blue-500/40' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }} {{ $isRowActive ? '' : 'opacity-60' }}"
                            >
                                {{-- Accessible Reorder Controls + Drag Grip --}}
                                <div class="flex flex-col items-center gap-0.5 pt-0.5 shrink-0" x-on:click.stop>
                                    <button
                                        type="button"
                                        wire:click="moveIdPackage({{ $idx }}, -1)"
                                        @disabled($idx === 0)
                                        title="Move up"
                                        aria-label="Move {{ $pkg['name'] }} up"
                                        class="p-0.5 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 dark:hover:text-slate-200 dark:hover:bg-slate-700 disabled:opacity-25 disabled:pointer-events-none cursor-pointer"
                                    >
                                        <flux:icon name="chevron-up" class="size-3.5" />
                                    </button>
                                    <span class="cursor-grab active:cursor-grabbing text-slate-300 group-hover:text-slate-500 dark:text-slate-600 dark:group-hover:text-slate-400" title="Drag to reorder">
                                        <flux:icon name="bars-2" class="size-3.5" />
                                    </span>
                                    <button
                                        type="button"
                                        wire:click="moveIdPackage({{ $idx }}, 1)"
                                        @disabled($idx === count($id_packages) - 1)
                                        title="Move down"
                                        aria-label="Move {{ $pkg['name'] }} down"
                                        class="p-0.5 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 dark:hover:text-slate-200 dark:hover:bg-slate-700 disabled:opacity-25 disabled:pointer-events-none cursor-pointer"
                                    >
                                        <flux:icon name="chevron-down" class="size-3.5" />
                                    </button>
                                </div>

                                {{-- Row Main Info --}}
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 truncate">
                                                {{ $pkg['name'] }}
                                            </p>
                                            @if (trim((string) ($pkg['subtitle'] ?? '')) !== '')
                                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $pkg['subtitle'] }}</p>
                                            @endif
                                        </div>
                                        <div class="flex items-center gap-2.5 shrink-0">
                                            <span class="text-sm font-extrabold tabular-nums text-slate-900 dark:text-white">₱{{ number_format($rowPrice, 2) }}</span>
                                            <button
                                                type="button"
                                                role="switch"
                                                aria-checked="{{ $isRowActive ? 'true' : 'false' }}"
                                                aria-label="Toggle {{ $pkg['name'] }}"
                                                wire:click.stop="togglePackageActive({{ $idx }})"
                                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors cursor-pointer {{ $isRowActive ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-700' }}"
                                            >
                                                <span class="inline-block size-3.5 rounded-full bg-white shadow-xs transition-transform {{ $isRowActive ? 'translate-x-4.5' : 'translate-x-1' }}"></span>
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Auto-Generated Cut Chips + Sheet Size + Margin Pill --}}
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <div class="flex flex-wrap items-center gap-1">
                                            @foreach ($rowChips as $chip)
                                                <span class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-[10px] font-bold tabular-nums {{ $chipToneClasses[$chip['tone']] ?? $chipToneClasses['blue'] }}">
                                                    {{ $chip['label'] }}
                                                </span>
                                            @endforeach
                                            @if ($rowChips === [])
                                                <span class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">No cuts set</span>
                                            @endif
                                            <span class="inline-flex items-center rounded-md border border-slate-200 bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                                                {{ $rowSheet }}
                                            </span>
                                            @if ($rowSheetsNeeded > 1)
                                                <span class="inline-flex items-center rounded-md border border-rose-200 bg-rose-50 px-1.5 py-0.5 text-[10px] font-bold tabular-nums text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300">
                                                    {{ $rowSheetsNeeded }} sheets
                                                </span>
                                            @endif
                                        </div>

                                        <span class="{{ $marginBadgeClass($rowMarginPct) }} tabular-nums text-[10px] px-1.5 py-0.5">
                                            {{ $rowProfit >= 0 ? '+₱' : '-₱' }}{{ number_format(abs($rowProfit), 0) }} &middot; {{ number_format($rowMarginPct, 0) }}%
                                        </span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Compact Custom Mix Strip --}}
                    <div class="pq-card p-4 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Custom Mix Gang Sheets</h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Let walk-in and online customers pick any custom count of 1x1, 2x2 &amp; Passport cuts.</p>
                            </div>
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $allow_custom_mix ? 'true' : 'false' }}"
                                aria-label="Allow custom mix gang sheets"
                                wire:click="toggleCustomMix"
                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors cursor-pointer {{ $allow_custom_mix ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-700' }}"
                            >
                                <span class="inline-block size-3.5 rounded-full bg-white shadow-xs transition-transform {{ $allow_custom_mix ? 'translate-x-4.5' : 'translate-x-1' }}"></span>
                            </button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 {{ $allow_custom_mix ? '' : 'opacity-50 pointer-events-none' }}">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">4R Sheet Base Rate</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">₱</span>
                                    <input
                                        type="number"
                                        step="0.50"
                                        min="1"
                                        wire:model.live.debounce.250ms="custom_mix_base_4r_price"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-1.5 text-right text-xs font-bold tabular-nums text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                                <p class="mt-1 text-[10px] text-slate-500 tabular-nums">BOQ cost: ₱{{ number_format($boq4r['cost'], 2) }}/sheet</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">A4 Sheet Base Rate</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">₱</span>
                                    <input
                                        type="number"
                                        step="0.50"
                                        min="1"
                                        wire:model.live.debounce.250ms="custom_mix_base_a4_price"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-1.5 text-right text-xs font-bold tabular-nums text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                                <p class="mt-1 text-[10px] text-slate-500 tabular-nums">BOQ cost: ₱{{ number_format($boqA4['cost'], 2) }}/sheet</p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- RIGHT PANE: STICKY FOCUSED PACKAGE EDITOR WITH LIVE SVG GANG-SHEET VISUALIZER --}}
                @if ($selectedPkg !== null)
                    <div
                        wire:key="pkg-editor-{{ $selectedIndex }}-{{ $selectedPkg['key'] }}"
                        class="lg:col-span-6 pq-card p-5 space-y-5 lg:sticky lg:top-20 min-w-0"
                    >
                        {{-- Editor Header + Overflow Menu --}}
                        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <h2 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white truncate">
                                        {{ $selectedPkg['name'] ?: 'Untitled Package' }}
                                    </h2>
                                    <span class="{{ (bool) $selectedPkg['is_active'] ? 'pq-badge-success' : 'pq-badge-neutral' }} shrink-0 text-[10px]">
                                        {{ (bool) $selectedPkg['is_active'] ? 'Active' : 'Hidden' }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                    {{ App\Models\RushIdPhotoConfig::formatSlotsSummary($selectedSlots) }}
                                </p>
                            </div>

                            {{-- Safe ⋮ Overflow Menu (Escapes Container, Zero Accidental Trash Clicks) --}}
                            <div class="relative shrink-0" x-data="{ open: false }" x-on:click.away="open = false">
                                <button
                                    type="button"
                                    x-on:click="open = !open"
                                    aria-label="Package actions"
                                    class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                                >
                                    <flux:icon name="ellipsis-vertical" class="size-4" />
                                </button>
                                <div
                                    x-show="open"
                                    x-cloak
                                    x-transition.opacity.duration.150ms
                                    class="absolute right-0 mt-1.5 w-48 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-900 z-30"
                                >
                                    <button
                                        type="button"
                                        wire:click="duplicateIdPackage({{ $selectedIndex }})"
                                        x-on:click="open = false"
                                        class="w-full flex items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800 cursor-pointer"
                                    >
                                        <flux:icon name="document-duplicate" class="size-4 text-slate-400" />
                                        <span>Duplicate Package</span>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="requestDeletePackage({{ $selectedIndex }})"
                                        x-on:click="open = false"
                                        class="w-full flex items-center gap-2 rounded-lg px-2.5 py-2 text-left text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/50 cursor-pointer"
                                    >
                                        <flux:icon name="trash" class="size-4" />
                                        <span>Delete Package</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- Inline Safe Delete Confirmation --}}
                        @if ($confirm_delete_index === $selectedIndex)
                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 dark:border-rose-800 dark:bg-rose-950/50">
                                <span class="text-xs font-semibold text-rose-800 dark:text-rose-200">Delete "{{ $selectedPkg['name'] }}" from this shop?</span>
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="cancelDeletePackage" class="px-2.5 py-1 rounded-lg bg-white border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-300 cursor-pointer">Cancel</button>
                                    <button type="button" wire:click="removeIdPackage({{ $selectedIndex }})" class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-xs font-semibold text-white cursor-pointer">Confirm Delete</button>
                                </div>
                            </div>
                        @endif

                        {{-- LIVE PROPORTIONAL SVG GANG-SHEET VISUALIZER + UTILIZATION + OVERFLOW WARNING --}}
                        <div
                            wire:key="svg-vis-{{ $selectedIndex }}-{{ $selectedSheetSize }}-{{ $selectedSlots['2x2'] }}-{{ $selectedSlots['1x1'] }}-{{ $selectedSlots['passport_35x45'] }}-{{ $selectedSlots['1.5x1.5'] }}"
                            class="rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-950/60 p-4"
                            x-data="{
                                studioReady: Boolean(window.PressQueueRushIdStudio),
                                slots: @js($selectedSlots),
                                sheetSize: @js($selectedSheetSize),
                                init() {
                                    if (!this.studioReady) {
                                        window.addEventListener('pq-rush-id-ready', () => { this.studioReady = true; }, { once: true });
                                    }
                                },
                                get layout() {
                                    const _ready = this.studioReady;
                                    const studio = window.PressQueueRushIdStudio;
                                    if (!_ready || !studio || !studio.computeSheetUtilization) {
                                        return {
                                            spec: { key: this.sheetSize, wIn: this.sheetSize === 'A4' ? 8.27 : 4.0, hIn: this.sheetSize === 'A4' ? 11.69 : 6.0, marginIn: this.sheetSize === 'A4' ? 0.15 : 0 },
                                            firstSheet: [],
                                            sheetsCount: 1,
                                            totalPlaced: 0,
                                            utilizationPct: 0,
                                            overflowPieces: 0,
                                            extra1x1Capacity: 0,
                                        };
                                    }
                                    return studio.computeSheetUtilization(this.slots, this.sheetSize);
                                },
                                blockFill(key) {
                                    if (key === '2x2') return '#dbeafe';
                                    if (key === '1x1') return '#d1fae5';
                                    if (key === 'passport_35x45') return '#ede9fe';
                                    return '#e0f2fe';
                                },
                                blockStroke(key) {
                                    if (key === '2x2') return '#2563eb';
                                    if (key === '1x1') return '#059669';
                                    if (key === 'passport_35x45') return '#7c3aed';
                                    return '#0284c7';
                                },
                                blockText(key) {
                                    if (key === '2x2') return '2×2';
                                    if (key === '1x1') return '1×1';
                                    if (key === 'passport_35x45') return 'Pass';
                                    return '1.5';
                                },
                                blockTextColor(key) {
                                    if (key === '2x2') return '#1e40af';
                                    if (key === '1x1') return '#065f46';
                                    if (key === 'passport_35x45') return '#5b21b6';
                                    return '#075985';
                                },
                                get svgMarkup() {
                                    const l = this.layout;
                                    const spec = l.spec;
                                    const isA4 = this.sheetSize === 'A4';
                                    const cls = isA4 ? 'w-[126px] h-[178px]' : 'w-[118px] h-[177px]';
                                    const fontSize = isA4 ? 0.44 : 0.34;
                                    let inner = '';

                                    if (spec.marginIn > 0) {
                                        const mw = (spec.wIn - spec.marginIn * 2).toFixed(3);
                                        const mh = (spec.hIn - spec.marginIn * 2).toFixed(3);
                                        inner += `<rect x=&quot;${spec.marginIn}&quot; y=&quot;${spec.marginIn}&quot; width=&quot;${mw}&quot; height=&quot;${mh}&quot; fill=&quot;none&quot; stroke=&quot;#cbd5e1&quot; stroke-width=&quot;0.04&quot; stroke-dasharray=&quot;0.14 0.12&quot; />`;
                                    }

                                    if (l.totalPlaced === 0) {
                                        const cx = (spec.wIn / 2).toFixed(3);
                                        const cy = (spec.hIn / 2).toFixed(3);
                                        const emptyFs = isA4 ? 0.52 : 0.36;
                                        inner += `<text x=&quot;${cx}&quot; y=&quot;${cy}&quot; text-anchor=&quot;middle&quot; fill=&quot;#94a3b8&quot; font-size=&quot;${emptyFs}&quot; font-weight=&quot;600&quot;>Add cuts</text>`;
                                    } else {
                                        for (const rect of l.firstSheet) {
                                            const x = (rect.xIn + 0.03).toFixed(3);
                                            const y = (rect.yIn + 0.03).toFixed(3);
                                            const w = Math.max(0.1, rect.wIn - 0.06).toFixed(3);
                                            const h = Math.max(0.1, rect.hIn - 0.06).toFixed(3);
                                            const tx = (rect.xIn + rect.wIn / 2).toFixed(3);
                                            const ty = (rect.yIn + rect.hIn / 2 + fontSize * 0.34).toFixed(3);
                                            inner += `<rect x=&quot;${x}&quot; y=&quot;${y}&quot; width=&quot;${w}&quot; height=&quot;${h}&quot; rx=&quot;0.06&quot; fill=&quot;${this.blockFill(rect.key)}&quot; stroke=&quot;${this.blockStroke(rect.key)}&quot; stroke-width=&quot;0.05&quot; />`;
                                            inner += `<text x=&quot;${tx}&quot; y=&quot;${ty}&quot; text-anchor=&quot;middle&quot; fill=&quot;${this.blockTextColor(rect.key)}&quot; font-size=&quot;${fontSize}&quot; font-weight=&quot;700&quot; font-family=&quot;Instrument Sans, ui-sans-serif, sans-serif&quot;>${this.blockText(rect.key)}</text>`;
                                        }
                                    }

                                    return `<svg viewBox=&quot;0 0 ${spec.wIn} ${spec.hIn}&quot; class=&quot;bg-white shadow-xs rounded-[2px] block ${cls}&quot; role=&quot;img&quot; aria-label=&quot;Live proportional gang-sheet layout diagram&quot;>${inner}</svg>`;
                                }
                            }"
                        >
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center">
                                {{-- Exact Geometric SVG Sheet Diagram --}}
                                <div class="sm:col-span-5 flex flex-col items-center justify-center">
                                    <div class="p-2 rounded-lg bg-slate-200/80 dark:bg-slate-900 border border-slate-300 dark:border-slate-700" x-html="svgMarkup"></div>
                                    <p class="mt-1.5 text-[10px] font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                                        <span x-text="sheetSize === 'A4' ? 'A4 (8.27×11.69&quot;)' : '4R (4×6&quot;)'"></span>
                                        &middot;
                                        <span x-text="layout.totalPlaced + ' pcs total'"></span>
                                    </p>
                                </div>

                                {{-- Sheet Size Toggle + Utilization Bar + Overflow Warning --}}
                                <div class="sm:col-span-7 space-y-3">
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1.5">Print Sheet</label>
                                        <div class="grid grid-cols-2 gap-1.5 p-1 rounded-lg bg-slate-200/70 dark:bg-slate-800">
                                            <button
                                                type="button"
                                                wire:click="setPackageSheetSize({{ $selectedIndex }}, '4R')"
                                                class="py-1.5 px-2.5 rounded-md text-xs font-bold transition-colors cursor-pointer {{ $selectedSheetSize === '4R' ? 'bg-white text-blue-700 shadow-xs dark:bg-slate-900 dark:text-blue-400' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200' }}"
                                            >
                                                4R (4&times;6")
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="setPackageSheetSize({{ $selectedIndex }}, 'A4')"
                                                class="py-1.5 px-2.5 rounded-md text-xs font-bold transition-colors cursor-pointer {{ $selectedSheetSize === 'A4' ? 'bg-white text-blue-700 shadow-xs dark:bg-slate-900 dark:text-blue-400' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-200' }}"
                                            >
                                                A4 (8.27&times;11.7")
                                            </button>
                                        </div>
                                    </div>

                                    {{-- Sheet Utilization Meter --}}
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between text-xs tabular-nums">
                                            <span class="font-semibold text-slate-600 dark:text-slate-400">Sheet Utilization</span>
                                            <span
                                                class="font-extrabold"
                                                :class="layout.sheetsCount > 1 ? 'text-rose-600 dark:text-rose-400' : (layout.utilizationPct >= 75 ? 'text-emerald-700 dark:text-emerald-400' : 'text-blue-700 dark:text-blue-400')"
                                                x-text="layout.sheetsCount > 1 ? `Overflow (${layout.sheetsCount} sheets)` : `${layout.utilizationPct}% full`"
                                            ></span>
                                        </div>
                                        <div class="h-2 w-full rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                                            <div
                                                class="h-full rounded-full transition-all duration-200"
                                                :class="layout.sheetsCount > 1 ? 'bg-rose-600' : (layout.utilizationPct >= 75 ? 'bg-emerald-600' : 'bg-blue-600')"
                                                :style="`width: ${layout.sheetsCount > 1 ? 100 : layout.utilizationPct}%`"
                                            ></div>
                                        </div>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-400 tabular-nums" x-show="layout.sheetsCount === 1">
                                            <template x-if="layout.totalPlaced === 0">
                                                <span>Add at least one ID cut below.</span>
                                            </template>
                                            <template x-if="layout.totalPlaced > 0 && layout.extra1x1Capacity > 0">
                                                <span x-text="`Fits on 1× ${sheetSize} — room for ${layout.extra1x1Capacity} more 1×1s`"></span>
                                            </template>
                                            <template x-if="layout.totalPlaced > 0 && layout.extra1x1Capacity === 0">
                                                <span x-text="`Optimal fit on 1× ${sheetSize} sheet`"></span>
                                            </template>
                                        </p>
                                    </div>

                                    {{-- Hard Red Overflow Warning Banner with 1-Click Switch to A4 --}}
                                    <div
                                        x-show="layout.sheetsCount > 1"
                                        x-cloak
                                        class="rounded-lg border border-rose-300 bg-rose-50 px-3 py-2.5 text-xs text-rose-800 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200 space-y-2"
                                    >
                                        <div class="flex items-start gap-2">
                                            <flux:icon name="exclamation-triangle" class="size-4 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                                            <p class="font-semibold leading-snug tabular-nums">
                                                Exceeds 1&times; <span x-text="sheetSize"></span> sheet (<span x-text="layout.overflowPieces"></span> pcs spill onto sheet 2 — BOQ consumes <span x-text="layout.sheetsCount"></span> sheets).
                                            </p>
                                        </div>
                                        @if ($selectedSheetSize === '4R')
                                            <button
                                                type="button"
                                                wire:click="setPackageSheetSize({{ $selectedIndex }}, 'A4')"
                                                class="w-full py-1.5 px-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition-colors cursor-pointer"
                                            >
                                                Switch to A4 Sheet
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- TACTILE CUT MIX STEPPERS (WITH ZERO-STATE DIMMING) --}}
                        <div class="space-y-2">
                            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Cut Mix</h3>
                            <div class="divide-y divide-slate-200 dark:divide-slate-800 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900">
                                @foreach ([
                                    ['field' => 'slot_2x2', 'label' => '2×2 in', 'hint' => 'US Visa / PRC / Resume', 'dot' => 'bg-blue-600', 'quick' => [2, 4]],
                                    ['field' => 'slot_1x1', 'label' => '1×1 in', 'hint' => 'School / Local IDs', 'dot' => 'bg-emerald-600', 'quick' => [2, 4]],
                                    ['field' => 'slot_passport', 'label' => 'Passport (35×45mm)', 'hint' => 'DFA / ICAO / Schengen', 'dot' => 'bg-violet-600', 'quick' => [2, 4]],
                                    ['field' => 'slot_1_5x1_5', 'label' => '1.5×1.5 in', 'hint' => 'Company / Secondary', 'dot' => 'bg-sky-600', 'quick' => [2, 4]],
                                ] as $slotMeta)
                                    @php
                                        $qty = (int) ($selectedPkg[$slotMeta['field']] ?? 0);
                                    @endphp
                                    <div class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 transition-opacity {{ $qty === 0 ? 'opacity-55 hover:opacity-100' : '' }}">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <span class="size-2.5 rounded-full shrink-0 {{ $slotMeta['dot'] }}"></span>
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ $slotMeta['label'] }}</p>
                                                <p class="text-[10px] text-slate-500 dark:text-slate-400">{{ $slotMeta['hint'] }}</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1.5">
                                            <div class="inline-flex items-center rounded-lg border border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-950">
                                                <button
                                                    type="button"
                                                    wire:click="adjustPackageSlot({{ $selectedIndex }}, '{{ $slotMeta['field'] }}', -1)"
                                                    @disabled($qty <= 0)
                                                    aria-label="Decrease {{ $slotMeta['label'] }}"
                                                    class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200/80 dark:text-slate-200 dark:hover:bg-slate-800 rounded-l-lg disabled:opacity-30 cursor-pointer"
                                                >&minus;</button>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max="60"
                                                    wire:model.live.debounce.250ms="id_packages.{{ $selectedIndex }}.{{ $slotMeta['field'] }}"
                                                    aria-label="{{ $slotMeta['label'] }} quantity"
                                                    class="w-11 border-x border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 py-1 text-center text-xs font-extrabold tabular-nums text-slate-900 dark:text-white focus:outline-none"
                                                />
                                                <button
                                                    type="button"
                                                    wire:click="adjustPackageSlot({{ $selectedIndex }}, '{{ $slotMeta['field'] }}', 1)"
                                                    aria-label="Increase {{ $slotMeta['label'] }}"
                                                    class="px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200/80 dark:text-slate-200 dark:hover:bg-slate-800 rounded-r-lg cursor-pointer"
                                                >+</button>
                                            </div>

                                            @foreach ($slotMeta['quick'] as $inc)
                                                <button
                                                    type="button"
                                                    wire:click="adjustPackageSlot({{ $selectedIndex }}, '{{ $slotMeta['field'] }}', {{ $inc }})"
                                                    class="px-2 py-1 rounded-md border border-slate-200 bg-white hover:border-blue-500 hover:text-blue-700 text-[11px] font-bold tabular-nums text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 transition-colors cursor-pointer"
                                                >+{{ $inc }}</button>
                                            @endforeach

                                            @if ($qty > 0)
                                                <button
                                                    type="button"
                                                    wire:click="clearPackageSlot({{ $selectedIndex }}, '{{ $slotMeta['field'] }}')"
                                                    title="Reset to 0"
                                                    aria-label="Reset {{ $slotMeta['label'] }} to zero"
                                                    class="p-1 rounded-md text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer"
                                                >
                                                    <flux:icon name="x-mark" class="size-3.5" />
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- IDENTITY & PRICING (AUTO BOQ COSTING + MARGIN HEALTH STRIP) --}}
                        <div class="space-y-4 pt-1">
                            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Identity &amp; Pricing</h3>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Package Name</label>
                                    <input
                                        type="text"
                                        wire:model.live.debounce.250ms="id_packages.{{ $selectedIndex }}.name"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Use-Case Tag <span class="font-normal text-slate-400">(optional)</span></label>
                                    <input
                                        type="text"
                                        wire:model.live.debounce.250ms="id_packages.{{ $selectedIndex }}.subtitle"
                                        placeholder="e.g., Best Seller / US Visa / PRC"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                    />
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Retail Price</label>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">₱</span>
                                        <input
                                            type="number"
                                            step="0.50"
                                            min="1"
                                            wire:model.live.debounce.250ms="id_packages.{{ $selectedIndex }}.price"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-2 text-right text-sm font-extrabold tabular-nums text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="text-[11px] font-semibold text-slate-600 dark:text-slate-400">Material Cost (BOQ)</label>
                                        @if ((bool) ($selectedPkg['cost_override'] ?? false))
                                            <button
                                                type="button"
                                                wire:click="resetPackageCostToBoq({{ $selectedIndex }})"
                                                class="text-[11px] font-semibold text-blue-600 hover:underline dark:text-blue-400 cursor-pointer"
                                            >
                                                Use BOQ (₱{{ number_format($selectedAutoCost, 2) }})
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="enablePackageCostOverride({{ $selectedIndex }}, {{ $selectedAutoCost }})"
                                                class="inline-flex items-center gap-1 text-[11px] font-semibold text-slate-600 hover:text-blue-700 dark:text-slate-400 dark:hover:text-blue-400 cursor-pointer"
                                            >
                                                <flux:icon name="pencil" class="size-3" />
                                                <span>Override</span>
                                            </button>
                                        @endif
                                    </div>

                                    @if ((bool) ($selectedPkg['cost_override'] ?? false))
                                        <div class="relative">
                                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">₱</span>
                                            <input
                                                type="number"
                                                step="0.50"
                                                min="0"
                                                wire:model.live.debounce.250ms="id_packages.{{ $selectedIndex }}.cost"
                                                class="w-full rounded-lg border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-2 text-right text-sm font-bold tabular-nums text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                            />
                                        </div>
                                        <p class="mt-1 text-[10px] text-amber-700 dark:text-amber-400">Manual cost override active (BOQ auto: ₱{{ number_format($selectedAutoCost, 2) }}).</p>
                                    @else
                                        <div class="flex items-center justify-between rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 px-3 py-2">
                                            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                                {{ $selectedSheetBoq['is_from_inventory'] ? 'Auto from BOQ' : 'PH Default Est.' }}
                                            </span>
                                            <span class="text-sm font-extrabold tabular-nums text-slate-900 dark:text-white">
                                                ₱{{ number_format($selectedAutoCost, 2) }}
                                            </span>
                                        </div>
                                        <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400 truncate" title="{{ $selectedSheetBoq['breakdown'] }}">
                                            {{ $selectedSheetsNeeded > 1 ? "{$selectedSheetsNeeded} sheets × " : '' }}{{ $selectedSheetBoq['breakdown'] }}
                                        </p>
                                    @endif
                                </div>
                            </div>

                            {{-- Live Margin Health Strip --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-950/60 px-3.5 py-2.5">
                                <div class="text-xs tabular-nums">
                                    <span class="text-slate-500 dark:text-slate-400">Net Profit:</span>
                                    <span class="ml-1 font-extrabold {{ $selectedProfit >= 0 ? 'text-slate-900 dark:text-white' : 'text-rose-600 dark:text-rose-400' }}">
                                        {{ $selectedProfit >= 0 ? '+₱' : '-₱' }}{{ number_format(abs($selectedProfit), 2) }}
                                    </span>
                                    <span class="ml-1 font-semibold text-slate-500 dark:text-slate-400">({{ number_format($selectedMarginPct, 1) }}%)</span>
                                </div>
                                <span class="{{ $marginBadgeClass($selectedMarginPct) }} text-[11px]">
                                    {{ $marginHealthLabel($selectedMarginPct) }}
                                </span>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        @endif

        {{-- TAB 2: PRINT SIZES & BULK --}}
        @if ($active_tab === 'photos')
            <div class="pq-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">Standard Photo Print Sizes (2R Wallet to A4)</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Multi-up imposition (e.g., 2 Wallet photos per 4R sheet, 4 Polaroids per A4 sheet) divides per-sheet BOQ cost automatically.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="py-2.5 pl-6 pr-3">Photo Size</th>
                                <th class="py-2.5 px-2">Print Sheet</th>
                                <th class="py-2.5 px-2">Units / Sheet</th>
                                <th class="py-2.5 px-2 text-right">Retail / pc</th>
                                <th class="py-2.5 px-2 text-right">BOQ Cost / pc</th>
                                <th class="py-2.5 px-2 text-right">Margin</th>
                                <th class="py-2.5 pl-2 pr-6 text-right">Active</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                            @foreach ($photo_sizes as $idx => $size)
                                @php
                                    $szSheet = strtoupper((string) ($size['sheet_size'] ?? '4R'));
                                    $szSheetBoq = match ($szSheet) {
                                        'A4' => $boqA4,
                                        '5R' => $boq5r,
                                        default => $boq4r,
                                    };
                                    $unitsPer = max(1, (int) ($size['units_per_sheet'] ?? 1));
                                    $unitBoqCost = round($szSheetBoq['cost'] / $unitsPer, 2);
                                    $szPrice = round((float) ($size['price'] ?? 0.0), 2);
                                    $szProfit = round($szPrice - $unitBoqCost, 2);
                                    $szMarginPct = $szPrice > 0.0 ? round(($szProfit / $szPrice) * 100.0, 0) : 0.0;
                                    $szActive = (bool) ($size['is_active'] ?? true);
                                @endphp
                                <tr wire:key="photo-size-{{ $idx }}" class="{{ $szActive ? '' : 'opacity-55' }}">
                                    <td class="py-2.5 pl-6 pr-3">
                                        <input
                                            type="text"
                                            wire:model.live.debounce.250ms="photo_sizes.{{ $idx }}.name"
                                            class="w-full min-w-[200px] rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500"
                                        />
                                    </td>
                                    <td class="py-2.5 px-2">
                                        <select
                                            wire:model.live="photo_sizes.{{ $idx }}.sheet_size"
                                            class="rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-bold text-slate-900 dark:text-white"
                                        >
                                            <option value="4R">4R</option>
                                            <option value="5R">5R</option>
                                            <option value="A4">A4</option>
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-2">
                                        <input
                                            type="number"
                                            min="1"
                                            max="16"
                                            wire:model.live.debounce.250ms="photo_sizes.{{ $idx }}.units_per_sheet"
                                            class="w-16 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 py-1.5 text-right text-xs font-bold tabular-nums text-slate-900 dark:text-white"
                                        />
                                    </td>
                                    <td class="py-2.5 px-2">
                                        <div class="relative w-28 ml-auto">
                                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5 text-xs font-bold text-slate-400">₱</span>
                                            <input
                                                type="number"
                                                step="0.50"
                                                min="1"
                                                wire:model.live.debounce.250ms="photo_sizes.{{ $idx }}.price"
                                                class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-6 pr-2.5 py-1.5 text-right text-xs font-extrabold tabular-nums text-slate-900 dark:text-white"
                                            />
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-2 text-right tabular-nums text-slate-600 dark:text-slate-300 font-semibold">
                                        ₱{{ number_format($unitBoqCost, 2) }}
                                        <span class="block text-[10px] text-slate-400 font-normal">{{ $unitsPer }}-up {{ $szSheet }}</span>
                                    </td>
                                    <td class="py-2.5 px-2 text-right">
                                        <span class="{{ $marginBadgeClass($szMarginPct) }} tabular-nums text-[10px] px-2 py-0.5">
                                            {{ $szProfit >= 0 ? '+₱' : '-₱' }}{{ number_format(abs($szProfit), 2) }} &middot; {{ number_format($szMarginPct, 0) }}%
                                        </span>
                                    </td>
                                    <td class="py-2.5 pl-2 pr-6 text-right">
                                        <button
                                            type="button"
                                            role="switch"
                                            aria-checked="{{ $szActive ? 'true' : 'false' }}"
                                            aria-label="Toggle {{ $size['name'] }}"
                                            wire:click="togglePhotoSizeActive({{ $idx }})"
                                            class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors cursor-pointer {{ $szActive ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-700' }}"
                                        >
                                            <span class="inline-block size-3.5 rounded-full bg-white shadow-xs transition-transform {{ $szActive ? 'translate-x-4.5' : 'translate-x-1' }}"></span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="p-6 border-t border-slate-200 dark:border-slate-800 grid grid-cols-1 lg:grid-cols-2 gap-6">
                    {{-- Bulk Tiers + Live Example Preview --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Bulk Photo Print Discount Tiers</h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Automatically applied to photo print orders hitting minimum quantities.</p>
                            </div>
                            <button
                                type="button"
                                wire:click="addBulkTier"
                                class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 hover:bg-blue-100 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300 text-xs font-semibold transition-colors cursor-pointer"
                            >+ Add Tier</button>
                        </div>

                        <div class="space-y-2">
                            @foreach ($bulk_tiers as $tIdx => $tier)
                                <div wire:key="bulk-tier-{{ $tIdx }}" class="flex items-end gap-2.5">
                                    <div class="flex-1">
                                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Min Prints (pcs)</label>
                                        <input
                                            type="number"
                                            min="2"
                                            wire:model.live.debounce.250ms="bulk_tiers.{{ $tIdx }}.min_qty"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-right text-xs font-bold tabular-nums"
                                        />
                                    </div>
                                    <div class="flex-1">
                                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Discount (%)</label>
                                        <input
                                            type="number"
                                            step="0.5"
                                            min="1"
                                            max="80"
                                            wire:model.live.debounce.250ms="bulk_tiers.{{ $tIdx }}.discount_percent"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-right text-xs font-bold tabular-nums"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="removeBulkTier({{ $tIdx }})"
                                        aria-label="Remove discount tier"
                                        class="p-2 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 cursor-pointer"
                                    >
                                        <flux:icon name="trash" class="size-4" />
                                    </button>
                                </div>
                            @endforeach
                        </div>

                        @if ($bulk_tiers !== [])
                            <div class="rounded-lg border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 px-3.5 py-2.5 space-y-1 text-xs">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Live Example (4R @ ₱{{ number_format($sample4rPrice, 2) }}/pc)</p>
                                @foreach ($bulk_tiers as $tier)
                                    @php
                                        $tQty = max(2, (int) ($tier['min_qty'] ?? 2));
                                        $tPct = max(0.0, min(80.0, (float) ($tier['discount_percent'] ?? 0)));
                                        $gross = $tQty * $sample4rPrice;
                                        $net = round($gross * (1 - $tPct / 100), 2);
                                    @endphp
                                    <p class="tabular-nums text-slate-700 dark:text-slate-300">
                                        <strong>{{ $tQty }}&times; 4R:</strong>
                                        <span class="line-through text-slate-400">₱{{ number_format($gross, 2) }}</span>
                                        &rarr;
                                        <span class="font-bold text-emerald-700 dark:text-emerald-400">₱{{ number_format($net, 2) }}</span>
                                        <span class="text-slate-500">({{ number_format($tPct, 0) }}% off)</span>
                                    </p>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- Online Minimum Order Policy --}}
                    <div class="space-y-3">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Online Minimum Order Policy</h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Avoid tiny single-photo online queues if your shop prefers minimum print batches.</p>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Minimum Photo Prints per Order (pcs)</label>
                            <input
                                type="number"
                                min="1"
                                max="100"
                                wire:model.live.debounce.250ms="min_photo_order_qty"
                                class="w-36 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-extrabold tabular-nums"
                            />
                            <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">Set to 1 for single prints, or 3–5 to enforce a minimum batch for online photo printing.</p>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- TAB 3: PHOTO PAPER & BOQ --}}
        @if ($active_tab === 'boq')
            <div class="pq-card overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">Photo Paper Finishes &amp; Atomic 3-Part BOQ</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Linked inventory SKUs reserve exact 4R/5R/A4 sheets, photo ink (ml), and pouches, and automatically compute package margins.</p>
                    </div>
                    <button
                        type="button"
                        role="switch"
                        aria-checked="{{ $auto_deduct_inventory ? 'true' : 'false' }}"
                        wire:click="toggleAutoDeduct"
                        class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 cursor-pointer"
                    >
                        <span>Auto-Reserve &amp; Deduct Stock</span>
                        <span class="relative inline-flex h-4 w-7 shrink-0 items-center rounded-full transition-colors {{ $auto_deduct_inventory ? 'bg-blue-600' : 'bg-slate-300 dark:bg-slate-600' }}">
                            <span class="inline-block size-3 rounded-full bg-white shadow-xs transition-transform {{ $auto_deduct_inventory ? 'translate-x-3.5' : 'translate-x-0.5' }}"></span>
                        </span>
                    </button>
                </div>

                {{-- Live Sheet Material Cost Readout Strip --}}
                <div class="px-6 py-3 bg-slate-50 dark:bg-slate-950/60 border-b border-slate-200 dark:border-slate-800 grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                    @foreach ([
                        ['label' => '4R Sheet Material Cost', 'boq' => $boq4r],
                        ['label' => '5R Sheet Material Cost', 'boq' => $boq5r],
                        ['label' => 'A4 Sheet Material Cost', 'boq' => $boqA4],
                    ] as $readout)
                        <div class="flex items-start justify-between gap-2 rounded-lg border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 py-2">
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ $readout['label'] }}</p>
                                <p class="text-[10px] text-slate-500 dark:text-slate-400 truncate mt-0.5" title="{{ $readout['boq']['breakdown'] }}">
                                    {{ $readout['boq']['breakdown'] }}
                                </p>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-sm font-extrabold tabular-nums text-slate-900 dark:text-white">₱{{ number_format($readout['boq']['cost'], 2) }}</p>
                                <span class="text-[10px] font-semibold {{ $readout['boq']['is_from_inventory'] ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-400' }}">
                                    {{ $readout['boq']['is_from_inventory'] ? 'From Inventory' : 'PH Default' }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Flat Border-Divided Finish Rows (Zero Nested Cards) --}}
                <div class="divide-y divide-slate-200 dark:divide-slate-800">
                    @foreach ($paper_finishes as $fIdx => $finish)
                        <div wire:key="finish-{{ $fIdx }}" class="p-6 space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
                                <div class="md:col-span-6">
                                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Paper Finish Name</label>
                                    <input
                                        type="text"
                                        wire:model.live.debounce.250ms="paper_finishes.{{ $fIdx }}.name"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-900 dark:text-white"
                                    />
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Weight (GSM)</label>
                                    <input
                                        type="number"
                                        min="120"
                                        max="400"
                                        wire:model.live.debounce.250ms="paper_finishes.{{ $fIdx }}.gsm"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-bold tabular-nums"
                                    />
                                </div>
                                <div class="md:col-span-3">
                                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Surcharge / Sheet</label>
                                    <div class="relative">
                                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">₱</span>
                                        <input
                                            type="number"
                                            step="0.50"
                                            min="0"
                                            wire:model.live.debounce.250ms="paper_finishes.{{ $fIdx }}.surcharge_per_sheet"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-2 text-right text-xs font-bold tabular-nums"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                @foreach ([
                                    ['key' => 'inventory_item_id_4r', 'label' => '4R Photo Paper SKU'],
                                    ['key' => 'inventory_item_id_5r', 'label' => '5R Photo Paper SKU'],
                                    ['key' => 'inventory_item_id_a4', 'label' => 'A4 Photo Paper SKU'],
                                ] as $skuField)
                                    @php
                                        $linkedId = is_numeric($finish[$skuField['key']] ?? null) ? (int) $finish[$skuField['key']] : null;
                                        $linkedItem = $linkedId !== null ? $inventoryById->get($linkedId) : null;
                                    @endphp
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="text-[11px] font-semibold text-slate-500">{{ $skuField['label'] }}</label>
                                            @if ($linkedItem)
                                                <span class="text-[10px] font-bold tabular-nums {{ $linkedItem->isOutOfStock() ? 'text-rose-600 dark:text-rose-400' : ($linkedItem->isLowStock() ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400') }}">
                                                    {{ number_format($linkedItem->availableQty(), 0) }} {{ $linkedItem->unit }} &middot; ₱{{ number_format((float) $linkedItem->unit_cost, 2) }}
                                                </span>
                                            @endif
                                        </div>
                                        <select
                                            wire:model.live="paper_finishes.{{ $fIdx }}.{{ $skuField['key'] }}"
                                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs text-slate-900 dark:text-white"
                                        >
                                            <option value="">— Not Linked —</option>
                                            @foreach ($inventoryItems as $inv)
                                                <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 0) }} {{ $inv->unit }} · ₱{{ number_format((float) $inv->unit_cost, 2) }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Ink & Packaging Pouch BOQ Mapping --}}
                <div class="p-6 border-t border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/40 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Photo Dye / Pigment Ink SKU</label>
                        <select wire:model.live="bom_ink_item_id" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                            <option value="">— Not Linked —</option>
                            @foreach ($inventoryItems as $inv)
                                <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 1) }} {{ $inv->unit }} · ₱{{ number_format((float) $inv->unit_cost, 2) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Ink ml per 4R / 5R Sheet</label>
                        <input
                            type="number"
                            step="0.05"
                            min="0"
                            wire:model.live.debounce.250ms="bom_ink_ml_per_4r_sheet"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-bold tabular-nums"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Ink ml per A4 Sheet</label>
                        <input
                            type="number"
                            step="0.05"
                            min="0"
                            wire:model.live.debounce.250ms="bom_ink_ml_per_a4_sheet"
                            class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-bold tabular-nums"
                        />
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">ID / Photo Packaging Pouch SKU</label>
                        <select wire:model.live="bom_pouch_item_id" class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                            <option value="">— Not Linked —</option>
                            @foreach ($inventoryItems as $inv)
                                <option value="{{ $inv->id }}">{{ $inv->name }} ({{ number_format((float) $inv->availableQty(), 0) }} {{ $inv->unit }} · ₱{{ number_format((float) $inv->unit_cost, 2) }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        @endif

        {{-- TAB 4: STUDIO EDITS & DPI --}}
        @if ($active_tab === 'studio')
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 pq-card p-6 space-y-5">
                    <div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">Studio Retouching, Add-Ons &amp; Quality Rules</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Set fees for staff retouching services and preflight quality thresholds.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @foreach ([
                            ['model' => 'bg_change_fee', 'label' => 'Background Change Fee', 'prefix' => '₱', 'step' => '1'],
                            ['model' => 'formal_attire_fee', 'label' => 'Formal Attire Overlay Fee', 'prefix' => '₱', 'step' => '1'],
                            ['model' => 'nametag_fee', 'label' => 'Nametag Strip Fee', 'prefix' => '₱', 'step' => '1'],
                            ['model' => 'softcopy_fee', 'label' => '300 DPI Softcopy Fee', 'prefix' => '₱', 'step' => '1'],
                            ['model' => 'cutting_fee', 'label' => 'Cut-to-Size Trimming Fee', 'prefix' => '₱', 'step' => '1'],
                            ['model' => 'rush_fee', 'label' => 'Express / Rush Fee', 'prefix' => '₱', 'step' => '1'],
                        ] as $feeInput)
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">{{ $feeInput['label'] }}</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">{{ $feeInput['prefix'] }}</span>
                                    <input
                                        type="number"
                                        step="{{ $feeInput['step'] }}"
                                        min="0"
                                        wire:model.live.debounce.250ms="{{ $feeInput['model'] }}"
                                        class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-7 pr-3 py-2 text-right text-xs font-extrabold tabular-nums text-slate-900 dark:text-white"
                                    />
                                </div>
                            </div>
                        @endforeach

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Recommended Min DPI</label>
                            <input
                                type="number"
                                min="100"
                                max="600"
                                wire:model.live.debounce.250ms="min_recommended_dpi"
                                class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-extrabold tabular-nums text-slate-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-400 mb-1">Standard Lead Time (Days)</label>
                            <input
                                type="number"
                                min="1"
                                max="14"
                                wire:model.live.debounce.250ms="standard_lead_time_days"
                                class="w-full rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-right text-xs font-extrabold tabular-nums text-slate-900 dark:text-white"
                            />
                        </div>
                    </div>
                </div>

                {{-- PH & International ID Dimension Reference Table --}}
                <div class="lg:col-span-5 pq-card overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800">
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">PH &amp; International ID Standards</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Built directly into your Counter Studio and Customer Wizard at exact 300 DPI print scale.</p>
                    </div>

                    <div class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($standards as $std)
                            <div class="px-5 py-3 flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-900 dark:text-white">{{ $std['label'] }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $std['usage'] }}</p>
                                </div>
                                <div class="text-right shrink-0 tabular-nums">
                                    <p class="text-[11px] font-bold text-blue-700 dark:text-blue-400">{{ $std['width_mm'] }} &times; {{ $std['height_mm'] }} mm</p>
                                    <p class="text-[10px] text-slate-500 dark:text-slate-400">{{ $std['px_300dpi_w'] }} &times; {{ $std['px_300dpi_h'] }} px @ 300 DPI</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </main>

    {{-- FLOATING BOTTOM UNSAVED-CHANGES BAR (ONLY VISIBLE WHEN DIRTY) --}}
    @if ($this->isDirty)
        <div class="fixed bottom-4 left-1/2 -translate-x-1/2 z-40 w-[calc(100%-2rem)] max-w-2xl">
            <div class="rounded-2xl border border-slate-300 dark:border-slate-700 bg-slate-900 text-white dark:bg-slate-800 px-4 py-3 shadow-xl flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 text-xs font-semibold">
                    <span class="size-2.5 rounded-full bg-amber-400 shrink-0"></span>
                    <span>Unsaved changes to Rush ID &amp; Photo settings</span>
                </div>
                <div class="flex items-center gap-2 ml-auto">
                    <button
                        type="button"
                        wire:click="discardChanges"
                        class="px-3 py-1.5 rounded-lg border border-slate-600 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Discard
                    </button>
                    <button
                        type="button"
                        wire:click="saveSettings"
                        wire:loading.attr="disabled"
                        class="px-4 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 disabled:opacity-60 text-white text-xs font-bold inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                    >
                        <flux:icon name="check" class="size-4" />
                        <span wire:loading.remove wire:target="saveSettings">Save Changes</span>
                        <span wire:loading wire:target="saveSettings">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
