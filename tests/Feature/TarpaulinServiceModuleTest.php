<?php

use App\Exceptions\InsufficientStockException;
use App\Models\InventoryItem;
use App\Models\PrintShop;
use App\Models\ShopService;
use App\Models\TarpaulinConfig;
use App\Models\User;
use App\Services\OrderCheckoutService;
use App\Services\TarpaulinPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('tarpaulin pricing validates roll widths, detects low DPI, and reserves coupled 4-part BOQ atomically', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Wide Format Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    ShopService::create([
        'print_shop_id' => $shop->id,
        'service_key' => 'tarpaulin',
        'is_active' => true,
    ]);

    $rollItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => '10oz Tarpaulin Roll',
        'sku' => 'TRP-10OZ',
        'category' => 'Tarpaulin',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 100.0,
        'reserved_qty' => 0.0,
        'unit' => 'sq.ft.',
        'reorder_level' => 10.0,
    ]);
    $inkItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Eco-Solvent Ink CMYK',
        'sku' => 'INK-ECO',
        'category' => 'Ink / Toner',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 500.0,
        'reserved_qty' => 0.0,
        'unit' => 'ml',
        'reorder_level' => 50.0,
    ]);
    $eyeletItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Metal Eyelets 12mm',
        'sku' => 'EYE-12',
        'category' => 'Hardware',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 100.0,
        'reserved_qty' => 0.0,
        'unit' => 'pcs',
        'reorder_level' => 10.0,
    ]);
    $dowelItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Wooden Dowel 4ft',
        'sku' => 'DWL-W4',
        'category' => 'Hardware',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 20.0,
        'reserved_qty' => 0.0,
        'unit' => 'pcs',
        'reorder_level' => 4.0,
    ]);

    $materials = TarpaulinConfig::defaultMaterials();
    $materials[0]['inventory_item_id'] = $rollItem->id;

    TarpaulinConfig::create([
        'print_shop_id' => $shop->id,
        'is_active' => true,
        'materials' => $materials,
        'min_sqft' => 6.0,
        'rush_fee' => 100.0,
        'eyelets_per_corner_price' => 0.0,
        'eyelets_per_ft_price' => 10.0,
        'seaming_fee_per_ft' => 5.0,
        'dowel_wood_price' => 45.0,
        'dowel_pvc_price' => 75.0,
        'min_recommended_dpi' => 150,
        'standard_lead_time_days' => 1,
        'auto_deduct_inventory' => true,
        'bom_ink_item_id' => $inkItem->id,
        'bom_ink_ml_per_sqft' => 1.5,
        'bom_eyelet_item_id' => $eyeletItem->id,
        'bom_dowel_item_id' => $dowelItem->id,
    ]);

    $pricingService = app(TarpaulinPricingService::class);

    // Reject banners exceeding max 10oz roll width (8 ft)
    expect(fn () => $pricingService->calculate($shop, [
        'width_ft' => 12.0,
        'height_ft' => 10.0,
        'material_key' => '10oz_standard',
    ]))->toThrow(ValidationException::class);

    // Valid 4x6ft banner with low-res image triggers DPI warning
    $quote = $pricingService->calculate($shop, [
        'width_ft' => 4.0,
        'height_ft' => 6.0,
        'material_key' => '10oz_standard',
        'eyelet_mode' => 'perimeter_2ft',
        'include_seaming' => true,
        'dowel_type' => 'wood',
        'copies_count' => 1,
        'image_width_px' => 1200,
        'image_height_px' => 1800,
    ]);

    expect($quote['billable_sqft'])->toBe(24.0)
        ->and($quote['eyelet_count_total'])->toBe(10)
        ->and($quote['dowel_count_total'])->toBe(2)
        ->and($quote['ink_ml_total'])->toBe(36.0)
        ->and($quote['effective_dpi'])->toBe(25.0)
        ->and($quote['dpi_warning'])->toBeTrue();

    // Place order -> atomically reserves all 4 BOQ materials
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $order = app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'tarpaulin',
            'width_ft' => 4.0,
            'height_ft' => 6.0,
            'material_key' => '10oz_standard',
            'eyelet_mode' => 'perimeter_2ft',
            'include_seaming' => true,
            'dowel_type' => 'wood',
            'copies_count' => 1,
        ]],
    );

    expect((float) $rollItem->fresh()->reserved_qty)->toBe(24.0)
        ->and((float) $inkItem->fresh()->reserved_qty)->toBe(36.0)
        ->and((float) $eyeletItem->fresh()->reserved_qty)->toBe(10.0)
        ->and((float) $dowelItem->fresh()->reserved_qty)->toBe(2.0);

    // Ordering 5 more 4x6ft banners (120 sq.ft.) exceeds remaining roll stock (76 sq.ft.)
    expect(fn () => app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'tarpaulin',
            'width_ft' => 4.0,
            'height_ft' => 6.0,
            'material_key' => '10oz_standard',
            'copies_count' => 5,
        ]],
    ))->toThrow(InsufficientStockException::class);

    // Owner config page, Storefront, Customer Wizard, and Staff Queue render cleanly
    $this->actingAs($owner)->get(route('owner.tarpaulin'))->assertOk()->assertSee('Tarpaulin &amp; Large-Format Printing', false);
    $this->actingAs($customer)->get(route('shops.show', $shop->id))->assertOk()->assertSee('Tarpaulin printing');
    $this->actingAs($customer)->get(route('customer.shop.order-tarpaulin', $shop->id))->assertOk()->assertSee('Banner Dimensions (ft)');

    $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF]);
    $staff->forceFill(['staff_shop_id' => $shop->id])->save();
    Livewire::actingAs($staff)->test('pages::staff.staff-dashboard')
        ->assertSee('Tarpaulin')
        ->assertSee($order->order_number);
});
