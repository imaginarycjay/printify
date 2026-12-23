<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property bool $is_active
 * @property array<int, array{key: string, name: string, subtitle: string, sheet_size: string, slots: array<string, int>, price: float, cost: float, cost_override?: bool, is_active: bool}>|null $id_packages
 * @property array<int, array{key: string, name: string, width_in: float, height_in: float, sheet_size: string, units_per_sheet: int, price: float, cost: float, is_active: bool}>|null $photo_sizes
 * @property array<int, array{key: string, name: string, gsm: int, surcharge_per_sheet: float, inventory_item_id_4r: int|null, inventory_item_id_5r: int|null, inventory_item_id_a4: int|null}>|null $paper_finishes
 * @property array<int, array{min_qty: int, discount_percent: float}>|null $bulk_tiers
 * @property float $bg_change_fee
 * @property float $formal_attire_fee
 * @property float $nametag_fee
 * @property float $softcopy_fee
 * @property float $cutting_fee
 * @property float $rush_fee
 * @property int $min_recommended_dpi
 * @property int $min_photo_order_qty
 * @property int $standard_lead_time_days
 * @property bool $allow_custom_mix
 * @property float $custom_mix_base_4r_price
 * @property float $custom_mix_base_a4_price
 * @property bool $auto_deduct_inventory
 * @property int|null $bom_ink_item_id
 * @property float $bom_ink_ml_per_4r_sheet
 * @property float $bom_ink_ml_per_a4_sheet
 * @property int|null $bom_pouch_item_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'is_active',
    'id_packages',
    'photo_sizes',
    'paper_finishes',
    'bulk_tiers',
    'bg_change_fee',
    'formal_attire_fee',
    'nametag_fee',
    'softcopy_fee',
    'cutting_fee',
    'rush_fee',
    'min_recommended_dpi',
    'min_photo_order_qty',
    'standard_lead_time_days',
    'allow_custom_mix',
    'custom_mix_base_4r_price',
    'custom_mix_base_a4_price',
    'auto_deduct_inventory',
    'bom_ink_item_id',
    'bom_ink_ml_per_4r_sheet',
    'bom_ink_ml_per_a4_sheet',
    'bom_pouch_item_id',
])]
class RushIdPhotoConfig extends Model
{
    public const MODE_ID_PACKAGE = 'rush_id_package';

    public const MODE_ID_CUSTOM_MIX = 'rush_id_custom_mix';

