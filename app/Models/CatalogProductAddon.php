<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $catalog_product_id
 * @property int|null $inventory_item_id
 * @property string $name
 * @property float $selling_price
 * @property float $cost_price
 * @property bool $is_required
 * @property bool $allow_multiple
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'catalog_product_id',
    'inventory_item_id',
    'name',
    'selling_price',
    'cost_price',
    'is_required',
    'allow_multiple',
    'is_active',
    'sort_order',
])]
class CatalogProductAddon extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inventory_item_id' => 'integer',
            'selling_price' => 'float',
            'cost_price' => 'float',
            'is_required' => 'boolean',
            'allow_multiple' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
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
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }
}
