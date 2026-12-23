<?php

namespace App\Services;

use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use Illuminate\Validation\ValidationException;

class RushIdPhotoPricingService
{
    /**
     * Compute authoritative server-side pricing, sheet imposition, bulk discounts,
     * 300 DPI resolution preflight, and multi-material BOQ for Rush ID & Photo orders.
     *
     * @param  array<string, mixed>  $input
     * @return array{
     *     order_mode: string,
     *     display_label: string,
     *     package_key: string|null,
     *     photo_size_key: string|null,
     *     slots: array<string, int>,
     *     total_pieces: int,
     *     sheet_size: string,
     *     sheets_per_set: int,
     *     sheets_required: int,
     *     copies_count: int,
     *     paper_finish_key: string,
     *     paper_finish_name: string,
     *     paper_inventory_item_id: int|null,
     *     fit_mode: string,
     *     base_subtotal: float,
     *     bulk_discount_percent: float,
     *     bulk_discount_amount: float,
     *     finish_surcharge: float,
     *     studio_edits_subtotal: float,
     *     background_color: string,
     *     needs_bg_removal: bool,
     *     needs_formal_attire: bool,
     *     attire_style: string|null,
     *     include_nametag: bool,
     *     nametag_text: string|null,
     *     include_softcopy: bool,
     *     include_cutting: bool,
     *     ink_ml_total: float,
     *     pouch_count_total: int,
     *     unit_price: float,
     *     total_price: float,
     *     rush_fee: float,
     *     effective_dpi: float|null,
     *     dpi_status: string,
     *     dpi_warning: bool,
     *     min_recommended_dpi: int,
     *     specifications: array<string, mixed>,
     *     custom_fields_data: array<string, string>
     * }
     *
     * @throws ValidationException
     */
    public function calculate(PrintShop $shop, array $input): array
    {
        $config = RushIdPhotoConfig::where('print_shop_id', $shop->id)->first();
        $packages = $config ? $config->resolvedIdPackages() : RushIdPhotoConfig::defaultIdPackages();
        $photoSizes = $config ? $config->resolvedPhotoSizes() : RushIdPhotoConfig::defaultPhotoSizes();
        $finishes = $config ? $config->resolvedPaperFinishes() : RushIdPhotoConfig::defaultPaperFinishes();
        $bulkTiers = $config ? $config->resolvedBulkTiers() : RushIdPhotoConfig::defaultBulkTiers();

        $orderMode = (string) ($input['order_mode'] ?? RushIdPhotoConfig::MODE_ID_PACKAGE);
        if (! in_array($orderMode, [
            RushIdPhotoConfig::MODE_ID_PACKAGE,
            RushIdPhotoConfig::MODE_ID_CUSTOM_MIX,
            RushIdPhotoConfig::MODE_PHOTO_PRINT,
        ], true)) {
            $orderMode = RushIdPhotoConfig::MODE_ID_PACKAGE;
        }

        $copiesCount = max(1, (int) ($input['copies_count'] ?? 1));

        // Paper finish resolution
        $finishKey = (string) ($input['paper_finish'] ?? ($finishes[0]['key'] ?? 'glossy'));
        $finish = null;
        foreach ($finishes as $entry) {
            if ($entry['key'] === $finishKey) {
                $finish = $entry;
                break;
            }
        }
        $finish ??= $finishes[0];

        $packageKey = null;
        $photoSizeKey = null;
        $slots = [];
        $totalPieces = 0;
        $sheetSize = '4R';
        $sheetsPerSet = 1;
        $sheetsRequired = 1;
        $baseSubtotal = 0.0;
        $bulkDiscountPercent = 0.0;
        $bulkDiscountAmount = 0.0;
        $displayLabel = 'Rush ID';
        $targetWidthIn = 2.0;
        $targetHeightIn = 2.0;
        $fitMode = (string) ($input['fit_mode'] ?? 'fill');
        if (! in_array($fitMode, ['fill', 'fit', 'white_border'], true)) {
            $fitMode = 'fill';
        }

        if ($orderMode === RushIdPhotoConfig::MODE_ID_PACKAGE) {
            $activePackages = array_values(array_filter($packages, static fn (array $p): bool => (bool) $p['is_active']));
            if ($activePackages === []) {
                $activePackages = RushIdPhotoConfig::defaultIdPackages();
            }

            $requestedKey = (string) ($input['package_key'] ?? $activePackages[0]['key']);
            $selectedPkg = null;
            foreach ($activePackages as $pkg) {
                if ($pkg['key'] === $requestedKey) {
                    $selectedPkg = $pkg;
                    break;
                }
            }
            if ($selectedPkg === null) {
                throw ValidationException::withMessages([
                    'package_key' => 'Selected Rush ID package is not available at this shop.',
                ]);
            }

            $packageKey = (string) $selectedPkg['key'];
            $displayLabel = (string) $selectedPkg['name'];
            $sheetSize = in_array(strtoupper((string) $selectedPkg['sheet_size']), ['4R', '5R', 'A4'], true)
                ? strtoupper((string) $selectedPkg['sheet_size'])
                : '4R';
            $slots = $this->normalizeSlots($selectedPkg['slots']);
            $totalPieces = array_sum($slots) * $copiesCount;
            $sheetsPerSet = max(1, $this->computeSheetsNeededForSlots($slots, $sheetSize));
            $sheetsRequired = $sheetsPerSet * $copiesCount;
            $baseSubtotal = round((float) $selectedPkg['price'] * $copiesCount, 2);
            [$targetWidthIn, $targetHeightIn] = $this->largestSlotDimensions($slots);
        } elseif ($orderMode === RushIdPhotoConfig::MODE_ID_CUSTOM_MIX) {
            if ($config && ! $config->allow_custom_mix) {
                throw ValidationException::withMessages([
                    'order_mode' => 'Custom ID mixes are currently disabled at this shop.',
                ]);
            }

            $rawSlots = is_array($input['slots'] ?? null) ? $input['slots'] : [];
            $slots = $this->normalizeSlots($rawSlots);
            $piecesPerSet = array_sum($slots);

            if ($piecesPerSet <= 0) {
                throw ValidationException::withMessages([
                    'slots' => 'Select at least one ID photo quantity (1x1, 1.5x1.5, 2x2, or Passport) for your custom mix.',
                ]);
            }

            $requestedSheet = strtoupper((string) ($input['sheet_size'] ?? '4R'));
            $sheetSize = in_array($requestedSheet, ['4R', 'A4'], true) ? $requestedSheet : '4R';
            $sheetsPerSet = max(1, $this->computeSheetsNeededForSlots($slots, $sheetSize));
            $sheetsRequired = $sheetsPerSet * $copiesCount;
            $totalPieces = $piecesPerSet * $copiesCount;

            $sheetBasePrice = $sheetSize === 'A4'
                ? ($config ? (float) $config->custom_mix_base_a4_price : 95.00)
                : ($config ? (float) $config->custom_mix_base_4r_price : 55.00);

            $baseSubtotal = round($sheetBasePrice * $sheetsRequired, 2);
            $displayLabel = "Custom Mix ({$this->formatSlotSummary($slots)})";
            [$targetWidthIn, $targetHeightIn] = $this->largestSlotDimensions($slots);
        } else {
            // Standard Photo Print mode
            $activeSizes = array_values(array_filter($photoSizes, static fn (array $s): bool => (bool) $s['is_active']));
            if ($activeSizes === []) {
                $activeSizes = RushIdPhotoConfig::defaultPhotoSizes();
            }

            $minQty = $config ? max(1, (int) $config->min_photo_order_qty) : 1;
            if ($copiesCount < $minQty) {
                throw ValidationException::withMessages([
                    'copies_count' => "Minimum order quantity for photo printing is {$minQty} pcs.",
                ]);
            }

            $requestedSize = (string) ($input['photo_size_key'] ?? $activeSizes[0]['key']);
            $selectedSize = null;
            foreach ($activeSizes as $size) {
                if ($size['key'] === $requestedSize) {
                    $selectedSize = $size;
                    break;
                }
            }
            if ($selectedSize === null) {
                throw ValidationException::withMessages([
                    'photo_size_key' => 'Selected photo print size is not available at this shop.',
                ]);
            }

            $photoSizeKey = (string) $selectedSize['key'];
            $displayLabel = (string) $selectedSize['name'];
            $sheetSize = in_array(strtoupper((string) $selectedSize['sheet_size']), ['4R', '5R', 'A4'], true)
                ? strtoupper((string) $selectedSize['sheet_size'])
                : '4R';
            $unitsPerSheet = max(1, (int) $selectedSize['units_per_sheet']);
            $sheetsPerSet = 1;
            $sheetsRequired = (int) ceil($copiesCount / $unitsPerSheet);
            $totalPieces = $copiesCount;

            $grossBase = round((float) $selectedSize['price'] * $copiesCount, 2);
            $bulkDiscountPercent = $this->resolveBulkDiscountPercent($copiesCount, $bulkTiers);
            $bulkDiscountAmount = $bulkDiscountPercent > 0.0
                ? round($grossBase * ($bulkDiscountPercent / 100.0), 2)
                : 0.0;
            $baseSubtotal = round(max(0.0, $grossBase - $bulkDiscountAmount), 2);
            $targetWidthIn = max(1.0, (float) $selectedSize['width_in']);
            $targetHeightIn = max(1.0, (float) $selectedSize['height_in']);
        }

        // Paper finish surcharge per consumed physical sheet
        $finishSurchargePerSheet = max(0.0, (float) $finish['surcharge_per_sheet']);
        $finishSurcharge = round($finishSurchargePerSheet * $sheetsRequired, 2);

        // Studio Edits & Add-ons (primarily for ID modes, softcopy/cutting also allowed where requested)
        $isIdMode = $orderMode !== RushIdPhotoConfig::MODE_PHOTO_PRINT;
        $backgroundColor = (string) ($input['background_color'] ?? 'keep_original');
        if (! in_array($backgroundColor, ['keep_original', 'white', 'royal_blue', 'red', 'light_grey'], true)) {
            $backgroundColor = 'keep_original';
        }
        $needsBgRemoval = $isIdMode && ((bool) ($input['needs_bg_removal'] ?? false) || $backgroundColor !== 'keep_original');

        $needsFormalAttire = $isIdMode && (bool) ($input['needs_formal_attire'] ?? false);
        $attireStyle = null;
        if ($needsFormalAttire) {
            $rawAttire = trim((string) ($input['attire_style'] ?? 'coat_tie'));
            $attireStyle = $rawAttire !== '' ? $rawAttire : 'coat_tie';
        }

        $nametagText = $isIdMode ? trim((string) ($input['nametag_text'] ?? '')) : '';
        $includeNametag = $isIdMode && ((bool) ($input['include_nametag'] ?? false) || $nametagText !== '');
        if (! $includeNametag) {
            $nametagText = '';
        }

        $includeSoftcopy = (bool) ($input['include_softcopy'] ?? false);
        $includeCutting = $isIdMode ? (bool) ($input['include_cutting'] ?? true) : (bool) ($input['include_cutting'] ?? false);

        $bgFee = $needsBgRemoval ? ($config ? (float) $config->bg_change_fee : 15.00) : 0.0;
        $attireFee = $needsFormalAttire ? ($config ? (float) $config->formal_attire_fee : 30.00) : 0.0;
        $nametagFee = $includeNametag ? ($config ? (float) $config->nametag_fee : 10.00) : 0.0;
        $softcopyFee = $includeSoftcopy ? ($config ? (float) $config->softcopy_fee : 20.00) : 0.0;
        $cuttingFee = $includeCutting ? ($config ? (float) $config->cutting_fee : 0.00) : 0.0;

        $studioEditsSubtotal = round($bgFee + $attireFee + $nametagFee + $softcopyFee + $cuttingFee, 2);

        $totalPrice = round($baseSubtotal + $finishSurcharge + $studioEditsSubtotal, 2);
        $unitPrice = round($totalPrice / max(1, $copiesCount), 2);

        // Paper inventory item lookup by sheet size (4R, 5R, A4)
        $paperInvKey = match ($sheetSize) {
            'A4' => 'inventory_item_id_a4',
            '5R' => 'inventory_item_id_5r',
            default => 'inventory_item_id_4r',
        };
        $paperInventoryItemId = $finish[$paperInvKey];

        // Ink & packaging pouch BOQ calculations
        $inkPerSheet = $sheetSize === 'A4'
            ? ($config ? max(0.0, (float) $config->bom_ink_ml_per_a4_sheet) : 2.50)
            : ($config ? max(0.0, (float) $config->bom_ink_ml_per_4r_sheet) : 0.80);
        $inkMlTotal = round($sheetsRequired * $inkPerSheet, 2);
        $pouchCountTotal = $isIdMode ? $copiesCount : max(1, (int) ceil($copiesCount / 10));

        // 300 DPI preflight check
        $minDpi = $config ? max(100, (int) $config->min_recommended_dpi) : 240;
        $effectiveDpi = null;
        $dpiStatus = 'unknown';
        $dpiWarning = false;

        $imgWidth = is_numeric($input['image_width_px'] ?? null) ? (int) $input['image_width_px'] : 0;
        $imgHeight = is_numeric($input['image_height_px'] ?? null) ? (int) $input['image_height_px'] : 0;

        if ($imgWidth > 0 && $imgHeight > 0) {
            // Evaluate best orientation match so portrait/landscape photos aren't falsely penalized
            $dpiNormal = min($imgWidth / $targetWidthIn, $imgHeight / $targetHeightIn);
            $dpiRotated = min($imgWidth / $targetHeightIn, $imgHeight / $targetWidthIn);
            $effectiveDpi = round(max($dpiNormal, $dpiRotated), 1);

            if ($effectiveDpi >= $minDpi) {
                $dpiStatus = 'optimal';
                $dpiWarning = false;
            } elseif ($effectiveDpi >= 150.0) {
                $dpiStatus = 'acceptable';
                $dpiWarning = false;
            } else {
                $dpiStatus = 'warning';
                $dpiWarning = true;
            }
        }

        $bgLabel = match ($backgroundColor) {
            'white' => 'Plain White',
            'royal_blue' => 'Royal Blue',
            'red' => 'Red',
            'light_grey' => 'Light Grey (UK/Schengen)',
            default => 'Keep Original',
        };

        $attireLabel = match ($attireStyle) {
            'coat_tie' => 'Coat & Tie (Men)',
            'blazer_blouse' => 'Blazer & Collared Blouse (Women)',
            'barong' => 'Filipiniana / Barong Tagalog',
            'polo_collar' => 'Collared Polo Shirt',
            default => $attireStyle ? ucwords(str_replace('_', ' ', $attireStyle)) : null,
        };

        $specifications = [
            'order_mode' => $orderMode,
            'display_label' => $displayLabel,
            'package_key' => $packageKey,
            'photo_size_key' => $photoSizeKey,
            'slots' => $slots,
            'slots_summary' => $slots !== [] ? $this->formatSlotSummary($slots) : null,
            'total_pieces' => $totalPieces,
            'sheet_size' => $sheetSize,
            'sheets_per_set' => $sheetsPerSet,
            'sheets_required' => $sheetsRequired,
            'paper_finish_key' => (string) $finish['key'],
            'paper_finish_name' => (string) $finish['name'],
            'paper_gsm' => (int) $finish['gsm'],
            'paper_inventory_item_id' => $paperInventoryItemId,
            'fit_mode' => $fitMode,
            'background_color' => $backgroundColor,
            'background_label' => $bgLabel,
            'needs_bg_removal' => $needsBgRemoval,
            'needs_formal_attire' => $needsFormalAttire,
            'attire_style' => $attireStyle,
            'attire_label' => $attireLabel,
            'include_nametag' => $includeNametag,
            'nametag_text' => $nametagText !== '' ? $nametagText : null,
            'include_softcopy' => $includeSoftcopy,
            'include_cutting' => $includeCutting,
            'bulk_discount_percent' => $bulkDiscountPercent,
            'ink_ml_total' => $inkMlTotal,
            'pouch_count_total' => $pouchCountTotal,
            'effective_dpi' => $effectiveDpi,
            'dpi_status' => $dpiStatus,
            'dpi_warning' => $dpiWarning,
            'sheet_rendered_client' => (bool) ($input['sheet_rendered_client'] ?? false),
        ];

        $customFields = [
            'service_key' => 'rush_id_photo',
            'Mode' => match ($orderMode) {
                RushIdPhotoConfig::MODE_ID_PACKAGE => 'Rush ID Package',
                RushIdPhotoConfig::MODE_ID_CUSTOM_MIX => 'Custom Rush ID Mix',
                default => 'Standard Photo Printing',
            },
            'Selection' => $displayLabel,
            'Paper & Sheets' => "{$sheetsRequired} x {$sheetSize} ({$finish['name']})",
            'Total Prints' => "{$totalPieces} pcs",
        ];

        if ($needsBgRemoval) {
            $customFields['Background Edit'] = $bgLabel;
        }
        if ($needsFormalAttire && $attireLabel !== null) {
            $customFields['Formal Attire'] = $attireLabel;
        }
        if ($includeNametag && $nametagText !== '') {
            $customFields['Nametag'] = $nametagText;
        }
        if ($includeSoftcopy) {
            $customFields['Softcopy'] = '300 DPI Digital Copy Included';
        }
        if (! $isIdMode) {
            $customFields['Crop / Fit'] = match ($fitMode) {
                'fit' => 'Fit Entire Photo',
                'white_border' => 'White Border (3mm)',
                default => 'Fill Frame (Borderless)',
            };
        }

        return [
            'order_mode' => $orderMode,
            'display_label' => $displayLabel,
            'package_key' => $packageKey,
            'photo_size_key' => $photoSizeKey,
            'slots' => $slots,
            'total_pieces' => $totalPieces,
            'sheet_size' => $sheetSize,
            'sheets_per_set' => $sheetsPerSet,
            'sheets_required' => $sheetsRequired,
            'copies_count' => $copiesCount,
            'paper_finish_key' => (string) $finish['key'],
            'paper_finish_name' => (string) $finish['name'],
            'paper_inventory_item_id' => $paperInventoryItemId,
            'fit_mode' => $fitMode,
            'base_subtotal' => $baseSubtotal,
            'bulk_discount_percent' => $bulkDiscountPercent,
            'bulk_discount_amount' => $bulkDiscountAmount,
            'finish_surcharge' => $finishSurcharge,
            'studio_edits_subtotal' => $studioEditsSubtotal,
            'background_color' => $backgroundColor,
            'needs_bg_removal' => $needsBgRemoval,
            'needs_formal_attire' => $needsFormalAttire,
            'attire_style' => $attireStyle,
            'include_nametag' => $includeNametag,
            'nametag_text' => $nametagText !== '' ? $nametagText : null,
            'include_softcopy' => $includeSoftcopy,
            'include_cutting' => $includeCutting,
            'ink_ml_total' => $inkMlTotal,
            'pouch_count_total' => $pouchCountTotal,
            'unit_price' => $unitPrice,
            'total_price' => $totalPrice,
            'rush_fee' => $config ? (float) $config->rush_fee : 30.00,
            'effective_dpi' => $effectiveDpi,
            'dpi_status' => $dpiStatus,
            'dpi_warning' => $dpiWarning,
            'min_recommended_dpi' => $minDpi,
            'specifications' => $specifications,
            'custom_fields_data' => $customFields,
        ];
    }

