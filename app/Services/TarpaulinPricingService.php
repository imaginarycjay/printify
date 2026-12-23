<?php

namespace App\Services;

use App\Models\PrintShop;
use App\Models\TarpaulinConfig;
use Illuminate\Validation\ValidationException;

class TarpaulinPricingService
{
    /**
     * Compute authoritative server-side pricing, roll-width validation, DPI check, and multi-material BOQ for tarpaulin orders.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     width_ft: float,
     *     height_ft: float,
     *     copies_count: int,
     *     raw_sqft: float,
     *     billable_sqft: float,
     *     consumed_roll_sqft: float,
     *     roll_width_used_ft: float,
     *     material_key: string,
     *     material_name: string,
     *     price_per_sqft: float,
     *     material_inventory_item_id: int|null,
     *     media_subtotal: float,
     *     eyelet_mode: string,
     *     eyelet_count_per_copy: int,
     *     eyelet_count_total: int,
     *     eyelets_subtotal: float,
     *     include_seaming: bool,
     *     seaming_subtotal: float,
     *     dowel_type: string,
     *     dowel_count_total: int,
     *     dowels_subtotal: float,
     *     ink_ml_total: float,
     *     unit_price: float,
     *     total_price: float,
     *     rush_fee: float,
     *     effective_dpi: float|null,
     *     dpi_warning: bool,
     *     min_recommended_dpi: int,
     *     specifications: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function calculate(PrintShop $shop, array $input): array
    {
        $config = TarpaulinConfig::where('print_shop_id', $shop->id)->first();
        $materials = $config ? $config->resolvedMaterials() : TarpaulinConfig::defaultMaterials();

        $widthFt = is_numeric($input['width_ft'] ?? null) ? round((float) $input['width_ft'], 2) : 0.0;
        $heightFt = is_numeric($input['height_ft'] ?? null) ? round((float) $input['height_ft'], 2) : 0.0;
        $copiesCount = max(1, (int) ($input['copies_count'] ?? 1));

        if ($widthFt <= 0.0 || $heightFt <= 0.0) {
            throw ValidationException::withMessages([
                'dimensions' => 'Tarpaulin width and height must both be greater than 0 ft.',
            ]);
        }

        $materialKey = (string) ($input['material_key'] ?? $materials[0]['key']);
        $material = null;
        foreach ($materials as $entry) {
            if ($entry['key'] === $materialKey) {
                $material = $entry;
                break;
            }
        }
        $material ??= $materials[0];

        $rollWidths = array_values(array_map('floatval', $material['roll_widths_ft']));
        sort($rollWidths, SORT_NUMERIC);
        $maxRollWidth = $rollWidths !== [] ? max($rollWidths) : 8.0;

        $shortSide = min($widthFt, $heightFt);
        $longSide = max($widthFt, $heightFt);

        if ($shortSide > $maxRollWidth + 0.001) {
            throw ValidationException::withMessages([
                'dimensions' => "Banner size ({$widthFt}ft x {$heightFt}ft) exceeds the widest {$material['name']} roll ({$maxRollWidth}ft).",
            ]);
        }

        $rollWidthUsed = $maxRollWidth;
        foreach ($rollWidths as $rw) {
            if ($rw + 0.001 >= $shortSide) {
                $rollWidthUsed = $rw;
                break;
            }
        }

        $minSqft = $config ? max(1.0, (float) $config->min_sqft) : 6.0;
        $rawSqft = round($widthFt * $heightFt, 2);
        $billableSqft = max($minSqft, $rawSqft);
        $consumedRollSqft = round($rollWidthUsed * $longSide * $copiesCount, 2);

        $pricePerSqft = round((float) $material['price_per_sqft'], 2);
        $mediaSubtotal = round($billableSqft * $pricePerSqft * $copiesCount, 2);

        $perimeterFt = round(2 * ($widthFt + $heightFt), 2);

        // Eyelets finishing
        $eyeletMode = (string) ($input['eyelet_mode'] ?? 'corners_4');
        if (! in_array($eyeletMode, ['none', 'corners_4', 'perimeter_2ft'], true)) {
            $eyeletMode = 'corners_4';
        }

        $eyeletCountPerCopy = match ($eyeletMode) {
            'perimeter_2ft' => max(4, (int) ceil($perimeterFt / 2)),
            'corners_4' => 4,
            default => 0,
        };
        $eyeletCountTotal = $eyeletCountPerCopy * $copiesCount;

        $eyeletsSubtotal = match ($eyeletMode) {
            'perimeter_2ft' => round($perimeterFt * ($config ? (float) $config->eyelets_per_ft_price : 10.00) * $copiesCount, 2),
            'corners_4' => round(($config ? (float) $config->eyelets_per_corner_price : 0.00) * $copiesCount, 2),
            default => 0.0,
        };

        // Seaming / hemming
        $includeSeaming = (bool) ($input['include_seaming'] ?? false);
        $seamingSubtotal = $includeSeaming
            ? round($perimeterFt * ($config ? (float) $config->seaming_fee_per_ft : 5.00) * $copiesCount, 2)
            : 0.0;

        // Top & bottom dowels
        $dowelType = (string) ($input['dowel_type'] ?? 'none');
        if (! in_array($dowelType, ['none', 'wood', 'pvc'], true)) {
            $dowelType = 'none';
        }
        $dowelCountTotal = $dowelType === 'none' ? 0 : (2 * $copiesCount);
        $dowelsSubtotal = match ($dowelType) {
            'wood' => round(($config ? (float) $config->dowel_wood_price : 45.00) * $copiesCount, 2),
            'pvc' => round(($config ? (float) $config->dowel_pvc_price : 75.00) * $copiesCount, 2),
            default => 0.0,
        };

        $inkMlPerSqft = $config ? max(0.0, (float) $config->bom_ink_ml_per_sqft) : 1.2;
        $inkMlTotal = round($billableSqft * $copiesCount * $inkMlPerSqft, 2);

        $totalPrice = round($mediaSubtotal + $eyeletsSubtotal + $seamingSubtotal + $dowelsSubtotal, 2);
        $unitPrice = round($totalPrice / max(1, $copiesCount), 2);

        // Image DPI preflight evaluation
        $minDpi = $config ? max(36, (int) $config->min_recommended_dpi) : 150;
        $effectiveDpi = null;
        $dpiWarning = false;
        $imgWidth = is_numeric($input['image_width_px'] ?? null) ? (int) $input['image_width_px'] : 0;
        $imgHeight = is_numeric($input['image_height_px'] ?? null) ? (int) $input['image_height_px'] : 0;

        if ($imgWidth > 0 && $imgHeight > 0) {
            $dpiX = $imgWidth / ($widthFt * 12);
            $dpiY = $imgHeight / ($heightFt * 12);
            $effectiveDpi = round(min($dpiX, $dpiY), 1);
            $dpiWarning = $effectiveDpi < $minDpi;
        }

        $materialInvId = $material['inventory_item_id'];

        $specifications = [
            'width_ft' => $widthFt,
            'height_ft' => $heightFt,
            'raw_sqft' => $rawSqft,
            'billable_sqft' => $billableSqft,
            'consumed_roll_sqft' => $consumedRollSqft,
            'roll_width_used_ft' => $rollWidthUsed,
            'material_key' => (string) $material['key'],
            'material_name' => (string) $material['name'],
            'material_inventory_item_id' => $materialInvId,
            'eyelet_mode' => $eyeletMode,
            'eyelet_count_total' => $eyeletCountTotal,
            'include_seaming' => $includeSeaming,
            'dowel_type' => $dowelType,
            'dowel_count_total' => $dowelCountTotal,
            'ink_ml_total' => $inkMlTotal,
            'effective_dpi' => $effectiveDpi,
            'dpi_warning' => $dpiWarning,
        ];

        return [
            'width_ft' => $widthFt,
            'height_ft' => $heightFt,
            'copies_count' => $copiesCount,
            'raw_sqft' => $rawSqft,
            'billable_sqft' => $billableSqft,
            'consumed_roll_sqft' => $consumedRollSqft,
            'roll_width_used_ft' => $rollWidthUsed,
            'material_key' => (string) $material['key'],
            'material_name' => (string) $material['name'],
            'price_per_sqft' => $pricePerSqft,
            'material_inventory_item_id' => $materialInvId,
            'media_subtotal' => $mediaSubtotal,
            'eyelet_mode' => $eyeletMode,
            'eyelet_count_per_copy' => $eyeletCountPerCopy,
            'eyelet_count_total' => $eyeletCountTotal,
            'eyelets_subtotal' => $eyeletsSubtotal,
            'include_seaming' => $includeSeaming,
            'seaming_subtotal' => $seamingSubtotal,
            'dowel_type' => $dowelType,
            'dowel_count_total' => $dowelCountTotal,
            'dowels_subtotal' => $dowelsSubtotal,
            'ink_ml_total' => $inkMlTotal,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'rush_fee' => $config ? (float) $config->rush_fee : 100.00,
            'effective_dpi' => $effectiveDpi,
            'dpi_warning' => $dpiWarning,
            'min_recommended_dpi' => $minDpi,
            'specifications' => $specifications,
        ];
    }
}
