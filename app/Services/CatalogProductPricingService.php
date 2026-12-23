<?php

namespace App\Services;

use App\Models\CatalogProduct;
use App\Models\CatalogProductOptionGroup;
use App\Models\CatalogProductVariant;
use App\Models\PrintShop;
use Illuminate\Validation\ValidationException;

class CatalogProductPricingService
{
    /**
     * Authoritative server-side pricing and validation engine for custom catalog products.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     variant: CatalogProductVariant,
     *     quantity: int,
     *     width: float|null,
     *     height: float|null,
     *     raw_area: float,
     *     billable_area: float,
     *     effective_unit_rate: float,
     *     unit_price: float,
     *     base_subtotal: float,
     *     options_total: float,
     *     addons_total: float,
     *     total_price: float,
     *     selected_options: array<int, array{group_id: int, group_name: string, label: string, pricing_type: string, price_delta: float}>,
     *     selected_option_labels: array<int, string>,
     *     selected_addons: array<int, array{id: int, catalog_addon_id: int, inventory_item_id: int|null, name: string, price: float, qty: int}>,
     *     form_answers: array<string, string>,
     *     specifications: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function calculate(PrintShop $shop, CatalogProduct $product, array $input, bool $validateRequired = true): array
    {
        abort_unless($product->print_shop_id === $shop->id, 404, 'Product not found for this shop.');

        $product->loadMissing(['variants', 'optionGroups', 'addons', 'formFields']);

        $activeVariants = $product->variants->where('is_active', true)->values();
        if ($activeVariants->isEmpty()) {
            throw ValidationException::withMessages([
                'variant_id' => 'This product does not have any active sellable variants yet.',
            ]);
        }

        $requestedVariantId = isset($input['variant_id']) && is_numeric($input['variant_id'])
            ? (int) $input['variant_id']
            : null;

        /** @var CatalogProductVariant|null $variant */
        $variant = $requestedVariantId !== null
            ? $activeVariants->firstWhere('id', $requestedVariantId)
            : ($activeVariants->firstWhere('is_default', true) ?? $activeVariants->first());

        if (! $variant instanceof CatalogProductVariant) {
            throw ValidationException::withMessages([
                'variant_id' => 'Selected product variant is unavailable.',
            ]);
        }

        $quantity = max(1, (int) ($input['copies_count'] ?? ($input['quantity'] ?? 1)));
        $width = null;
        $height = null;
        $rawArea = 1.0;
        $billableArea = 1.0;

        if ($product->pricing_mode === CatalogProduct::PRICING_AREA_FORMULA) {
            $width = is_numeric($input['width'] ?? null) ? round((float) $input['width'], 2) : 0.0;
            $height = is_numeric($input['height'] ?? null) ? round((float) $input['height'], 2) : 0.0;

            if ($width <= 0.0 || $height <= 0.0) {
                throw ValidationException::withMessages([
                    'dimensions' => 'Enter positive width and height dimensions to calculate area pricing.',
                ]);
            }

            $rawArea = round($width * $height, 2);
            $billableArea = max(max(0.01, (float) $product->min_area_units), $rawArea);
            $effectiveUnitRate = round((float) $variant->selling_price, 2);
            $baseSubtotal = round($billableArea * $effectiveUnitRate * $quantity, 2);
        } elseif ($product->pricing_mode === CatalogProduct::PRICING_TIERED) {
            $effectiveUnitRate = $this->resolveTieredRate($product, $variant, $quantity);
            $baseSubtotal = round($effectiveUnitRate * $quantity, 2);
        } else {
            $effectiveUnitRate = round((float) $variant->selling_price, 2);
            $baseSubtotal = round($effectiveUnitRate * $quantity, 2);
        }

        // Option groups
        $rawOptions = is_array($input['options'] ?? null) ? $input['options'] : [];
        $selectedOptions = [];
        $selectedOptionLabels = [];
        $optionsTotal = 0.0;

        foreach ($product->optionGroups as $group) {
            $groupSelection = $rawOptions[$group->id] ?? ($rawOptions[(string) $group->id] ?? null);
            $chosenLabels = $this->normalizeOptionSelection($group, $groupSelection);

            if ($validateRequired && $group->is_required && $chosenLabels === []) {
                throw ValidationException::withMessages([
                    "options.{$group->id}" => "Please select an option for {$group->name}.",
                ]);
            }

            $choicesByLabel = collect($group->choices ?? [])
                ->keyBy(fn (array $c): string => $c['label']);

            foreach ($chosenLabels as $label) {
                $choice = $choicesByLabel->get($label);
                if (! is_array($choice)) {
                    continue;
                }

                $delta = round((float) $choice['price_delta'], 2);
                $lineDelta = match ($group->pricing_type) {
                    CatalogProductOptionGroup::PRICE_PER_AREA => round($delta * $billableArea * $quantity, 2),
                    CatalogProductOptionGroup::PRICE_PER_UNIT => round($delta * $quantity, 2),
                    default => $delta,
                };

                $optionsTotal += $lineDelta;
                $selectedOptionLabels[] = $label;
                $selectedOptions[] = [
                    'group_id' => $group->id,
                    'group_name' => $group->name,
                    'label' => $label,
                    'pricing_type' => $group->pricing_type,
                    'price_delta' => $lineDelta,
                ];
            }
        }

