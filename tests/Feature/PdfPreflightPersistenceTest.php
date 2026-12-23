<?php

use App\Models\DocumentPrintingConfig;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('document order wizard applies automated pdf preflight and persists preflight metadata', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Preflight Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $shop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);
    DocumentPrintingConfig::create([
        'print_shop_id' => $shop->id,
        'page_price_bw_a4' => 2.00,
        'page_price_color_a4' => 8.00,
    ]);

    Livewire::actingAs($customer)
        ->test('pages::customer.document-order-wizard', ['shop' => $shop->id])
        ->set('paper_size', 'A4')
        ->call('applyPdfPreflight', [
            'detected_total_pages' => 20,
            'detected_bw_pages' => 16,
            'detected_color_pages' => 4,
            'detected_color_page_ranges' => '1, 5, 14-15',
            'detected_paper_size' => 'Legal',
            'paper_size_mismatch' => true,
        ])
        ->assertSet('total_pages', 20)
        ->assertSet('bw_pages_count', 16)
        ->assertSet('color_pages_count', 4)
        ->assertSet('color_mode', 'mixed')
        ->assertSet('custom_color_pages', '1, 5, 14-15')
        ->assertSee('Smart Mixed-Color Pricing auto-applied')
        ->assertSee('Paper size mismatch')
        ->call('matchPreflightPaperSize')
        ->assertSet('paper_size', 'Legal')
        ->set('customer_phone', '09171234567')
        ->set('payment_method', 'cash_counter')
        ->call('submitOrder')
        ->assertSet('step', 3);

    $order = Order::with('items')->latest()->firstOrFail();
    $item = $order->items->firstOrFail();

    expect($item->bw_pages_count)->toBe(16)
        ->and($item->color_pages_count)->toBe(4)
        ->and($item->total_pages_count)->toBe(20)
        ->and($item->paper_size)->toBe('Legal')
        ->and($item->preflight_metadata)->toMatchArray([
            'detected_total_pages' => 20,
            'detected_bw_pages' => 16,
            'detected_color_pages' => 4,
            'detected_paper_size' => 'Legal',
            'paper_size_mismatch' => false,
        ]);
});

test('shop cart carries pdf preflight metadata onto created order items', function () {
    $owner = User::factory()->create(['role' => User::ROLE_BUSINESS_OWNER]);
    $customer = User::factory()->create(['role' => User::ROLE_CUSTOMER]);
    $shop = PrintShop::create([
        'user_id' => $owner->id,
        'name' => 'Cart Preflight Press',
        'is_setup_completed' => true,
        'approval_status' => PrintShop::STATUS_APPROVED,
    ]);
    $shop->services()->create(['service_key' => 'document_printing', 'is_active' => true]);

    Livewire::actingAs($customer)
        ->test('pages::customer.shop-cart', ['shop' => $shop->id])
        ->call('selectDraftService', 'document_printing')
        ->call('applyPdfPreflight', [
            'detected_total_pages' => 12,
            'detected_bw_pages' => 10,
            'detected_color_pages' => 2,
            'detected_color_page_ranges' => '1, 12',
            'detected_paper_size' => 'A4',
        ])
        ->assertSet('doc_total_pages', 12)
        ->assertSet('doc_color_mode', 'mixed')
        ->call('addItemToCart')
        ->call('placeOrder')
        ->assertSet('step', 2);

    $item = Order::with('items')->latest()->firstOrFail()->items->firstOrFail();
    expect($item->preflight_metadata['detected_total_pages'] ?? null)->toBe(12)
        ->and($item->preflight_metadata['detected_color_pages'] ?? null)->toBe(2);
});
