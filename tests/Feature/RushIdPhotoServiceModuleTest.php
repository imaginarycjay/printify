<?php

use App\Exceptions\InsufficientStockException;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use App\Models\ShopService;
use App\Models\User;
use App\Services\CounterPosService;
use App\Services\InventoryDeductionService;
use App\Services\OrderCheckoutService;
use App\Services\RushIdPhotoPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('rush id and photo pricing calculates 4R/A4 sheet imposition, bulk discounts, studio edits, DPI warnings, and reserves 3-part BOQ atomically', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Studio Express Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    ShopService::create([
        'print_shop_id' => $shop->id,
        'service_key' => 'rush_id_photo',
        'is_active' => true,
    ]);

    $paper4r = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => '4R Glossy RC 260gsm',
        'sku' => 'PHP-4R-GL',
        'category' => 'Photo Paper',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 20.0,
        'reserved_qty' => 0.0,
        'unit' => 'sheets',
        'reorder_level' => 5.0,
    ]);
    $inkItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Epson Photo Dye Ink',
        'sku' => 'INK-PHOTO',
        'category' => 'Ink / Toner',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 100.0,
        'reserved_qty' => 0.0,
        'unit' => 'ml',
        'reorder_level' => 15.0,
    ]);
    $pouchItem = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'ID Glassine Pouch',
        'sku' => 'PCH-ID',
        'category' => 'Packaging',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 50.0,
        'reserved_qty' => 0.0,
        'unit' => 'pcs',
        'reorder_level' => 10.0,
    ]);

    $finishes = RushIdPhotoConfig::defaultPaperFinishes();
    $finishes[0]['inventory_item_id_4r'] = $paper4r->id;

    RushIdPhotoConfig::create([
        'print_shop_id' => $shop->id,
        'is_active' => true,
        'id_packages' => RushIdPhotoConfig::defaultIdPackages(),
        'photo_sizes' => RushIdPhotoConfig::defaultPhotoSizes(),
        'paper_finishes' => $finishes,
        'bulk_tiers' => RushIdPhotoConfig::defaultBulkTiers(),
        'bg_change_fee' => 15.00,
        'formal_attire_fee' => 30.00,
        'nametag_fee' => 10.00,
        'softcopy_fee' => 20.00,
        'cutting_fee' => 0.00,
        'rush_fee' => 30.00,
        'min_recommended_dpi' => 240,
        'min_photo_order_qty' => 1,
        'standard_lead_time_days' => 1,
        'allow_custom_mix' => true,
        'custom_mix_base_4r_price' => 55.00,
        'custom_mix_base_a4_price' => 95.00,
        'auto_deduct_inventory' => true,
        'bom_ink_item_id' => $inkItem->id,
        'bom_ink_ml_per_4r_sheet' => 0.80,
        'bom_ink_ml_per_a4_sheet' => 2.50,
        'bom_pouch_item_id' => $pouchItem->id,
    ]);

    $pricing = app(RushIdPhotoPricingService::class);

    // 1. Package A (4x 2x2 + 4x 1x1 on 4R) + Studio Edits (White bg + Formal Attire + Nametag + Softcopy)
    $pkgQuote = $pricing->calculate($shop, [
        'order_mode' => RushIdPhotoConfig::MODE_ID_PACKAGE,
        'package_key' => 'pkg_a',
        'paper_finish' => 'glossy',
        'copies_count' => 2,
        'background_color' => 'white',
        'needs_formal_attire' => true,
        'attire_style' => 'barong',
        'include_nametag' => true,
        'nametag_text' => 'DELA CRUZ, JUAN M.',
        'include_softcopy' => true,
        'image_width_px' => 250,
        'image_height_px' => 250,
    ]);

    // 2x Package A (50*2=100) + bg(15) + attire(30) + nametag(10) + softcopy(20) = 175
    expect($pkgQuote['sheets_required'])->toBe(2)
        ->and($pkgQuote['sheet_size'])->toBe('4R')
        ->and($pkgQuote['total_pieces'])->toBe(16)
        ->and($pkgQuote['total_price'])->toBe(175.00)
        ->and($pkgQuote['dpi_warning'])->toBeTrue()
        ->and($pkgQuote['dpi_status'])->toBe('warning')
        ->and($pkgQuote['ink_ml_total'])->toBe(1.6)
        ->and($pkgQuote['pouch_count_total'])->toBe(2);

    // 2. Standard Photo Print bulk tier + multi-up imposition (10 pcs Wallet 2R @ 2-up on 4R => 5 sheets, 10% bulk discount)
    $photoQuote = $pricing->calculate($shop, [
        'order_mode' => RushIdPhotoConfig::MODE_PHOTO_PRINT,
        'photo_size_key' => 'wallet_2r',
        'paper_finish' => 'glossy',
        'copies_count' => 10,
        'image_width_px' => 1200,
        'image_height_px' => 1600,
    ]);

    // 10 * 10 = 100 gross - 10% (10) = 90.00; 5 sheets of 4R
    expect($photoQuote['sheets_required'])->toBe(5)
        ->and($photoQuote['bulk_discount_percent'])->toBe(10.0)
        ->and($photoQuote['bulk_discount_amount'])->toBe(10.0)
        ->and($photoQuote['total_price'])->toBe(90.0)
        ->and($photoQuote['dpi_status'])->toBe('optimal');

    // 3. Empty custom mix throws validation error
    expect(fn () => $pricing->calculate($shop, [
        'order_mode' => RushIdPhotoConfig::MODE_ID_CUSTOM_MIX,
        'slots' => ['2x2' => 0, '1x1' => 0],
    ]))->toThrow(ValidationException::class);

    // 4. Online Checkout reserves exact 3-part BOQ atomically (2 sheets 4R + 1.6 ml ink + 2 pouches)
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $order = app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'rush_id_photo',
            'order_mode' => RushIdPhotoConfig::MODE_ID_PACKAGE,
            'package_key' => 'pkg_a',
            'paper_finish' => 'glossy',
            'copies_count' => 2,
            'background_color' => 'white',
            'needs_formal_attire' => true,
            'attire_style' => 'barong',
            'include_nametag' => true,
            'nametag_text' => 'DELA CRUZ, JUAN M.',
            'include_softcopy' => true,
            'image_width_px' => 900,
            'image_height_px' => 900,
        ]],
        isRush: true,
        paymentOption: Order::PAYMENT_OPTION_FULL_100,
    );

    expect((float) $order->total_amount)->toBe(205.0) // 175 + 30 rush
        ->and((float) $paper4r->fresh()->reserved_qty)->toBe(2.0)
        ->and((float) $inkItem->fresh()->reserved_qty)->toBe(1.6)
        ->and((float) $pouchItem->fresh()->reserved_qty)->toBe(2.0);

    // 5. Print-time commit deducts physical stock and releases reservation
    app(InventoryDeductionService::class)->commitReservationOnPrint($order, $owner, $order->items->first());
    expect((float) $paper4r->fresh()->stock_qty)->toBe(18.0)
        ->and((float) $paper4r->fresh()->reserved_qty)->toBe(0.0);

    // 6. Insufficient photo paper stock triggers atomic rollback without partial reservation
    expect(fn () => app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'rush_id_photo',
            'order_mode' => RushIdPhotoConfig::MODE_ID_PACKAGE,
            'package_key' => 'pkg_a',
            'paper_finish' => 'glossy',
            'copies_count' => 25, // needs 25 sheets > 18 available
        ]],
        isRush: false,
        paymentOption: Order::PAYMENT_OPTION_FULL_100,
    ))->toThrow(InsufficientStockException::class);

    expect((float) $inkItem->fresh()->reserved_qty)->toBe(0.0);
});

