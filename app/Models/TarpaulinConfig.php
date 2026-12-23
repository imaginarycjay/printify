<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property bool $is_active
 * @property array<int, array{key: string, name: string, price_per_sqft: float, cost_per_sqft: float, roll_widths_ft: array<int, float>, inventory_item_id: int|null}>|null $materials
 * @property float $min_sqft
 * @property float $rush_fee
 * @property float $eyelets_per_corner_price
 * @property float $eyelets_per_ft_price
 * @property float $seaming_fee_per_ft
 * @property float $dowel_wood_price
 * @property float $dowel_pvc_price
 * @property int $min_recommended_dpi
 * @property int $standard_lead_time_days
 * @property bool $auto_deduct_inventory
 * @property int|null $bom_ink_item_id
 * @property float $bom_ink_ml_per_sqft
 * @property int|null $bom_eyelet_item_id
 * @property int|null $bom_dowel_item_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'is_active',
    'materials',
    'min_sqft',
    'rush_fee',
    'eyelets_per_corner_price',
    'eyelets_per_ft_price',
    'seaming_fee_per_ft',
    'dowel_wood_price',
    'dowel_pvc_price',
    'min_recommended_dpi',
    'standard_lead_time_days',
    'auto_deduct_inventory',
    'bom_ink_item_id',
    'bom_ink_ml_per_sqft',
    'bom_eyelet_item_id',
    'bom_dowel_item_id',
])]
class TarpaulinConfig extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'materials' => 'array',
            'min_sqft' => 'float',
            'rush_fee' => 'float',
            'eyelets_per_corner_price' => 'float',
            'eyelets_per_ft_price' => 'float',
            'seaming_fee_per_ft' => 'float',
            'dowel_wood_price' => 'float',
            'dowel_pvc_price' => 'float',
            'min_recommended_dpi' => 'integer',
            'standard_lead_time_days' => 'integer',
            'auto_deduct_inventory' => 'boolean',
            'bom_ink_item_id' => 'integer',
            'bom_ink_ml_per_sqft' => 'float',
            'bom_eyelet_item_id' => 'integer',
            'bom_dowel_item_id' => 'integer',
        ];
    }

    /**
     * Standard Philippine print shop tarpaulin roll media grades.
     *
     * @return array<int, array{key: string, name: string, price_per_sqft: float, cost_per_sqft: float, roll_widths_ft: array<int, float>, inventory_item_id: int|null}>
     */
    public static function defaultMaterials(): array
    {
        return [
            [
                'key' => '10oz_standard',
                'name' => '10oz Standard Glossy',
                'price_per_sqft' => 25.00,
                'cost_per_sqft' => 9.50,
                'roll_widths_ft' => [2.0, 3.0, 4.0, 5.0, 6.0, 8.0],
                'inventory_item_id' => null,
            ],
            [
                'key' => '13oz_heavy',
                'name' => '13oz Heavy Duty Matte/Gloss',
                'price_per_sqft' => 35.00,
                'cost_per_sqft' => 13.50,
                'roll_widths_ft' => [2.0, 3.0, 4.0, 5.0, 6.0, 8.0, 10.0],
                'inventory_item_id' => null,
            ],
            [
                'key' => '18oz_blackout',
                'name' => '18oz Blackout (Outdoor Double-Grade)',
                'price_per_sqft' => 50.00,
                'cost_per_sqft' => 20.00,
                'roll_widths_ft' => [3.0, 4.0, 5.0, 6.0],
                'inventory_item_id' => null,
            ],
        ];
    }

    /**
     * Resolve configured roll materials, falling back to default grades when empty.
     *
     * @return array<int, array{key: string, name: string, price_per_sqft: float, cost_per_sqft: float, roll_widths_ft: array<int, float>, inventory_item_id: int|null}>
     */
    public function resolvedMaterials(): array
    {
        if (is_array($this->materials) && $this->materials !== []) {
            return $this->materials;
        }

        return static::defaultMaterials();
    }

    /**
     * Find a specific roll material entry by key.
     *
     * @return array{key: string, name: string, price_per_sqft: float, cost_per_sqft: float, roll_widths_ft: array<int, float>, inventory_item_id: int|null}|null
     */
    public function findMaterial(string $key): ?array
    {
        foreach ($this->resolvedMaterials() as $material) {
            if (($material['key'] ?? '') === $key) {
                return $material;
            }
        }

        return null;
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
    public function eyeletItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'bom_eyelet_item_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function dowelItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'bom_dowel_item_id');
    }
}
