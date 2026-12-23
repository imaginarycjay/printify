<?php

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\PrintShop;
use App\Models\TarpaulinConfig;
use App\Services\OrderCheckoutService;
use App\Services\TarpaulinPricingService;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Order Tarpaulin & Banner Printing')] class extends Component
{
    use WithFileUploads;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Locked]
    public int $shopId;

    public float $width_ft = 4.0;

    public float $height_ft = 6.0;

    public string $material_key = '10oz_standard';

    public string $eyelet_mode = 'corners_4';

    public bool $include_seaming = false;

    public string $dowel_type = 'none';

    public int $copies_count = 1;

    public bool $is_rush = false;

    public string $payment_option = Order::PAYMENT_OPTION_FULL_100;

    public string $notes = '';

    public mixed $artwork_file = null;

    public ?int $image_width_px = null;

    public ?int $image_height_px = null;

    public ?string $errorBanner = null;

    public function mount(int $shop): void
    {
        $record = PrintShop::publiclyListed()->findOrFail($shop);
        $offering = $record->services()->where('service_key', 'tarpaulin')->first();
        abort_unless($offering !== null && $offering->acceptsOrders(), 404, 'Tarpaulin printing is currently unavailable at this shop.');

        $this->shopId = $record->id;
        $config = TarpaulinConfig::where('print_shop_id', $record->id)->first();
        $materials = $config ? $config->resolvedMaterials() : TarpaulinConfig::defaultMaterials();
        $this->material_key = $materials[0]['key'];
    }

    public function setImageDimensions(int $widthPx, int $heightPx): void
    {
        $this->image_width_px = $widthPx > 0 ? $widthPx : null;
        $this->image_height_px = $heightPx > 0 ? $heightPx : null;
    }

    public function placeOrder(): void
    {
        $this->errorBanner = null;
        $shop = PrintShop::publiclyListed()->findOrFail($this->shopId);
        $customer = auth()->user();
        if (! $customer) {
            return;
        }

        try {
            $order = app(OrderCheckoutService::class)->placeOrder(
                shop: $shop,
                customer: $customer,
                cartItems: [[
                    'service_key' => 'tarpaulin',
                    'width_ft' => $this->width_ft,
                    'height_ft' => $this->height_ft,
                    'material_key' => $this->material_key,
                    'eyelet_mode' => $this->eyelet_mode,
                    'include_seaming' => $this->include_seaming,
                    'dowel_type' => $this->dowel_type,
                    'copies_count' => $this->copies_count,
                    'image_width_px' => $this->image_width_px,
                    'image_height_px' => $this->image_height_px,
                    'document_file' => $this->artwork_file,
                ]],
                isRush: $this->is_rush,
                paymentOption: $this->payment_option,
                notes: trim($this->notes) !== '' ? trim($this->notes) : null,
            );

            Flux::toast(
                text: "Tarpaulin order {$order->order_number} placed. Tracking Code: {$order->tracking_code}",
                heading: 'Order Placed',
                variant: 'success'
            );

            $this->redirect(route('customer.dashboard', ['tab' => 'orders']), navigate: true);
        } catch (InsufficientStockException $e) {
            $this->errorBanner = $e->getMessage();
        } catch (ValidationException $e) {
            $this->errorBanner = (string) (collect($e->errors())->flatten()->first() ?? 'Please check your banner dimensions and artwork.');
        }
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $shop = PrintShop::publiclyListed()->findOrFail($this->shopId);
        $config = TarpaulinConfig::where('print_shop_id', $shop->id)->first();
        $materials = $config ? $config->resolvedMaterials() : TarpaulinConfig::defaultMaterials();
        $quote = null;
        $quoteError = null;
        try {
            $quote = app(TarpaulinPricingService::class)->calculate($shop, [
                'width_ft' => $this->width_ft,
                'height_ft' => $this->height_ft,
                'material_key' => $this->material_key,
                'eyelet_mode' => $this->eyelet_mode,
                'include_seaming' => $this->include_seaming,
                'dowel_type' => $this->dowel_type,
                'copies_count' => $this->copies_count,
                'image_width_px' => $this->image_width_px,
                'image_height_px' => $this->image_height_px,
            ]);
        } catch (ValidationException $e) {
            $quoteError = (string) (collect($e->errors())->flatten()->first() ?? 'Invalid dimensions.');
        }

        $ratioW = max(1.0, (float) $this->width_ft);
        $ratioH = max(1.0, (float) $this->height_ft);
        $maxDim = max($ratioW, $ratioH);
        $previewW = round(($ratioW / $maxDim) * 180);
        $previewH = round(($ratioH / $maxDim) * 120);
        $grandTotal = $quote ? round($quote['total_price'] + ($this->is_rush ? $quote['rush_fee'] : 0.0), 2) : 0.0;
    @endphp

    <x-workspace-header
        title="Tarpaulin & Banner Printing"
        :subtitle="$shop->name.' · Wide-Format BOQ Estimator & DPI Preflight'"
        icon="photo"
        icon-classes="border-purple-200 bg-purple-50 text-purple-700 dark:border-purple-800 dark:bg-purple-950/60 dark:text-purple-300"
        :back-url="route('shops.show', $shop->id)"
        :back-label="$shop->name"
        :full-width="true"
    >
        <x-user-header-controls :user="auth()->user()" />
    </x-workspace-header>

    <main class="w-full max-w-6xl mx-auto px-4 sm:px-6 py-8 grid gap-6 lg:grid-cols-3 items-start flex-1">
        <div class="lg:col-span-2 space-y-5">
            @if ($errorBanner)
                <flux:callout variant="danger" icon="exclamation-triangle">{{ $errorBanner }}</flux:callout>
            @endif
            @if ($quoteError)
                <flux:callout variant="danger" icon="exclamation-circle">{{ $quoteError }}</flux:callout>
            @endif

            <!-- Dimensions & Visual Banner Proportion -->
            <section class="pq-card p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">1. Banner Dimensions (ft)</h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model.live="width_ft" type="number" step="0.5" min="0.5" label="Width (ft)" />
                    <flux:input wire:model.live="height_ft" type="number" step="0.5" min="0.5" label="Height (ft)" />
                    <flux:input wire:model.live="copies_count" type="number" min="1" label="Copies / Banners" />
                </div>

                <div class="pq-well p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                    <div class="flex items-center justify-center w-full sm:w-52 h-32">
                        <div
                            class="rounded-lg border-2 border-dashed border-purple-500 bg-purple-50/70 dark:bg-purple-950/30 flex items-center justify-center text-xs font-mono font-bold text-purple-800 dark:text-purple-200 tabular-nums"
                            style="width: {{ max(64, $previewW) }}px; height: {{ max(48, $previewH) }}px;"
                        >
                            {{ $width_ft }} x {{ $height_ft }} ft
                        </div>
                    </div>
                    @if ($quote)
                        <div class="text-xs space-y-1 text-slate-600 dark:text-slate-300 tabular-nums w-full sm:flex-1">
                            <p>Raw Area: <strong>{{ $quote['raw_sqft'] }} sq.ft.</strong> (Billable: <strong>{{ $quote['billable_sqft'] }} sq.ft.</strong>)</p>
                            <p>Matched Roll Width: <strong>{{ $quote['roll_width_used_ft'] }} ft roll</strong></p>
                            <p>Estimated Ink Usage: <strong>{{ $quote['ink_ml_total'] }} ml eco-solvent</strong></p>
                        </div>
                    @endif
                </div>
            </section>

            <!-- Material Grade -->
            <section class="pq-card p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">2. Roll Material Grade</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach ($materials as $mat)
                        <button
                            type="button"
                            wire:key="cust-mat-{{ $mat['key'] }}"
                            wire:click="$set('material_key', '{{ $mat['key'] }}')"
                            class="rounded-2xl border p-4 text-left transition-colors cursor-pointer {{ $material_key === $mat['key'] ? 'border-purple-600 bg-purple-50 dark:border-purple-400 dark:bg-purple-950/40' : 'border-slate-200 bg-white hover:border-purple-400 dark:border-slate-800 dark:bg-slate-950' }}"
                        >
                            <div class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $mat['name'] }}</div>
                            <div class="mt-1 text-sm font-black text-purple-700 dark:text-purple-300 tabular-nums">₱{{ number_format((float) $mat['price_per_sqft'], 2) }} <span class="text-[11px] font-medium text-slate-500">/ sq.ft.</span></div>
                            <div class="mt-1 text-[10px] text-slate-500">Max roll: {{ max($mat['roll_widths_ft']) }} ft</div>
                        </button>
                    @endforeach
                </div>
            </section>

            <!-- Finishing -->
            <section class="pq-card p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">3. Finishing &amp; Hardware</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:select wire:model.live="eyelet_mode" label="Eyelets / Grommets">
                        <option value="none">No Eyelets</option>
                        <option value="corners_4">4 Corner Eyelets (Standard)</option>
                        <option value="perimeter_2ft">All Around (Every 2 ft perimeter)</option>
                    </flux:select>
                    <flux:select wire:model.live="dowel_type" label="Hanging Dowels (Top & Bottom)">
                        <option value="none">None</option>
                        <option value="wood">Wooden Dowels</option>
                        <option value="pvc">PVC Pipe Dowels</option>
                    </flux:select>
                </div>
                <div class="flex flex-wrap gap-4 text-xs font-semibold">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model.live="include_seaming" class="rounded border-slate-300 text-purple-600" />
                        <span>Reinforced Edge Seaming / Hemming</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model.live="is_rush" class="rounded border-slate-300 text-amber-600" />
                        <span>Rush Priority Printing</span>
                    </label>
                </div>
            </section>

            <!-- Artwork Upload with Client-Side Image DPI Preflight -->
            <section
                x-data="{
                    detectDpi(event) {
                        const file = event.target.files?.[0];
                        if (!file || !file.type.startsWith('image/')) {
                            return;
                        }
                        const img = new Image();
                        img.onload = () => {
                            $wire.setImageDimensions(img.naturalWidth, img.naturalHeight);
                            URL.revokeObjectURL(img.src);
                        };
                        img.src = URL.createObjectURL(file);
                    }
                }"
                class="pq-card p-6 space-y-4"
            >
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">4. Artwork Upload &amp; DPI Preflight</h2>
                <input
                    type="file"
                    wire:model="artwork_file"
                    x-on:change="detectDpi($event)"
                    accept=".pdf,.png,.jpg,.jpeg,.webp"
                    class="block w-full text-xs text-slate-600 file:mr-4 file:rounded-xl file:border-0 file:bg-purple-600 file:px-4 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-purple-700"
                />
                @if ($quote && $quote['effective_dpi'] !== null)
                    <div class="rounded-xl p-3 text-xs border {{ $quote['dpi_warning'] ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-600/50 dark:bg-amber-950/30 dark:text-amber-200' : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-700/50 dark:bg-emerald-950/30 dark:text-emerald-200' }}">
                        <strong>Image Resolution Check:</strong> {{ $quote['effective_dpi'] }} DPI at {{ $width_ft }} x {{ $height_ft }} ft
                        @if ($quote['dpi_warning'])
                            &mdash; Below recommended {{ $quote['min_recommended_dpi'] }} DPI. Image may look soft up close.
                        @else
                            &mdash; Crisp print quality confirmed.
                        @endif
                    </div>
                @endif
                <flux:textarea wire:model="notes" label="Special Instructions (Optional)" rows="2" placeholder="Color notes, pocket sleeve size, delivery timing..." />
            </section>
        </div>

        <!-- Sticky Summary -->
        <aside class="pq-card p-6 space-y-4 sticky top-24">
            <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Order Summary</h2>
            @if ($quote)
                <div class="space-y-2 text-xs tabular-nums">
                    <div class="flex justify-between"><span class="text-slate-500">Banner Media ({{ $quote['billable_sqft'] }} sq.ft. x {{ $copies_count }})</span><strong>₱{{ number_format($quote['media_subtotal'], 2) }}</strong></div>
                    @if ($quote['eyelets_subtotal'] > 0)
                        <div class="flex justify-between"><span class="text-slate-500">Eyelets ({{ $quote['eyelet_count_total'] }} pcs)</span><strong>₱{{ number_format($quote['eyelets_subtotal'], 2) }}</strong></div>
                    @endif
                    @if ($quote['seaming_subtotal'] > 0)
                        <div class="flex justify-between"><span class="text-slate-500">Edge Seaming</span><strong>₱{{ number_format($quote['seaming_subtotal'], 2) }}</strong></div>
                    @endif
                    @if ($quote['dowels_subtotal'] > 0)
                        <div class="flex justify-between"><span class="text-slate-500">Dowels ({{ $quote['dowel_count_total'] }} pcs)</span><strong>₱{{ number_format($quote['dowels_subtotal'], 2) }}</strong></div>
                    @endif
                    @if ($this->is_rush)
                        <div class="flex justify-between text-amber-700 dark:text-amber-400"><span>Rush Priority Fee</span><strong>₱{{ number_format($quote['rush_fee'], 2) }}</strong></div>
                    @endif
                    <div class="flex justify-between border-t border-slate-200 pt-3 dark:border-slate-700 text-base">
                        <span class="font-extrabold">Total</span>
                        <strong class="text-purple-700 dark:text-purple-300">₱{{ number_format($grandTotal, 2) }}</strong>
                    </div>
                </div>
            @endif

            <flux:select wire:model="payment_option" label="Payment Option">
                <option value="full_100">Full Payment (100%)</option>
                <option value="downpayment_50">50% Downpayment</option>
            </flux:select>

            <flux:button
                wire:click="placeOrder"
                :disabled="$quote === null"
                variant="primary"
                class="w-full !bg-purple-600 hover:!bg-purple-700 !text-white font-bold"
            >
                Place Tarpaulin Order
            </flux:button>
        </aside>
    </main>
</div>