test('owner configurator, counter studio, storefront wizard, walk-in POS, and staff preview work end-to-end with strict tenant isolation', function () {
    Storage::fake('local');

    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Kabacan Photo Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    ShopService::create([
        'print_shop_id' => $shopA->id,
        'service_key' => 'rush_id_photo',
        'is_active' => true,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Isolated Shop B',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    // Owner A configures Rush ID & Photo Printing
    $this->actingAs($ownerA);
    Livewire::test('pages::owner.rush-id-photo')
        ->set('bg_change_fee', 20.00)
        ->set('formal_attire_fee', 40.00)
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect((float) RushIdPhotoConfig::where('print_shop_id', $shopA->id)->firstOrFail()->formal_attire_fee)->toBe(40.0)
        ->and(RushIdPhotoConfig::where('print_shop_id', $shopB->id)->exists())->toBeFalse();

    // Owner A can open Counter Rush ID Studio
    $this->get(route('owner.rush-id-studio'))
        ->assertOk()
        ->assertSee('Counter Rush ID')
        ->assertSee('Send to Walk-In POS');

    // Unlinked Staff cannot open Staff Rush ID Studio (tenant isolation)
    $unlinkedStaff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF, 'staff_shop_id' => null]);
    $this->actingAs($unlinkedStaff)
        ->get(route('staff.rush-id-studio'))
        ->assertForbidden();

    // Linked Staff CAN open Staff Rush ID Studio
    $linkedStaff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF, 'staff_shop_id' => $shopA->id]);
    $this->actingAs($linkedStaff)
        ->get(route('staff.rush-id-studio'))
        ->assertOk()
        ->assertSee('Counter Rush ID');

    // Public storefront shows Rush ID card for Shop A
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $this->actingAs($customer);
    $this->get(route('shops.show', $shopA->id))
        ->assertOk()
        ->assertSee('Rush ID & Photo printing');

    // Shop B without active rush_id_photo service returns 404 on customer wizard
    $this->get(route('customer.shop.order-rush-id', $shopB->id))
        ->assertNotFound();

    // Customer places online Rush ID Package order via Livewire wizard with PNG upload
    $photoUpload = UploadedFile::fake()->image('portrait-sheet-4r.png', 1200, 1800);
    Livewire::test('pages::customer.rush-id-order-wizard', ['shop' => $shopA->id])
        ->set('order_mode', RushIdPhotoConfig::MODE_ID_PACKAGE)
        ->set('package_key', 'pkg_c')
        ->set('background_color', 'white')
        ->set('needs_formal_attire', true)
        ->set('artwork_file', $photoUpload)
        ->call('setImageMetadata', 1200, 1800, true)
        ->call('placeOrder')
        ->assertRedirect(route('customer.dashboard', ['tab' => 'orders']));

    $order = Order::where('print_shop_id', $shopA->id)->latest('id')->firstOrFail();
    $item = $order->items()->firstOrFail();
    expect($item->isRushIdPhoto())->toBeTrue()
        ->and($item->document_file_path)->not->toBeNull()
        ->and((float) $order->total_amount)->toBe(115.0); // 55 (pkg_c) + 20 (bg) + 40 (attire)

    // Linked Staff can stream the inline preview image for Direct Browser Print Dispatch
    $this->actingAs($linkedStaff)
        ->get(route('orders.file.preview', ['order' => $order->id, 'item' => $item->id]))
        ->assertOk();

    // Owner Walk-In POS creates a counter Rush ID & Photo order with verified cash settlement
    $posResult = app(CounterPosService::class)->createWalkInOrder(
        shop: $shopA,
        actor: $ownerA,
        cartItems: [[
            'service_key' => 'rush_id_photo',
            'order_mode' => RushIdPhotoConfig::MODE_PHOTO_PRINT,
            'photo_size_key' => 'size_4r',
            'paper_finish' => 'glossy',
            'copies_count' => 4,
        ]],
        customer: null,
        walkInName: 'Walk-In Portrait Guest',
        walkInContact: '09171234567',
        paymentOption: Order::PAYMENT_OPTION_FULL_100,
        paymentMethod: 'cash_counter',
        amountTendered: 100.00,
        discountAmount: 0.00,
        isRush: false,
    );

    expect($posResult['order']->isWalkInPos())->toBeTrue()
        ->and((float) $posResult['order']->total_amount)->toBe(60.0) // 4 * 15
        ->and($posResult['change_due'])->toBe(40.0);
});