    /**
     * Shelf-packing sheet count estimator for mixed ID slots on a 4R (4x6") or A4 (8.27x11.69") sheet.
     * Uses exact physical dimensions + 0.08" cut-mark spacing so shop paper BOQ reflects real gang-sheet packing.
     *
     * @param  array<string, int>  $slots
     */
    public function computeSheetsNeededForSlots(array $slots, string $sheetSize): int
    {
        $standards = RushIdPhotoConfig::standardIdSizes();
        $isA4 = $sheetSize === 'A4';
        $sheetW = $isA4 ? 8.27 : 4.0;
        $sheetH = $isA4 ? 11.69 : 6.0;
        // Borderless 4R prints edge-to-edge (fitting 2x3 = 6 pcs of 2x2 cleanly); A4 leaves standard 0.15" printer margin
        $margin = $isA4 ? 0.15 : 0.0;
        $gap = $isA4 ? 0.08 : 0.0;
        $usableW = $sheetW - (2 * $margin);
        $usableH = $sheetH - (2 * $margin);

        /** @var array<int, array{w: float, h: float}> $rects */
        $rects = [];
        foreach ($slots as $sizeKey => $qty) {
            if ($qty <= 0 || ! isset($standards[$sizeKey])) {
                continue;
            }
            $spec = $standards[$sizeKey];
            for ($i = 0; $i < $qty; $i++) {
                $rects[] = ['w' => $spec['width_in'], 'h' => $spec['height_in']];
            }
        }

        if ($rects === []) {
            return 1;
        }

        // Sort tallest-first for deterministic shelf packing (matches JS canvas packer)
        usort($rects, static fn (array $a, array $b): int => ($b['h'] <=> $a['h']) ?: ($b['w'] <=> $a['w']));

        $sheets = 1;
        $cursorX = 0.0;
        $cursorY = 0.0;
        $rowHeight = 0.0;

        foreach ($rects as $rect) {
            if ($cursorX > 0.0 && ($cursorX + $gap + $rect['w']) > ($usableW + 0.02)) {
                $cursorX = 0.0;
                $cursorY += $rowHeight + $gap;
                $rowHeight = 0.0;
            }

            if ($cursorY > 0.0 && ($cursorY + $rect['h']) > ($usableH + 0.02)) {
                $sheets++;
                $cursorX = 0.0;
                $cursorY = 0.0;
                $rowHeight = 0.0;
            }

            $cursorX += ($cursorX > 0.0 ? $gap : 0.0) + $rect['w'];
            $rowHeight = max($rowHeight, $rect['h']);
        }

        return $sheets;
    }

