<?php

use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\ShopExpense;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SalesAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('owner configures payment channels and prints or downloads storefront qr standee', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Kabacan Express Print',
        'address' => 'USM Avenue',
        'contact' => '09175551234',
        'operating_hours' => 'Mon-Sat 8:00 AM - 6:00 PM',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $this->actingAs($owner)->post(route('owner.payment-channels.save'), [
        'gcash_enabled' => '1',
        'gcash_account_name' => 'Kabacan Express',
        'gcash_account_number' => '0917-555-1234',
        'maya_enabled' => '1',
        'maya_account_name' => 'Kabacan Express',
        'maya_account_number' => '0918-555-4321',
        'cash_enabled' => '1',
        'cash_instructions' => 'Pay at Counter 1.',
    ])->assertRedirect(route('owner.platform').'#payments');

    $shop->refresh();
    expect(collect($shop->activePaymentChannels())->pluck('key')->all())
        ->toBe(['gcash', 'maya', 'cash_counter']);

    // Public storefront displays configured accepted payments
    $this->get(route('shops.show', $shop->id))
        ->assertOk()
        ->assertSee('Accepted Payments:')
        ->assertSee('GCash')
        ->assertSee('Maya');

    // Printable QR standee and SVG download work for owner
    $this->actingAs($owner)->get(route('owner.shop-qr'))
        ->assertOk()
        ->assertSee('Kabacan Express Print')
        ->assertSee('data:image/svg+xml;base64,', false);

    $this->actingAs($owner)->get(route('owner.shop-qr', ['download' => 'svg']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');

    // Customers cannot access owner QR standee route
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $this->actingAs($customer)->get(route('owner.shop-qr'))
        ->assertRedirect(route('customer.dashboard'));
});

test('operating expenses reconcile into analytics net profit and sales report while enforcing tenant isolation', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Profit Press A',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Profit Press B',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    Order::create([
        'order_number' => 'PQ-EXP-1',
        'tracking_code' => 'TRK-EXP1',
        'print_shop_id' => $shopA->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_COMPLETED,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 1000.00,
        'amount_paid' => 1000.00,
        'balance_due' => 0.00,
    ]);

    // Log expense on Shop A via Analytics Hub Livewire component
    Livewire::actingAs($ownerA)
        ->test('pages::owner.analytics-hub')
        ->set('active_tab', 'expenses')
        ->set('expense_category', ShopExpense::CATEGORY_UTILITIES)
        ->set('expense_description', 'Shop electricity bill')
        ->set('expense_amount', 250.00)
        ->set('expense_date', now()->toDateString())
        ->call('addExpense')
        ->assertHasNoErrors()
        ->assertSee('Shop electricity bill');

    // Log expense on Shop B — must never affect Shop A
    ShopExpense::create([
        'print_shop_id' => $shopB->id,
        'category' => ShopExpense::CATEGORY_RENT,
        'description' => 'Other shop rent',
        'amount' => 5000.00,
        'expense_date' => now()->toDateString(),
        'logged_by' => $ownerB->id,
    ]);

    $metricsA = app(SalesAnalyticsService::class)->getMetrics($shopA, 'this_month');
    expect($metricsA['operating_expenses'])->toBe(250.0)
        ->and($metricsA['net_profit'])->toBe(750.0);

    $salesReportA = app(ReportService::class)->buildSalesReport($shopA, 'this_month');
    expect($salesReportA['summary']['operating_expenses'])->toBe(250.0);

    // Verify real 7-day inventory burn-rate renders from actual StockMovements
    $paper = $shopA->inventoryItems()->create([
        'name' => 'A4 Bond Paper',
        'category' => 'Paper',
        'item_type' => InventoryItem::TYPE_RAW_MATERIAL,
        'service_tag' => 'all',
        'stock_qty' => 200,
        'reserved_qty' => 30,
        'unit' => 'sheets',
        'reorder_level' => 50,
        'unit_cost' => 0.50,
    ]);
    StockMovement::create([
        'inventory_item_id' => $paper->id,
        'movement_type' => StockMovement::TYPE_PRODUCTION_DEDUCTION,
        'quantity' => -70,
        'previous_stock' => 270,
        'resulting_stock' => 200,
        'reference_note' => 'Order print consumption',
        'logged_by' => $ownerA->id,
    ]);

    Livewire::actingAs($ownerA)
        ->test('pages::owner.inventory-hub')
        ->assertSee('10.00 sheets/day')
        ->assertSee('170 avail.')
        ->assertSee('30 sheets reserved');
});
