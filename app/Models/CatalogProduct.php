<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property string|null $template_key
 * @property string $category
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $thumbnail_path
 * @property string $pricing_mode
 * @property float $min_area_units
 * @property string $unit_label
 * @property array<int, array{min_qty: int, unit_price: float}>|null $bulk_tiers
 * @property string $requires_artwork
 * @property array<int, string>|null $allowed_file_types
 * @property int $lead_time_days
 * @property array<int, array{type: string, title: string}>|null $flow_steps
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'template_key',
    'category',
    'name',
    'slug',
    'description',
    'thumbnail_path',
    'pricing_mode',
    'min_area_units',
    'unit_label',
    'bulk_tiers',
    'requires_artwork',
    'allowed_file_types',
    'lead_time_days',
    'flow_steps',
    'is_active',
    'sort_order',
])]
class CatalogProduct extends Model
{
    public const PRICING_FIXED = 'fixed';

    public const PRICING_AREA_FORMULA = 'area_formula';

    public const PRICING_TIERED = 'tiered';

    public const ARTWORK_REQUIRED = 'required';

    public const ARTWORK_OPTIONAL = 'optional';

    public const ARTWORK_NONE = 'none';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_area_units' => 'float',
            'bulk_tiers' => 'array',
            'allowed_file_types' => 'array',
            'lead_time_days' => 'integer',
            'flow_steps' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PrintShop, $this>
     */
    public function printShop(): BelongsTo
    {
        return $this->belongsTo(PrintShop::class);
    }

    /**
     * @return HasMany<CatalogProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(CatalogProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CatalogProductOptionGroup, $this>
     */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(CatalogProductOptionGroup::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CatalogProductAddon, $this>
     */
    public function addons(): HasMany
    {
        return $this->hasMany(CatalogProductAddon::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CatalogProductFormField, $this>
     */
    public function formFields(): HasMany
    {
        return $this->hasMany(CatalogProductFormField::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<CatalogProductBom, $this>
     */
    public function bomItems(): HasMany
    {
        return $this->hasMany(CatalogProductBom::class)->orderBy('id');
    }

    /**
     * Scope products that are active and have at least one active sellable variant.
     *
     * @param  Builder<CatalogProduct>  $query
     * @return Builder<CatalogProduct>
     */
    public function scopeReadyForSale(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('variants', fn (Builder $vq) => $vq->where('is_active', true));
    }

    /**
     * Determine whether customers can order this product (active + at least 1 active variant).
     */
    public function isReadyForSale(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->relationLoaded('variants')) {
            return $this->variants->where('is_active', true)->isNotEmpty();
        }

        return $this->variants()->where('is_active', true)->exists();
    }

    /**
     * Lowest active selling price across variants for storefront display.
     */
    public function startingPrice(): float
    {
        $activeVariants = $this->relationLoaded('variants')
            ? $this->variants->where('is_active', true)
            : $this->variants()->where('is_active', true)->get();

        $min = $activeVariants->min('selling_price');

        return $min !== null ? round((float) $min, 2) : 0.0;
    }

    /**
     * Human-readable label for the configured pricing mode.
     */
    public function pricingModeLabel(): string
    {
        return match ($this->pricing_mode) {
            self::PRICING_AREA_FORMULA => 'Area Formula (W x H)',
            self::PRICING_TIERED => 'Bulk Tiered',
            default => 'Fixed / Per Unit',
        };
    }

    /**
     * Default customer order flow steps if not customized.
     *
     * @return array<int, array{type: string, title: string}>
     */
    public function resolvedFlowSteps(): array
    {
        if (is_array($this->flow_steps) && $this->flow_steps !== []) {
            return $this->flow_steps;
        }

        return [
            ['type' => 'variant', 'title' => 'Select Variant & Quantity'],
            ['type' => 'options', 'title' => 'Customize Options'],
            ['type' => 'form', 'title' => 'Specifications & Artwork'],
            ['type' => 'addons', 'title' => 'Optional Add-ons'],
            ['type' => 'review', 'title' => 'Review & Order'],
        ];
    }
}
