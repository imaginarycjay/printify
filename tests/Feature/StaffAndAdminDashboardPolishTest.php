<?php

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('production staff dashboard renders walk-in customer names, real printer fleet filter, and accurate document list view', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Alpha Floor Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $staff = User::factory()->create(['role' => User::ROLE_PRODUCTION_STAFF]);
    $staff->forceFill(['staff_shop_id' => $shop->id])->save();

    $otherOwner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $otherShop = PrintShop::create([
        'user_id' => $otherOwner->id,
        'name' => 'Isolated Beta Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    Printer::create([
        'print_shop_id' => $otherShop->id,
        'name' => 'Secret Other-Shop Plotter',
        'status' => Printer::STATUS_ONLINE,
    ]);

    $printerA = Printer::create([
        'print_shop_id' => $shop->id,
        'name' => 'Epson EcoTank L15160',
        'status' => Printer::STATUS_ONLINE,
        'connection_mode' => Printer::CONNECTION_BRIDGE,
        'bridge_token_hash' => hash('sha256', 'test-bridge-token'),
        'bridge_last_seen_at' => now(),
    ]);
    $printerB = Printer::create([
        'print_shop_id' => $shop->id,
        'name' => 'Brother Laser HL-L6200',
        'status' => Printer::STATUS_MAINTENANCE,
    ]);

    $walkInOrder = Order::create([
        'order_number' => 'ORD-WI-901',
        'tracking_code' => 'TRK-WI901',
        'print_shop_id' => $shop->id,
        'customer_id' => $owner->id,
        'service_key' => 'document_printing',
        'order_source' => Order::SOURCE_WALK_IN_POS,
        'walk_in_customer_name' => 'Maria Counter Guest',
        'walk_in_customer_contact' => '0917-555-0199',
        'order_status' => Order::STATUS_IN_QUEUE,
        'production_stage' => Order::STAGE_QUEUE,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'subtotal_amount' => 120.00,
        'total_amount' => 120.00,
        'amount_paid' => 120.00,
        'balance_due' => 0.00,
    ]);
    OrderItem::create([
        'order_id' => $walkInOrder->id,
        'service_key' => 'document_printing',
        'printer_id' => $printerA->id,
        'paper_size' => 'A4',
        'copies_count' => 2,
        'bw_pages_count' => 20,
        'color_pages_count' => 0,
        'total_pages_count' => 20,
        'custom_fields_data' => ['print_sides' => 'duplex', 'finishing_type' => 'staple'],
        'production_stage' => OrderItem::STAGE_QUEUE,
        'shelf_bin_code' => 'BIN-C4',
        'unit_price' => 60.00,
        'total_price' => 120.00,
    ]);

    $onlineOrder = Order::create([
        'order_number' => 'ORD-ON-902',
        'tracking_code' => 'TRK-ON902',
        'print_shop_id' => $shop->id,
        'customer_id' => User::factory()->create(['role' => User::ROLE_CUSTOMER, 'name' => 'Online Thesis Student'])->id,
        'service_key' => 'thesis_binding',
        'order_source' => Order::SOURCE_ONLINE,
        'order_status' => Order::STATUS_IN_QUEUE,
        'production_stage' => Order::STAGE_QUEUE,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'subtotal_amount' => 450.00,
        'total_amount' => 450.00,
        'amount_paid' => 450.00,
        'balance_due' => 0.00,
    ]);
    OrderItem::create([
        'order_id' => $onlineOrder->id,
        'service_key' => 'thesis_binding',
        'printer_id' => $printerB->id,
        'fulfillment_type' => 'full_package',
        'binding_type' => 'hardbound',
        'copies_count' => 1,
        'bw_pages_count' => 100,
        'color_pages_count' => 10,
        'total_pages_count' => 110,
        'production_stage' => OrderItem::STAGE_QUEUE,
        'unit_price' => 450.00,
        'total_price' => 450.00,
    ]);

    Livewire::actingAs($staff)
        ->test('pages::staff.staff-dashboard')
        ->assertSee('Maria Counter Guest')
        ->assertSee('Walk-In POS')
        ->assertSee('Epson EcoTank L15160')
        ->assertSee('Bridge Online')
        ->assertSee('BIN-C4')
        ->assertDontSee('Secret Other-Shop Plotter')
        ->call('filterByPrinter', $printerA->id)
        ->assertSee('ORD-WI-901')
        ->assertDontSee('ORD-ON-902')
        ->call('filterByPrinter', null)
        ->set('searchQuery', 'Maria Counter')
        ->assertSee('ORD-WI-901')
        ->assertDontSee('ORD-ON-902')
        ->set('selectedView', 'list')
        ->assertSee('Doc Print')
        ->assertSee('Duplex')
        ->assertDontSee('Spine: ~15.0mm')
        ->call('viewJobTicket', $walkInOrder->id)
        ->assertSee('Epson EcoTank L15160')
        ->assertSee('Brother Laser HL-L6200')
        ->assertDontSee('Canon Laser ImageRUNNER Pro 1');
});

