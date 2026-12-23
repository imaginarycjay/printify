<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $catalog_product_id
 * @property string $name
 * @property string $selection_type
 * @property string $pricing_type
 * @property bool $is_required
 * @property array<int, array{label: string, price_delta: float, cost_delta?: float}>|null $choices
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'catalog_product_id',
    'name',
    'selection_type',
    'pricing_type',
    'is_required',
    'choices',
    'sort_order',
])]
class CatalogProductOptionGroup extends Model
{
    public const SELECT_RADIO = 'radio';

    public const SELECT_CHECKBOX = 'checkbox';

    public const SELECT_DROPDOWN = 'select';

    public const PRICE_FIXED = 'fixed';

    public const PRICE_PER_UNIT = 'per_unit';

    public const PRICE_PER_AREA = 'per_area';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'choices' => 'array',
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
}
