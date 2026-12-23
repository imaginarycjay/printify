<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('public order tracking shows privacy-safe live progress and hides personal customer data', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'USM Avenue Print Center',
        'address' => 'USM Avenue, Kabacan',
        'operating_hours' => 'Mon-Sat 8:00 AM - 6:00 PM',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $customer = User::factory()->create([
        'name' => 'Secret Student Name',
        'email' => 'private.student@example.edu',
        'role' => User::ROLE_CUSTOMER,
    ]);

    $order = Order::create([
        'order_number' => 'PQ-TRK-9001',
        'tracking_code' => 'TRK-QR9001',
        'print_shop_id' => $shop->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_READY_FOR_PICKUP,
        'payment_status' => Order::PAYMENT_PARTIALLY_PAID,
        'total_amount' => 400.00,
        'amount_paid' => 200.00,
        'balance_due' => 200.00,
        'payment_reference_no' => 'GCASH-SECRET-9999',
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'service_key' => 'thesis_binding',
        'binding_type' => 'hardbound',
        'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
        'bw_pages_count' => 80,
        'color_pages_count' => 10,
        'total_pages_count' => 90,
        'paper_size' => 'A4',
        'copies_count' => 1,
        'document_file_path' => 'orders/manuscripts/secret-thesis.pdf',
        'document_original_name' => 'secret-thesis.pdf',
        'unit_price' => 400.00,
        'total_price' => 400.00,
        'production_stage' => OrderItem::STAGE_READY_FOR_PICKUP,
        'shelf_bin_code' => 'BIN-A4',
        'ready_at' => now(),
    ]);

    // Unauthenticated guest visits /track/TRK-QR9001
    $this->get(route('orders.track', ['code' => 'TRK-QR9001']))
        ->assertOk()
        ->assertSee('TRK-QR9001')
        ->assertSee('USM Avenue Print Center')
        ->assertSee('BIN-A4')
        ->assertSee('200.00')
        ->assertSee('data:image/svg+xml;base64,', false)
        ->assertDontSee('private.student@example.edu')
        ->assertDontSee('Secret Student Name')
        ->assertDontSee('GCASH-SECRET-9999')
        ->assertDontSee('secret-thesis.pdf');

    // Unknown code displays not-found feedback cleanly
    $this->get(route('orders.track', ['code' => 'TRK-DOESNOTEXIST']))
        ->assertOk()
        ->assertSee('No order matched');
});

test('official receipt embeds scannable tracking qr code in html and pdf formats', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'QR Receipt Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    $order = Order::create([
        'order_number' => 'PQ-QR-2026',
        'tracking_code' => 'TRK-QR2026',
        'print_shop_id' => $shop->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 150.00,
        'amount_paid' => 150.00,
        'balance_due' => 0.00,
    ]);

    $this->actingAs($customer)
        ->get(route('orders.receipt', $order))
        ->assertOk()
        ->assertSee('Counter Claim Stub &amp; Live Tracking', false)
        ->assertSee('TRK-QR2026')
        ->assertSee('data:image/svg+xml;base64,', false);

    $this->actingAs($customer)
        ->get(route('orders.receipt', ['order' => $order, 'format' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('staff quick claim lookup opens matching shop order and ignores other tenants', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Shop A',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $staffA = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF]);
    $staffA->forceFill(['staff_shop_id' => $shopA->id])->save();

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Shop B',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    $orderA = Order::create([
        'order_number' => 'PQ-CLM-A1',
        'tracking_code' => 'TRK-CLAIMA1',
        'print_shop_id' => $shopA->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_READY_FOR_PICKUP,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 100.00,
        'amount_paid' => 100.00,
        'balance_due' => 0.00,
    ]);

    Order::create([
        'order_number' => 'PQ-CLM-B1',
        'tracking_code' => 'TRK-CLAIMB1',
        'print_shop_id' => $shopB->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_READY_FOR_PICKUP,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 100.00,
        'amount_paid' => 100.00,
        'balance_due' => 0.00,
    ]);

    Livewire::actingAs($staffA)
        ->test('pages::staff.staff-dashboard')
        ->set('claimLookupCode', 'TRK-CLAIMB1')
        ->call('lookupClaimCode')
        ->assertSet('showJobTicketModal', false)
        ->set('claimLookupCode', 'trk-claima1')
        ->call('lookupClaimCode')
        ->assertSet('showJobTicketModal', true)
        ->assertSet('selectedOrderId', $orderA->id);
});