test('platform admin dashboard supports live shop search, non-financial metadata, and audit category filtering', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $ownerPending = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER, 'name' => 'Elena Press Owner', 'email' => 'elena@kabacanpress.test']);
    $pendingShop = PrintShop::create([
        'user_id' => $ownerPending->id,
        'name' => 'Kabacan Review Hub',
        'address' => 'USM Avenue',
        'contact' => '0917-100-2000',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_PENDING,
    ]);
    $pendingShop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);
    Printer::create([
        'print_shop_id' => $pendingShop->id,
        'name' => 'Kyocera TaskAlfa 3253',
        'status' => Printer::STATUS_ONLINE,
    ]);

    $otherOwner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $otherOwner->id,
        'name' => 'Davao Quick Print',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_PENDING,
    ]);

    Order::create([
        'order_number' => 'ORD-PRIV-777',
        'print_shop_id' => $pendingShop->id,
        'customer_id' => User::factory()->create(['role' => User::ROLE_CUSTOMER])->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'total_amount' => 54321.99,
    ]);

    AuditLog::create([
        'actor_id' => $admin->id,
        'print_shop_id' => $pendingShop->id,
        'action' => 'shop.suspended',
        'auditable_type' => PrintShop::class,
        'auditable_id' => $pendingShop->id,
        'metadata' => ['previous_status' => 'approved', 'new_status' => 'suspended', 'reason' => 'Policy review'],
    ]);
    AuditLog::create([
        'actor_id' => $admin->id,
        'print_shop_id' => null,
        'action' => 'platform_settings.updated',
        'auditable_type' => PrintShop::class,
        'auditable_id' => $pendingShop->id,
        'metadata' => ['default_retention_days' => 14],
    ]);

    $this->actingAs($admin)->get(route('admin.shops'))
        ->assertOk()
        ->assertSee('Tenant Governance &amp; Storage Health', false)
        ->assertSee('Retention Policy')
        ->assertSee('Audit Log')
        ->assertSee('1 service')
        ->assertSee('1 printer')
        ->assertDontSee('54,321.99')
        ->assertDontSee('54321.99');

    Livewire::actingAs($admin)
        ->test('pages::admin-shops')
        ->set('search', 'Kabacan Review')
        ->assertSee('Kabacan Review Hub')
        ->assertDontSee('Davao Quick Print')
        ->call('setAuditCategory', 'moderation')
        ->assertSee('shop.suspended')
        ->assertDontSee('platform_settings.updated')
        ->call('setAuditCategory', 'policy')
        ->assertSee('platform_settings.updated')
        ->assertDontSee('shop.suspended');
});

test('repository security workflows and local pre-push gate follow hardened GitHub Actions practices', function () {
    $workflows = [
        base_path('.github/workflows/security.yml'),
        base_path('.github/workflows/tests.yml'),
    ];

    foreach ($workflows as $workflowPath) {
        expect(file_exists($workflowPath))->toBeTrue();
        $contents = (string) file_get_contents($workflowPath);

        expect($contents)
            ->toContain('permissions:')
            ->toContain('persist-credentials: false')
            ->not->toContain('pull_request_target');

        preg_match_all('/uses:\s*([^\s#]+)/', $contents, $matches);
        foreach ($matches[1] as $actionRef) {
            expect($actionRef)->toMatch('/@[0-9a-f]{40}$/');
        }
    }

    expect(file_exists(base_path('scripts/security-check.sh')))->toBeTrue()
        ->and(file_exists(base_path('.githooks/pre-push')))->toBeTrue();
});
