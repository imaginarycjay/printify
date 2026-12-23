<?php

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\PrintShop;
use App\Models\User;
use App\Notifications\StorageQuotaWarningNotification;
use App\Services\OrderCheckoutService;
use App\Services\StorageTelemetryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('storage telemetry measures exact bytes, enforces shop quota, and logs reclaimed space on purge', function () {
    Storage::fake('local');
    Notification::fake();

    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);

    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Quota Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
        'storage_quota_mb' => 1, // 1 MB strict quota for test
        'file_retention_days' => 7,
    ]);
    $shop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);

    $settings = PlatformSetting::current();
    $settings->update(['storage_warning_threshold_percent' => 50]);

    // Upload a 600 KB PDF -> succeeds, records exact bytes, triggers 50% warning notification
    $pdf = UploadedFile::fake()->create('thesis-draft.pdf', 600, 'application/pdf');
    $order = app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'document_printing',
            'total_pages' => 10,
            'color_mode' => 'bw',
            'paper_size' => 'A4',
            'copies_count' => 1,
            'document_file' => $pdf,
        ]],
    );

    $item = $order->items()->firstOrFail();
    expect($item->document_file_size_bytes)->toBeGreaterThan(500000);

    Notification::assertSentTo($owner, StorageQuotaWarningNotification::class);

    // Second 600 KB PDF exceeds 1 MB quota -> blocked with ValidationException
    $secondPdf = UploadedFile::fake()->create('overflow.pdf', 600, 'application/pdf');
    expect(fn () => app(OrderCheckoutService::class)->placeOrder(
        shop: $shop,
        customer: $customer,
        cartItems: [[
            'service_key' => 'document_printing',
            'total_pages' => 10,
            'color_mode' => 'bw',
            'paper_size' => 'A4',
            'copies_count' => 1,
            'document_file' => $secondPdf,
        ]],
    ))->toThrow(ValidationException::class);

    // Mark order completed & claimed 10 days ago -> eligible for completion-gated purge
    $item->update(['production_stage' => OrderItem::STAGE_CLAIMED, 'claimed_at' => now()->subDays(10)]);
    $order->update(['order_status' => Order::STATUS_COMPLETED, 'completed_at' => now()->subDays(10)]);

    $telemetry = app(StorageTelemetryService::class);
    $before = $telemetry->shopSummary($shop);
    expect($before['purge_eligible_files'])->toBe(1)
        ->and($before['purge_eligible_bytes'])->toBeGreaterThan(500000);

    // Admin triggers manual purge
    $this->actingAs($admin)
        ->post(route('admin.storage.purge'))
        ->assertRedirect();

    $item->refresh();
    expect($item->file_purged_at)->not->toBeNull()
        ->and($item->document_file_size_bytes)->toBe(0);

    $after = $telemetry->shopSummary($shop);
    expect($after['total_used_bytes'])->toBe(0)
        ->and($after['reclaimed_bytes_total'])->toBeGreaterThan(500000);

    $purgeLog = AuditLog::where('action', 'files.purged')->latest()->first();
    expect($purgeLog)->not->toBeNull()
        ->and((int) ($purgeLog->metadata['freed_bytes'] ?? 0))->toBeGreaterThan(500000);

    // Admin can override shop quota
    $this->actingAs($admin)
        ->patch(route('admin.shops.quota', $shop), ['storage_quota_mb' => 250])
        ->assertRedirect();

    expect($shop->fresh()->storage_quota_mb)->toBe(250);
});

test('admin and owner dashboards render live storage telemetry cards', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Telemetry Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);

    $this->actingAs($admin)->get(route('admin.shops'))
        ->assertOk()
        ->assertSee('Storage Telemetry, Quotas &amp; Reclaimed Space', false)
        ->assertSee('Purge Expired Now')
        ->assertSee('Telemetry Press');

    $this->actingAs($owner)->get(route('owner.platform'))
        ->assertOk()
        ->assertSee('Storage &amp; Auto-Purge Health', false);
});
