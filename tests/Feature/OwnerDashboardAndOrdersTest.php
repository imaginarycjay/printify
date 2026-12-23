<?php

use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('business owner can open production queue via owner route while staff dashboard stays restricted', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Alpha Campus Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $this->actingAs($owner)->get(route('owner.production-hub'))
        ->assertOk()
        ->assertSee('Production Operations Hub')
        ->assertSee('data-test="universal-back-link"', false);

    $this->actingAs($owner)->get(route('staff.dashboard'))
        ->assertRedirect(route('owner.dashboard'));
});

test('owner orders console enforces tenant isolation, filtering, and counter balance settlement', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Shop A Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Shop B Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER, 'name' => 'Maria Santos']);

    $orderA = Order::create([
        'order_number' => 'PQ-OWN-1001',
        'tracking_code' => 'TRK-OWN1001',
        'print_shop_id' => $shopA->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'payment_status' => Order::PAYMENT_PARTIALLY_PAID,
        'total_amount' => 400.00,
        'amount_paid' => 200.00,
        'balance_due' => 200.00,
    ]);
    Payment::create([
        'order_id' => $orderA->id,
        'print_shop_id' => $shopA->id,
        'submitted_by' => $customer->id,
        'payment_type' => Payment::TYPE_DOWNPAYMENT_50,
        'payment_method' => 'gcash',
        'amount' => 200.00,
        'reference_no' => 'GCASH-OWN-200',
        'status' => Payment::STATUS_VERIFIED,
        'verified_by' => $ownerA->id,
        'verified_at' => now(),
    ]);

    Order::create([
        'order_number' => 'PQ-OTHER-9999',
        'tracking_code' => 'TRK-OTHER99',
        'print_shop_id' => $shopB->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 999.00,
        'amount_paid' => 999.00,
        'balance_due' => 0.00,
    ]);

    Livewire::actingAs($ownerA)
        ->test('pages::owner.orders')
        ->assertSee('PQ-OWN-1001')
        ->assertDontSee('PQ-OTHER-9999')
        ->call('openCounterSettlementModal', $orderA->id)
        ->set('counter_amount', 200.00)
        ->set('counter_method', 'cash_counter')
        ->call('recordCounterSettlement')
        ->assertHasNoErrors();

    expect((float) $orderA->fresh()->balance_due)->toBe(0.0)
        ->and($orderA->fresh()->payment_status)->toBe(Order::PAYMENT_VERIFIED_PAID);
});

test('owner command center displays live shop telemetry and preserves modular app launcher', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Command Center Press',
        'address' => 'USM Ave, Kabacan',
        'contact' => '09171234567',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $shop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);
    Printer::create([
        'print_shop_id' => $shop->id,
        'name' => 'Epson L3210 Bridge',
        'status' => Printer::STATUS_ONLINE,
        'connection_mode' => Printer::CONNECTION_BRIDGE,
        'bridge_token_hash' => hash('sha256', 'demo-bridge-token'),
        'bridge_last_seen_at' => now(),
    ]);

    $this->actingAs($owner)->get(route('owner.dashboard'))
        ->assertOk()
        ->assertSee('App Launcher')
        ->assertSee('+ More Services')
        ->assertSee('1/1')
        ->assertSee('1 Bridge active')
        ->assertSee(route('owner.production-hub'), false)
        ->assertSee(route('owner.orders'), false)
        ->assertSee(route('owner.pos'), false);

    // Verify Inventory Hub and Thesis Binding no longer render duplicate inner sidebars or w-screen overflow
    $inventoryHtml = $this->actingAs($owner)->get(route('owner.inventory-hub'))->assertOk()->getContent();
    expect($inventoryHtml)->not->toContain('h-screen w-screen overflow-hidden');

    $thesisHtml = $this->actingAs($owner)->get(route('owner.thesis-binding'))->assertOk()->getContent();
    expect($thesisHtml)->not->toContain('DESKTOP SIDEBAR');
});
