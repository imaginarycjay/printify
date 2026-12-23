<?php

namespace App\Services;

use App\Models\CatalogProduct;
use App\Models\CatalogProductAddon;
use App\Models\CatalogProductBom;
use App\Models\CatalogProductFormField;
use App\Models\CatalogProductOptionGroup;
use App\Models\CatalogProductVariant;
use App\Models\InventoryItem;
use App\Models\PrintShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogProductTemplateService
{
    /**
     * Starter templates tailored to real-world Philippine print shops.
     *
     * @return array<string, array{
     *     key: string,
     *     name: string,
     *     category: string,
     *     description: string,
     *     icon: string,
     *     pricing_mode: string,
     *     min_area_units: float,
     *     unit_label: string,
     *     requires_artwork: string,
     *     allowed_file_types: array<int, string>,
     *     lead_time_days: int,
     *     bulk_tiers: array<int, array{min_qty: int, unit_price: float}>,
     *     variants: array<int, array{name: string, sku: string, cost_price: float, selling_price: float, unit_label: string, is_default: bool, bom_match?: string}>,
     *     option_groups: array<int, array{name: string, selection_type: string, pricing_type: string, is_required: bool, choices: array<int, array{label: string, price_delta: float}>}>,
     *     addons: array<int, array{name: string, selling_price: float, cost_price: float, is_required: bool, allow_multiple: bool, bom_match?: string}>,
     *     form_fields: array<int, array{section_name: string, field_key: string, label: string, field_type: string, is_required: bool, placeholder: string, options?: array<int, string>}>
     * }>
     */
    public static function templates(): array
    {
        return [
            'pvc_id' => [
                'key' => 'pvc_id',
                'name' => 'PVC ID Cards & Lanyards',
                'category' => 'ID & Cards',
                'description' => 'High-resolution glossy PVC identification cards with optional ID case and lanyard accessories.',
                'icon' => 'identification',
                'pricing_mode' => CatalogProduct::PRICING_TIERED,
                'min_area_units' => 1.0,
                'unit_label' => 'card',
                'requires_artwork' => CatalogProduct::ARTWORK_OPTIONAL,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [
                    ['min_qty' => 1, 'unit_price' => 120.00],
                    ['min_qty' => 20, 'unit_price' => 95.00],
                    ['min_qty' => 100, 'unit_price' => 75.00],
                ],
                'variants' => [
                    ['name' => 'Standard CR80 PVC (0.76mm)', 'sku' => 'PVC-CR80', 'cost_price' => 22.00, 'selling_price' => 120.00, 'unit_label' => 'card', 'is_default' => true, 'bom_match' => 'pvc'],
                    ['name' => 'RFID / Proximity PVC Card', 'sku' => 'PVC-RFID', 'cost_price' => 45.00, 'selling_price' => 180.00, 'unit_label' => 'card', 'is_default' => false, 'bom_match' => 'pvc'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Print Sides',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'Single-Sided Print', 'price_delta' => 0.00],
                            ['label' => 'Back-to-Back Print', 'price_delta' => 30.00],
                        ],
                    ],
                ],
                'addons' => [
                    ['name' => 'Clear Vertical ID Case', 'selling_price' => 15.00, 'cost_price' => 5.00, 'is_required' => false, 'allow_multiple' => true, 'bom_match' => 'id case'],
                    ['name' => 'Plain Lanyard with Metal Hook', 'selling_price' => 25.00, 'cost_price' => 8.00, 'is_required' => false, 'allow_multiple' => true, 'bom_match' => 'lanyard'],
                    ['name' => 'Custom Sublimation Lanyard', 'selling_price' => 75.00, 'cost_price' => 30.00, 'is_required' => false, 'allow_multiple' => true, 'bom_match' => 'lanyard'],
                ],
                'form_fields' => [
                    ['section_name' => 'ID Holder Details', 'field_key' => 'full_name', 'label' => 'Cardholder Name / List Reference', 'field_type' => 'text', 'is_required' => true, 'placeholder' => 'e.g. Juan Dela Cruz or attach CSV/PDF list'],
                    ['section_name' => 'ID Holder Details', 'field_key' => 'department_id', 'label' => 'Department / Course / ID Number', 'field_type' => 'text', 'is_required' => false, 'placeholder' => 'e.g. BSCS / 2026-00142'],
                ],
            ],
            'sticker' => [
                'key' => 'sticker',
                'name' => 'Sticker & Label Printing',
                'category' => 'Stickers & Labels',
                'description' => 'Machine-cut vinyl, glossy, matte, or transparent waterproof sticker labels for packaging and decals.',
                'icon' => 'tag',
                'pricing_mode' => CatalogProduct::PRICING_TIERED,
                'min_area_units' => 1.0,
                'unit_label' => 'A4 sheet',
                'requires_artwork' => CatalogProduct::ARTWORK_REQUIRED,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [
                    ['min_qty' => 1, 'unit_price' => 55.00],
                    ['min_qty' => 10, 'unit_price' => 45.00],
                    ['min_qty' => 50, 'unit_price' => 35.00],
                ],
                'variants' => [
                    ['name' => 'Glossy Vinyl Waterproof (A4 Sheet)', 'sku' => 'STK-GLS-A4', 'cost_price' => 14.00, 'selling_price' => 55.00, 'unit_label' => 'A4 sheet', 'is_default' => true, 'bom_match' => 'sticker'],
                    ['name' => 'Matte Vinyl Waterproof (A4 Sheet)', 'sku' => 'STK-MAT-A4', 'cost_price' => 15.00, 'selling_price' => 60.00, 'unit_label' => 'A4 sheet', 'is_default' => false, 'bom_match' => 'sticker'],
                    ['name' => 'Transparent Clear Sticker (A4 Sheet)', 'sku' => 'STK-CLR-A4', 'cost_price' => 18.00, 'selling_price' => 70.00, 'unit_label' => 'A4 sheet', 'is_default' => false, 'bom_match' => 'sticker'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Cut Style',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'Uncut Flat Sheet', 'price_delta' => 0.00],
                            ['label' => 'Kiss-Cut (Peel from Sheet)', 'price_delta' => 15.00],
                            ['label' => 'Die-Cut (Individual Pieces)', 'price_delta' => 25.00],
                        ],
                    ],
                    [
                        'name' => 'Photo Top Lamination',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => false,
                        'choices' => [
                            ['label' => 'None', 'price_delta' => 0.00],
                            ['label' => 'Matte Cold Laminate', 'price_delta' => 15.00],
                            ['label' => 'Glossy Cold Laminate', 'price_delta' => 15.00],
                            ['label' => 'Glitter / Holographic Top', 'price_delta' => 25.00],
                        ],
                    ],
                ],
                'addons' => [],
                'form_fields' => [
                    ['section_name' => 'Cut Dimensions', 'field_key' => 'label_size', 'label' => 'Individual Sticker Size', 'field_type' => 'text', 'is_required' => true, 'placeholder' => 'e.g. 2x2 inch circle, 3x1 inch rectangle'],
                ],
            ],
            'tshirt' => [
                'key' => 'tshirt',
                'name' => 'Custom T-Shirt & Apparel Printing',
                'category' => 'Apparel & Merch',
                'description' => 'DTF, sublimation, and vinyl apparel customization for org shirts, events, and uniforms.',
                'icon' => 'sparkles',
                'pricing_mode' => CatalogProduct::PRICING_FIXED,
                'min_area_units' => 1.0,
                'unit_label' => 'shirt',
                'requires_artwork' => CatalogProduct::ARTWORK_REQUIRED,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 3,
                'bulk_tiers' => [],
                'variants' => [
                    ['name' => 'Cotton Round Neck Shirt', 'sku' => 'TSH-COT', 'cost_price' => 115.00, 'selling_price' => 280.00, 'unit_label' => 'shirt', 'is_default' => true, 'bom_match' => 'shirt'],
                    ['name' => 'Drifit Full Sublimation Shirt', 'sku' => 'TSH-DRI', 'cost_price' => 135.00, 'selling_price' => 320.00, 'unit_label' => 'shirt', 'is_default' => false, 'bom_match' => 'shirt'],
                    ['name' => 'Honeycomb Polo Shirt', 'sku' => 'TSH-POL', 'cost_price' => 195.00, 'selling_price' => 420.00, 'unit_label' => 'shirt', 'is_default' => false, 'bom_match' => 'shirt'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Print Method',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'DTF Full Color Transfer', 'price_delta' => 0.00],
                            ['label' => 'Sublimation (Light/Drifit)', 'price_delta' => 0.00],
                            ['label' => 'Heat-Transfer Vinyl (HTV)', 'price_delta' => 20.00],
                        ],
                    ],
                    [
                        'name' => 'Garment Size',
                        'selection_type' => CatalogProductOptionGroup::SELECT_DROPDOWN,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'XS / S / M / L / XL', 'price_delta' => 0.00],
                            ['label' => '2XL (+₱30)', 'price_delta' => 30.00],
                            ['label' => '3XL (+₱50)', 'price_delta' => 50.00],
                        ],
                    ],
                ],
                'addons' => [
                    ['name' => 'Back Print / Second Placement', 'selling_price' => 80.00, 'cost_price' => 25.00, 'is_required' => false, 'allow_multiple' => false],
                    ['name' => 'Custom Name / Jersey Number', 'selling_price' => 50.00, 'cost_price' => 15.00, 'is_required' => false, 'allow_multiple' => false],
                ],
                'form_fields' => [
                    ['section_name' => 'Shirt Breakdown', 'field_key' => 'shirt_color_and_sizes', 'label' => 'Shirt Color & Size Breakdown', 'field_type' => 'textarea', 'is_required' => true, 'placeholder' => 'e.g. Black: 5x M, 3x L, 2x XL'],
                ],
            ],
            'mug' => [
                'key' => 'mug',
                'name' => 'Personalized Mugs & Tumblers',
                'category' => 'Apparel & Merch',
                'description' => 'Sublimation ceramic mugs, color-changing magic mugs, and insulated tumblers.',
                'icon' => 'beaker',
                'pricing_mode' => CatalogProduct::PRICING_TIERED,
                'min_area_units' => 1.0,
                'unit_label' => 'piece',
                'requires_artwork' => CatalogProduct::ARTWORK_OPTIONAL,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [
                    ['min_qty' => 1, 'unit_price' => 150.00],
                    ['min_qty' => 12, 'unit_price' => 125.00],
                    ['min_qty' => 50, 'unit_price' => 105.00],
                ],
                'variants' => [
                    ['name' => 'White Ceramic Mug (11oz)', 'sku' => 'MUG-W11', 'cost_price' => 45.00, 'selling_price' => 150.00, 'unit_label' => 'piece', 'is_default' => true, 'bom_match' => 'mug'],
                    ['name' => 'Magic Color-Changing Mug', 'sku' => 'MUG-MAG', 'cost_price' => 85.00, 'selling_price' => 220.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'mug'],
                    ['name' => 'Inner-Color Two-Tone Mug', 'sku' => 'MUG-2T', 'cost_price' => 60.00, 'selling_price' => 175.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'mug'],
                ],
                'option_groups' => [],
                'addons' => [
                    ['name' => 'White Gift Box', 'selling_price' => 15.00, 'cost_price' => 6.00, 'is_required' => false, 'allow_multiple' => true, 'bom_match' => 'box'],
                    ['name' => 'Ribbon & Thank-You Tag', 'selling_price' => 20.00, 'cost_price' => 6.00, 'is_required' => false, 'allow_multiple' => true],
                ],
                'form_fields' => [
                    ['section_name' => 'Personalization', 'field_key' => 'custom_text', 'label' => 'Text / Name to Print (Optional)', 'field_type' => 'text', 'is_required' => false, 'placeholder' => 'e.g. Best Teacher Ever - Batch 2026'],
                ],
            ],
            'trophy' => [
                'key' => 'trophy',
                'name' => 'Tokens, Plaques & Trophies',
                'category' => 'Awards & Tokens',
                'description' => 'Custom engraved acrylic plaques, wooden recognition plaques, and sports trophies.',
                'icon' => 'trophy',
                'pricing_mode' => CatalogProduct::PRICING_FIXED,
                'min_area_units' => 1.0,
                'unit_label' => 'piece',
                'requires_artwork' => CatalogProduct::ARTWORK_OPTIONAL,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 3,
                'bulk_tiers' => [],
                'variants' => [
                    ['name' => 'Clear Acrylic Plaque (6 inch)', 'sku' => 'PLQ-ACR-6', 'cost_price' => 180.00, 'selling_price' => 450.00, 'unit_label' => 'piece', 'is_default' => true, 'bom_match' => 'plaque'],
                    ['name' => 'Clear Acrylic Plaque (8 inch)', 'sku' => 'PLQ-ACR-8', 'cost_price' => 260.00, 'selling_price' => 650.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'plaque'],
                    ['name' => 'Classic Wooden Plaque (7x9)', 'sku' => 'PLQ-WD-79', 'cost_price' => 290.00, 'selling_price' => 700.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'plaque'],
                    ['name' => 'Gold Cup Trophy (12 inch)', 'sku' => 'TRP-CUP-12', 'cost_price' => 350.00, 'selling_price' => 850.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'trophy'],
                ],
                'option_groups' => [],
                'addons' => [
                    ['name' => 'Velvet Presentation Box', 'selling_price' => 150.00, 'cost_price' => 65.00, 'is_required' => false, 'allow_multiple' => true, 'bom_match' => 'box'],
                ],
                'form_fields' => [
                    ['section_name' => 'Engraving Details', 'field_key' => 'recipient_name', 'label' => 'Recipient Name / Title', 'field_type' => 'text', 'is_required' => true, 'placeholder' => 'e.g. Dr. Maria Santos'],
                    ['section_name' => 'Engraving Details', 'field_key' => 'citation_text', 'label' => 'Citation & Event Date', 'field_type' => 'textarea', 'is_required' => true, 'placeholder' => 'Exact wording to engrave/print on the plaque'],
                ],
            ],
            'calling_cards' => [
                'key' => 'calling_cards',
                'name' => 'Calling / Business Cards (100 pcs/box)',
                'category' => 'ID & Cards',
                'description' => 'Crisp full-color business and calling cards packed 100 pcs per protective box.',
                'icon' => 'credit-card',
                'pricing_mode' => CatalogProduct::PRICING_TIERED,
                'min_area_units' => 1.0,
                'unit_label' => 'box (100 pcs)',
                'requires_artwork' => CatalogProduct::ARTWORK_REQUIRED,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [
                    ['min_qty' => 1, 'unit_price' => 250.00],
                    ['min_qty' => 3, 'unit_price' => 220.00],
                    ['min_qty' => 5, 'unit_price' => 190.00],
                ],
                'variants' => [
                    ['name' => '250gsm Matte/Glossy Cardstock', 'sku' => 'CRD-250', 'cost_price' => 70.00, 'selling_price' => 250.00, 'unit_label' => 'box (100 pcs)', 'is_default' => true, 'bom_match' => 'cardstock'],
                    ['name' => '300gsm Thick Premium Cardstock', 'sku' => 'CRD-300', 'cost_price' => 90.00, 'selling_price' => 300.00, 'unit_label' => 'box (100 pcs)', 'is_default' => false, 'bom_match' => 'cardstock'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Print Sides',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'One-Sided', 'price_delta' => 0.00],
                            ['label' => 'Back-to-Back', 'price_delta' => 60.00],
                        ],
                    ],
                    [
                        'name' => 'Corner Finish',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => false,
                        'choices' => [
                            ['label' => 'Sharp Square Corners', 'price_delta' => 0.00],
                            ['label' => 'Rounded Corners', 'price_delta' => 40.00],
                        ],
                    ],
                ],
                'addons' => [],
                'form_fields' => [
                    ['section_name' => 'Card Specs', 'field_key' => 'notes', 'label' => 'Bleed / Layout Notes (Optional)', 'field_type' => 'text', 'is_required' => false, 'placeholder' => 'Standard 3.5 x 2 inch PH calling card'],
                ],
            ],
            'flyers_brochures' => [
                'key' => 'flyers_brochures',
                'name' => 'Flyers, Brochures & Invitations',
                'category' => 'Marketing Print',
                'description' => 'Full-color event flyers, folded brochures, and specialty invitations printed on C2S stock.',
                'icon' => 'newspaper',
                'pricing_mode' => CatalogProduct::PRICING_TIERED,
                'min_area_units' => 1.0,
                'unit_label' => 'piece',
                'requires_artwork' => CatalogProduct::ARTWORK_REQUIRED,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [
                    ['min_qty' => 1, 'unit_price' => 18.00],
                    ['min_qty' => 50, 'unit_price' => 12.00],
                    ['min_qty' => 200, 'unit_price' => 8.50],
                ],
                'variants' => [
                    ['name' => 'A5 Flyer (C2S 120gsm)', 'sku' => 'FLY-A5-120', 'cost_price' => 3.50, 'selling_price' => 12.00, 'unit_label' => 'piece', 'is_default' => true, 'bom_match' => 'paper'],
                    ['name' => 'A4 Brochure (C2S 170gsm)', 'sku' => 'FLY-A4-170', 'cost_price' => 6.00, 'selling_price' => 18.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'paper'],
                    ['name' => 'Heavy Invitation (C2S 220gsm)', 'sku' => 'INV-220', 'cost_price' => 8.00, 'selling_price' => 25.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'paper'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Folding',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => false,
                        'choices' => [
                            ['label' => 'Flat (No Fold)', 'price_delta' => 0.00],
                            ['label' => 'Bi-Fold (Half Fold)', 'price_delta' => 2.00],
                            ['label' => 'Tri-Fold Brochure', 'price_delta' => 3.50],
                        ],
                    ],
                ],
                'addons' => [],
                'form_fields' => [],
            ],
            'certificates' => [
                'key' => 'certificates',
                'name' => 'Certificates, Diplomas & Framing',
                'category' => 'Awards & Tokens',
                'description' => 'Parchment and specialty cardstock certificates with optional gold foil seals and wooden frames.',
                'icon' => 'academic-cap',
                'pricing_mode' => CatalogProduct::PRICING_FIXED,
                'min_area_units' => 1.0,
                'unit_label' => 'piece',
                'requires_artwork' => CatalogProduct::ARTWORK_OPTIONAL,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 1,
                'bulk_tiers' => [],
                'variants' => [
                    ['name' => 'A4 Parchment Certificate', 'sku' => 'CRT-PRC-A4', 'cost_price' => 8.00, 'selling_price' => 35.00, 'unit_label' => 'piece', 'is_default' => true, 'bom_match' => 'parchment'],
                    ['name' => 'A4 Specialty Board (220gsm)', 'sku' => 'CRT-SPC-A4', 'cost_price' => 12.00, 'selling_price' => 45.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'cardstock'],
                    ['name' => 'Framed A4 Certificate', 'sku' => 'CRT-FRM-A4', 'cost_price' => 85.00, 'selling_price' => 195.00, 'unit_label' => 'piece', 'is_default' => false, 'bom_match' => 'frame'],
                ],
                'option_groups' => [],
                'addons' => [
                    ['name' => 'Embossed Gold Foil Seal', 'selling_price' => 15.00, 'cost_price' => 4.00, 'is_required' => false, 'allow_multiple' => true],
                    ['name' => 'Clear Certificate Jacket', 'selling_price' => 25.00, 'cost_price' => 10.00, 'is_required' => false, 'allow_multiple' => true],
                ],
                'form_fields' => [
                    ['section_name' => 'Names & Batch', 'field_key' => 'names_list', 'label' => 'Recipient Names / Layout Notes', 'field_type' => 'textarea', 'is_required' => false, 'placeholder' => 'Paste list of names or attach print-ready PDF'],
                ],
            ],
            'lamination' => [
                'key' => 'lamination',
                'name' => 'Lamination & ID Encapsulation',
                'category' => 'Finishing Services',
                'description' => 'Hot pouch thermal lamination for ID cards, certificates, menus, and signage sheets.',
                'icon' => 'rectangle-stack',
                'pricing_mode' => CatalogProduct::PRICING_FIXED,
                'min_area_units' => 1.0,
                'unit_label' => 'sheet',
                'requires_artwork' => CatalogProduct::ARTWORK_NONE,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg'],
                'lead_time_days' => 1,
                'bulk_tiers' => [],
                'variants' => [
                    ['name' => 'ID Size Pouch', 'sku' => 'LAM-ID', 'cost_price' => 4.00, 'selling_price' => 20.00, 'unit_label' => 'sheet', 'is_default' => false, 'bom_match' => 'laminating'],
                    ['name' => 'A4 / Short Pouch', 'sku' => 'LAM-A4', 'cost_price' => 10.00, 'selling_price' => 40.00, 'unit_label' => 'sheet', 'is_default' => true, 'bom_match' => 'laminating'],
                    ['name' => 'Long / Legal Pouch', 'sku' => 'LAM-LNG', 'cost_price' => 12.00, 'selling_price' => 45.00, 'unit_label' => 'sheet', 'is_default' => false, 'bom_match' => 'laminating'],
                    ['name' => 'A3 Poster Pouch', 'sku' => 'LAM-A3', 'cost_price' => 22.00, 'selling_price' => 80.00, 'unit_label' => 'sheet', 'is_default' => false, 'bom_match' => 'laminating'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Film Thickness',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_UNIT,
                        'is_required' => true,
                        'choices' => [
                            ['label' => '125 micron (Standard)', 'price_delta' => 0.00],
                            ['label' => '250 micron (Extra Rigid)', 'price_delta' => 15.00],
                        ],
                    ],
                ],
                'addons' => [],
                'form_fields' => [],
            ],
            'sintra_signage' => [
                'key' => 'sintra_signage',
                'name' => 'Sintra Board & Wall Signage',
                'category' => 'Signage & Display',
                'description' => 'Rigid waterproof PVC Sintra board wall art, menu boards, and event standees priced by area.',
                'icon' => 'squares-2x2',
                'pricing_mode' => CatalogProduct::PRICING_AREA_FORMULA,
                'min_area_units' => 2.0,
                'unit_label' => 'sq.ft.',
                'requires_artwork' => CatalogProduct::ARTWORK_REQUIRED,
                'allowed_file_types' => ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => 2,
                'bulk_tiers' => [],
                'variants' => [
                    ['name' => '3mm Sintra Board + Vinyl Print', 'sku' => 'SNT-3MM', 'cost_price' => 48.00, 'selling_price' => 135.00, 'unit_label' => 'sq.ft.', 'is_default' => true, 'bom_match' => 'sintra'],
                    ['name' => '5mm Heavy Duty Sintra Board', 'sku' => 'SNT-5MM', 'cost_price' => 65.00, 'selling_price' => 175.00, 'unit_label' => 'sq.ft.', 'is_default' => false, 'bom_match' => 'sintra'],
                ],
                'option_groups' => [
                    [
                        'name' => 'Surface Lamination',
                        'selection_type' => CatalogProductOptionGroup::SELECT_RADIO,
                        'pricing_type' => CatalogProductOptionGroup::PRICE_PER_AREA,
                        'is_required' => true,
                        'choices' => [
                            ['label' => 'Matte Anti-Glare Finish', 'price_delta' => 10.00],
                            ['label' => 'Glossy Vibrant Finish', 'price_delta' => 10.00],
                        ],
                    ],
                ],
                'addons' => [
                    ['name' => '3M Double-Sided Mounting Tape', 'selling_price' => 40.00, 'cost_price' => 15.00, 'is_required' => false, 'allow_multiple' => false],
                    ['name' => 'Fold-Out Cardboard Easel Standee', 'selling_price' => 85.00, 'cost_price' => 35.00, 'is_required' => false, 'allow_multiple' => false],
                ],
                'form_fields' => [
                    ['section_name' => 'Cut & Finishing Notes', 'field_key' => 'shape_note', 'label' => 'Shape / Mounting Instructions', 'field_type' => 'text', 'is_required' => false, 'placeholder' => 'e.g. Rectangle cut, pre-drill 4 corner holes'],
                ],
            ],
        ];
    }

    /**
     * Instantiate a starter template (or blank product when $templateKey is null) inside a tenant shop.
     */
    public function instantiateForShop(PrintShop $shop, ?string $templateKey = null, ?string $customName = null): CatalogProduct
    {
        return DB::transaction(function () use ($shop, $templateKey, $customName): CatalogProduct {
            $templates = static::templates();
            $template = $templateKey !== null ? ($templates[$templateKey] ?? null) : null;

            $name = trim((string) ($customName ?? ($template['name'] ?? 'New Custom Product')));
            if ($name === '') {
                $name = 'New Custom Product';
            }

            $baseSlug = Str::slug($name) ?: 'custom-product';
            $slug = $baseSlug;
            $counter = 2;
            while (CatalogProduct::where('print_shop_id', $shop->id)->where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            $product = CatalogProduct::create([
                'print_shop_id' => $shop->id,
                'template_key' => $template['key'] ?? null,
                'category' => $template['category'] ?? 'Custom Printing',
                'name' => $name,
                'slug' => $slug,
                'description' => $template['description'] ?? null,
                'pricing_mode' => $template['pricing_mode'] ?? CatalogProduct::PRICING_FIXED,
                'min_area_units' => $template['min_area_units'] ?? 1.0,
                'unit_label' => $template['unit_label'] ?? 'piece',
                'bulk_tiers' => $template['bulk_tiers'] ?? null,
                'requires_artwork' => $template['requires_artwork'] ?? CatalogProduct::ARTWORK_OPTIONAL,
                'allowed_file_types' => $template['allowed_file_types'] ?? ['pdf', 'png', 'jpg', 'jpeg', 'webp'],
                'lead_time_days' => $template['lead_time_days'] ?? 2,
                'is_active' => true,
                'sort_order' => (int) CatalogProduct::where('print_shop_id', $shop->id)->max('sort_order') + 1,
            ]);

            if ($template === null) {
                return $product;
            }

            $shopInventory = $shop->inventoryItems()->get();
            $matchInventory = static function (?string $needle) use ($shopInventory): ?InventoryItem {
                if ($needle === null || trim($needle) === '') {
                    return null;
                }
                $lower = strtolower($needle);

                /** @var InventoryItem|null $found */
                $found = $shopInventory->first(fn (InventoryItem $item): bool => str_contains(strtolower($item->name), $lower) || str_contains(strtolower($item->category), $lower));

                return $found;
            };

            foreach ($template['variants'] as $idx => $variantData) {
                $variant = CatalogProductVariant::create([
                    'catalog_product_id' => $product->id,
                    'name' => $variantData['name'],
                    'sku' => $variantData['sku'],
                    'cost_price' => $variantData['cost_price'],
                    'selling_price' => $variantData['selling_price'],
                    'unit_label' => $variantData['unit_label'],
                    'is_default' => $variantData['is_default'],
                    'is_active' => true,
                    'sort_order' => $idx + 1,
                ]);

                $matchedItem = $matchInventory($variantData['bom_match'] ?? null);
                if ($matchedItem instanceof InventoryItem) {
                    CatalogProductBom::create([
                        'catalog_product_id' => $product->id,
                        'catalog_product_variant_id' => $variant->id,
                        'inventory_item_id' => $matchedItem->id,
                        'component_name' => $matchedItem->name,
                        'usage_type' => $product->pricing_mode === CatalogProduct::PRICING_AREA_FORMULA
                            ? CatalogProductBom::USAGE_PER_AREA
                            : CatalogProductBom::USAGE_PER_UNIT,
                        'usage_qty' => 1.0,
                        'unit' => $matchedItem->unit,
                    ]);
                }
            }

            foreach ($template['option_groups'] as $idx => $groupData) {
                CatalogProductOptionGroup::create([
                    'catalog_product_id' => $product->id,
                    'name' => $groupData['name'],
                    'selection_type' => $groupData['selection_type'],
                    'pricing_type' => $groupData['pricing_type'],
                    'is_required' => $groupData['is_required'],
                    'choices' => $groupData['choices'],
                    'sort_order' => $idx + 1,
                ]);
            }

            foreach ($template['addons'] as $idx => $addonData) {
                $matchedAddonItem = $matchInventory($addonData['bom_match'] ?? null);
                CatalogProductAddon::create([
                    'catalog_product_id' => $product->id,
                    'inventory_item_id' => $matchedAddonItem?->id,
                    'name' => $addonData['name'],
                    'selling_price' => $addonData['selling_price'],
                    'cost_price' => $addonData['cost_price'],
                    'is_required' => $addonData['is_required'],
                    'allow_multiple' => $addonData['allow_multiple'],
                    'is_active' => true,
                    'sort_order' => $idx + 1,
                ]);
            }

            foreach ($template['form_fields'] as $idx => $fieldData) {
                CatalogProductFormField::create([
                    'catalog_product_id' => $product->id,
                    'section_name' => $fieldData['section_name'],
                    'field_key' => $fieldData['field_key'],
                    'label' => $fieldData['label'],
                    'field_type' => $fieldData['field_type'],
                    'is_required' => $fieldData['is_required'],
                    'placeholder' => $fieldData['placeholder'],
                    'options' => $fieldData['options'] ?? null,
                    'sort_order' => $idx + 1,
                ]);
            }

            return $product->load(['variants', 'optionGroups', 'addons', 'formFields', 'bomItems']);
        });
    }

    /**
     * Idempotently ensure a Tier 2 App Store tile has a matching CatalogProduct template for the shop.
     */
    public function ensureTemplateForAppStoreKey(PrintShop $shop, string $serviceKey): ?CatalogProduct
    {
        if (! array_key_exists($serviceKey, static::templates())) {
            return null;
        }

        $existing = CatalogProduct::where('print_shop_id', $shop->id)
            ->where('template_key', $serviceKey)
            ->first();

        if ($existing instanceof CatalogProduct) {
            return $existing;
        }

        return $this->instantiateForShop($shop, $serviceKey);
    }
}
