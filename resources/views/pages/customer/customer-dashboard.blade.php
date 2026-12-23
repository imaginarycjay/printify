<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrintShop;
use App\Models\SpecRevision;
use App\Services\PaymentService;
use App\Services\PrintServiceCatalog;
use App\Services\ProductionQueueService;
use App\Services\SpecRevisionService;
use Illuminate\Http\UploadedFile;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Url(as: 'tab')]
    public string $active_tab = 'services'; // 'services', 'shops', or 'orders'

    public string $shop_search = '';

    public string $order_status_filter = 'all'; // 'all', 'active', 'ready', 'completed', 'cancelled'
    public ?int $viewing_order_id = null;

    #[Locked]
    public ?int $paying_order_id = null;

    public string $payment_option = Order::PAYMENT_OPTION_FULL_100;
    public string $payment_method = 'gcash';
    public float $payment_amount = 0.0;
    public string $payment_reference_no = '';
    public mixed $payment_proof_file = null;
    public ?string $payment_feedback = null;

    #[Locked]
    public ?int $reuploading_item_id = null;
    public mixed $reupload_file = null;

    #[Locked]
    public ?int $revising_item_id = null;
    public int $rev_bw_pages = 0;
    public int $rev_color_pages = 0;
    public int $rev_total_pages = 1;
    public int $rev_copies_count = 1;
    public string $rev_binding_type = 'hardbound';
    public string $rev_cover_color = 'Maroon';
    public string $rev_print_sides = 'simplex';
    public string $rev_notes = '';

    public function viewOrderDetails(int $id): void
    {
        $this->viewing_order_id = $id;
    }

    public function closeOrderModal(): void
    {
        $this->viewing_order_id = null;
    }

    public function openPaymentModal(int $orderId): void
    {
        $this->resetValidation();
        $this->payment_feedback = null;
        $order = Order::where('customer_id', auth()->id())->findOrFail($orderId);

        $this->paying_order_id = $order->id;
        $remaining = max(0.0, round((float) $order->total_amount - (float) $order->amount_paid, 2));

        if ((float) $order->amount_paid <= 0.0 && $order->payment_option === Order::PAYMENT_OPTION_DOWNPAYMENT_50) {
            $this->payment_option = Order::PAYMENT_OPTION_DOWNPAYMENT_50;
            $this->payment_amount = $order->minimumUpfrontAmount();
        } else {
            $this->payment_option = Order::PAYMENT_OPTION_FULL_100;
            $this->payment_amount = $remaining;
        }

        $this->payment_method = 'gcash';
        $this->payment_reference_no = '';
        $this->payment_proof_file = null;
    }

    public function selectPaymentOption(string $option): void
    {
        if (! in_array($option, [Order::PAYMENT_OPTION_DOWNPAYMENT_50, Order::PAYMENT_OPTION_FULL_100], true)) {
            return;
        }

        $this->payment_option = $option;

        if ($this->paying_order_id) {
            $order = Order::where('customer_id', auth()->id())->find($this->paying_order_id);
            if ($order) {
                $remaining = max(0.0, round((float) $order->total_amount - (float) $order->amount_paid, 2));
                $this->payment_amount = ($option === Order::PAYMENT_OPTION_DOWNPAYMENT_50 && (float) $order->amount_paid <= 0.0)
                    ? $order->minimumUpfrontAmount()
                    : $remaining;
            }
        }
    }

    public function closePaymentModal(): void
    {
        $this->paying_order_id = null;
        $this->payment_proof_file = null;
        $this->resetValidation();
    }

    public function submitPaymentProof(): void
    {
        $this->resetValidation();
        $user = auth()->user();
        if (! $user || ! $this->paying_order_id) {
            return;
        }

        $order = Order::where('customer_id', $user->id)->findOrFail($this->paying_order_id);
        $uploadedFile = $this->payment_proof_file instanceof UploadedFile ? $this->payment_proof_file : null;

        app(PaymentService::class)->submitProof(
            order: $order,
            customer: $user,
            paymentOption: $this->payment_option,
            paymentMethod: $this->payment_method,
            amount: (float) $this->payment_amount,
            referenceNo: $this->payment_reference_no,
            proofFile: $uploadedFile,
        );

        $this->payment_feedback = "Payment proof submitted for Order {$order->order_number}. Awaiting shop verification.";
        $this->closePaymentModal();
    }

    public function openReuploadModal(int $itemId): void
    {
        $this->resetValidation();
        $item = OrderItem::whereHas('order', fn ($q) => $q->where('customer_id', auth()->id()))->findOrFail($itemId);
        $this->reuploading_item_id = $item->id;
        $this->reupload_file = null;
    }

    public function closeReuploadModal(): void
    {
        $this->reuploading_item_id = null;
        $this->reupload_file = null;
        $this->resetValidation();
    }

    public function submitArtworkReupload(): void
    {
        $this->resetValidation();
        $user = auth()->user();
        if (! $user || ! $this->reuploading_item_id) {
            return;
        }

        $item = OrderItem::whereHas('order', fn ($q) => $q->where('customer_id', $user->id))->findOrFail($this->reuploading_item_id);
        $file = $this->reupload_file instanceof UploadedFile ? $this->reupload_file : null;
        if (! $file) {
            $this->addError('artwork_file', 'Please select a corrected PDF artwork file to upload.');

            return;
        }

        app(ProductionQueueService::class)->reuploadArtwork($item, $user, $file);
        $this->payment_feedback = 'Corrected artwork uploaded and returned to prepress queue.';
        $this->closeReuploadModal();
    }

    public function openSpecRevisionModal(int $itemId): void
    {
        $this->resetValidation();
        $item = OrderItem::with('order')->whereHas('order', fn ($q) => $q->where('customer_id', auth()->id()))->findOrFail($itemId);
        abort_unless($item->canReviseSpecifications(), 422, 'Specifications are locked once printing starts.');

        $this->revising_item_id = $item->id;
        $this->rev_bw_pages = (int) $item->bw_pages_count;
        $this->rev_color_pages = (int) $item->color_pages_count;
        $this->rev_total_pages = max(1, (int) $item->total_pages_count);
        $this->rev_copies_count = max(1, (int) $item->copies_count);
        $this->rev_binding_type = $item->binding_type ?: 'hardbound';
        $this->rev_cover_color = $item->cover_color ?: 'Maroon';
        $this->rev_print_sides = $item->getPrintSides();
        $this->rev_notes = '';
    }

    public function closeSpecRevisionModal(): void
    {
        $this->revising_item_id = null;
        $this->rev_notes = '';
        $this->resetValidation();
    }

    public function submitSpecRevision(): void
    {
        $this->resetValidation();
        $user = auth()->user();
        if (! $user || ! $this->revising_item_id) {
            return;
        }

        $this->validate([
            'rev_copies_count' => ['required', 'integer', 'min:1', 'max:500'],
            'rev_bw_pages' => ['required', 'integer', 'min:0', 'max:2000'],
            'rev_color_pages' => ['required', 'integer', 'min:0', 'max:2000'],
            'rev_total_pages' => ['required', 'integer', 'min:1', 'max:5000'],
        ]);

        $item = OrderItem::with('order')->whereHas('order', fn ($q) => $q->where('customer_id', $user->id))->findOrFail($this->revising_item_id);

        $newSpecs = $item->isThesisBinding()
            ? [
                'binding_type' => $item->isCoverOnly() ? 'hardbound' : $this->rev_binding_type,
                'bw_pages' => $this->rev_bw_pages,
                'color_pages' => $this->rev_color_pages,
                'cover_color' => $this->rev_cover_color,
                'print_sides' => $this->rev_print_sides,
                'copies_count' => $this->rev_copies_count,
            ]
            : [
                'total_pages' => $this->rev_total_pages,
                'print_sides' => $this->rev_print_sides,
                'copies_count' => $this->rev_copies_count,
            ];

        app(SpecRevisionService::class)->requestRevision(
            item: $item,
            actor: $user,
            newSpecs: $newSpecs,
            notes: trim($this->rev_notes) !== '' ? trim($this->rev_notes) : null,
        );

        $this->payment_feedback = 'Specification revision requested. Item is temporarily placed on hold awaiting shop approval.';
        $this->closeSpecRevisionModal();
    }
}; ?>

