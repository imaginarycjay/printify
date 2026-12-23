<?php

use App\Exceptions\InsufficientStockException;
use App\Models\CatalogProduct;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintShop;
use App\Models\RushIdPhotoConfig;
use App\Models\TarpaulinConfig;
use App\Models\User;
use App\Services\CatalogProductPricingService;
use App\Services\CounterPosService;
use App\Services\OrderCheckoutService;
use App\Services\RushIdPhotoPricingService;
use App\Services\TarpaulinPricingService;
use Flux\Flux;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Walk-In Counter POS')] class extends Component
{
    use WithFileUploads;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public string $builder_mode = 'document_printing'; // document_printing, thesis_binding, tarpaulin, rush_id_photo, custom_product, retail_addon

    // Rush ID & Photo POS builder inputs
    public string $rid_order_mode = RushIdPhotoConfig::MODE_ID_PACKAGE;

    public string $rid_package_key = 'pkg_a';

    public string $rid_photo_size_key = 'size_4r';

    public string $rid_sheet_size = '4R';

    public string $rid_paper_finish = 'glossy';

    public int $rid_copies = 1;

    public string $rid_background_color = 'keep_original';

    public bool $rid_needs_formal_attire = false;

    public string $rid_nametag_text = '';

    public bool $rid_include_softcopy = false;

    // Tarpaulin POS builder inputs
    public float $tarp_width_ft = 4.0;

    public float $tarp_height_ft = 6.0;

    public string $tarp_material_key = '10oz_standard';

    public string $tarp_eyelet_mode = 'corners_4';

    public int $tarp_copies = 1;

    // Custom Product POS builder inputs
    public ?int $custom_product_id = null;

    public ?int $custom_variant_id = null;

    public int $custom_qty = 1;

    public float $custom_width = 2.0;

    public float $custom_height = 3.0;

    // Document Printing builder inputs
    public int $doc_total_pages = 10;

    public int $doc_copies = 1;

    public string $doc_color_mode = 'bw';

    public string $doc_custom_color_pages = '';

    public ?int $doc_color_pages_count = null;

    public string $doc_paper_size = 'A4';

    public string $doc_paper_stock = '70gsm';

    public string $doc_print_sides = 'simplex';

    public string $doc_finishing_type = 'loose';

    public mixed $doc_file = null;

    /** @var array<string, mixed>|null */
    public ?array $doc_preflight = null;

    // Thesis Binding builder inputs
    public string $thesis_fulfillment = OrderItem::FULFILLMENT_FULL_PACKAGE;

    public string $thesis_binding_type = 'hardbound';

    public int $thesis_bw_pages = 80;

    public int $thesis_color_pages = 10;

    public int $thesis_copies = 1;

    public string $thesis_paper_size = 'A4';

    public string $thesis_cover_color = 'Maroon';

    public string $thesis_foil_color = 'Gold';

    public string $thesis_title = '';

    // Retail Add-On builder inputs
    public ?int $retail_item_id = null;

    public int $retail_qty = 1;

    /** @var array<int, array<string, mixed>> */
    public array $cart = [];

    // Customer & Settlement controls
    public ?int $selected_customer_id = null;

    public string $walk_in_name = '';

    public string $walk_in_contact = '';

    public bool $is_rush = false;

    public float $discount_amount = 0.0;

    public string $payment_option = Order::PAYMENT_OPTION_FULL_100;

    public string $payment_method = 'cash_counter';

    public float $amount_tendered = 0.0;

    public string $reference_no = '';

    public string $notes = '';

    // Last completed order receipt summary
    public ?int $completed_order_id = null;

    public ?string $completed_order_number = null;

    public ?string $completed_tracking_code = null;

    public float $completed_change_due = 0.0;

    public ?string $errorBanner = null;

    public function mount(): void
    {
        $requestedMode = request()->query('mode');
        if ($requestedMode === 'rush_id_photo') {
            $this->builder_mode = 'rush_id_photo';
            $ridMode = request()->query('rid_mode');
            if (is_string($ridMode) && in_array($ridMode, [RushIdPhotoConfig::MODE_ID_PACKAGE, RushIdPhotoConfig::MODE_ID_CUSTOM_MIX, RushIdPhotoConfig::MODE_PHOTO_PRINT], true)) {
                $this->rid_order_mode = $ridMode;
            }
            if (is_string(request()->query('rid_pkg')) && request()->query('rid_pkg') !== '') {
                $this->rid_package_key = (string) request()->query('rid_pkg');
            }
            if (is_string(request()->query('rid_size')) && request()->query('rid_size') !== '') {
                $this->rid_photo_size_key = (string) request()->query('rid_size');
            }
            if (is_string(request()->query('rid_sheet')) && in_array(strtoupper((string) request()->query('rid_sheet')), ['4R', 'A4'], true)) {
                $this->rid_sheet_size = strtoupper((string) request()->query('rid_sheet'));
            }
            if (is_string(request()->query('rid_finish')) && request()->query('rid_finish') !== '') {
                $this->rid_paper_finish = (string) request()->query('rid_finish');
            }
            if (is_numeric(request()->query('rid_copies'))) {
                $this->rid_copies = max(1, (int) request()->query('rid_copies'));
            }
            if (is_string(request()->query('rid_bg')) && request()->query('rid_bg') !== '') {
                $this->rid_background_color = (string) request()->query('rid_bg');
            }
            if (is_string(request()->query('rid_nametag'))) {
                $this->rid_nametag_text = trim((string) request()->query('rid_nametag'));
            }
        }
    }

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    /**
     * @param  array<string, mixed>  $preflight
     */
    public function applyPdfPreflight(array $preflight): void
    {
        $this->doc_preflight = $preflight;

        $totalPages = (int) ($preflight['total_pages'] ?? 0);
        if ($totalPages > 0) {
            $this->doc_total_pages = $totalPages;
        }

        $colorPages = (int) ($preflight['color_pages'] ?? 0);
        $bwPages = (int) ($preflight['bw_pages'] ?? 0);
        if ($colorPages > 0 && $bwPages > 0) {
            $this->doc_color_mode = 'custom';
            $this->doc_color_pages_count = $colorPages;
            $this->doc_custom_color_pages = (string) ($preflight['color_page_ranges'] ?? '');
        } elseif ($colorPages > 0 && $bwPages === 0) {
            $this->doc_color_mode = 'color';
            $this->doc_color_pages_count = $colorPages;
            $this->doc_custom_color_pages = '';
        } elseif ($totalPages > 0) {
            $this->doc_color_mode = 'bw';
            $this->doc_color_pages_count = 0;
            $this->doc_custom_color_pages = '';
        }
    }

    public function addDocumentToCart(OrderCheckoutService $checkoutService): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $this->errorBanner = null;

        $payload = [
            'service_key' => 'document_printing',
            'total_pages' => max(1, $this->doc_total_pages),
            'copies_count' => max(1, $this->doc_copies),
            'color_mode' => $this->doc_color_mode,
            'custom_color_pages' => $this->doc_custom_color_pages,
            'color_pages_count' => $this->doc_color_pages_count,
            'paper_size' => $this->doc_paper_size,
            'paper_stock' => $this->doc_paper_stock,
            'print_sides' => $this->doc_print_sides,
            'finishing_type' => $this->doc_finishing_type,
        ];

        $pricing = $checkoutService->calculateDocumentItemPricing($shop, $payload);

        $storedPath = null;
        $origName = null;
        if ($this->doc_file !== null) {
            $checkoutService->validateUploadFile($this->doc_file, false, 'doc_file');
            $storedPath = $this->doc_file->store('orders/documents', 'local');
            $origName = $this->doc_file->getClientOriginalName();
        }

        $this->cart[] = array_merge($payload, [
            'label' => "Document Printing ({$this->doc_paper_size}, {$pricing['total_pages']}p x {$this->doc_copies})",
            'existing_file_path' => is_string($storedPath) ? $storedPath : null,
            'document_original_name' => $origName,
            'preflight_metadata' => $this->doc_preflight,
            'total_price' => $pricing['total_price'],
            'rush_fee' => $pricing['rush_fee'],
        ]);

        $this->doc_file = null;
        $this->doc_preflight = null;
        $this->syncSuggestedTendered();
    }

    public function addThesisToCart(OrderCheckoutService $checkoutService): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $this->errorBanner = null;

        $payload = [
            'service_key' => 'thesis_binding',
            'fulfillment_type' => $this->thesis_fulfillment,
            'binding_type' => $this->thesis_binding_type,
            'bw_pages' => max(0, $this->thesis_bw_pages),
            'color_pages' => max(0, $this->thesis_color_pages),
            'copies_count' => max(1, $this->thesis_copies),
            'paper_size' => $this->thesis_paper_size,
            'cover_color' => $this->thesis_cover_color,
            'foil_color' => $this->thesis_foil_color,
            'title' => $this->thesis_title !== '' ? $this->thesis_title : 'Walk-In Thesis Order',
        ];

        try {
            $checkoutService->validateBindingLimits($shop, $payload);
        } catch (ValidationException $e) {
            $this->errorBanner = collect($e->errors())->flatten()->first();

            return;
        }

        $pricing = $checkoutService->calculateThesisItemPricing($shop, $payload);

        $this->cart[] = array_merge($payload, [
            'label' => ucfirst($this->thesis_binding_type)." Thesis ({$this->thesis_cover_color}, {$this->thesis_copies}x)",
            'total_price' => $pricing['total_price'],
            'rush_fee' => $pricing['rush_fee'],
        ]);

        $this->syncSuggestedTendered();
    }

    public function addTarpaulinToCart(TarpaulinPricingService $tarpService): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $this->errorBanner = null;
        $payload = [
            'service_key' => 'tarpaulin',
            'width_ft' => $this->tarp_width_ft,
            'height_ft' => $this->tarp_height_ft,
            'material_key' => $this->tarp_material_key,
            'eyelet_mode' => $this->tarp_eyelet_mode,
            'copies_count' => max(1, $this->tarp_copies),
        ];

        try {
            $pricing = $tarpService->calculate($shop, $payload);
        } catch (ValidationException $e) {
            $this->errorBanner = (string) collect($e->errors())->flatten()->first();

            return;
        }

        $this->cart[] = array_merge($payload, [
            'label' => "Tarpaulin {$pricing['width_ft']}x{$pricing['height_ft']}ft ({$pricing['material_name']}, {$pricing['copies_count']}x)",
            'total_price' => $pricing['total_price'],
            'rush_fee' => $pricing['rush_fee'],
        ]);

        $this->syncSuggestedTendered();
    }

    public function addRushIdPhotoToCart(RushIdPhotoPricingService $pricingService): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $this->errorBanner = null;
        $payload = [
            'service_key' => 'rush_id_photo',
            'order_mode' => $this->rid_order_mode,
            'package_key' => $this->rid_package_key,
            'photo_size_key' => $this->rid_photo_size_key,
            'sheet_size' => $this->rid_sheet_size,
            'paper_finish' => $this->rid_paper_finish,
            'copies_count' => max(1, $this->rid_copies),
            'background_color' => $this->rid_background_color,
            'needs_bg_removal' => $this->rid_background_color !== 'keep_original',
            'needs_formal_attire' => $this->rid_needs_formal_attire,
            'include_nametag' => trim($this->rid_nametag_text) !== '',
            'nametag_text' => trim($this->rid_nametag_text),
            'include_softcopy' => $this->rid_include_softcopy,
            'include_cutting' => true,
        ];

        try {
            $pricing = $pricingService->calculate($shop, $payload);
        } catch (ValidationException $e) {
            $this->errorBanner = (string) collect($e->errors())->flatten()->first();

            return;
        }

        $this->cart[] = array_merge($payload, [
            'label' => "{$pricing['display_label']} ({$pricing['sheets_required']}x {$pricing['sheet_size']} {$pricing['paper_finish_name']})",
            'total_price' => $pricing['total_price'],
            'rush_fee' => $pricing['rush_fee'],
        ]);

        $this->syncSuggestedTendered();
    }

    public function addCustomProductToCart(CatalogProductPricingService $pricingService): void
    {
        $shop = $this->shop;
        if (! $shop || ! $this->custom_product_id) {
            return;
        }

        $this->errorBanner = null;
        $product = CatalogProduct::where('print_shop_id', $shop->id)->readyForSale()->find($this->custom_product_id);
        if (! $product instanceof CatalogProduct) {
            $this->errorBanner = 'Selected custom product is unavailable or requires setup.';

            return;
        }

        $payload = [
            'service_key' => 'custom_product',
            'catalog_product_id' => $product->id,
            'variant_id' => $this->custom_variant_id,
            'copies_count' => max(1, $this->custom_qty),
            'width' => $this->custom_width,
            'height' => $this->custom_height,
        ];

        try {
            $pricing = $pricingService->calculate($shop, $product, $payload, validateRequired: false);
        } catch (ValidationException $e) {
            $this->errorBanner = (string) collect($e->errors())->flatten()->first();

            return;
        }

        $this->cart[] = array_merge($payload, [
            'label' => "{$product->name} - {$pricing['variant']->name} ({$pricing['quantity']}x)",
            'total_price' => $pricing['total_price'],
            'rush_fee' => 100.00,
        ]);

        $this->syncSuggestedTendered();
    }

    public function addRetailToCart(): void
    {
        $shop = $this->shop;
        if (! $shop || ! $this->retail_item_id) {
            return;
        }

        $this->errorBanner = null;

        /** @var InventoryItem|null $item */
        $item = $shop->inventoryItems()
            ->where('item_type', InventoryItem::TYPE_READY_TO_SELL)
            ->find($this->retail_item_id);

        if (! $item) {
            return;
        }

        $qty = max(1, $this->retail_qty);
        $unitPrice = round((float) ($item->selling_price ?? 0.0), 2);
        $lineTotal = round($unitPrice * $qty, 2);

        $this->cart[] = [
            'service_key' => 'retail_addon',
            'inventory_item_id' => $item->id,
            'copies_count' => $qty,
            'label' => "{$item->name} ({$qty} {$item->unit})",
            'total_price' => $lineTotal,
            'rush_fee' => 0.0,
        ];

        $this->retail_qty = 1;
        $this->syncSuggestedTendered();
    }

    public function removeCartItem(int $index): void
    {
        if (isset($this->cart[$index])) {
            array_splice($this->cart, $index, 1);
            $this->syncSuggestedTendered();
        }
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->amount_tendered = 0.0;
        $this->errorBanner = null;
    }

    public function updatedIsRush(): void
    {
        $this->syncSuggestedTendered();
    }

    public function updatedDiscountAmount(): void
    {
        $this->syncSuggestedTendered();
    }

    public function updatedPaymentOption(): void
    {
        $this->syncSuggestedTendered();
    }

    public function syncSuggestedTendered(): void
    {
        $grandTotal = $this->computeGrandTotal();
        $this->amount_tendered = $this->payment_option === Order::PAYMENT_OPTION_DOWNPAYMENT_50
            ? round($grandTotal * 0.50, 2)
            : $grandTotal;
    }

    public function computeGrandTotal(): float
    {
        $subtotal = collect($this->cart)->sum('total_price');
        $hasPrintItems = collect($this->cart)->contains(fn (array $i): bool => ($i['service_key'] ?? '') !== 'retail_addon');
        $rushFee = ($this->is_rush && $hasPrintItems) ? (float) collect($this->cart)->max('rush_fee') : 0.0;
        $gross = round($subtotal + $rushFee, 2);
        $discount = min(max(0.0, $this->discount_amount), $gross);

        return max(0.0, round($gross - $discount, 2));
    }

    public function completeCounterSale(CounterPosService $posService): void
    {
        $shop = $this->shop;
        $user = auth()->user();
        if (! $shop || ! $user) {
            return;
        }

        $this->errorBanner = null;

        $selectedCustomer = $this->selected_customer_id
            ? User::where('role', User::ROLE_CUSTOMER)->find($this->selected_customer_id)
            : null;

        try {
            $result = $posService->createWalkInOrder(
                shop: $shop,
                actor: $user,
                cartItems: $this->cart,
                customer: $selectedCustomer,
                walkInName: $this->walk_in_name,
                walkInContact: $this->walk_in_contact,
                isRush: $this->is_rush,
                discountAmount: (float) $this->discount_amount,
                paymentOption: $this->payment_option,
                paymentMethod: $this->payment_method,
                amountTendered: (float) $this->amount_tendered,
                referenceNo: trim($this->reference_no) !== '' ? trim($this->reference_no) : null,
                notes: trim($this->notes) !== '' ? trim($this->notes) : null,
            );

            $order = $result['order'];
            $this->completed_order_id = $order->id;
            $this->completed_order_number = $order->order_number;
            $this->completed_tracking_code = $order->tracking_code;
            $this->completed_change_due = $result['change_due'];

            $this->cart = [];
            $this->walk_in_name = '';
            $this->walk_in_contact = '';
            $this->selected_customer_id = null;
            $this->discount_amount = 0.0;
            $this->amount_tendered = 0.0;
            $this->reference_no = '';
            $this->notes = '';

            Flux::toast(
                text: "Counter order {$order->order_number} created and receipt ready.",
                heading: 'Walk-In Sale Recorded',
                variant: 'success'
            );
        } catch (InsufficientStockException|ValidationException $e) {
            $this->errorBanner = $e instanceof ValidationException
                ? (string) collect($e->errors())->flatten()->first()
                : $e->getMessage();
        }
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        abort_unless($shop, 403);

        $retailItems = $shop->inventoryItems()
            ->where('item_type', InventoryItem::TYPE_READY_TO_SELL)
            ->orderBy('name')
            ->get();

        $catalogProducts = CatalogProduct::where('print_shop_id', $shop->id)
            ->readyForSale()
            ->with('variants')
            ->orderBy('name')
            ->get();

        $tarpaulinConfig = TarpaulinConfig::where('print_shop_id', $shop->id)->first();
        $tarpaulinMaterials = $tarpaulinConfig ? $tarpaulinConfig->resolvedMaterials() : TarpaulinConfig::defaultMaterials();

        $rushIdConfig = RushIdPhotoConfig::where('print_shop_id', $shop->id)->first();
        $rushIdPackages = array_values(array_filter(
            $rushIdConfig ? $rushIdConfig->resolvedIdPackages() : RushIdPhotoConfig::defaultIdPackages(),
            static fn (array $p): bool => (bool) $p['is_active']
        ));
        $rushIdPhotoSizes = array_values(array_filter(
            $rushIdConfig ? $rushIdConfig->resolvedPhotoSizes() : RushIdPhotoConfig::defaultPhotoSizes(),
            static fn (array $s): bool => (bool) $s['is_active']
        ));
        $rushIdFinishes = $rushIdConfig ? $rushIdConfig->resolvedPaperFinishes() : RushIdPhotoConfig::defaultPaperFinishes();

        $shopCustomerIds = Order::where('print_shop_id', $shop->id)
            ->where('customer_id', '!=', $shop->user_id)
            ->distinct()
            ->pluck('customer_id');

        $knownCustomers = User::whereIn('id', $shopCustomerIds)
            ->where('role', User::ROLE_CUSTOMER)
            ->orderBy('name')
            ->get();

        $subtotal = round((float) collect($cart)->sum('total_price'), 2);
        $hasPrintItems = collect($cart)->contains(fn (array $i): bool => ($i['service_key'] ?? '') !== 'retail_addon');
        $rushTotal = ($is_rush && $hasPrintItems) ? round((float) collect($cart)->max('rush_fee'), 2) : 0.0;
        $appliedDiscount = round(min(max(0.0, (float) $discount_amount), $subtotal + $rushTotal), 2);
        $grandTotal = max(0.0, round(($subtotal + $rushTotal) - $appliedDiscount, 2));
        $minimumDue = $payment_option === Order::PAYMENT_OPTION_DOWNPAYMENT_50 ? round($grandTotal * 0.50, 2) : $grandTotal;
        $projectedChange = max(0.0, round((float) $amount_tendered - min((float) $amount_tendered, $grandTotal), 2));
    @endphp

    <x-workspace-header
        title="Walk-In Counter POS"
        :subtitle="$shop->name.' · Instant Counter Intake, Atomic BOM Lock & Receipt QR'"
        icon="calculator"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a href="{{ route('owner.orders') }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">
            <flux:icon name="shopping-bag" class="size-4" />
            <span>Orders Console</span>
        </a>
        <x-user-header-controls :user="$user" profile-subtitle="Shop Owner" />
    </x-workspace-header>

    <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6">
        @if ($completed_order_id)
            <div class="rounded-2xl border border-emerald-300 bg-emerald-50 p-4 flex flex-wrap items-center justify-between gap-4 dark:border-emerald-800 dark:bg-emerald-950/40">
                <div class="space-y-0.5">
                    <p class="text-sm font-extrabold text-emerald-900 dark:text-emerald-200">
                        Counter Order {{ $completed_order_number }} Recorded (Tracking: {{ $completed_tracking_code }})
                    </p>
                    <p class="text-xs text-emerald-800 dark:text-emerald-300 tabular-nums">
                        Change Due: <strong>₱{{ number_format($completed_change_due, 2) }}</strong> &bull; BOM stock reserved and official receipt ready.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('orders.receipt', ['order' => $completed_order_id, 'from' => 'orders']) }}" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5">
                        <flux:icon name="printer" class="size-4" />
                        <span>Print Receipt &amp; QR</span>
                    </a>
                    <a href="{{ route('owner.production-hub', ['search' => $completed_order_number]) }}" wire:navigate class="px-3.5 py-2 rounded-xl bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-300 text-xs font-bold">
                        Open in Queue
                    </a>
                </div>
            </div>
        @endif

        @if ($errorBanner)
            <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-xs font-bold text-rose-800 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
                {{ $errorBanner }}
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Left 7 Columns: Service & Retail Builder -->
            <div class="lg:col-span-7 pq-card p-6 space-y-5">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 dark:border-slate-800 pb-4">
                    <button type="button" wire:click="$set('builder_mode', 'document_printing')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'document_printing' ? 'bg-blue-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="document-text" class="size-4" />
                        <span>Document Printing</span>
                    </button>
                    <button type="button" wire:click="$set('builder_mode', 'thesis_binding')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'thesis_binding' ? 'bg-indigo-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="book-open" class="size-4" />
                        <span>Thesis Binding</span>
                    </button>
                    <button type="button" wire:click="$set('builder_mode', 'tarpaulin')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'tarpaulin' ? 'bg-purple-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="photo" class="size-4" />
                        <span>Tarpaulin</span>
                    </button>
                    <button type="button" wire:click="$set('builder_mode', 'rush_id_photo')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'rush_id_photo' ? 'bg-teal-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="camera" class="size-4" />
                        <span>Rush ID &amp; Photo</span>
                    </button>
                    <button type="button" wire:click="$set('builder_mode', 'custom_product')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'custom_product' ? 'bg-violet-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="squares-plus" class="size-4" />
                        <span>Custom Products ({{ $catalogProducts->count() }})</span>
                    </button>
                    <button type="button" wire:click="$set('builder_mode', 'retail_addon')" class="px-4 py-2 rounded-xl text-xs font-bold transition-colors cursor-pointer inline-flex items-center gap-1.5 {{ $builder_mode === 'retail_addon' ? 'bg-emerald-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}">
                        <flux:icon name="tag" class="size-4" />
                        <span>Retail Add-Ons ({{ $retailItems->count() }})</span>
                    </button>
                </div>

                @if ($builder_mode === 'document_printing')
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Paper Size</label>
                                <select wire:model.live="doc_paper_size" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="Short">Short (Letter)</option>
                                    <option value="A4">A4</option>
                                    <option value="Long">Long (Legal)</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Total Pages</label>
                                <input wire:model.live="doc_total_pages" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Copies</label>
                                <input wire:model.live="doc_copies" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Color Mode</label>
                                <select wire:model.live="doc_color_mode" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="bw">Black &amp; White</option>
                                    <option value="color">Full Color</option>
                                    <option value="custom">Mixed B&amp;W / Color</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Print Sides</label>
                                <select wire:model.live="doc_print_sides" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="simplex">Single-Sided</option>
                                    <option value="duplex">Back-to-Back (Duplex)</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Finishing</label>
                                <select wire:model.live="doc_finishing_type" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="loose">Loose Sheets</option>
                                    <option value="staple">Corner Staple</option>
                                    <option value="folder">Folder + Fastener</option>
                                    <option value="ring_bind">Ring Binding</option>
                                    <option value="booklet">Booklet Staple</option>
                                </select>
                            </div>
                        </div>

                        @if ($doc_color_mode === 'custom')
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Color Page Ranges (e.g. 1-3, 8)</label>
                                <input wire:model.live="doc_custom_color_pages" type="text" placeholder="1-2, 5" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                            </div>
                        @endif

                        <div class="pq-well p-4 space-y-2" x-data="{ scanning: false }">
                            <label class="text-xs font-bold text-slate-700 dark:text-slate-300 block">Optional Walk-In PDF Upload (Auto-Preflight)</label>
                            <input
                                type="file"
                                accept="application/pdf"
                                wire:model="doc_file"
                                x-on:change="
                                    const file = $event.target.files?.[0];
                                    if (file && window.analyzePressQueuePdf) {
                                        scanning = true;
                                        window.analyzePressQueuePdf(file, $wire.doc_paper_size)
                                            .then(res => { if (res) $wire.applyPdfPreflight(res); })
                                            .finally(() => { scanning = false; });
                                    }
                                "
                                class="block w-full text-xs text-slate-600 dark:text-slate-300"
                            />
                            <p x-show="scanning" class="text-[11px] font-semibold text-blue-600">Scanning PDF pages and color coverage...</p>
                            @if ($doc_preflight)
                                <p class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">
                                    Preflight detected {{ $doc_preflight['total_pages'] ?? 0 }} pages ({{ $doc_preflight['bw_pages'] ?? 0 }} B&amp;W, {{ $doc_preflight['color_pages'] ?? 0 }} Color, {{ $doc_preflight['detected_paper_size'] ?? 'Unknown' }}).
                                </p>
                            @endif
                        </div>

                        <div class="flex justify-end">
                            <button type="button" wire:click="addDocumentToCart" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                <flux:icon name="plus" class="size-4" />
                                <span>Add Document Job to Counter Cart</span>
                            </button>
                        </div>
                    </div>
                @elseif ($builder_mode === 'thesis_binding')
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Fulfillment Mode</label>
                                <select wire:model.live="thesis_fulfillment" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="full_package">Full Package (Print + Bind)</option>
                                    <option value="cover_only">Cover Only (Customer Paper)</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Binding Type</label>
                                <select wire:model.live="thesis_binding_type" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="hardbound">Hardbound</option>
                                    <option value="softbound">Softbound</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">B&amp;W Pages</label>
                                <input wire:model.live="thesis_bw_pages" type="number" min="0" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Color Pages</label>
                                <input wire:model.live="thesis_color_pages" type="number" min="0" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Copies</label>
                                <input wire:model.live="thesis_copies" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Cover Color</label>
                                <input wire:model.live="thesis_cover_color" type="text" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Manuscript Title / Label</label>
                                <input wire:model.live="thesis_title" type="text" placeholder="e.g. Capstone Thesis Final Copy" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button type="button" wire:click="addThesisToCart" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                <flux:icon name="plus" class="size-4" />
                                <span>Add Thesis Binding to Counter Cart</span>
                            </button>
                        </div>
                    </div>
                @elseif ($builder_mode === 'tarpaulin')
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Width (ft)</label>
                                <input wire:model.live="tarp_width_ft" type="number" step="0.5" min="0.5" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Height (ft)</label>
                                <input wire:model.live="tarp_height_ft" type="number" step="0.5" min="0.5" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Copies</label>
                                <input wire:model.live="tarp_copies" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Material Grade</label>
                                <select wire:model.live="tarp_material_key" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    @foreach ($tarpaulinMaterials as $tm)
                                        <option value="{{ $tm['key'] }}">{{ $tm['name'] }} (₱{{ number_format((float) $tm['price_per_sqft'], 2) }}/sq.ft.)</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Eyelets</label>
                                <select wire:model.live="tarp_eyelet_mode" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    <option value="corners_4">4 Corner Eyelets</option>
                                    <option value="perimeter_2ft">Every 2 ft Perimeter</option>
                                    <option value="none">No Eyelets</option>
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="button" wire:click="addTarpaulinToCart" class="px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                <flux:icon name="plus" class="size-4" />
                                <span>Add Tarpaulin to Counter Cart</span>
                            </button>
                        </div>
                    </div>
                @elseif ($builder_mode === 'rush_id_photo')
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <button type="button" wire:click="$set('rid_order_mode', 'rush_id_package')" class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer {{ $rid_order_mode === 'rush_id_package' ? 'bg-teal-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">ID Packages</button>
                                <button type="button" wire:click="$set('rid_order_mode', 'photo_print')" class="px-3 py-1.5 rounded-xl text-xs font-bold cursor-pointer {{ $rid_order_mode === 'photo_print' ? 'bg-teal-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300' }}">Photo Prints</button>
                            </div>
                            <a href="{{ route('owner.rush-id-studio') }}" wire:navigate class="text-xs font-bold text-teal-700 dark:text-teal-400 hover:underline inline-flex items-center gap-1">
                                <flux:icon name="viewfinder-circle" class="size-3.5" />
                                <span>Open 300 DPI Layout Studio</span>
                            </a>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            @if ($rid_order_mode === 'rush_id_package')
                                <div class="sm:col-span-2 space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Rush ID Package</label>
                                    <select wire:model.live="rid_package_key" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        @foreach ($rushIdPackages as $rPkg)
                                            <option value="{{ $rPkg['key'] }}">{{ $rPkg['name'] }} — {{ $rPkg['subtitle'] }} (₱{{ number_format((float) $rPkg['price'], 2) }})</option>
                                        @endforeach
                                    </select>
                                </div>
                            @else
                                <div class="sm:col-span-2 space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Photo Size</label>
                                    <select wire:model.live="rid_photo_size_key" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        @foreach ($rushIdPhotoSizes as $rSz)
                                            <option value="{{ $rSz['key'] }}">{{ $rSz['name'] }} (₱{{ number_format((float) $rSz['price'], 2) }}/pc)</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif

                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">{{ $rid_order_mode === 'photo_print' ? 'Prints (pcs)' : 'Sets' }}</label>
                                <input wire:model.live="rid_copies" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums font-bold" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Photo Paper Finish</label>
                                <select wire:model.live="rid_paper_finish" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                    @foreach ($rushIdFinishes as $rFin)
                                        <option value="{{ $rFin['key'] }}">{{ $rFin['name'] }} ({{ $rFin['gsm'] }}gsm{{ (float) $rFin['surcharge_per_sheet'] > 0 ? ', +₱'.number_format((float) $rFin['surcharge_per_sheet'], 2).'/sheet' : '' }})</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($rid_order_mode !== 'photo_print')
                                <div class="space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Background Edit</label>
                                    <select wire:model.live="rid_background_color" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        <option value="keep_original">Keep Original (₱0)</option>
                                        <option value="white">Change to White</option>
                                        <option value="royal_blue">Change to Royal Blue</option>
                                        <option value="red">Change to Red</option>
                                    </select>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-4 text-xs">
                            @if ($rid_order_mode !== 'photo_print')
                                <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                    <input type="checkbox" wire:model.live="rid_needs_formal_attire" class="rounded border-slate-300 text-teal-600" />
                                    <span>Formal Attire Edit</span>
                                </label>
                                <input type="text" wire:model.live="rid_nametag_text" placeholder="Optional Nametag (PRC/School)" maxlength="40" class="px-3 py-1.5 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs uppercase font-semibold w-56" />
                            @endif
                            <label class="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" wire:model.live="rid_include_softcopy" class="rounded border-slate-300 text-teal-600" />
                                <span>Include Softcopy</span>
                            </label>
                        </div>

                        <div class="flex justify-end">
                            <button type="button" wire:click="addRushIdPhotoToCart" class="px-5 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                <flux:icon name="plus" class="size-4" />
                                <span>Add Rush ID / Photo to Counter Cart</span>
                            </button>
                        </div>
                    </div>
                @elseif ($builder_mode === 'custom_product')
                    <div class="space-y-4">
                        @if ($catalogProducts->isEmpty())
                            <div class="py-8 text-center text-xs text-slate-500 dark:text-slate-400">
                                No published custom catalog products yet. Create one inside <a href="{{ route('owner.catalog.index') }}" wire:navigate class="font-bold text-blue-600 underline">Product Catalog &amp; Builder</a>.
                            </div>
                        @else
                            @php
                                $selectedPosProduct = $custom_product_id ? $catalogProducts->firstWhere('id', $custom_product_id) : null;
                            @endphp
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Custom Product</label>
                                    <select wire:model.live="custom_product_id" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        <option value="">Choose a product...</option>
                                        @foreach ($catalogProducts as $cpItem)
                                            <option value="{{ $cpItem->id }}">{{ $cpItem->name }} (from ₱{{ number_format($cpItem->startingPrice(), 2) }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Variant</label>
                                    <select wire:model.live="custom_variant_id" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        <option value="">Default variant</option>
                                        @if ($selectedPosProduct)
                                            @foreach ($selectedPosProduct->variants->where('is_active', true) as $sv)
                                                <option value="{{ $sv->id }}">{{ $sv->name }} (₱{{ number_format((float) $sv->selling_price, 2) }})</option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Quantity</label>
                                    <input wire:model.live="custom_qty" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                                </div>
                                @if ($selectedPosProduct && $selectedPosProduct->pricing_mode === \App\Models\CatalogProduct::PRICING_AREA_FORMULA)
                                    <div class="space-y-1">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Width</label>
                                        <input wire:model.live="custom_width" type="number" step="0.1" min="0.1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Height</label>
                                        <input wire:model.live="custom_height" type="number" step="0.1" min="0.1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                                    </div>
                                @endif
                            </div>
                            <div class="flex justify-end">
                                <button type="button" wire:click="addCustomProductToCart" class="px-5 py-2.5 rounded-xl bg-violet-600 hover:bg-violet-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                    <flux:icon name="plus" class="size-4" />
                                    <span>Add Custom Product to Counter Cart</span>
                                </button>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="space-y-4">
                        @if ($retailItems->isEmpty())
                            <div class="py-8 text-center text-xs text-slate-500 dark:text-slate-400">
                                No ready-to-sell retail add-ons configured in Inventory Hub yet.
                            </div>
                        @else
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                                <div class="sm:col-span-2 space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Select Retail Item</label>
                                    <select wire:model="retail_item_id" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                        <option value="">Choose an item...</option>
                                        @foreach ($retailItems as $rItem)
                                            <option value="{{ $rItem->id }}">{{ $rItem->name }} — ₱{{ number_format((float) ($rItem->selling_price ?? 0), 2) }} ({{ max(0, (float) $rItem->stock_qty - (float) ($rItem->reserved_qty ?? 0)) }} avail.)</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="space-y-1">
                                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Quantity</label>
                                    <input wire:model="retail_qty" type="number" min="1" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="button" wire:click="addRetailToCart" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                                    <flux:icon name="plus" class="size-4" />
                                    <span>Add Retail Item</span>
                                </button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Right 5 Columns: Live Counter Cart & Checkout -->
            <div class="lg:col-span-5 pq-card p-6 space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-900 dark:text-white">Current Counter Order</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ count($cart) }} {{ Str::plural('item', count($cart)) }} in cart</p>
                    </div>
                    @if ($cart !== [])
                        <button type="button" wire:click="clearCart" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Clear Cart</button>
                    @endif
                </div>

                <!-- Customer Selection -->
                <div class="space-y-2.5">
                    <label class="text-xs font-bold text-slate-700 dark:text-slate-300 block">Customer</label>
                    <select wire:model.live="selected_customer_id" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                        <option value="">Walk-In Guest (No Account Needed)</option>
                        @foreach ($knownCustomers as $cust)
                            <option value="{{ $cust->id }}">{{ $cust->name }} ({{ $cust->email }})</option>
                        @endforeach
                    </select>
                    @if (! $selected_customer_id)
                        <div class="grid grid-cols-2 gap-2">
                            <input wire:model="walk_in_name" type="text" placeholder="Walk-in name (optional)" class="px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                            <input wire:model="walk_in_contact" type="text" placeholder="Phone / note (optional)" class="px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                        </div>
                    @endif
                </div>

                <!-- Cart Lines -->
                <div class="space-y-2 max-h-56 overflow-y-auto">
                    @forelse ($cart as $idx => $line)
                        <div wire:key="pos-line-{{ $idx }}" class="pq-well p-3 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $line['label'] }}</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">₱{{ number_format((float) $line['total_price'], 2) }}</p>
                            </div>
                            <button type="button" wire:click="removeCartItem({{ $idx }})" class="text-xs font-bold text-rose-600 hover:underline shrink-0 cursor-pointer">Remove</button>
                        </div>
                    @empty
                        <div class="py-6 text-center text-xs text-slate-500 dark:text-slate-400 border border-dashed border-slate-300 dark:border-slate-700 rounded-xl">
                            Cart is empty. Add a printing job or retail item on the left.
                        </div>
                    @endforelse
                </div>

                <!-- Settlement & Change Calculation -->
                <div class="space-y-3 border-t border-slate-200 dark:border-slate-800 pt-4 text-xs">
                    <label class="flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input wire:model.live="is_rush" type="checkbox" class="rounded border-slate-300 text-blue-600" />
                        <span>Rush Priority (+₱{{ number_format($rushTotal, 2) }})</span>
                    </label>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="text-[11px] font-bold text-slate-600 dark:text-slate-400">Discount (₱)</label>
                            <input wire:model.live="discount_amount" type="number" step="0.50" min="0" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs tabular-nums" />
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-bold text-slate-600 dark:text-slate-400">Payment Mode</label>
                            <select wire:model.live="payment_option" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                <option value="full_100">Full Payment (100%)</option>
                                <option value="downpayment_50">50% Downpayment</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="text-[11px] font-bold text-slate-600 dark:text-slate-400">Method</label>
                            <select wire:model="payment_method" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                <option value="cash_counter">Cash</option>
                                <option value="gcash">GCash</option>
                                <option value="maya">Maya</option>
                                <option value="bank_transfer">Bank Transfer</option>
                            </select>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-bold text-slate-600 dark:text-slate-400">Amount Tendered (₱)</label>
                            <input wire:model.live="amount_tendered" type="number" step="0.01" min="0" class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-bold tabular-nums" />
                        </div>
                    </div>

                    <input wire:model="reference_no" type="text" placeholder="Optional e-wallet / bank reference no." class="w-full px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />

                    <div class="pq-well p-3.5 space-y-1.5 tabular-nums">
                        <div class="flex justify-between"><span>Subtotal</span><span>₱{{ number_format($subtotal, 2) }}</span></div>
                        @if ($appliedDiscount > 0)
                            <div class="flex justify-between text-emerald-700 dark:text-emerald-400"><span>Discount</span><span>-₱{{ number_format($appliedDiscount, 2) }}</span></div>
                        @endif
                        <div class="flex justify-between text-sm font-black text-slate-900 dark:text-white border-t border-slate-200 dark:border-slate-800 pt-1.5">
                            <span>Total Due</span>
                            <span>₱{{ number_format($grandTotal, 2) }}</span>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-500"><span>Minimum Upfront</span><span>₱{{ number_format($minimumDue, 2) }}</span></div>
                        <div class="flex justify-between text-xs font-bold text-emerald-700 dark:text-emerald-400"><span>Change Due</span><span>₱{{ number_format($projectedChange, 2) }}</span></div>
                    </div>

                    <button
                        type="button"
                        wire:click="completeCounterSale"
                        @disabled($cart === [])
                        class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white text-xs font-extrabold shadow-xs transition-colors cursor-pointer"
                    >
                        Complete Sale &amp; Issue Official Receipt
                    </button>
                </div>
            </div>
        </div>
    </main>
</div>
