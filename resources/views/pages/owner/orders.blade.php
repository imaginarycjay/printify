<?php

use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintShop;
use App\Services\PaymentService;
use App\Services\PrintServiceCatalog;
use Flux\Flux;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Shop Orders Console')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'status', except: 'all')]
    public string $status_filter = 'all';

    #[Url(as: 'payment', except: 'all')]
    public string $payment_filter = 'all';

    #[Locked]
    public ?int $settling_order_id = null;

    public float $counter_amount = 0.0;

    public string $counter_method = 'cash_counter';

    public string $counter_reference_no = '';

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function setStatusFilter(string $status): void
    {
        $this->status_filter = $status;
    }

    public function setPaymentFilter(string $payment): void
    {
        $this->payment_filter = $payment;
    }

    public function openCounterSettlementModal(int $orderId): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $order = Order::where('print_shop_id', $shop->id)->findOrFail($orderId);
        $this->settling_order_id = $order->id;
        $this->counter_amount = max(0.0, round((float) $order->total_amount - (float) $order->amount_paid, 2));
        $this->counter_method = 'cash_counter';
        $this->counter_reference_no = '';
        $this->resetValidation();
    }

    public function closeCounterSettlementModal(): void
    {
        $this->settling_order_id = null;
        $this->counter_amount = 0.0;
        $this->counter_reference_no = '';
        $this->resetValidation();
    }

    public function recordCounterSettlement(): void
    {
        $this->validate([
            'counter_amount' => ['required', 'numeric', 'min:0.01'],
            'counter_method' => ['required', 'in:cash_counter,gcash,maya,bank_transfer'],
        ]);

        $shop = $this->shop;
        $user = auth()->user();
        if (! $shop || ! $user || ! $this->settling_order_id) {
            return;
        }

        $order = Order::where('print_shop_id', $shop->id)->findOrFail($this->settling_order_id);
        app(PaymentService::class)->recordOfflineCounterPayment(
            order: $order,
            actor: $user,
            amount: (float) $this->counter_amount,
            paymentMethod: $this->counter_method,
            referenceNo: trim($this->counter_reference_no) !== '' ? trim($this->counter_reference_no) : null,
        );

        $this->closeCounterSettlementModal();

        Flux::toast(
            text: "Counter settlement recorded for Order {$order->order_number}.",
            heading: 'Balance Updated',
            variant: 'success'
        );
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        abort_unless($shop, 403);

        $baseQuery = Order::where('print_shop_id', $shop->id);

        $totalOrdersCount = (clone $baseQuery)->count();
        $activeQueueCount = (clone $baseQuery)
            ->whereNotIn('order_status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])
            ->count();
        $pendingProofsCount = Payment::where('print_shop_id', $shop->id)
            ->where('status', Payment::STATUS_PENDING)
            ->count();
        $readyPickupCount = (clone $baseQuery)
            ->whereIn('order_status', [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_PARTIALLY_READY])
            ->count();

        $ordersQuery = Order::where('print_shop_id', $shop->id)
            ->with(['customer', 'items.printer', 'payments'])
            ->latest('created_at');

        if ($status_filter !== 'all') {
            $ordersQuery->where('order_status', $status_filter);
        }

        if ($payment_filter === 'unpaid') {
            $ordersQuery->where('payment_status', Order::PAYMENT_UNPAID);
        } elseif ($payment_filter === 'pending_verification') {
            $ordersQuery->where('payment_status', Order::PAYMENT_PENDING_VERIFICATION);
        } elseif ($payment_filter === 'partial') {
            $ordersQuery->where('amount_paid', '>', 0)->where('balance_due', '>', 0);
        } elseif ($payment_filter === 'paid') {
            $ordersQuery->where('payment_status', Order::PAYMENT_VERIFIED_PAID)->where('balance_due', '<=', 0);
        } elseif ($payment_filter === 'manual_refund') {
            $ordersQuery->where('refund_status', Order::REFUND_MANUAL_PENDING);
        }

        if (trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $ordersQuery->where(function ($q) use ($term): void {
                $q->where('order_number', 'like', $term)
                    ->orWhere('tracking_code', 'like', $term)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        }

        $orders = $ordersQuery->take(50)->get();

        $settlingOrder = $settling_order_id
            ? Order::where('print_shop_id', $shop->id)->find($settling_order_id)
            : null;

        $statusPills = [
            'all' => 'All Orders',
            Order::STATUS_PENDING_PAYMENT => 'Pending Payment',
            Order::STATUS_IN_QUEUE => 'In Queue',
            Order::STATUS_IN_PRODUCTION => 'In Production',
            Order::STATUS_PARTIALLY_READY => 'Partially Ready',
            Order::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
            Order::STATUS_COMPLETED => 'Completed',
            Order::STATUS_CANCELLED => 'Cancelled',
        ];

        $paymentPills = [
            'all' => 'Any Payment',
            'unpaid' => 'Unpaid',
            'pending_verification' => 'Pending Proof',
            'partial' => 'Partial / 50% DP',
            'paid' => 'Fully Paid',
            'manual_refund' => 'Manual Refund',
        ];
    @endphp

    <x-workspace-header
        title="Shop Orders Console"
        :subtitle="$shop->name.' · Unified Online & Counter Order Management'"
        icon="shopping-bag"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a href="{{ route('owner.production-hub') }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors">
            <flux:icon name="queue-list" class="size-4" />
            <span>Production Queue</span>
        </a>
        <a href="{{ route('owner.analytics-hub', ['tab' => 'payments']) }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors">
            <flux:icon name="banknotes" class="size-4" />
            <span>Payment Audit</span>
            @if ($pendingProofsCount > 0)
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300 tabular-nums">{{ $pendingProofsCount }}</span>
            @endif
        </a>
        <x-user-header-controls :user="$user" profile-subtitle="Shop Owner" />
    </x-workspace-header>

    <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6">
        <!-- 4 KPI Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="pq-card p-4 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Orders</p>
                    <p class="text-2xl font-black text-slate-900 dark:text-white mt-0.5 tabular-nums">{{ $totalOrdersCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-info flex items-center justify-center">
                    <flux:icon name="shopping-bag" class="size-5" />
                </span>
            </div>

            <div class="pq-card p-4 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-blue-700 dark:text-blue-400">Active / In Queue</p>
                    <p class="text-2xl font-black text-blue-700 dark:text-blue-400 mt-0.5 tabular-nums">{{ $activeQueueCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-brand flex items-center justify-center">
                    <flux:icon name="queue-list" class="size-5" />
                </span>
            </div>

            <a href="{{ route('owner.analytics-hub', ['tab' => 'payments']) }}" wire:navigate class="pq-card p-4 flex items-center justify-between hover:border-amber-400 transition-colors {{ $pendingProofsCount > 0 ? '!border-amber-300 dark:!border-amber-600/50 bg-amber-50/40 dark:bg-amber-950/20' : '' }}">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">Pending Payment Audit</p>
                    <p class="text-2xl font-black text-amber-700 dark:text-amber-400 mt-0.5 tabular-nums">{{ $pendingProofsCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-warning flex items-center justify-center">
                    <flux:icon name="clock" class="size-5" />
                </span>
            </a>

            <div class="pq-card p-4 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Ready for Pickup</p>
                    <p class="text-2xl font-black text-emerald-700 dark:text-emerald-400 mt-0.5 tabular-nums">{{ $readyPickupCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-success flex items-center justify-center">
                    <flux:icon name="check-circle" class="size-5" />
                </span>
            </div>
        </div>

        <!-- Search & Filter Controls -->
        <div class="pq-card p-4 space-y-4">
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <div class="relative flex-1">
                    <flux:icon name="magnifying-glass" class="size-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                        wire:model.live.debounce.200ms="search"
                        type="text"
                        placeholder="Search by order number, tracking code, or customer name/email..."
                        class="w-full pl-10 pr-16 py-2.5 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-sm text-slate-900 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-blue-600 dark:focus:border-blue-400"
                    />
                    @if ($search !== '')
                        <button type="button" wire:click="$set('search', '')" class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                            Clear
                        </button>
                    @endif
                </div>

                <div class="flex items-center gap-2 overflow-x-auto">
                    @foreach ($paymentPills as $pKey => $pLabel)
                        <button
                            type="button"
                            wire:click="setPaymentFilter('{{ $pKey }}')"
                            class="px-3 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition-colors cursor-pointer {{ $payment_filter === $pKey ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-800 hover:text-slate-900 dark:hover:text-white' }}"
                        >
                            {{ $pLabel }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-200 dark:border-slate-800 pt-3">
                @foreach ($statusPills as $sKey => $sLabel)
                    <button
                        type="button"
                        wire:click="setStatusFilter('{{ $sKey }}')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition-colors cursor-pointer {{ $status_filter === $sKey ? 'bg-blue-600 text-white shadow-xs' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-800 hover:border-blue-400 hover:text-slate-900 dark:hover:text-white' }}"
                    >
                        {{ $sLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <!-- Orders Table -->
        <div class="pq-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-950/80 border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="p-4">Order &amp; Tracking</th>
                            <th class="p-4">Customer</th>
                            <th class="p-4">Items &amp; Services</th>
                            <th class="p-4">Production</th>
                            <th class="p-4">Payment &amp; Balance</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse ($orders as $order)
                            @php
                                $pendingPayment = $order->payments->firstWhere('status', Payment::STATUS_PENDING);
                                $serviceNames = $order->items
                                    ->map(fn ($i) => PrintServiceCatalog::label($i->service_key ?? $order->service_key ?? 'document_printing'))
                                    ->unique()
                                    ->values();
                                $statusBadge = match ($order->order_status) {
                                    Order::STATUS_COMPLETED => 'pq-badge-success',
                                    Order::STATUS_READY_FOR_PICKUP, Order::STATUS_PARTIALLY_READY => 'pq-badge-info',
                                    Order::STATUS_IN_PRODUCTION, Order::STATUS_IN_QUEUE => 'pq-badge-brand',
                                    Order::STATUS_CANCELLED => 'pq-badge-danger',
                                    default => 'pq-badge-warning',
                                };
                            @endphp
                            <tr wire:key="owner-order-{{ $order->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-900/60 transition-colors align-top">
                                <td class="p-4 space-y-1">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="font-mono font-extrabold text-slate-900 dark:text-white">{{ $order->order_number }}</span>
                                        @if ($order->order_source === Order::SOURCE_WALK_IN_POS)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-brand">Walk-In POS</span>
                                        @endif
                                        @if ($order->is_rush)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-warning">Rush</span>
                                        @endif
                                    </div>
                                    @if ($order->tracking_code)
                                        <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ $order->tracking_code }}</div>
                                    @endif
                                    <div class="text-[11px] text-slate-400">{{ $order->created_at?->format('M d, Y h:i A') }}</div>
                                </td>

                                <td class="p-4 space-y-0.5">
                                    <div class="font-bold text-slate-900 dark:text-slate-100">{{ $order->displayCustomerName() }}</div>
                                    @if ($order->walk_in_customer_contact)
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $order->walk_in_customer_contact }}</div>
                                    @elseif ($order->customer?->email)
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $order->customer->email }}</div>
                                    @endif
                                </td>

                                <td class="p-4 space-y-1">
                                    <div class="font-bold text-slate-800 dark:text-slate-200 tabular-nums">
                                        {{ $order->items->count() }} {{ Str::plural('item', $order->items->count()) }}
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($serviceNames as $srvLabel)
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $srvLabel }}</span>
                                        @endforeach
                                    </div>
                                </td>

                                <td class="p-4 space-y-1">
                                    <span class="inline-flex px-2 py-0.5 rounded-lg text-[11px] font-bold {{ $statusBadge }}">
                                        {{ ucwords(str_replace('_', ' ', (string) $order->order_status)) }}
                                    </span>
                                    @if ($order->items->isNotEmpty())
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                            {{ $order->items->where('production_stage', \App\Models\OrderItem::STAGE_READY_FOR_PICKUP)->count() }} ready &bull;
                                            {{ $order->items->where('production_stage', \App\Models\OrderItem::STAGE_CLAIMED)->count() }} claimed
                                        </div>
                                    @endif
                                </td>

                                <td class="p-4 space-y-1 tabular-nums">
                                    <div class="font-extrabold text-slate-900 dark:text-white">₱{{ number_format((float) $order->total_amount, 2) }}</div>
                                    <div class="text-[11px] text-emerald-700 dark:text-emerald-400">Paid: ₱{{ number_format((float) $order->amount_paid, 2) }}</div>
                                    @if ((float) $order->balance_due > 0)
                                        <div class="text-[11px] font-bold text-amber-700 dark:text-amber-400">Balance: ₱{{ number_format((float) $order->balance_due, 2) }}</div>
                                    @endif
                                    @if ($pendingPayment)
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-warning">Proof Pending Review</span>
                                    @endif
                                    @if ($order->refund_status === Order::REFUND_MANUAL_PENDING)
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-danger">Refund Due: ₱{{ number_format((float) $order->refund_due, 2) }}</span>
                                    @endif
                                </td>

                                <td class="p-4 text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @if ($pendingPayment)
                                            <a href="{{ route('owner.analytics-hub', ['tab' => 'payments']) }}" wire:navigate class="px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold transition-colors">
                                                Verify Proof
                                            </a>
                                        @endif
                                        @if ((float) $order->balance_due > 0 && $order->order_status !== Order::STATUS_CANCELLED)
                                            <button type="button" wire:click="openCounterSettlementModal({{ $order->id }})" class="px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold transition-colors cursor-pointer">
                                                Settle
                                            </button>
                                        @endif
                                        <a href="{{ route('owner.production-hub', ['search' => $order->order_number]) }}" wire:navigate class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-blue-600 text-[11px] font-bold transition-colors">
                                            Queue
                                        </a>
                                        <a href="{{ route('orders.receipt', ['order' => $order->id, 'from' => 'orders']) }}" class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-blue-600 text-[11px] font-bold transition-colors">
                                            Receipt
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-12 text-center text-slate-500 dark:text-slate-400">
                                    <flux:icon name="shopping-bag" class="size-8 mx-auto mb-2 opacity-40" />
                                    <p class="text-sm font-bold text-slate-700 dark:text-slate-300">No orders match your current filters</p>
                                    <p class="text-xs mt-1">Adjust your search or status pills to inspect other shop orders.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Counter Balance Settlement Modal -->
    @if ($settlingOrder)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-md rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 shadow-xl space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900 dark:text-white">Record Counter Settlement</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Order {{ $settlingOrder->order_number }} &bull; Balance ₱{{ number_format((float) $settlingOrder->balance_due, 2) }}</p>
                    </div>
                    <button type="button" wire:click="closeCounterSettlementModal" aria-label="Close modal" class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                        <flux:icon name="x-mark" class="size-4" />
                    </button>
                </div>

                <form wire:submit.prevent="recordCounterSettlement" class="space-y-4">
                    <div class="space-y-1">
                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Amount Received (PHP) *</label>
                        <input wire:model="counter_amount" type="number" step="0.01" min="0.01" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-sm tabular-nums" required />
                        @error('counter_amount') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Payment Method *</label>
                        <select wire:model="counter_method" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                            <option value="cash_counter">Cash at Counter</option>
                            <option value="gcash">GCash</option>
                            <option value="maya">Maya</option>
                            <option value="bank_transfer">Bank Transfer</option>
                        </select>
                    </div>

                    <div class="space-y-1">
                        <label class="text-xs font-bold text-slate-700 dark:text-slate-300">Reference Number (Optional)</label>
                        <input wire:model="counter_reference_no" type="text" placeholder="e.g. GCASH-992104" class="w-full px-3.5 py-2.5 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs" />
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-800">
                        <button type="button" wire:click="closeCounterSettlementModal" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-bold cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">Confirm Settlement</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