<div class="min-h-screen w-full pq-page relative pb-24">
    @php
        $user = auth()->user();
        $shop = null;
        $orders = $user ? $user->orders()->with(['items.printer', 'items.specRevisions', 'printShop', 'payments'])->get() : collect();
        $activeOrdersCount = $orders->whereNotIn('order_status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])->count();
        $readyOrdersCount = $orders->filter(fn (Order $o): bool => $o->order_status === Order::STATUS_PARTIALLY_READY || $o->items->contains(fn (OrderItem $i): bool => $i->isReadyForPickup()))->count();
        $completedOrdersCount = $orders->where('order_status', Order::STATUS_COMPLETED)->count();
        $totalSpentAmount = (float) $orders->where('order_status', '!=', Order::STATUS_CANCELLED)->sum('amount_paid');
        $totalBalanceDue = (float) $orders->whereNotIn('order_status', [Order::STATUS_CANCELLED])->sum(fn (Order $o): float => max(0.0, round((float) $o->total_amount - (float) $o->amount_paid, 2)));
        $filteredOrders = match ($this->order_status_filter) {
            'active' => $orders->whereNotIn('order_status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED]),
            'ready' => $orders->filter(fn (Order $o): bool => $o->order_status === Order::STATUS_PARTIALLY_READY || $o->items->contains(fn (OrderItem $i): bool => $i->isReadyForPickup())),
            'completed' => $orders->where('order_status', Order::STATUS_COMPLETED),
            'cancelled' => $orders->where('order_status', Order::STATUS_CANCELLED),
            default => $orders,
        };
        $catalog = PrintServiceCatalog::all();
        $directoryShops = $this->active_tab === 'shops'
            ? PrintShop::publiclyListed()
                ->when(trim($this->shop_search) !== '', function ($q): void {
                    $term = trim($this->shop_search);
                    $q->where(function ($sub) use ($term): void {
                        $sub->where('name', 'like', '%'.$term.'%')
                            ->orWhere('address', 'like', '%'.$term.'%')
                            ->orWhere('description', 'like', '%'.$term.'%');
                    });
                })
                ->with(['services' => fn ($q) => $q->where('is_active', true)->whereIn('service_key', ['thesis_binding', 'document_printing'])])
                ->orderBy('name')
                ->get()
            : collect();
        $selectedOrder = $this->viewing_order_id ? Order::where('customer_id', auth()->id())->with(['items.printer', 'items.specRevisions', 'printShop', 'payments'])->find($this->viewing_order_id) : null;
        $payingOrder = $this->paying_order_id ? Order::where('customer_id', auth()->id())->find($this->paying_order_id) : null;
        $reuploadingItem = $this->reuploading_item_id ? OrderItem::with('order')->whereHas('order', fn ($q) => $q->where('customer_id', auth()->id()))->find($this->reuploading_item_id) : null;
        $revisingItem = $this->revising_item_id ? OrderItem::with('order')->whereHas('order', fn ($q) => $q->where('customer_id', auth()->id()))->find($this->revising_item_id) : null;
    @endphp

    <!-- Top Navigation Header -->
    <x-workspace-header
        :title="$shop ? $shop->name : config('app.name', 'PressQueue')"
        subtitle="Order Online & Track Real-Time Print Production"
        icon="shopping-bag"
    >
        <a href="{{ route('shops.index') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-slate-300 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 text-xs font-bold text-slate-700 dark:text-slate-300 hover:border-blue-600 hover:text-blue-700 dark:hover:text-blue-400 transition-colors">
            <flux:icon name="building-storefront" class="size-4" />
            <span>Find shops</span>
        </a>
        <x-user-header-controls :user="$user" />
    </x-workspace-header>

    <!-- Main Content Container -->
    <main class="w-full max-w-6xl mx-auto px-4 sm:px-6 pt-6 space-y-6 relative z-20">
        <!-- Welcome Banner -->
        <section class="rounded-2xl border border-blue-200 bg-blue-600 p-6 text-white shadow-xs dark:border-blue-800 dark:bg-blue-700">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h2 class="text-2xl font-extrabold tracking-tight">Welcome back, {{ Str::before($user?->name ?? 'Customer', ' ') }}</h2>
                    <p class="text-sm text-blue-100">Find an approved print shop, submit preflighted PDFs, and track live queue stages to pickup.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a href="{{ route('shops.index') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-white px-4 text-xs font-bold text-blue-700 hover:bg-blue-50 transition-colors">
                        <flux:icon name="building-storefront" class="size-4" />
                        <span>Find Printing Shops</span>
                    </a>
                    <a href="{{ route('orders.track') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-blue-400/60 bg-blue-700/60 px-4 text-xs font-bold text-white hover:bg-blue-800/70 transition-colors">
                        <flux:icon name="magnifying-glass" class="size-4" />
                        <span>Track an Order</span>
                    </a>
                    <a href="{{ route('messages.index') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-blue-400/60 bg-blue-700/60 px-4 text-xs font-bold text-white hover:bg-blue-800/70 transition-colors">
                        <flux:icon name="chat-bubble-left-right" class="size-4" />
                        <span>Messages</span>
                    </a>
                </div>
            </div>
        </section>

        <!-- Summary KPI Row -->
        <section aria-label="Customer order summary" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="pq-card p-4 space-y-1">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Active Orders</p>
                <p class="text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">{{ $activeOrdersCount }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $readyOrdersCount }} ready for pickup</p>
            </div>
            <div class="pq-card p-4 space-y-1">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Completed Orders</p>
                <p class="text-2xl font-extrabold tabular-nums text-emerald-700 dark:text-emerald-400">{{ $completedOrdersCount }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Receipts archived</p>
            </div>
            <div class="pq-card p-4 space-y-1">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Total Paid</p>
                <p class="text-2xl font-extrabold tabular-nums text-slate-900 dark:text-white">&#8369;{{ number_format($totalSpentAmount, 2) }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Verified settlements</p>
            </div>
            <div class="pq-card p-4 space-y-1">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Balance Due</p>
                <p class="text-2xl font-extrabold tabular-nums {{ $totalBalanceDue > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">&#8369;{{ number_format($totalBalanceDue, 2) }}</p>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $totalBalanceDue > 0 ? 'Pending or pickup balance' : 'All balances settled' }}</p>
            </div>
        </section>

        <!-- Section Header & Tab Switcher -->
        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
            <div>
                <h2 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">Find a shop. Track your prints.</h2>
                <p class="text-xs text-slate-600 dark:text-slate-400">Choose a service to compare shops. Each shop sets its own prices and availability.</p>
            </div>

            <!-- Tab Buttons -->
            <div class="flex flex-wrap items-center p-1 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shrink-0 gap-1">
                <button
                    type="button"
                    wire:click="$set('active_tab', 'services')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-colors flex items-center gap-2 cursor-pointer {{ $active_tab === 'services' ? 'bg-blue-600 text-white shadow-sm font-black' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    <flux:icon name="squares-2x2" class="size-4" />
                    <span>Find Services</span>
                </button>
                <button
                    type="button"
                    wire:click="$set('active_tab', 'shops')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-colors flex items-center gap-2 cursor-pointer {{ $active_tab === 'shops' ? 'bg-blue-600 text-white shadow-sm font-black' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    <flux:icon name="building-storefront" class="size-4" />
                    <span>Find Shops</span>
                </button>
                <button
                    type="button"
                    wire:click="$set('active_tab', 'orders')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-colors flex items-center gap-2 cursor-pointer {{ $active_tab === 'orders' ? 'bg-blue-600 text-white shadow-sm font-black' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white' }}"
                >
                    <flux:icon name="clock" class="size-4" />
                    <span>My Orders</span>
                    @if ($activeOrdersCount > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black tabular-nums {{ $active_tab === 'orders' ? 'bg-white text-blue-700' : 'bg-blue-600 text-white' }}">
                            {{ $activeOrdersCount }}
                        </span>
                    @endif
                </button>
            </div>
        </div>

        <!-- TAB 1: AVAILABLE PRINTING SERVICES CATALOG -->
        @if ($active_tab === 'services')
            <div class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- 1. Hardbound & Softbound Thesis Binding (ACTIVE MVP) -->
                    <div class="pq-card !border-indigo-200 dark:!border-indigo-800 hover:!border-indigo-600 p-6 transition-colors space-y-5 flex flex-col justify-between group">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="size-12 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-sm">
                                    <flux:icon name="book-open" class="size-6" />
                                </span>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold pq-badge-brand">Thesis Binding</span>
                            </div>

                            <div>
                                <h3 class="text-base font-bold text-slate-900 dark:text-white group-hover:text-indigo-700 dark:group-hover:text-indigo-400 transition-colors">Hardbound &amp; Softbound Thesis Binding</h3>
                                <p class="text-xs text-slate-600 dark:text-slate-400 mt-1 leading-relaxed">Custom hot foil stamping, heavy duty leatherette covers, and instant manuscript page calculation.</p>
                            </div>

                            <p class="pq-well p-3 text-xs text-slate-600 dark:text-slate-400">View shop rates and binding workload before you order.</p>
                        </div>

                        <a
                            href="{{ route('customer.order-thesis') }}"
                            wire:navigate
                            class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold uppercase tracking-wider text-center shadow-sm block transition-colors"
                        >
                            Find Thesis Binding Shops &rarr;
                        </a>
                    </div>

                    <!-- 2. Document Printing -->
                    <div class="pq-card hover:!border-blue-500/60 p-6 space-y-5 flex flex-col justify-between group transition-colors">
                        <div class="space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="size-12 rounded-xl bg-blue-600 text-white flex items-center justify-center shadow-sm">
                                    <flux:icon name="document-text" class="size-6" />
                                </span>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold pq-badge-info">Document Printing</span>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900 dark:text-white group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Document Printing &amp; Ring Binding</h3>
                                <p class="text-xs text-slate-600 dark:text-slate-400 mt-1 leading-relaxed">High-speed monochrome &amp; color PDF documents, duplex printing, sliding folders, and ring binding.</p>
                            </div>
                            <p class="pq-well p-3 text-xs text-slate-600 dark:text-slate-400">View shop rates and printing workload before you order.</p>
                        </div>
                        <a
                            href="{{ route('customer.order-document') }}"
                            wire:navigate
                            class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold uppercase tracking-wider text-center shadow-sm block transition-colors"
                        >
                            Find Document Printing Shops &rarr;
                        </a>
                    </div>

                </div>
            </div>
        @endif

        <!-- TAB 2: FIND PRINT SHOPS DIRECTORY -->
        @if ($active_tab === 'shops')
            <div class="space-y-5" wire:poll.30s.visible>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="relative w-full sm:w-80">
                        <flux:icon name="magnifying-glass" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400" />
                        <input
                            type="search"
                            wire:model.live.debounce.250ms="shop_search"
                            placeholder="Search shops by name or location..."
                            class="w-full min-h-10 rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-xs text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100"
                        />
                    </div>
                    <a
                        href="{{ route('shops.index') }}"
                        wire:navigate
                        class="inline-flex min-h-10 items-center gap-1.5 text-xs font-bold text-blue-700 hover:underline dark:text-blue-400 shrink-0"
                    >
                        <span>Open full shop directory</span>
                        <flux:icon name="arrow-right" class="size-3.5" />
                    </a>
                </div>

                <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                    @forelse ($directoryShops as $dirShop)
                        <article wire:key="dash-shop-{{ $dirShop->id }}" class="pq-card p-5 flex flex-col gap-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-start gap-3 min-w-0">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300">
                                        <flux:icon name="building-storefront" class="size-5" />
                                    </span>
                                    <div class="min-w-0 space-y-0.5">
                                        <h3 class="break-words text-sm font-extrabold text-slate-900 dark:text-white">{{ $dirShop->name }}</h3>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $dirShop->getAttribute('address') ?: 'Contact the shop for its location' }}</p>
                                        @if ($dirShop->operating_hours)
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $dirShop->operating_hours }}</p>
                                        @endif
                                    </div>
                                </div>
                                <x-workload-badge :status="$dirShop->workloadStatus()" class="shrink-0" />
                            </div>

                            <div class="flex-1 space-y-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                                @forelse ($dirShop->services as $offering)
                                    <div wire:key="dash-service-{{ $offering->id }}" class="flex items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold text-slate-700 dark:text-slate-300">{{ ucwords(str_replace('_', ' ', $offering->service_key)) }}</span>
                                        <x-service-status :offering="$offering" />
                                    </div>
                                @empty
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Online services are being configured.</p>
                                @endforelse
                            </div>

                            <div class="flex items-center gap-2">
                                <a
                                    href="{{ route('shops.show', $dirShop->id) }}"
                                    wire:navigate
                                    class="flex-1 inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl bg-blue-600 px-3 text-xs font-bold text-white hover:bg-blue-700 transition-colors"
                                >
                                    <span>View Shop</span>
                                    <flux:icon name="arrow-right" class="size-3.5" />
                                </a>
                                <a
                                    href="{{ route('messages.index', ['shop' => $dirShop->id]) }}"
                                    wire:navigate
                                    aria-label="Message {{ $dirShop->name }}"
                                    title="Message {{ $dirShop->name }}"
                                    class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 transition-colors"
                                >
                                    <flux:icon name="chat-bubble-left-right" class="size-4" />
                                </a>
                            </div>
                        </article>
                    @empty
                        <div class="pq-card p-10 text-center border-dashed md:col-span-2 lg:col-span-3 space-y-2">
                            <flux:icon name="building-storefront" class="size-10 mx-auto text-slate-400" />
                            <p class="text-sm font-bold text-slate-800 dark:text-slate-200">No print shops found</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Try clearing your search or check back when more shops are approved.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        @endif

        <!-- TAB 3: MY ORDERS & REAL-TIME PROGRESS TRACKER -->
        @if ($active_tab === 'orders')
            <div class="space-y-6">
                @if ($payment_feedback)
                    <div class="p-4 rounded-2xl pq-badge-success text-xs font-bold">
                        {{ $payment_feedback }}
                    </div>
                @endif

                @if ($orders->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach (['all' => 'All (' . $orders->count() . ')', 'active' => 'In Progress (' . $activeOrdersCount . ')', 'ready' => 'Ready (' . $readyOrdersCount . ')', 'completed' => 'Completed (' . $completedOrdersCount . ')', 'cancelled' => 'Cancelled'] as $filterKey => $filterLabel)
                            <button
                                type="button"
                                wire:click="$set('order_status_filter', '{{ $filterKey }}')"
                                class="rounded-xl border px-3 py-1.5 text-xs font-bold transition-colors cursor-pointer {{ $this->order_status_filter === $filterKey ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' }}"
                            >
                                {{ $filterLabel }}
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($filteredOrders->isEmpty())
                    <div class="pq-card p-12 text-center border-dashed space-y-3">
                        <flux:icon name="shopping-bag" class="size-12 mx-auto text-slate-400 dark:text-slate-600" />
                        <div class="text-sm font-bold text-slate-800 dark:text-slate-300">{{ $orders->isEmpty() ? "You haven't placed any printing orders yet" : 'No orders match this status filter' }}</div>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Order thesis hardbounds or documents online to track real-time progress right from your screen.</p>
                        <a href="{{ route('customer.order-thesis') }}" wire:navigate class="inline-block px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold mt-2">
                            Place Your First Order &rarr;
                        </a>
                    </div>
                @else
                    <div class="space-y-6">
                        @foreach ($filteredOrders as $order)
                            @php
                                $stage = $order->currentStageIndex();
                                $remainingBalance = max(0.0, round((float) $order->total_amount - (float) $order->amount_paid, 2));
                                $latestRejectedPayment = $order->payments->firstWhere('status', Payment::STATUS_REJECTED);
                                $hasPendingProof = $order->payments->contains('status', Payment::STATUS_PENDING);
                                $canSubmitPayment = $order->order_status !== Order::STATUS_CANCELLED
                                    && $remainingBalance > 0.0
                                    && ($order->payment_status !== Order::PAYMENT_VERIFIED_PAID)
                                    && (! $hasPendingProof || $order->payment_status === Order::PAYMENT_REJECTED);
                            @endphp
                            <div wire:key="customer-order-{{ $order->id }}" class="pq-card p-6 sm:p-8 space-y-6">
                                <!-- Order Header Info -->
                                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-mono font-bold text-blue-700 dark:text-blue-400 text-sm sm:text-base">{{ $order->order_number }}</span>
                                            @if ($order->tracking_code)
                                                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-950 border border-slate-300 dark:border-slate-700 font-mono text-[10px] font-bold text-slate-800 dark:text-slate-200">{{ $order->tracking_code }}</span>
                                            @endif
                                            <span class="text-sm font-semibold text-slate-800 dark:text-slate-300">{{ $order->printShop?->name }}</span>
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border {{ $order->statusBadgeColor() }}">
                                                {{ $order->order_status === \App\Models\Order::STATUS_COMPLETED || $order->production_stage === \App\Models\Order::STAGE_COMPLETED ? 'Completed / Received' : ucfirst(str_replace('_', ' ', $order->order_status)) }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $order->paymentStatusBadgeColor() }}">
                                                {{ $order->paymentStatusLabel() }}
                                            </span>
                                            @php
                                                $firstItem = $order->items->first();
                                            @endphp
                                            @if ($order->isMultiService())
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/20 dark:text-indigo-300 dark:border-indigo-500/30">
                                                    Multi-Service Order
                                                </span>
                                            @elseif ($order->service_key === 'document_printing' || ($firstItem && $firstItem->isDocumentPrinting()))
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold pq-badge-info inline-flex items-center gap-1">
                                                    <flux:icon name="document-text" class="size-3" />
                                                    <span>Document Print</span>
                                                </span>
                                            @elseif ($firstItem && $firstItem->isCoverOnly())
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold pq-badge-warning inline-flex items-center gap-1">
                                                    <flux:icon name="archive-box" class="size-3" />
                                                    <span>Cover Only</span>
                                                </span>
                                                @if (! $firstItem->is_paper_received)
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold pq-badge-danger">
                                                        Paper Drop-off Needed
                                                    </span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold pq-badge-success">
                                                        Paper In Shop
                                                    </span>
                                                @endif
                                            @endif
                                        </div>
                                        <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-1 tabular-nums">
                                            Placed on {{ $order->created_at->format('M d, Y • h:i A') }} &bull; Promised Ready: <strong class="text-slate-800 dark:text-slate-200">{{ $order->target_completion_date ? $order->target_completion_date->format('M d, Y') : 'N/A' }}</strong>
                                            @if ((float) $order->amount_paid > 0)
                                                &bull; Paid: <strong class="text-emerald-700 dark:text-emerald-400">₱{{ number_format((float) $order->amount_paid, 2) }}</strong>
                                                &bull; Balance Due: <strong class="text-amber-700 dark:text-amber-300">₱{{ number_format($remainingBalance, 2) }}</strong>
                                            @endif
                                        </p>
                                        @if ($order->payment_status === Order::PAYMENT_REJECTED && $latestRejectedPayment?->rejection_reason)
                                            <p class="text-[11px] text-red-700 dark:text-red-300 font-semibold mt-1">
                                                Payment Proof Rejected: {{ $latestRejectedPayment->rejection_reason }}
                                            </p>
                                        @endif
                                        @if ($order->refund_status === Order::REFUND_MANUAL_PENDING && (float) $order->refund_due > 0)
                                            <p class="text-[11px] text-rose-700 dark:text-rose-300 font-semibold mt-1 tabular-nums">
                                                Manual Refund Pending: ₱{{ number_format((float) $order->refund_due, 2) }} to be settled by shop.
                                            </p>
                                        @elseif ($order->refund_status === Order::REFUND_SETTLED)
                                            <p class="text-[11px] text-emerald-700 dark:text-emerald-300 font-semibold mt-1">
                                                Manual Refund Settled
                                            </p>
                                        @endif
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                                        <div class="text-right mr-1">
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400 block">{{ $order->payment_status === \App\Models\Order::PAYMENT_VERIFIED_PAID ? 'Total Paid' : 'Order Total' }}</span>
                                            <span class="text-lg font-black text-slate-900 dark:text-white tabular-nums">₱{{ number_format($order->total_amount, 2) }}</span>
                                        </div>
                                        @if ($canSubmitPayment)
                                            <button
                                                wire:click="openPaymentModal({{ $order->id }})"
                                                class="px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors whitespace-nowrap cursor-pointer shadow-sm"
                                            >
                                                {{ $order->payment_status === Order::PAYMENT_REJECTED ? 'Retry Payment Proof' : ($order->payment_status === Order::PAYMENT_PARTIALLY_PAID ? 'Pay Balance' : 'Submit Payment Proof') }}
                                            </button>
                                        @endif
                                        <button
                                            wire:click="viewOrderDetails({{ $order->id }})"
                                            class="px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200 text-xs font-bold transition-colors whitespace-nowrap cursor-pointer"
                                        >
                                            View Receipt
                                        </button>
                                        <a
                                            href="{{ route('orders.receipt', ['order' => $order, 'format' => 'pdf']) }}"
                                            class="px-3 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 hover:border-blue-600 text-blue-700 dark:text-blue-400 text-xs font-bold transition-colors whitespace-nowrap"
                                        >
                                            PDF
                                        </a>
                                    </div>
                                </div>

                                <!-- Split Item Status & Pickup Tracker -->
                                @if ($order->items->isNotEmpty())
                                    <div class="space-y-2 border-t border-slate-200 dark:border-slate-800 pt-3">
                                        @foreach ($order->items as $custItem)
                                            <div wire:key="cust-item-{{ $custItem->id }}" class="pq-well flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-3.5 py-2.5 text-xs">
                                                <div class="space-y-0.5">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="font-bold text-slate-900 dark:text-white">{{ $custItem->isThesisBinding() ? 'Thesis Binding' : 'Document Printing' }} (x{{ $custItem->copies_count }})</span>
                                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold pq-badge-neutral">
                                                            {{ $custItem->stageLabel() }}
                                                        </span>
                                                        @if ($custItem->printer)
                                                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Printer: {{ $custItem->printer->name }}</span>
                                                        @endif
                                                        @if ($custItem->shelf_bin_code && $custItem->isReadyForPickup())
                                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold pq-badge-success">
                                                                Ready at Shelf/Bin: {{ $custItem->shelf_bin_code }}
                                                            </span>
                                                        @endif
                                                        @if ($custItem->is_spec_locked)
                                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                                                Specs Locked
                                                            </span>
                                                        @endif
                                                    </div>
                                                    @if ($custItem->prepress_status === OrderItem::PREPRESS_REJECTED)
                                                        <p class="text-[11px] text-red-700 dark:text-red-300 font-semibold">
                                                            Artwork Rejected: {{ $custItem->prepress_rejection_reason ?: 'Please upload a corrected PDF.' }}
                                                        </p>
                                                    @endif
                                                    @if ($custItem->specRevisions->where('status', SpecRevision::STATUS_PENDING)->isNotEmpty())
                                                        <p class="text-[11px] text-amber-700 dark:text-amber-300 font-semibold">
                                                            Specification revision pending shop approval (Item on hold).
                                                        </p>
                                                    @endif
                                                </div>
                                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                                    @if ($custItem->prepress_status === OrderItem::PREPRESS_REJECTED && ! $custItem->hasStartedPrinting())
                                                        <button type="button" wire:click="openReuploadModal({{ $custItem->id }})" class="px-2.5 py-1 rounded-lg bg-red-600 hover:bg-red-700 text-white text-[11px] font-bold cursor-pointer">
                                                            Re-upload PDF
                                                        </button>
                                                    @endif
                                                    @if ($custItem->canReviseSpecifications() && $custItem->specRevisions->where('status', SpecRevision::STATUS_PENDING)->isEmpty())
                                                        <button type="button" wire:click="openSpecRevisionModal({{ $custItem->id }})" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 border border-slate-300 dark:border-slate-700 text-slate-800 dark:text-slate-200 text-[11px] font-bold cursor-pointer">
                                                            Request Revision
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                <!-- 5-Stage Visual Progress Stepper -->
                                <div class="space-y-2 pt-2">
                                    <div class="text-xs font-bold text-slate-700 dark:text-slate-300">Live Production Progress</div>
                                    <div class="grid grid-cols-5 gap-1 sm:gap-4 relative pt-2">
                                        <!-- Step 1 -->
                                        <div class="text-center space-y-1">
                                            <span class="size-6 sm:size-7 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-bold mx-auto {{ $stage >= 1 ? 'bg-emerald-600 text-white ring-2 sm:ring-4 ring-emerald-500/20' : 'bg-slate-200 dark:bg-slate-800 text-slate-500' }}">1</span>
                                            <span class="text-[8px] sm:text-[10px] font-bold {{ $stage >= 1 ? 'text-slate-900 dark:text-white' : 'text-slate-500' }} block leading-tight">Order Placed</span>
                                        </div>

                                        <!-- Step 2 -->
                                        <div class="text-center space-y-1">
                                            <span class="size-6 sm:size-7 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-bold mx-auto {{ $stage >= 2 ? 'bg-emerald-600 text-white ring-2 sm:ring-4 ring-emerald-500/20' : 'bg-slate-200 dark:bg-slate-800 text-slate-500' }}">2</span>
                                            <span class="text-[8px] sm:text-[10px] font-bold {{ $stage >= 2 ? 'text-slate-900 dark:text-white' : 'text-slate-500' }} block leading-tight">
                                                @if ($order->payment_status === \App\Models\Order::PAYMENT_VERIFIED_PAID)
                                                    Paid &amp; Queued
                                                @elseif ($order->payment_status === \App\Models\Order::PAYMENT_UNPAID)
                                                    Queued (Counter Pay)
                                                @else
                                                    Queued (Reviewing)
                                                @endif
                                            </span>
                                        </div>

                                        <!-- Step 3 -->
                                        <div class="text-center space-y-1">
                                            <span class="size-6 sm:size-7 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-bold mx-auto {{ $stage >= 3 ? 'bg-blue-600 text-white ring-2 sm:ring-4 ring-blue-600/20' : 'bg-slate-200 dark:bg-slate-800 text-slate-500' }}">3</span>
                                            <span class="text-[8px] sm:text-[10px] font-bold {{ $stage >= 3 ? 'text-blue-700 dark:text-blue-400' : 'text-slate-500' }} block leading-tight">Production</span>
                                        </div>

                                        <!-- Step 4 -->
                                        <div class="text-center space-y-1">
                                            <span class="size-6 sm:size-7 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-bold mx-auto {{ $stage >= 4 ? 'bg-emerald-600 text-white' : 'bg-slate-200 dark:bg-slate-800 text-slate-500' }}">4</span>
                                            <span class="text-[8px] sm:text-[10px] font-bold {{ $stage >= 4 ? 'text-slate-900 dark:text-white' : 'text-slate-500' }} block leading-tight">Quality Check</span>
                                        </div>

                                        <!-- Step 5 -->
                                        @php
                                            $isOrderCompleted = $order->order_status === \App\Models\Order::STATUS_COMPLETED || $order->production_stage === \App\Models\Order::STAGE_COMPLETED;
                                        @endphp
                                        <div class="text-center space-y-1">
                                            <span class="size-6 sm:size-7 rounded-full flex items-center justify-center text-[10px] sm:text-xs font-bold mx-auto {{ $stage >= 5 ? ($isOrderCompleted ? 'bg-emerald-600 text-white' : 'bg-blue-600 text-white ring-2 sm:ring-4 ring-blue-600/20') : 'bg-slate-200 dark:bg-slate-800 text-slate-500' }}">
                                                @if ($isOrderCompleted)
                                                    <flux:icon name="check" class="size-3.5" />
                                                @else
                                                    5
                                                @endif
                                            </span>
                                            <span class="text-[8px] sm:text-[10px] font-bold {{ $stage >= 5 ? ($isOrderCompleted ? 'text-emerald-700 dark:text-emerald-400 font-bold' : 'text-blue-700 dark:text-blue-400 font-bold') : 'text-slate-500' }} block leading-tight">
                                                {{ $isOrderCompleted ? 'Completed & Received' : 'Ready for Pickup' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </main>

    <!-- ORDER RECEIPT MODAL -->
    @if ($selectedOrder)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-slate-950/80 backdrop-blur-sm">
            <div class="w-full max-w-lg rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 sm:p-8 shadow-xl space-y-6 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-4">
                    <div>
                        <span class="text-[10px] font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wider">Official Order Receipt</span>
                        <h3 class="text-lg font-bold text-slate-900 dark:text-white font-mono">{{ $selectedOrder->order_number }}</h3>
                    </div>
                    <button wire:click="closeOrderModal" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white cursor-pointer" aria-label="Close receipt modal">
                        <flux:icon name="x-mark" class="size-5" />
                    </button>
                </div>

                <div class="space-y-4 text-xs">
                    <!-- Shop & Customer Details -->
                    <div class="pq-well p-3.5 space-y-1">
                        <div class="flex justify-between">
                            <span class="text-slate-500 dark:text-slate-400">Print Shop:</span>
                            <strong class="text-slate-900 dark:text-white">{{ $selectedOrder->printShop?->name }}</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500 dark:text-slate-400">Customer:</span>
                            <strong class="text-slate-900 dark:text-white">{{ $user?->name }} ({{ $user?->email }})</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500 dark:text-slate-400">Payment Status:</span>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold border {{ $selectedOrder->paymentStatusBadgeColor() }}">
                                {{ $selectedOrder->paymentStatusLabel() }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500 dark:text-slate-400">Payment Reference:</span>
                            <strong class="text-slate-900 dark:text-white font-mono">{{ $selectedOrder->payment_reference_no ?? 'N/A' }}</strong>
                        </div>
                    </div>

                    <!-- Items List -->
                    <div class="space-y-2">
                        <span class="font-bold text-slate-700 dark:text-slate-300 block">Item Specifications</span>
                        @foreach ($selectedOrder->items as $item)
                            <div class="pq-well p-3.5 space-y-2">
                                <div class="flex justify-between font-bold text-slate-900 dark:text-white">
                                    <span>
                                        @if ($selectedOrder->service_key === 'document_printing' || $item->isDocumentPrinting())
                                            Document Printing ({{ $item->getFinishingLabel() }})
                                        @else
                                            {{ ucfirst($item->binding_type) }}
                                            @if ($item->isCoverOnly())
                                                <span class="text-amber-700 dark:text-amber-400 text-[10px] font-semibold">(Cover &amp; Binding Only)</span>
                                            @else
                                                Thesis
                                            @endif
                                        @endif
                                        ({{ $item->copies_count }} {{ $item->copies_count > 1 ? 'copies' : 'copy' }})
                                    </span>
                                    <span class="tabular-nums">₱{{ number_format($item->total_price, 2) }}</span>
                                </div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-400 space-y-0.5 tabular-nums">
                                    @if ($selectedOrder->service_key === 'document_printing' || $item->isDocumentPrinting())
                                        <div>Pages: {{ $item->bw_pages_count }} B&amp;W + {{ $item->color_pages_count }} Color &bull; {{ $item->paper_size }} ({{ $item->isDuplex() ? 'Duplex' : 'Simplex' }})</div>
                                        <div>Paper Feed: <strong class="text-sky-700 dark:text-blue-400">{{ $item->getPhysicalSheetsCount() }} sheets</strong> per copy</div>
                                        @if ($item->cover_color && $item->getFinishingType() === 'ring_bind')
                                            <div>Back Cover Board: {{ $item->cover_color }}</div>
                                        @endif
                                    @elseif ($item->isCoverOnly())
                                        <div>Pre-Printed Pages: {{ $item->total_pages_count }} pages &bull; Est. Spine: ~{{ $item->estimated_spine_thickness_mm ?? '10.0' }} mm</div>
                                        <div>Paper Status: <span class="{{ $item->is_paper_received ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400' }} font-bold">{{ $item->is_paper_received ? 'Received at Shop' : 'Pending Customer Drop-off' }}</span></div>
                                        <div>Cover: {{ $item->cover_color }} &bull; Foil: {{ $item->foil_color ?? 'None' }}</div>
                                    @else
                                        <div>Pages: {{ $item->bw_pages_count }} B&amp;W + {{ $item->color_pages_count }} Color ({{ $item->paper_size }})</div>
                                        <div>Cover: {{ $item->cover_color }} &bull; Foil: {{ $item->foil_color ?? 'None' }}</div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- Total Amount / Paid -->
                    <div class="pq-well !border-slate-200 dark:!border-slate-700 p-4 space-y-1.5 text-xs tabular-nums">
                        <div class="flex justify-between text-slate-600 dark:text-slate-400">
                            <span>Order Total:</span>
                            <strong class="text-slate-900 dark:text-white">₱{{ number_format($selectedOrder->total_amount, 2) }}</strong>
                        </div>
                        <div class="flex justify-between text-slate-600 dark:text-slate-400">
                            <span>Verified Amount Paid:</span>
                            <strong class="text-emerald-700 dark:text-emerald-400">₱{{ number_format((float) $selectedOrder->amount_paid, 2) }}</strong>
                        </div>
                        <div class="flex justify-between items-center text-sm font-bold text-slate-900 dark:text-white pt-1.5 border-t border-slate-200 dark:border-slate-800">
                            <span>Remaining Balance Due:</span>
                            <span class="text-lg text-amber-700 dark:text-amber-400">₱{{ number_format(max(0.0, round((float) $selectedOrder->total_amount - (float) $selectedOrder->amount_paid, 2)), 2) }}</span>
                        </div>
                    </div>

                    @if ($selectedOrder->payments->isNotEmpty())
                        <div class="space-y-1.5">
                            <span class="font-bold text-slate-700 dark:text-slate-300 block">Payment History</span>
                            @foreach ($selectedOrder->payments as $payment)
                                <div wire:key="receipt-payment-{{ $payment->id }}" class="pq-well flex items-center justify-between p-2.5 text-[11px] tabular-nums">
                                    <div>
                                        <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $payment->reference_no ?? 'Counter' }}</span>
                                        <span class="text-slate-500 dark:text-slate-400 ml-1">({{ ucwords(str_replace('_', ' ', $payment->status)) }})</span>
                                    </div>
                                    <span class="font-bold text-emerald-700 dark:text-emerald-400">₱{{ number_format((float) $payment->amount, 2) }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="pt-2 flex flex-wrap gap-2">
                    <a href="{{ route('orders.receipt', $selectedOrder) }}" target="_blank" class="flex-1 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold text-center shadow-sm">
                        Printable Official Receipt
                    </a>
                    <a href="{{ route('orders.receipt', ['order' => $selectedOrder, 'format' => 'pdf']) }}" class="px-4 py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 text-blue-700 dark:text-blue-400 text-xs font-bold text-center">
                        Download PDF
                    </a>
                    <button wire:click="closeOrderModal" class="w-full py-2.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold cursor-pointer">
                        Close Receipt
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- PAYMENT PROOF SUBMISSION / RETRY MODAL -->
    @if ($payingOrder)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-slate-950/80 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <span class="text-[10px] font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wider">Submit Payment Proof</span>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white font-mono">{{ $payingOrder->order_number }}</h3>
                    </div>
                    <button type="button" wire:click="closePaymentModal" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white cursor-pointer" aria-label="Close payment modal">
                        <flux:icon name="x-mark" class="size-5" />
                    </button>
                </div>

                @php
                    $shopPaymentChannels = $payingOrder->printShop?->activePaymentChannels() ?? [];
                @endphp
                @if ($shopPaymentChannels !== [])
                    <div class="pq-well p-3 space-y-1.5 text-[11px]">
                        <p class="font-bold text-slate-700 dark:text-slate-300">Shop Payment Accounts ({{ $payingOrder->printShop?->name }})</p>
                        @foreach ($shopPaymentChannels as $ch)
                            <div class="flex flex-wrap items-center justify-between gap-2 text-slate-600 dark:text-slate-400">
                                <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $ch['label'] }}@if($ch['bank_name'] !== '') ({{ $ch['bank_name'] }})@endif</span>
                                <span class="font-mono">
                                    @if ($ch['account_number'] !== '')
                                        {{ $ch['account_number'] }}@if($ch['account_name'] !== '') &middot; {{ $ch['account_name'] }}@endif
                                    @elseif ($ch['instructions'] !== '')
                                        {{ $ch['instructions'] }}
                                    @else
                                        Accepted at counter
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ((float) $payingOrder->amount_paid <= 0.0)
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            wire:click="selectPaymentOption('{{ Order::PAYMENT_OPTION_DOWNPAYMENT_50 }}')"
                            class="p-3 rounded-xl border text-left text-xs cursor-pointer {{ $payment_option === Order::PAYMENT_OPTION_DOWNPAYMENT_50 ? 'border-blue-600 bg-blue-50 dark:bg-blue-500/10 text-slate-900 dark:text-white' : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-400' }}"
                        >
                            <div class="font-bold">50% Downpayment</div>
                            <div class="text-[10px] tabular-nums">Min ₱{{ number_format($payingOrder->minimumUpfrontAmount(), 2) }}</div>
                        </button>
                        <button
                            type="button"
                            wire:click="selectPaymentOption('{{ Order::PAYMENT_OPTION_FULL_100 }}')"
                            class="p-3 rounded-xl border text-left text-xs cursor-pointer {{ $payment_option === Order::PAYMENT_OPTION_FULL_100 ? 'border-emerald-600 bg-emerald-50 dark:bg-emerald-500/10 text-slate-900 dark:text-white' : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-400' }}"
                        >
                            <div class="font-bold">100% Full</div>
                            <div class="text-[10px] tabular-nums">₱{{ number_format((float) $payingOrder->total_amount, 2) }}</div>
                        </button>
                    </div>
                @endif

                <div class="space-y-3 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Method</label>
                            <select wire:model="payment_method" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <option value="gcash">GCash</option>
                                <option value="maya">Maya</option>
                                <option value="bank_transfer">Bank Transfer</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Amount (PHP)</label>
                            <input type="number" step="0.01" wire:model="payment_amount" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white tabular-nums" />
                            @error('amount') <p class="text-[11px] text-red-600 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Reference Number</label>
                        <input type="text" wire:model="payment_reference_no" placeholder="e.g. GCASH-12345678" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 font-mono" />
                        @error('reference_no') <p class="text-[11px] text-red-600 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Receipt Screenshot / PDF (Optional)</label>
                        <input type="file" wire:model="payment_proof_file" class="block w-full text-xs text-slate-600 dark:text-slate-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:bg-slate-200 dark:file:bg-slate-800 file:text-slate-800 dark:file:text-slate-200 file:font-bold cursor-pointer" />
                        @error('proof_file') <p class="text-[11px] text-red-600 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" wire:click="closePaymentModal" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
                        Cancel
                    </button>
                    <button type="button" wire:click="submitPaymentProof" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white cursor-pointer">
                        Submit Proof
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- PREPRESS ARTWORK RE-UPLOAD MODAL -->
    @if ($reuploadingItem)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-slate-950/80 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <span class="text-[10px] font-bold text-red-700 dark:text-red-400 uppercase tracking-wider">Prepress Artwork Replacement</span>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white font-mono">{{ $reuploadingItem->order?->order_number }}</h3>
                    </div>
                    <button type="button" wire:click="closeReuploadModal" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white cursor-pointer" aria-label="Close re-upload modal">
                        <flux:icon name="x-mark" class="size-5" />
                    </button>
                </div>
                @if ($reuploadingItem->prepress_rejection_reason)
                    <div class="p-3 rounded-xl pq-badge-danger text-xs">
                        Reason: {{ $reuploadingItem->prepress_rejection_reason }}
                    </div>
                @endif
                <div class="space-y-2 text-xs">
                    <label class="block font-bold text-slate-700 dark:text-slate-300">Upload Corrected PDF File</label>
                    <input type="file" wire:model="reupload_file" class="block w-full text-xs text-slate-600 dark:text-slate-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:bg-slate-200 dark:file:bg-slate-800 file:text-slate-800 dark:file:text-slate-200 file:font-bold cursor-pointer" />
                    @error('artwork_file') <p class="text-[11px] text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="closeReuploadModal" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="submitArtworkReupload" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white cursor-pointer">Upload Corrected PDF</button>
                </div>
            </div>
        </div>
    @endif

    <!-- SPECIFICATION REVISION REQUEST MODAL -->
    @if ($revisingItem)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-slate-950/80 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <span class="text-[10px] font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wider">Request Pre-Print Spec Revision</span>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white font-mono">{{ $revisingItem->order?->order_number }}</h3>
                    </div>
                    <button type="button" wire:click="closeSpecRevisionModal" class="text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white cursor-pointer" aria-label="Close spec revision modal">
                        <flux:icon name="x-mark" class="size-5" />
                    </button>
                </div>
                <div class="space-y-3 text-xs">
                    @if ($revisingItem->isThesisBinding())
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">B&amp;W Pages</label>
                                <input type="number" min="0" wire:model="rev_bw_pages" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white tabular-nums" />
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Color Pages</label>
                                <input type="number" min="0" wire:model="rev_color_pages" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white tabular-nums" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Binding Style</label>
                                <select wire:model="rev_binding_type" @disabled($revisingItem->isCoverOnly()) class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white">
                                    <option value="hardbound">Hardbound</option>
                                    <option value="softbound">Softbound</option>
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Cover Color</label>
                                <input type="text" wire:model="rev_cover_color" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white" />
                            </div>
                        </div>
                    @else
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Total Pages</label>
                            <input type="number" min="1" wire:model="rev_total_pages" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white tabular-nums" />
                        </div>
                    @endif
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Print Sides</label>
                            <select wire:model="rev_print_sides" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white">
                                <option value="simplex">Simplex</option>
                                <option value="duplex">Duplex</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Copies</label>
                            <input type="number" min="1" wire:model="rev_copies_count" class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white tabular-nums" />
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Revision Note</label>
                        <textarea wire:model="rev_notes" rows="2" placeholder="Optional note explaining change..." class="w-full rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-800 px-3 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="closeSpecRevisionModal" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-700 dark:text-slate-300 cursor-pointer">Cancel</button>
                    <button type="button" wire:click="submitSpecRevision" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white cursor-pointer">Submit Revision Request</button>
                </div>
            </div>
        </div>
    @endif
</div>
