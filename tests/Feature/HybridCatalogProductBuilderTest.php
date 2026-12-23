<?php

use App\Exceptions\InsufficientStockException;
use App\Models\CatalogProduct;
use App\Models\CatalogProductBom;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\User;
use App\Services\CatalogProductPricingService;
use App\Services\CatalogProductTemplateService;
use App\Services\OrderCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('all 10 Philippine print shop starter templates instantiate cleanly and enforce tenant isolation', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Template Press A',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Template Press B',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $templates = CatalogProductTemplateService::templates();
    expect($templates)->toHaveCount(10);

    $service = app(CatalogProductTemplateService::class);
    foreach (array_keys($templates) as $key) {
        $product = $service->instantiateForShop($shopA, $key);
        expect($product->print_shop_id)->toBe($shopA->id)
            ->and($product->template_key)->toBe($key)
            ->and($product->isReadyForSale())->toBeTrue();
    }

    $sampleProduct = CatalogProduct::where('print_shop_id', $shopA->id)->firstOrFail();
    $this->actingAs($ownerA)->get(route('owner.catalog.edit', $sampleProduct->id))->assertOk();
    $this->actingAs($ownerB)->get(route('owner.catalog.edit', $sampleProduct->id))->assertNotFound();

    // Blank product starts with Setup Required and is blocked from customer ordering
    $blank = $service->instantiateForShop($shopA, null, 'Custom Keychain');
    expect($blank->isReadyForSale())->toBeFalse();

    $this->actingAs($ownerA)->get(route('owner.catalog.index'))
        ->assertOk()
        ->assertSee('Custom Keychain')
        ->assertSee('Setup Required');

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $this->actingAs($customer)->get(route('customer.shop.order-product', ['shop' => $shopA->id, 'product' => $blank->id]))
        ->assertNotFound();
});

test('custom product pricing supports area formula with min area, bulk tiers, options, and composite BOM locking', function () {
    Storage::fake('local');

    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Signage Studio',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    $sintraStock = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Sintra Board 3mm',
        'sku' => 'SNT-3',
        'category' => 'Signage',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 20.0,
        'reserved_qty' => 0.0,
        'unit' => 'sq.ft.',
        'reorder_level' => 5.0,
    ]);

    $lamStock = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Matte Cold Laminate',
        'sku' => 'LAM-MAT',
        'category' => 'Laminate',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 10.0,
        'reserved_qty' => 0.0,
        'unit' => 'sq.ft.',
        'reorder_level' => 2.0,
    ]);

    $tapeStock = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => '3M Mounting Tape',
        'sku' => 'TPE-3M',
        'category' => 'Hardware',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 5.0,
        'reserved_qty' => 0.0,
        'unit' => 'rolls',
        'reorder_level' => 1.0,
    ]);

    $product = app(CatalogProductTemplateService::class)->instantiateForShop($shop, 'sintra_signage');
    $variant = $product->variants->firstOrFail();
    $optGroup = $product->optionGroups->firstOrFail();
    $tapeAddon = $product->addons->firstOrFail();
    $tapeAddon->update(['inventory_item_id' => $tapeStock->id]);

    // Ensure composite BOM links per_area + option-conditional laminate
    CatalogProductBom::where('catalog_product_id', $product->id)->delete();
    CatalogProductBom::create([
        'catalog_product_id' => $product->id,
        'catalog_product_variant_id' => $variant->id,
        'inventory_item_id' => $sintraStock->id,
        'component_name' => 'Sintra Board 3mm',
        'usage_type' => CatalogProductBom::USAGE_PER_AREA,
        'usage_qty' => 1.0,
        'unit' => 'sq.ft.',
    ]);
    CatalogProductBom::create([
        'catalog_product_id' => $product->id,
        'catalog_product_variant_id' => null,
        'inventory_item_id' => $lamStock->id,
        'component_name' => 'Matte Cold Laminate',
        'usage_type' => CatalogProductBom::USAGE_PER_AREA,
        'usage_qty' => 1.0,
        'unit' => 'sq.ft.',
        'condition_option_label' => 'Matte Anti-Glare Finish',
    ]);

    // 1 x 1 = 1 sq.ft., but min_area_units = 2.0 => billable 2 sq.ft.
    $pricing = app(CatalogProductPricingService::class)->calculate($shop, $product, [
        'variant_id' => $variant->id,
        'copies_count' => 2,
        'width' => 1.0,
        'height' => 1.0,
        'options' => [$optGroup->id => 'Matte Anti-Glare Finish'],
        'addons' => [$tapeAddon->id => 1],
    ]);

    expect($pricing['billable_area'])->toBe(2.0)
        ->and($pricing['base_subtotal'])->toBe(round(2.0 * 135.0 * 2, 2))
        ->and($pricing['options_total'])->toBe(round(10.0 * 2.0 * 2, 2))
        ->and($pricing['addons_total'])->toBe(40.0)
        ->and($pricing['total_price'])->toBe(620.0);

    // Place order via OrderCheckoutService -> atomically reserves ALL 3 materials
    $order = app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'custom_product',
            'catalog_product_id' => $product->id,
            'variant_id' => $variant->id,
            'copies_count' => 2,
            'width' => 1.0,
            'height' => 1.0,
            'options' => [$optGroup->id => 'Matte Anti-Glare Finish'],
            'addons' => [$tapeAddon->id => 1],
            'existing_file_path' => 'orders/custom/sample.png',
        ]],
    );

    expect((float) $sintraStock->fresh()->reserved_qty)->toBe(4.0)
        ->and((float) $lamStock->fresh()->reserved_qty)->toBe(4.0)
        ->and((float) $tapeStock->fresh()->reserved_qty)->toBe(1.0)
        ->and($order->items()->firstOrFail()->displayServiceTitle())->toContain('Sintra Board');

    // Shortage rollback: requesting 10 copies x 4 sq.ft. exceeds remaining Sintra stock (16 avail)
    expect(fn () => app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'custom_product',
            'catalog_product_id' => $product->id,
            'variant_id' => $variant->id,
            'copies_count' => 10,
            'width' => 2.0,
            'height' => 2.0,
            'options' => [$optGroup->id => 'Matte Anti-Glare Finish'],
            'existing_file_path' => 'orders/custom/sample.png',
        ]],
    ))->toThrow(InsufficientStockException::class);

    // Storefront & Staff Queue render cleanly
    $this->actingAs($customer)->get(route('shops.show', $shop->id))
        ->assertOk()
        ->assertSee('Custom Print Products &amp; Merch', false)
        ->assertSee('Sintra Board &amp; Wall Signage', false);

    $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF]);
    $staff->forceFill(['staff_shop_id' => $shop->id])->save();
    Livewire::actingAs($staff)->test('pages::staff.staff-dashboard')
        ->assertSee('Sintra Board & Wall Signage');
});

test('installing a tier 2 app store service auto-seeds its starter template product', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'App Store Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    Livewire::actingAs($owner)
        ->test('pages::owner.owner-dashboard')
        ->call('toggleServiceStatus', 'mug');

    expect(CatalogProduct::where('print_shop_id', $shop->id)->where('template_key', 'mug')->exists())->toBeTrue();
});
