<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintShop;
use App\Models\PrintSpoolJob;
use App\Models\User;
use App\Services\DirectPrintBridgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('direct print bridge enforces token auth, tenant isolation, atomic claim, document stream, and status lifecycle', function () {
    Storage::fake('local');

    $ownerA = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopA = PrintShop::create([
        'user_id' => $ownerA->id,
        'name' => 'Bridge Press A',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $printerA = Printer::create([
        'print_shop_id' => $shopA->id,
        'name' => 'Canon Laser A1',
        'status' => Printer::STATUS_ONLINE,
        'connection_mode' => Printer::CONNECTION_BRIDGE,
        'bridge_device_name' => 'Canon_A1',
    ]);

    $ownerB = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shopB = PrintShop::create([
        'user_id' => $ownerB->id,
        'name' => 'Bridge Press B',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $printerB = Printer::create([
        'print_shop_id' => $shopB->id,
        'name' => 'Epson B1',
        'status' => Printer::STATUS_ONLINE,
        'connection_mode' => Printer::CONNECTION_BRIDGE,
    ]);

    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    Storage::disk('local')->put('orders/documents/sample.pdf', '%PDF-1.4 sample content');

    $order = Order::create([
        'order_number' => 'PQ-BRG-1001',
        'tracking_code' => 'TRK-BRG1001',
        'print_shop_id' => $shopA->id,
        'customer_id' => $customer->id,
        'order_status' => Order::STATUS_IN_QUEUE,
        'payment_status' => Order::PAYMENT_VERIFIED_PAID,
        'total_amount' => 150.00,
        'amount_paid' => 150.00,
        'balance_due' => 0.00,
    ]);

    $item = OrderItem::create([
        'order_id' => $order->id,
        'service_key' => 'document_printing',
        'printer_id' => $printerA->id,
        'binding_type' => 'none',
        'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
        'bw_pages_count' => 8,
        'color_pages_count' => 2,
        'total_pages_count' => 10,
        'paper_size' => 'A4',
        'copies_count' => 3,
        'custom_fields_data' => ['print_sides' => 'duplex', 'color_mode' => 'mixed'],
        'document_file_path' => 'orders/documents/sample.pdf',
        'document_original_name' => 'thesis-final.pdf',
        'document_file_size_bytes' => 24,
        'unit_price' => 50.00,
        'total_price' => 150.00,
        'production_stage' => OrderItem::STAGE_QUEUE,
    ]);

    $bridgeService = app(DirectPrintBridgeService::class);
    $tokenA = $bridgeService->generatePairingToken($printerA, $ownerA);
    $tokenB = $bridgeService->generatePairingToken($printerB, $ownerB);

    // Unauthenticated or invalid bearer token rejected with 401
    $this->postJson(route('api.print-bridge.heartbeat'))->assertUnauthorized();
    $this->withToken('invalid_token')->postJson(route('api.print-bridge.heartbeat'))->assertUnauthorized();

    // Valid heartbeat updates bridge_last_seen_at
    $this->withToken($tokenA)
        ->postJson(route('api.print-bridge.heartbeat'), [
            'host_os' => 'linux-x64',
            'agent_version' => '1.0.0',
            'simulated' => true,
        ])
        ->assertSuccessful()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('printer_id', $printerA->id);

    expect($printerA->fresh()->isBridgeOnline())->toBeTrue();

    // Dispatch spool job
    $job = $bridgeService->dispatchSpoolJob($item, $printerA->fresh(), $ownerA);
    expect($job->status)->toBe(PrintSpoolJob::STATUS_QUEUED)
        ->and($job->job_ticket['copies'])->toBe(3)
        ->and($job->job_ticket['duplex'])->toBeTrue()
        ->and($job->job_ticket['printer_queue'])->toBe('Canon_A1');

    // Printer B from another tenant sees no jobs and cannot fetch Printer A's document
    $this->withToken($tokenB)->postJson(route('api.print-bridge.next'))
        ->assertSuccessful()
        ->assertJsonPath('job', null);

    $this->withToken($tokenB)->get(route('api.print-bridge.document', $job))
        ->assertForbidden();

    // Printer A claims the job atomically
    $this->withToken($tokenA)->postJson(route('api.print-bridge.next'))
        ->assertSuccessful()
        ->assertJsonPath('job.id', $job->id)
        ->assertJsonPath('job.status', PrintSpoolJob::STATUS_CLAIMED);

    // Second poll returns null (no double-claim)
    $this->withToken($tokenA)->postJson(route('api.print-bridge.next'))
        ->assertSuccessful()
        ->assertJsonPath('job', null);

    // Printer A streams the locked document
    $this->withToken($tokenA)->get(route('api.print-bridge.document', $job))
        ->assertSuccessful()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Printer A transitions printing -> completed
    $this->withToken($tokenA)->postJson(route('api.print-bridge.status', $job), ['status' => 'printing'])
        ->assertSuccessful()
        ->assertJsonPath('status', PrintSpoolJob::STATUS_PRINTING);

    $this->withToken($tokenA)->postJson(route('api.print-bridge.status', $job), ['status' => 'completed'])
        ->assertSuccessful()
        ->assertJsonPath('status', PrintSpoolJob::STATUS_COMPLETED);

    expect($job->fresh()->completed_at)->not->toBeNull();
});

test('owner can generate bridge pairing token from shop settings', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Token Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $printer = Printer::create([
        'print_shop_id' => $shop->id,
        'name' => 'HP OfficeJet 9010',
        'status' => Printer::STATUS_ONLINE,
    ]);

    $this->actingAs($owner)
        ->post(route('owner.printers.bridge-token', $printer))
        ->assertRedirect()
        ->assertSessionHas('bridge_token_plaintext');

    $printer->refresh();
    expect($printer->connection_mode)->toBe(Printer::CONNECTION_BRIDGE)
        ->and($printer->bridge_token_hash)->not->toBeNull();
});
