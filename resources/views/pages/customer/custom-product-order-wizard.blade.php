<?php

use App\Exceptions\InsufficientStockException;
use App\Models\CatalogProduct;
use App\Models\CatalogProductOptionGroup;
use App\Models\Order;
use App\Models\PrintShop;
use App\Services\CatalogProductPricingService;
use App\Services\OrderCheckoutService;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Customize & Order Product')] class extends Component
{
    use WithFileUploads;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Locked]
    public int $shopId;

    #[Locked]
    public int $productId;

    public ?int $variant_id = null;

    public int $copies_count = 1;

    public float $width = 2.0;

    public float $height = 3.0;

    /** @var array<string, mixed> */
    public array $options = [];

    /** @var array<string, mixed> */
    public array $addons = [];

    /** @var array<string, string> */
    public array $form_answers = [];

    public mixed $artwork_file = null;

    public bool $is_rush = false;

    public string $payment_option = Order::PAYMENT_OPTION_FULL_100;

    public string $notes = '';

    public ?string $errorBanner = null;

    public function mount(int $shop, int $product): void
    {
        $shopRecord = PrintShop::publiclyListed()->findOrFail($shop);
        $productRecord = CatalogProduct::where('print_shop_id', $shopRecord->id)
            ->readyForSale()
            ->with(['variants', 'optionGroups', 'addons', 'formFields'])
            ->findOrFail($product);

        $this->shopId = $shopRecord->id;
        $this->productId = $productRecord->id;

        $activeVariants = $productRecord->variants->where('is_active', true);
        $defaultVariant = $activeVariants->firstWhere('is_default', true) ?? $activeVariants->first();
        $this->variant_id = $defaultVariant?->id;

        foreach ($productRecord->optionGroups as $group) {
            if ($group->selection_type === CatalogProductOptionGroup::SELECT_CHECKBOX) {
                $this->options[$group->id] = [];
            } elseif ($group->is_required && is_array($group->choices) && isset($group->choices[0]['label'])) {
                $this->options[$group->id] = (string) $group->choices[0]['label'];
            } else {
                $this->options[$group->id] = '';
            }
        }

        foreach ($productRecord->addons->where('is_active', true) as $addon) {
            $this->addons[$addon->id] = $addon->is_required ? 1 : 0;
        }

        foreach ($productRecord->formFields as $field) {
            $this->form_answers[$field->field_key] = '';
        }
    }

    public function placeOrder(): void
    {
        $this->errorBanner = null;
        $shop = PrintShop::publiclyListed()->findOrFail($this->shopId);
        $product = CatalogProduct::where('print_shop_id', $shop->id)->readyForSale()->findOrFail($this->productId);
        $customer = auth()->user();
        if (! $customer) {
            return;
        }

        try {
            $order = app(OrderCheckoutService::class)->placeOrder(
                shop: $shop,
                customer: $customer,
                cartItems: [[
                    'service_key' => 'custom_product',
                    'catalog_product_id' => $product->id,
                    'variant_id' => $this->variant_id,
                    'copies_count' => $this->copies_count,
                    'width' => $this->width,
                    'height' => $this->height,
                    'options' => $this->options,
                    'addons' => $this->addons,
                    'form_answers' => $this->form_answers,
                    'document_file' => $this->artwork_file,
                ]],
                isRush: $this->is_rush,
                paymentOption: $this->payment_option,
                notes: trim($this->notes) !== '' ? trim($this->notes) : null,
            );

            Flux::toast(
                text: "Order {$order->order_number} placed for {$product->name}. Tracking Code: {$order->tracking_code}",
                heading: 'Order Placed',
                variant: 'success'
            );

            $this->redirect(route('customer.dashboard', ['tab' => 'orders']), navigate: true);
        } catch (InsufficientStockException $e) {
            $this->errorBanner = $e->getMessage();
        } catch (ValidationException $e) {
            $this->errorBanner = (string) (collect($e->errors())->flatten()->first() ?? 'Please complete all required specifications.');
        }
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $shop = PrintShop::publiclyListed()->findOrFail($this->shopId);
        $product = CatalogProduct::where('print_shop_id', $shop->id)
            ->readyForSale()
            ->with(['variants', 'optionGroups', 'addons', 'formFields'])
            ->findOrFail($this->productId);
        $activeVariants = $product->variants->where('is_active', true)->values();

        $quote = null;
        $quoteError = null;
        try {
            $quote = app(CatalogProductPricingService::class)->calculate($shop, $product, [
                'variant_id' => $this->variant_id,
                'copies_count' => $this->copies_count,
                'width' => $this->width,
                'height' => $this->height,
                'options' => $this->options,
                'addons' => $this->addons,
                'form_answers' => $this->form_answers,
            ], validateRequired: false);
        } catch (ValidationException $e) {
            $quoteError = (string) (collect($e->errors())->flatten()->first() ?? 'Invalid specification.');
        }

        $rushFee = $this->is_rush ? 100.00 : 0.0;
        $grandTotal = $quote ? round($quote['total_price'] + $rushFee, 2) : 0.0;
        $allowedMimes = is_array($product->allowed_file_types) ? $product->allowed_file_types : ['pdf', 'png', 'jpg', 'jpeg', 'webp'];
        $acceptAttr = implode(',', array_map(static fn (string $m): string => '.'.$m, $allowedMimes));
    @endphp

    <x-workspace-header
        :title="$product->name"
        :subtitle="$shop->name.' · '.$product->category.' · '.$product->pricingModeLabel()"
        icon="squares-plus"
        icon-classes="border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300"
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

            @if ($product->description)
                <div class="pq-card p-5 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                    {{ $product->description }}
                </div>
            @endif

            <!-- 1. Variant & Quantity -->
            <section class="pq-card p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">1. Select Variant &amp; Quantity</h2>
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($activeVariants as $variant)
                        <button
                            type="button"
                            wire:key="cust-var-{{ $variant->id }}"
                            wire:click="$set('variant_id', {{ $variant->id }})"
                            class="rounded-2xl border p-4 text-left transition-colors cursor-pointer {{ $variant_id === $variant->id ? 'border-blue-600 bg-blue-50 dark:border-blue-400 dark:bg-blue-950/40' : 'border-slate-200 bg-white hover:border-blue-400 dark:border-slate-800 dark:bg-slate-950' }}"
                        >
                            <div class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $variant->name }}</div>
                            <div class="mt-1 text-sm font-black text-blue-700 dark:text-blue-400 tabular-nums">
                                ₱{{ number_format((float) $variant->selling_price, 2) }} <span class="text-[11px] font-medium text-slate-500">/ {{ $variant->unit_label ?: $product->unit_label }}</span>
                            </div>
                        </button>
                    @endforeach
                </div>

                <div class="grid gap-4 sm:grid-cols-3 pt-2">
                    <flux:input wire:model.live="copies_count" type="number" min="1" label="Quantity" />
                    @if ($product->pricing_mode === CatalogProduct::PRICING_AREA_FORMULA)
                        <flux:input wire:model.live="width" type="number" step="0.1" min="0.1" label="Width" />
                        <flux:input wire:model.live="height" type="number" step="0.1" min="0.1" label="Height" />
                    @endif
                </div>

                @if ($product->pricing_mode === CatalogProduct::PRICING_TIERED && is_array($product->bulk_tiers) && $product->bulk_tiers !== [])
                    <div class="pq-well p-3.5 flex flex-wrap items-center gap-2 text-xs tabular-nums">
                        <span class="font-bold text-slate-600 dark:text-slate-300">Bulk Pricing:</span>
                        @foreach ($product->bulk_tiers as $tier)
                            <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 font-semibold dark:bg-slate-900 dark:border-slate-700">
                                {{ $tier['min_qty'] }}+ &rarr; ₱{{ number_format((float) $tier['unit_price'], 2) }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </section>

            <!-- 2. Option Groups -->
            @if ($product->optionGroups->isNotEmpty())
                <section class="pq-card p-6 space-y-4">
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">2. Customize Options</h2>
                    @foreach ($product->optionGroups as $group)
                        <div wire:key="cust-opt-{{ $group->id }}" class="space-y-2">
                            <div class="flex items-center gap-2 text-xs font-bold text-slate-800 dark:text-slate-200">
                                <span>{{ $group->name }}</span>
                                @if ($group->is_required)
                                    <span class="pq-badge-warning text-[10px]">Required</span>
                                @endif
                            </div>

                            @if ($group->selection_type === CatalogProductOptionGroup::SELECT_DROPDOWN)
                                <select wire:model.live="options.{{ $group->id }}" class="w-full min-h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs dark:border-slate-700 dark:bg-slate-950">
                                    <option value="">Choose...</option>
                                    @foreach (($group->choices ?? []) as $choice)
                                        <option value="{{ $choice['label'] }}">{{ $choice['label'] }} {{ (float) $choice['price_delta'] > 0 ? '(+₱'.number_format((float) $choice['price_delta'], 2).')' : '' }}</option>
                                    @endforeach
                                </select>
                            @elseif ($group->selection_type === CatalogProductOptionGroup::SELECT_CHECKBOX)
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach (($group->choices ?? []) as $cIdx => $choice)
                                        <label wire:key="chk-{{ $group->id }}-{{ $cIdx }}" class="pq-well px-3 py-2.5 flex items-center justify-between text-xs cursor-pointer">
                                            <span class="flex items-center gap-2 font-semibold">
                                                <input type="checkbox" wire:model.live="options.{{ $group->id }}" value="{{ $choice['label'] }}" class="rounded border-slate-300 text-blue-600" />
                                                <span>{{ $choice['label'] }}</span>
                                            </span>
                                            @if ((float) $choice['price_delta'] > 0)
                                                <span class="font-bold text-blue-700 dark:text-blue-400 tabular-nums">+₱{{ number_format((float) $choice['price_delta'], 2) }}</span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach (($group->choices ?? []) as $cIdx => $choice)
                                        <label wire:key="rad-{{ $group->id }}-{{ $cIdx }}" class="pq-well px-3 py-2.5 flex items-center justify-between text-xs cursor-pointer">
                                            <span class="flex items-center gap-2 font-semibold">
                                                <input type="radio" wire:model.live="options.{{ $group->id }}" name="opt_{{ $group->id }}" value="{{ $choice['label'] }}" class="border-slate-300 text-blue-600" />
                                                <span>{{ $choice['label'] }}</span>
                                            </span>
                                            @if ((float) $choice['price_delta'] > 0)
                                                <span class="font-bold text-blue-700 dark:text-blue-400 tabular-nums">+₱{{ number_format((float) $choice['price_delta'], 2) }}</span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            <!-- 3. Custom Form Fields & Artwork -->
            <section class="pq-card p-6 space-y-4">
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white">3. Specifications &amp; Artwork</h2>

                @foreach ($product->formFields as $field)
                    <div wire:key="cust-fld-{{ $field->id }}">
                        @if ($field->field_type === 'textarea')
                            <flux:textarea wire:model="form_answers.{{ $field->field_key }}" :label="$field->label.($field->is_required ? ' *' : '')" :placeholder="$field->placeholder ?? ''" rows="2" />
                        @elseif ($field->field_type === 'select')
                            <flux:select wire:model="form_answers.{{ $field->field_key }}" :label="$field->label.($field->is_required ? ' *' : '')">
                                <option value="">Select...</option>
                                @foreach (($field->options ?? []) as $opt)
                                    <option value="{{ $opt }}">{{ $opt }}</option>
                                @endforeach
                            </flux:select>
                        @elseif ($field->field_type === 'number')
                            <flux:input wire:model="form_answers.{{ $field->field_key }}" type="number" :label="$field->label.($field->is_required ? ' *' : '')" :placeholder="$field->placeholder ?? ''" />
                        @else
                            <flux:input wire:model="form_answers.{{ $field->field_key }}" type="text" :label="$field->label.($field->is_required ? ' *' : '')" :placeholder="$field->placeholder ?? ''" />
                        @endif
                    </div>
                @endforeach

                @if ($product->requires_artwork !== CatalogProduct::ARTWORK_NONE)
                    <div class="space-y-1.5 pt-2">
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">
                            Artwork File {{ $product->requires_artwork === CatalogProduct::ARTWORK_REQUIRED ? '(Required *)' : '(Optional)' }}
                        </label>
                        <input
                            type="file"
                            wire:model="artwork_file"
                            accept="{{ $acceptAttr }}"
                            class="block w-full text-xs text-slate-600 file:mr-4 file:rounded-xl file:border-0 file:bg-blue-600 file:px-4 file:py-2 file:text-xs file:font-bold file:text-white hover:file:bg-blue-700"
                        />
                        <p class="text-[11px] text-slate-500">Accepted: {{ strtoupper(implode(', ', $allowedMimes)) }}</p>
                    </div>
                @endif

                <flux:textarea wire:model="notes" label="Additional Order Notes (Optional)" rows="2" />
            </section>

            <!-- 4. Add-ons -->
            @if ($product->addons->where('is_active', true)->isNotEmpty())
                <section class="pq-card p-6 space-y-3">
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">4. Optional Add-ons</h2>
                    <div class="space-y-2">
                        @foreach ($product->addons->where('is_active', true) as $addon)
                            <div wire:key="cust-addon-{{ $addon->id }}" class="pq-well p-3.5 flex items-center justify-between gap-3 text-xs">
                                <div>
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $addon->name }}</span>
                                    <span class="ml-2 text-blue-700 dark:text-blue-400 font-bold tabular-nums">+₱{{ number_format((float) $addon->selling_price, 2) }}</span>
                                </div>
                                @if ($addon->allow_multiple)
                                    <input type="number" min="{{ $addon->is_required ? 1 : 0 }}" wire:model.live="addons.{{ $addon->id }}" class="w-20 rounded-lg border border-slate-300 bg-white px-2 py-1 text-xs tabular-nums dark:border-slate-700 dark:bg-slate-900" />
                                @else
                                    <input type="checkbox" wire:model.live="addons.{{ $addon->id }}" value="1" class="rounded border-slate-300 text-blue-600" />
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>

        <!-- Sticky Summary -->
        <aside class="pq-card p-6 space-y-4 sticky top-24">
            <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Order Summary</h2>
            @if ($quote)
                <div class="space-y-2 text-xs tabular-nums">
                    <div class="flex justify-between"><span class="text-slate-500">Base Subtotal</span><strong>₱{{ number_format($quote['base_subtotal'], 2) }}</strong></div>
                    @if ($quote['options_total'] > 0)
                        <div class="flex justify-between"><span class="text-slate-500">Options</span><strong>₱{{ number_format($quote['options_total'], 2) }}</strong></div>
                    @endif
                    @if ($quote['addons_total'] > 0)
                        <div class="flex justify-between"><span class="text-slate-500">Add-ons</span><strong>₱{{ number_format($quote['addons_total'], 2) }}</strong></div>
                    @endif
                    @if ($this->is_rush)
                        <div class="flex justify-between text-amber-700 dark:text-amber-400"><span>Rush Fee</span><strong>₱100.00</strong></div>
                    @endif
                    <div class="flex justify-between border-t border-slate-200 pt-3 dark:border-slate-700 text-base">
                        <span class="font-extrabold">Total</span>
                        <strong class="text-blue-700 dark:text-blue-400">₱{{ number_format($grandTotal, 2) }}</strong>
                    </div>
                </div>
            @endif

            <label class="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                <input type="checkbox" wire:model.live="is_rush" class="rounded border-slate-300 text-amber-600" />
                <span>Rush Priority (+₱100.00)</span>
            </label>

            <flux:select wire:model="payment_option" label="Payment Option">
                <option value="full_100">Full Payment (100%)</option>
                <option value="downpayment_50">50% Downpayment</option>
            </flux:select>

            <flux:button
                wire:click="placeOrder"
                :disabled="$quote === null"
                variant="primary"
                class="w-full !bg-blue-600 hover:!bg-blue-700 !text-white font-bold"
            >
                Place Order
            </flux:button>
        </aside>
    </main>
</div>