test('rush id config computes live BOQ auto-costing from inventory unit costs, falls back to PH defaults, and supports configurator reorder, duplicate, delete, discard, and cost override persistence', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Master Detail Photo Lab',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    ShopService::create([
        'print_shop_id' => $shop->id,
        'service_key' => 'rush_id_photo',
        'is_active' => true,
    ]);

    $paper4r = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => '4R Glossy RC 260gsm',
        'sku' => 'PHP-4R-COST',
        'category' => 'Photo Paper',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 100.0,
        'reserved_qty' => 0.0,
        'unit' => 'sheets',
        'reorder_level' => 10.0,
        'unit_cost' => 4.50,
    ]);
    $paperA4 = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'A4 Glossy RC 260gsm',
        'sku' => 'PHP-A4-COST',
        'category' => 'Photo Paper',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 80.0,
        'reserved_qty' => 0.0,
        'unit' => 'sheets',
        'reorder_level' => 10.0,
        'unit_cost' => 9.00,
    ]);
    $ink = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'Epson 003 Photo Ink',
        'sku' => 'INK-003',
        'category' => 'Ink / Toner',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 500.0,
        'reserved_qty' => 0.0,
        'unit' => 'ml',
        'reorder_level' => 50.0,
        'unit_cost' => 2.00,
    ]);
    $pouch = InventoryItem::create([
        'print_shop_id' => $shop->id,
        'name' => 'ID Envelope Pouch',
        'sku' => 'PCH-ENV',
        'category' => 'Packaging',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'stock_qty' => 200.0,
        'reserved_qty' => 0.0,
        'unit' => 'pcs',
        'reorder_level' => 20.0,
        'unit_cost' => 1.00,
    ]);

    // 1. Cut mix chips & summary are always derived from numeric slots
    $chips = RushIdPhotoConfig::slotChips(['2x2' => 4, '1x1' => 6, 'passport_35x45' => 2, '1.5x1.5' => 0]);
    expect($chips)->toHaveCount(3)
        ->and($chips[0]['label'])->toBe('4× 2x2')
        ->and(RushIdPhotoConfig::formatSlotsSummary(['2x2' => 4, '1x1' => 4]))->toBe('4× 2x2 + 4× 1x1');

    // 2. Unlinked config falls back cleanly to PH default sheet costs (₱8 4R / ₱10 5R / ₱14 A4)
    $config = RushIdPhotoConfig::create([
        'print_shop_id' => $shop->id,
        'is_active' => true,
        'id_packages' => RushIdPhotoConfig::defaultIdPackages(),
        'photo_sizes' => RushIdPhotoConfig::defaultPhotoSizes(),
        'paper_finishes' => RushIdPhotoConfig::defaultPaperFinishes(),
        'bulk_tiers' => RushIdPhotoConfig::defaultBulkTiers(),
        'bom_ink_ml_per_4r_sheet' => 0.80,
        'bom_ink_ml_per_a4_sheet' => 2.50,
    ]);

    expect($config->estimateSheetBoqCost('4R')['is_from_inventory'])->toBeFalse()
        ->and($config->estimateSheetBoqCost('4R')['cost'])->toBe(8.00)
        ->and($config->estimateSheetBoqCost('5R')['cost'])->toBe(10.00)
        ->and($config->estimateSheetBoqCost('A4')['cost'])->toBe(14.00);

    // 3. Linked BOQ items compute real unit_cost: 4R = 4.50 + (0.80 * 2.00) + 1.00 = 7.10; A4 = 9.00 + (2.50 * 2.00) + 1.00 = 15.00
    $finishes = $config->resolvedPaperFinishes();
    $finishes[0]['inventory_item_id_4r'] = $paper4r->id;
    $finishes[0]['inventory_item_id_a4'] = $paperA4->id;
    $config->update([
        'paper_finishes' => $finishes,
        'bom_ink_item_id' => $ink->id,
        'bom_pouch_item_id' => $pouch->id,
    ]);

    $boq4r = $config->fresh()->estimateSheetBoqCost('4R');
    $boqA4 = $config->fresh()->estimateSheetBoqCost('A4');
    expect($boq4r['is_from_inventory'])->toBeTrue()
        ->and($boq4r['cost'])->toBe(7.10)
        ->and($boqA4['is_from_inventory'])->toBeTrue()
        ->and($boqA4['cost'])->toBe(15.00);

    // 4. Master-Detail Owner Configurator: reorder, duplicate, delete, cost override, discard, and persist
    $this->actingAs($owner);
    $component = Livewire::test('pages::owner.rush-id-photo')
        ->assertSet('selected_package_index', 0)
        ->call('moveIdPackage', 0, 1) // Swap Package A down to index 1
        ->assertSet('id_packages.0.key', 'pkg_b')
        ->assertSet('id_packages.1.key', 'pkg_a')
        ->call('discardChanges') // Reverts unsaved reorder
        ->assertSet('id_packages.0.key', 'pkg_a')
        ->call('reorderIdPackage', 0, 2) // Drag Package A to index 2
        ->assertSet('id_packages.2.key', 'pkg_a')
        ->call('duplicateIdPackage', 2) // Duplicates into index 3
        ->assertSet('selected_package_index', 3)
        ->call('removeIdPackage', 3) // Removes duplicated copy cleanly
        ->call('selectPackage', 2)
        ->call('adjustPackageSlot', 2, 'slot_1x1', 2) // 4 -> 6 pcs of 1x1
        ->call('enablePackageCostOverride', 2, 11.25)
        ->call('saveSettings')
        ->assertHasNoErrors();

    $saved = RushIdPhotoConfig::where('print_shop_id', $shop->id)->firstOrFail();
    $savedPkgs = $saved->resolvedIdPackages();
    expect($savedPkgs[2]['key'])->toBe('pkg_a')
        ->and($savedPkgs[2]['slots']['1x1'])->toBe(6)
        ->and((bool) ($savedPkgs[2]['cost_override'] ?? false))->toBeTrue()
        ->and((float) $savedPkgs[2]['cost'])->toBe(11.25)
        // Non-overridden A4 Package B automatically persisted real BOQ cost (15.00)
        ->and($savedPkgs[0]['key'])->toBe('pkg_b')
        ->and((bool) ($savedPkgs[0]['cost_override'] ?? false))->toBeFalse()
        ->and((float) $savedPkgs[0]['cost'])->toBe(15.00);
});
