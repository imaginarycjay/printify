<?php

use App\Models\Order;
use App\Models\PrintShop;
use App\Models\ShopMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('authenticated workspaces render role-aware sidebar links without cross-role leakage', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Sidebar Test Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF]);
    $staff->forceFill(['staff_shop_id' => $shop->id])->save();
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    $this->actingAs($customer)->get(route('customer.dashboard'))
        ->assertOk()
        ->assertSee('Find Printing Shops')
        ->assertSee('Notifications')
        ->assertSee('Messages')
        ->assertDontSee('Tenant Governance')
        ->assertDontSee('Inventory Hub');

    $this->actingAs($owner)->get(route('owner.dashboard'))
        ->assertOk()
        ->assertSee('App Launcher')
        ->assertSee('Analytics &amp; Reports', false)
        ->assertSee('Inventory Hub')
        ->assertSee('Messages')
        ->assertDontSee('Tenant Governance');

    $this->actingAs($staff)->get(route('staff.dashboard'))
        ->assertOk()
        ->assertSee('Production Queue')
        ->assertSee('Messages')
        ->assertDontSee('Tenant Governance');

    $this->actingAs($admin)->get(route('admin.shops'))
        ->assertOk()
        ->assertSee('Tenant Governance')
        ->assertSee('Storage &amp; Quotas', false)
        ->assertDontSee('Inventory Hub');
});

test('notifications page lists unread notifications and marks them read', function () {
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $id = (string) Str::uuid();

    DatabaseNotification::create([
        'id' => $id,
        'type' => 'App\\Notifications\\TestNotification',
        'notifiable_type' => User::class,
        'notifiable_id' => $customer->id,
        'data' => [
            'title' => 'Order Ready for Pickup',
            'message' => 'Your thesis binding order is staged at Shelf A-1.',
            'action_url' => route('customer.dashboard'),
        ],
    ]);

    Livewire::actingAs($customer)
        ->test('pages::notifications')
        ->assertSee('Order Ready for Pickup')
        ->call('setFilter', 'unread')
        ->assertSee('Order Ready for Pickup')
        ->call('markAsRead', $id)
        ->assertSee('No unread notifications');

    expect($customer->fresh()->unreadNotifications()->count())->toBe(0);
});

test('shop customer messaging enforces strict tenant isolation between shops and customers', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Alpha Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Beta Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $orderA = Order::create([
        'order_number' => 'PQ-MSG-001',
        'tracking_code' => 'TRK-MSG001',
        'print_shop_id' => $shopA->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_PENDING_PAYMENT,
        'payment_status' => Order::PAYMENT_UNPAID,
        'total_amount' => 120.00,
        'amount_paid' => 0.00,
        'balance_due' => 120.00,
    ]);

    // Customer messages Alpha Press referencing their order
    Livewire::actingAs($customer)
        ->test('pages::messages')
        ->call('selectShop', $shopA->id)
        ->set('selected_order_id', $orderA->id)
        ->set('body', 'Do you have 80gsm A4 paper available today?')
        ->call('sendMessage')
        ->assertHasNoErrors();

    expect(ShopMessage::count())->toBe(1)
        ->and(ShopMessage::unreadCountForUser($ownerA))->toBe(1)
        ->and(ShopMessage::unreadCountForUser($ownerB))->toBe(0);

    // Owner A can open and reply
    Livewire::actingAs($ownerA)
        ->test('pages::messages')
        ->call('selectCustomer', $customer->id)
        ->assertSee('Do you have 80gsm A4 paper available today?')
        ->assertSee('PQ-MSG-001')
        ->set('body', 'Yes, plenty in stock for same-day printing.')
        ->call('sendMessage')
        ->assertHasNoErrors();

    expect(ShopMessage::unreadCountForUser($ownerA))->toBe(0)
        ->and(ShopMessage::unreadCountForUser($customer))->toBe(1);

    // Owner B cannot access Customer's conversation with Shop A
    Livewire::actingAs($ownerB)
        ->test('pages::messages')
        ->call('selectCustomer', $customer->id)
        ->assertForbidden();

    // Super Admin cannot access private shop-customer messages
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $this->actingAs($admin)->get(route('messages.index'))->assertForbidden();
});

test('shop directory supports live search by name or address and workload filter', function () {
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Kabacan Thesis Hub',
        'address' => 'USM Avenue, Kabacan',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Davao Banner Works',
        'address' => 'Roxas Blvd, Davao',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    Livewire::test('pages::shops')
        ->set('search', 'Kabacan')
        ->assertSee('Kabacan Thesis Hub')
        ->assertDontSee('Davao Banner Works');
});

test('customer dashboard provides separate find services, find shops, and my orders tabs', function () {
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Alpha Copy Hub',
        'address' => 'USM Avenue',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Beta Printworks',
        'address' => 'Quezon Blvd',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    Livewire::actingAs($customer)
        ->test('pages::customer.customer-dashboard')
        ->assertSee('Find Services')
        ->assertSee('Find Shops')
        ->assertSee('My Orders')
        ->assertSee('Hardbound & Softbound Thesis Binding')
        ->set('active_tab', 'shops')
        ->assertSee('Alpha Copy Hub')
        ->assertSee('Beta Printworks')
        ->set('shop_search', 'USM')
        ->assertSee('Alpha Copy Hub')
        ->assertDontSee('Beta Printworks');
});
