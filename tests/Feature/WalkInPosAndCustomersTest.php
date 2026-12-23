<?php

use App\Models\DocumentPrintingConfig;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('walk-in counter pos creates mixed document and retail sale with atomic stock deduction and change calculation', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Counter Pro Print',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $shop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);

    $paper = $shop->inventoryItems()->create([
        'name' => 'A4 Paper 80gsm',
        'category' => 'Paper',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'service_tag' => 'all',
        'stock_qty' => 500,
        'reserved_qty' => 0,
        'unit' => 'sheets',
        'reorder_level' => 50,
        'unit_cost' => 0.50,
    ]);

    $folderAddon = $shop->inventoryItems()->create([
        'name' => 'Clear Plastic Folder',
        'category' => 'Add-on',
        'item_type' => InventoryItem::TYPE_READY_TO_SELL,
        'service_tag' => 'all',
        'stock_qty' => 20,
        'reserved_qty' => 0,
        'unit' => 'pcs',
        'reorder_level' => 5,
        'unit_cost' => 10.00,
        'selling_price' => 25.00,
    ]);

    DocumentPrintingConfig::create([
        'print_shop_id' => $shop->id,
        'page_price_bw_a4' => 2.00,
        'bom_a4_paper_item_id' => $paper->id,
        'auto_deduct_inventory' => true,
    ]);

    Livewire::actingAs($owner)
        ->test('pages::owner.pos')
        ->set('doc_total_pages', 10)
        ->set('doc_copies', 2)
        ->set('doc_paper_size', 'A4')
        ->call('addDocumentToCart')
        ->set('retail_item_id', $folderAddon->id)
        ->set('retail_qty', 2)
        ->call('addRetailToCart')
        ->set('walk_in_name', 'Juan Walk-In')
        ->set('walk_in_contact', '09170001111')
        ->set('discount_amount', 10.00)
        ->set('payment_option', Order::PAYMENT_OPTION_FULL_100)
        ->set('payment_method', 'cash_counter')
        ->set('amount_tendered', 100.00)
        ->call('completeCounterSale')
        ->assertHasNoErrors()
        ->assertSet('completed_change_due', 20.0);

    // 10 pages * 2 copies * ₱2 = ₱40 + 2 folders * ₱25 = ₱50 -> Subtotal ₱90 - ₱10 discount = ₱80; Tendered ₱100 -> Change ₱20
    $order = Order::where('print_shop_id', $shop->id)->firstOrFail();
    expect($order->order_source)->toBe(Order::SOURCE_WALK_IN_POS)
        ->and($order->walk_in_customer_name)->toBe('Juan Walk-In')
        ->and((float) $order->discount_amount)->toBe(10.0)
        ->and((float) $order->total_amount)->toBe(80.0)
        ->and((float) $order->amount_paid)->toBe(80.0)
        ->and((float) $order->balance_due)->toBe(0.0)
        ->and($order->order_status)->toBe(Order::STATUS_IN_QUEUE)
        ->and((float) $folderAddon->fresh()->stock_qty)->toBe(18.0)
        ->and((float) $paper->fresh()->reserved_qty)->toBe(20.0);
});

test('shop customers directory lists only tenant customers with verified spend and open balances', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Alpha Copy',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Beta Copy',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $custA = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'name' => 'Ana Reyes']);
    $custB = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'name' => 'Hidden Customer']);

    Order::create([
        'order_number' => 'PQ-CA-1',
        'tracking_code' => 'TRK-CA1',
        'print_shop_id' => $shopA->id,
        'customer_id' => $custA->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'payment_status' => Order::PAYMENT_PARTIALLY_PAID,
        'total_amount' => 300.00,
        'amount_paid' => 150.00,
        'balance_due' => 150.00,
    ]);

    Order::create([
        'order_number' => 'PQ-CB-1',
        'tracking_code' => 'TRK-CB1',
        'print_shop_id' => $shopB->id,
        'customer_id' => $custB->id,
        'order_status' => Order::STATUS_COMPLETED,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 500.00,
        'amount_paid' => 500.00,
        'balance_due' => 0.00,
    ]);

    Livewire::actingAs($ownerA)
        ->test('pages::owner.customers')
        ->assertSee('Ana Reyes')
        ->assertSee('₱150.00')
        ->assertDontSee('Hidden Customer');
});