    /**
     * @param  array<mixed>  $rawSlots
     * @return array<string, int>
     */
    protected function normalizeSlots(array $rawSlots): array
    {
        $allowed = array_keys(RushIdPhotoConfig::standardIdSizes());
        $clean = [];

        foreach ($allowed as $key) {
            $qty = isset($rawSlots[$key]) && is_numeric($rawSlots[$key]) ? max(0, min(60, (int) $rawSlots[$key])) : 0;
            if ($qty > 0) {
                $clean[$key] = $qty;
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, int>  $slots
     * @return array{0: float, 1: float}
     */
    protected function largestSlotDimensions(array $slots): array
    {
        $standards = RushIdPhotoConfig::standardIdSizes();
        $maxW = 2.0;
        $maxH = 2.0;
        $maxArea = 0.0;

        foreach ($slots as $key => $qty) {
            if ($qty <= 0 || ! isset($standards[$key])) {
                continue;
            }
            $area = $standards[$key]['width_in'] * $standards[$key]['height_in'];
            if ($area > $maxArea) {
                $maxArea = $area;
                $maxW = $standards[$key]['width_in'];
                $maxH = $standards[$key]['height_in'];
            }
        }

        return [$maxW, $maxH];
    }

    /**
     * @param  array<string, int>  $slots
     */
    protected function formatSlotSummary(array $slots): string
    {
        $labels = [
            '1x1' => '1x1',
            '1.5x1.5' => '1.5x1.5',
            '2x2' => '2x2',
            'passport_35x45' => 'Passport',
        ];

        $parts = [];
        foreach ($slots as $key => $qty) {
            if ($qty > 0) {
                $parts[] = "{$qty}x ".($labels[$key] ?? $key);
            }
        }

        return implode(' + ', $parts);
    }

    /**
     * @param  array<int, array{min_qty: int, discount_percent: float}>  $bulkTiers
     */
    protected function resolveBulkDiscountPercent(int $qty, array $bulkTiers): float
    {
        $best = 0.0;
        foreach ($bulkTiers as $tier) {
            $minQty = max(1, (int) $tier['min_qty']);
            $pct = max(0.0, min(80.0, (float) $tier['discount_percent']));
            if ($qty >= $minQty && $pct > $best) {
                $best = $pct;
            }
        }

        return $best;
    }
}