        // Add-ons
        $rawAddons = is_array($input['addons'] ?? null) ? $input['addons'] : [];
        $selectedAddons = [];
        $addonsTotal = 0.0;

        foreach ($product->addons->where('is_active', true) as $addon) {
            $rawQty = $rawAddons[$addon->id] ?? ($rawAddons[(string) $addon->id] ?? 0);
            $addonQty = is_bool($rawQty) ? ($rawQty ? 1 : 0) : max(0, (int) $rawQty);

            if ($validateRequired && $addon->is_required && $addonQty < 1) {
                $addonQty = 1;
            }

            if ($addonQty < 1) {
                continue;
            }

            if (! $addon->allow_multiple) {
                $addonQty = 1;
            }

            $addonPrice = round((float) $addon->selling_price, 2);
            $addonsTotal += round($addonPrice * $addonQty, 2);
            $selectedAddons[] = [
                'id' => $addon->inventory_item_id ?? $addon->id,
                'catalog_addon_id' => $addon->id,
                'inventory_item_id' => $addon->inventory_item_id,
                'name' => $addon->name,
                'price' => $addonPrice,
                'qty' => $addonQty,
            ];
        }

        // Custom order form fields
        $rawAnswers = is_array($input['form_answers'] ?? null) ? $input['form_answers'] : [];
        $formAnswers = [];

        foreach ($product->formFields as $field) {
            $val = trim((string) ($rawAnswers[$field->field_key] ?? ''));
            if ($validateRequired && $field->is_required && $val === '') {
                throw ValidationException::withMessages([
                    "form_answers.{$field->field_key}" => "{$field->label} is required.",
                ]);
            }

            if ($val !== '') {
                $formAnswers[$field->label] = $val;
            }
        }

        $optionsTotal = round($optionsTotal, 2);
        $addonsTotal = round($addonsTotal, 2);
        $totalPrice = round($baseSubtotal + $optionsTotal + $addonsTotal, 2);
        $unitPrice = round($totalPrice / max(1, $quantity), 2);

        $specifications = [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'template_key' => $product->template_key,
            'category' => $product->category,
            'variant_id' => $variant->id,
            'variant_name' => $variant->name,
            'pricing_mode' => $product->pricing_mode,
            'unit_label' => $variant->unit_label ?: $product->unit_label,
            'width' => $width,
            'height' => $height,
            'raw_area' => $rawArea,
            'billable_area' => $billableArea,
            'selected_options' => $selectedOptions,
            'selected_option_labels' => $selectedOptionLabels,
        ];

        return [
            'variant' => $variant,
            'quantity' => $quantity,
            'width' => $width,
            'height' => $height,
            'raw_area' => $rawArea,
            'billable_area' => $billableArea,
            'effective_unit_rate' => $effectiveUnitRate,
            'unit_price' => $unitPrice,
            'base_subtotal' => $baseSubtotal,
            'options_total' => $optionsTotal,
            'addons_total' => $addonsTotal,
            'total_price' => $totalPrice,
            'selected_options' => $selectedOptions,
            'selected_option_labels' => $selectedOptionLabels,
            'selected_addons' => $selectedAddons,
            'form_answers' => $formAnswers,
            'specifications' => $specifications,
        ];
    }

    /**
     * Resolve effective unit price for bulk-tiered products.
     */
    protected function resolveTieredRate(CatalogProduct $product, CatalogProductVariant $variant, int $quantity): float
    {
        $tiers = is_array($product->bulk_tiers) ? $product->bulk_tiers : [];
        if ($tiers === []) {
            return round((float) $variant->selling_price, 2);
        }

        usort($tiers, fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);

        $matchedRate = null;
        foreach ($tiers as $tier) {
            if ($quantity >= $tier['min_qty']) {
                $matchedRate = round((float) $tier['unit_price'], 2);
            }
        }

        // Preserve variant spread if owner selected a non-default variant with a higher/lower base rate
        if ($matchedRate === null) {
            return round((float) $variant->selling_price, 2);
        }

        $defaultVariant = $product->variants->where('is_active', true)->firstWhere('is_default', true)
            ?? $product->variants->where('is_active', true)->first();

        if ($defaultVariant instanceof CatalogProductVariant && $defaultVariant->id !== $variant->id) {
            $spread = (float) $variant->selling_price - (float) $defaultVariant->selling_price;

            return max(0.01, round($matchedRate + $spread, 2));
        }

        return $matchedRate;
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeOptionSelection(CatalogProductOptionGroup $group, mixed $raw): array
    {
        if ($group->selection_type === CatalogProductOptionGroup::SELECT_CHECKBOX) {
            if (! is_array($raw)) {
                return [];
            }

            return array_values(array_filter(array_map(
                static fn (mixed $v): string => trim((string) $v),
                $raw,
            ), static fn (string $s): bool => $s !== ''));
        }

        $single = is_string($raw) ? trim($raw) : (is_array($raw) ? trim((string) reset($raw)) : '');

        return $single !== '' ? [$single] : [];
    }
}
