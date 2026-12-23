<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $catalog_product_id
 * @property int|null $catalog_product_variant_id
 * @property int $inventory_item_id
 * @property string $component_name
 * @property string $usage_type
 * @property float $usage_qty
 * @property string $unit
 * @property string|null $condition_option_label
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'catalog_product_id',
    'catalog_product_variant_id',
    'inventory_item_id',
    'component_name',
    'usage_type',
    'usage_qty',
    'unit',
    'condition_option_label',
])]
class CatalogProductBom extends Model
{
    public const USAGE_PER_UNIT = 'per_unit';

    public const USAGE_PER_AREA = 'per_area';

    public const USAGE_FIXED = 'fixed';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'catalog_product_variant_id' => 'integer',
            'inventory_item_id' => 'integer',
            'usage_qty' => 'float',
        ];
    }

    /**
     * @return BelongsTo<CatalogProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'catalog_product_id');
    }

    /**
     * @return BelongsTo<CatalogProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(CatalogProductVariant::class, 'catalog_product_variant_id');
    }

    /**
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }
}