    public const MODE_PHOTO_PRINT = 'photo_print';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'id_packages' => 'array',
            'photo_sizes' => 'array',
            'paper_finishes' => 'array',
            'bulk_tiers' => 'array',
            'bg_change_fee' => 'float',
            'formal_attire_fee' => 'float',
            'nametag_fee' => 'float',
            'softcopy_fee' => 'float',
            'cutting_fee' => 'float',
            'rush_fee' => 'float',
            'min_recommended_dpi' => 'integer',
            'min_photo_order_qty' => 'integer',
            'standard_lead_time_days' => 'integer',
            'allow_custom_mix' => 'boolean',
            'custom_mix_base_4r_price' => 'float',
            'custom_mix_base_a4_price' => 'float',
            'auto_deduct_inventory' => 'boolean',
            'bom_ink_item_id' => 'integer',
            'bom_ink_ml_per_4r_sheet' => 'float',
            'bom_ink_ml_per_a4_sheet' => 'float',
            'bom_pouch_item_id' => 'integer',
        ];
    }

    /**
     * Standard PH & international ID dimensions (in inches, mm, and 300 DPI pixels).
     *
     * @return array<string, array{key: string, label: string, width_in: float, height_in: float, width_mm: float, height_mm: float, px_300dpi_w: int, px_300dpi_h: int, usage: string}>
     */
    public static function standardIdSizes(): array
    {
        return [
            '1x1' => [
                'key' => '1x1',
                'label' => '1x1 in',
                'width_in' => 1.0,
                'height_in' => 1.0,
                'width_mm' => 25.4,
                'height_mm' => 25.4,
                'px_300dpi_w' => 300,
                'px_300dpi_h' => 300,
                'usage' => 'School IDs, barangay & local clearances',
            ],
            '1.5x1.5' => [
                'key' => '1.5x1.5',
                'label' => '1.5x1.5 in',
                'width_in' => 1.5,
                'height_in' => 1.5,
                'width_mm' => 38.1,
                'height_mm' => 38.1,
                'px_300dpi_w' => 450,
                'px_300dpi_h' => 450,
                'usage' => 'Company badges & secondary school forms',
            ],
            '2x2' => [
                'key' => '2x2',
                'label' => '2x2 in (US Visa / PRC)',
                'width_in' => 2.0,
                'height_in' => 2.0,
                'width_mm' => 50.8,
                'height_mm' => 50.8,
                'px_300dpi_w' => 600,
                'px_300dpi_h' => 600,
                'usage' => 'PRC LERIS, NBI, US Visa (DS-160), resumes',
            ],
            'passport_35x45' => [
                'key' => 'passport_35x45',
                'label' => 'Passport / ICAO (35x45mm)',
                'width_in' => 1.38,
                'height_in' => 1.77,
                'width_mm' => 35.0,
                'height_mm' => 45.0,
                'px_300dpi_w' => 413,
                'px_300dpi_h' => 531,
                'usage' => 'DFA/Schengen/UK/Japan/Korea Visa, CSC & PRC boards',
            ],
        ];
    }

    /**
     * Standard Philippine print shop Rush ID Packages (4R & A4 gang sheets).
     *
     * @return array<int, array{key: string, name: string, subtitle: string, sheet_size: string, slots: array<string, int>, price: float, cost: float, cost_override: bool, is_active: bool}>
     */
    public static function defaultIdPackages(): array
    {
        return [
            [
                'key' => 'pkg_a',
                'name' => 'Package A — Starter Mix',
                'subtitle' => 'Starter Mix',
                'sheet_size' => '4R',
                'slots' => ['2x2' => 4, '1x1' => 4],
                'price' => 50.00,
                'cost' => 8.00,
                'cost_override' => false,
                'is_active' => true,
            ],
            [
                'key' => 'pkg_b',
                'name' => 'Package B — Job Seeker / Student',
                'subtitle' => 'Job Seeker / Student',
                'sheet_size' => 'A4',
                'slots' => ['2x2' => 4, '1x1' => 6, 'passport_35x45' => 2],
                'price' => 70.00,
                'cost' => 14.00,
                'cost_override' => false,
                'is_active' => true,
            ],
            [
                'key' => 'pkg_c',
                'name' => 'Package C — All 2x2 Set',
                'subtitle' => 'US Visa / PRC / Resume',
                'sheet_size' => '4R',
                'slots' => ['2x2' => 6],
                'price' => 55.00,
                'cost' => 8.00,
                'cost_override' => false,
                'is_active' => true,
            ],
            [
                'key' => 'pkg_d',
                'name' => 'Package D — Passport & Visa Set',
                'subtitle' => 'DFA / Visa / Local',
                'sheet_size' => '4R',
                'slots' => ['passport_35x45' => 4, '1x1' => 4],
                'price' => 65.00,
                'cost' => 8.00,
                'cost_override' => false,
                'is_active' => true,
            ],
            [
                'key' => 'pkg_e',
                'name' => 'Package E — Double Value A4 Bulk',
                'subtitle' => 'Bulk Value Pack',
                'sheet_size' => 'A4',
                'slots' => ['2x2' => 8, '1x1' => 8, 'passport_35x45' => 4],
                'price' => 95.00,
                'cost' => 14.00,
                'cost_override' => false,
                'is_active' => true,
            ],
            [
                'key' => 'pkg_f',
                'name' => 'Package F — PRC / Board Exam Pack',
                'subtitle' => 'PRC / Board Exam',
                'sheet_size' => 'A4',
                'slots' => ['passport_35x45' => 4, '2x2' => 4],
                'price' => 75.00,
                'cost' => 14.00,
                'cost_override' => false,
                'is_active' => true,
            ],
        ];
    }

    /**
     * Build ordered, color-keyed cut mix chip descriptors directly from numeric slot counts.
     *
     * @param  array<string, int>  $slots
     * @return array<int, array{key: string, qty: int, short_label: string, label: string, tone: string}>
     */
    public static function slotChips(array $slots): array
    {
        $definitions = [
            '2x2' => ['short' => '2x2', 'tone' => 'blue'],
            '1x1' => ['short' => '1x1', 'tone' => 'emerald'],
            'passport_35x45' => ['short' => 'Passport', 'tone' => 'violet'],
            '1.5x1.5' => ['short' => '1.5x1.5', 'tone' => 'sky'],
        ];

        $chips = [];
        foreach ($definitions as $key => $meta) {
            $qty = isset($slots[$key]) ? max(0, (int) $slots[$key]) : 0;
            if ($qty > 0) {
                $chips[] = [
                    'key' => $key,
                    'qty' => $qty,
                    'short_label' => $meta['short'],
                    'label' => "{$qty}× {$meta['short']}",
                    'tone' => $meta['tone'],
                ];
            }
        }

        return $chips;
    }

    /**
     * Compute a human-readable cut mix summary string from numeric slot counts.
     *
     * @param  array<string, int>  $slots
     */
    public static function formatSlotsSummary(array $slots): string
    {
        $chips = static::slotChips($slots);
        if ($chips === []) {
            return 'No cuts selected';
        }

        return implode(' + ', array_map(static fn (array $chip): string => $chip['label'], $chips));
    }

    /**
     * Default PH sheet material cost fallback when BOQ inventory unit costs are unlinked or zero.
     */
    public static function fallbackSheetCost(string $sheetSize): float
    {
        return match (strtoupper($sheetSize)) {
            'A4' => 14.00,
            '5R' => 10.00,
            default => 8.00,
        };
    }

    /**
     * Compute sheet material cost from explicit inventory records (avoids N+1 queries in Livewire views).
     *
     * @return array{cost: float, breakdown: string, is_from_inventory: bool}
     */
    public static function estimateSheetBoqCostFromItems(
        string $sheetSize,
        ?InventoryItem $paperItem,
        ?InventoryItem $inkItem,
        float $inkMlPerSheet,
        ?InventoryItem $pouchItem,
    ): array {
        $normalizedSheet = strtoupper($sheetSize);
        $paperCost = ($paperItem !== null && (float) $paperItem->unit_cost > 0.0)
            ? round((float) $paperItem->unit_cost, 2)
            : 0.0;
        $inkCost = ($inkItem !== null && (float) $inkItem->unit_cost > 0.0 && $inkMlPerSheet > 0.0)
            ? round((float) $inkItem->unit_cost * $inkMlPerSheet, 2)
            : 0.0;
        $pouchCost = ($pouchItem !== null && (float) $pouchItem->unit_cost > 0.0)
            ? round((float) $pouchItem->unit_cost, 2)
            : 0.0;

        $totalFromInventory = round($paperCost + $inkCost + $pouchCost, 2);

        if ($totalFromInventory > 0.0) {
            $parts = [];
            if ($paperCost > 0.0) {
                $parts[] = 'Paper ₱'.number_format($paperCost, 2);
            }
            if ($inkCost > 0.0) {
                $parts[] = 'Ink ₱'.number_format($inkCost, 2);
            }
            if ($pouchCost > 0.0) {
                $parts[] = 'Pouch ₱'.number_format($pouchCost, 2);
            }

            return [
                'cost' => $totalFromInventory,
                'breakdown' => implode(' + ', $parts),
                'is_from_inventory' => true,
            ];
        }

        $fallback = static::fallbackSheetCost($normalizedSheet);

        return [
            'cost' => $fallback,
            'breakdown' => "PH default {$normalizedSheet} estimate (set unit costs in Inventory & link in Photo Paper & BOQ)",
            'is_from_inventory' => false,
        ];
    }

    /**
     * Estimate per-sheet material BOQ cost from linked shop InventoryItem unit_cost values,
     * falling back cleanly to PH averages (₱8 4R / ₱10 5R / ₱14 A4) when unlinked or zero.
     *
     * @return array{cost: float, breakdown: string, is_from_inventory: bool}
     */
    public function estimateSheetBoqCost(string $sheetSize, string $finishKey = 'glossy'): array
    {
        $normalizedSheet = strtoupper($sheetSize);
        $finishes = $this->resolvedPaperFinishes();
        $selectedFinish = $finishes[0] ?? null;

        foreach ($finishes as $entry) {
            if ($entry['key'] === $finishKey) {
                $selectedFinish = $entry;
                break;
            }
        }

        $paperKey = match ($normalizedSheet) {
            'A4' => 'inventory_item_id_a4',
            '5R' => 'inventory_item_id_5r',
            default => 'inventory_item_id_4r',
        };

        $paperItemId = is_array($selectedFinish) && isset($selectedFinish[$paperKey])
            ? (int) $selectedFinish[$paperKey]
            : null;
        $inkItemId = $this->bom_ink_item_id;
        $pouchItemId = $this->bom_pouch_item_id;

        $lookupIds = array_values(array_unique(array_filter(
            [$paperItemId, $inkItemId, $pouchItemId],
            static fn (?int $id): bool => $id !== null && $id > 0
        )));

        /** @var Collection<int, InventoryItem> $items */
        $items = $lookupIds !== []
            ? InventoryItem::where('print_shop_id', $this->print_shop_id)
                ->whereIn('id', $lookupIds)
                ->get()
                ->keyBy('id')
            : collect();

        $inkMl = $normalizedSheet === 'A4'
            ? max(0.0, (float) $this->bom_ink_ml_per_a4_sheet)
            : max(0.0, (float) $this->bom_ink_ml_per_4r_sheet);

        return static::estimateSheetBoqCostFromItems(
            sheetSize: $normalizedSheet,
            paperItem: $paperItemId !== null ? $items->get($paperItemId) : null,
            inkItem: $inkItemId !== null ? $items->get($inkItemId) : null,
            inkMlPerSheet: $inkMl,
            pouchItem: $pouchItemId !== null ? $items->get($pouchItemId) : null,
        );
    }

    /**
     * Standard Philippine photo printing sizes & multi-up sheet imposition densities.
     *
     * @return array<int, array{key: string, name: string, width_in: float, height_in: float, sheet_size: string, units_per_sheet: int, price: float, cost: float, is_active: bool}>
     */
    public static function defaultPhotoSizes(): array
    {
        return [
            [
                'key' => 'wallet_2r',
                'name' => 'Wallet / 2R (2.5" x 3.5")',
                'width_in' => 2.5,
                'height_in' => 3.5,
                'sheet_size' => '4R',
                'units_per_sheet' => 2,
                'price' => 10.00,
                'cost' => 2.50,
                'is_active' => true,
            ],
            [
                'key' => 'polaroid_retro',
                'name' => 'Polaroid / Retro Frame (3.5" x 4.2")',
                'width_in' => 3.5,
                'height_in' => 4.2,
                'sheet_size' => 'A4',
                'units_per_sheet' => 4,
                'price' => 15.00,
                'cost' => 3.00,
                'is_active' => true,
            ],
            [
                'key' => 'size_3r',
                'name' => '3R Standard (3.5" x 5")',
                'width_in' => 3.5,
                'height_in' => 5.0,
                'sheet_size' => '4R',
                'units_per_sheet' => 1,
                'price' => 12.00,
                'cost' => 4.00,
                'is_active' => true,
            ],
            [
                'key' => 'size_4r',
                'name' => '4R Popular (4" x 6")',
                'width_in' => 4.0,
                'height_in' => 6.0,
                'sheet_size' => '4R',
                'units_per_sheet' => 1,
                'price' => 15.00,
                'cost' => 5.00,
                'is_active' => true,
            ],
            [
                'key' => 'size_5r',
                'name' => '5R Portrait (5" x 7")',
                'width_in' => 5.0,
                'height_in' => 7.0,
                'sheet_size' => '5R',
                'units_per_sheet' => 1,
                'price' => 25.00,
                'cost' => 7.50,
                'is_active' => true,
            ],
            [
                'key' => 'size_8r',
                'name' => '8R Frame Size (8" x 10")',
                'width_in' => 8.0,
                'height_in' => 10.0,
                'sheet_size' => 'A4',
                'units_per_sheet' => 1,
                'price' => 75.00,
                'cost' => 12.00,
                'is_active' => true,
            ],
            [
                'key' => 'size_a4',
                'name' => 'A4 Full Photo (8.27" x 11.69")',
                'width_in' => 8.27,
                'height_in' => 11.69,
                'sheet_size' => 'A4',
                'units_per_sheet' => 1,
                'price' => 85.00,
                'cost' => 13.00,
                'is_active' => true,
            ],
        ];
    }

    /**
     * Standard RC photo paper finishes with per-sheet inventory item mappings.
     *
     * @return array<int, array{key: string, name: string, gsm: int, surcharge_per_sheet: float, inventory_item_id_4r: int|null, inventory_item_id_5r: int|null, inventory_item_id_a4: int|null}>
     */
    public static function defaultPaperFinishes(): array
    {
        return [
            [
                'key' => 'glossy',
                'name' => 'Glossy RC Photo Paper',
                'gsm' => 260,
                'surcharge_per_sheet' => 0.00,
                'inventory_item_id_4r' => null,
                'inventory_item_id_5r' => null,
                'inventory_item_id_a4' => null,
            ],
            [
                'key' => 'satin',
                'name' => 'Satin / Semi-Gloss RC',
                'gsm' => 260,
                'surcharge_per_sheet' => 5.00,
                'inventory_item_id_4r' => null,
                'inventory_item_id_5r' => null,
                'inventory_item_id_a4' => null,
            ],
            [
                'key' => 'matte',
                'name' => 'Matte / Rough Woven RC',
                'gsm' => 260,
                'surcharge_per_sheet' => 5.00,
                'inventory_item_id_4r' => null,
                'inventory_item_id_5r' => null,
                'inventory_item_id_a4' => null,
            ],
        ];
    }

    /**
     * Default bulk photo print discount tiers.
     *
     * @return array<int, array{min_qty: int, discount_percent: float}>
     */
    public static function defaultBulkTiers(): array
    {
        return [
            ['min_qty' => 10, 'discount_percent' => 10.0],
            ['min_qty' => 25, 'discount_percent' => 20.0],
        ];
    }

    /**
     * @return array<int, array{key: string, name: string, subtitle: string, sheet_size: string, slots: array<string, int>, price: float, cost: float, cost_override?: bool, is_active: bool}>
     */
    public function resolvedIdPackages(): array
    {
        if (is_array($this->id_packages) && $this->id_packages !== []) {
            return $this->id_packages;
        }

        return static::defaultIdPackages();
    }

    /**
     * @return array<int, array{key: string, name: string, width_in: float, height_in: float, sheet_size: string, units_per_sheet: int, price: float, cost: float, is_active: bool}>
     */
    public function resolvedPhotoSizes(): array
    {
        if (is_array($this->photo_sizes) && $this->photo_sizes !== []) {
            return $this->photo_sizes;
        }

        return static::defaultPhotoSizes();
    }

    /**
     * @return array<int, array{key: string, name: string, gsm: int, surcharge_per_sheet: float, inventory_item_id_4r: int|null, inventory_item_id_5r: int|null, inventory_item_id_a4: int|null}>
     */
    public function resolvedPaperFinishes(): array
    {
        if (is_array($this->paper_finishes) && $this->paper_finishes !== []) {
            return $this->paper_finishes;
        }

        return static::defaultPaperFinishes();
    }

    /**
     * @return array<int, array{min_qty: int, discount_percent: float}>
     */
    public function resolvedBulkTiers(): array
    {
        if (is_array($this->bulk_tiers) && $this->bulk_tiers !== []) {
            return $this->bulk_tiers;
        }

        return static::defaultBulkTiers();
    }

    /**
     * @return BelongsTo<PrintShop, $this>
     */
    public function printShop(): BelongsTo
    {
        return $this->belongsTo(PrintShop::class);
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inkItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'bom_ink_item_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function pouchItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'bom_pouch_item_id');
    }
}
