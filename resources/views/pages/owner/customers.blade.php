<?php

use App\Models\Order;
use App\Models\PrintShop;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Shop Customers Directory')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'filter', except: 'all')]
    public string $filter = 'all'; // all, with_balance, repeat

    public ?int $expanded_customer_id = null;

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function toggleCustomer(int $customerId): void
    {
        $this->expanded_customer_id = $this->expanded_customer_id === $customerId ? null : $customerId;
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        abort_unless($shop, 403);

        $shopOrders = Order::where('print_shop_id', $shop->id)
            ->where('order_status', '!=', Order::STATUS_CANCELLED)
            ->with('customer')
            ->latest('created_at')
            ->get();

        $customerSummaries = $shopOrders
            ->filter(fn (Order $o): bool => $o->customer instanceof User && $o->customer->isCustomer())
            ->groupBy('customer_id')
            ->map(function ($orders) {
                /** @var Order $first */
                $first = $orders->first();
                /** @var User $customer */
                $customer = $first->customer;

                return [
                    'customer' => $customer,
                    'orders_count' => $orders->count(),
                    'total_spent' => round((float) $orders->sum('amount_paid'), 2),
                    'balance_due' => round((float) $orders->sum('balance_due'), 2),
                    'last_order_at' => $first->created_at,
                    'recent_orders' => $orders->take(5),
                ];
            })
            ->sortByDesc('last_order_at')
            ->values();

        $totalCustomersCount = $customerSummaries->count();
        $customersWithBalanceCount = $customerSummaries->filter(fn (array $row): bool => $row['balance_due'] > 0)->count();
        $totalReceivables = round((float) $customerSummaries->sum('balance_due'), 2);
        $repeatCustomersCount = $customerSummaries->filter(fn (array $row): bool => $row['orders_count'] >= 2)->count();

        $filteredCustomers = $customerSummaries->filter(function (array $row) use ($search, $filter): bool {
            if ($filter === 'with_balance' && $row['balance_due'] <= 0) {
                return false;
            }
            if ($filter === 'repeat' && $row['orders_count'] < 2) {
                return false;
            }
            if (trim($search) !== '') {
                $needle = strtolower(trim($search));

                return str_contains(strtolower($row['customer']->name), $needle)
                    || str_contains(strtolower($row['customer']->email), $needle);
            }

            return true;
        })->values();
    @endphp

    <x-workspace-header
        title="Shop Customers Directory"
        :subtitle="$shop->name.' · Customer Ledger, Balances & Direct Messaging'"
        icon="users"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a href="{{ route('owner.pos') }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 px-3.5 text-xs font-bold text-white">
            <flux:icon name="plus" class="size-4" />
            <span>Walk-In POS</span>
        </a>
        <x-user-header-controls :user="$user" profile-subtitle="Shop Owner" />
    </x-workspace-header>

    <main class="flex-1 w-full max-w-7xl mx-auto px-4 sm:px-8 py-6 space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="pq-card p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Shop Customers</p>
                <p class="text-2xl font-black text-slate-900 dark:text-white mt-0.5 tabular-nums">{{ $totalCustomersCount }}</p>
            </div>
            <div class="pq-card p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-blue-700 dark:text-blue-400">Repeat Customers</p>
                <p class="text-2xl font-black text-blue-700 dark:text-blue-400 mt-0.5 tabular-nums">{{ $repeatCustomersCount }}</p>
            </div>
            <div class="pq-card p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">With Unpaid Balance</p>
                <p class="text-2xl font-black text-amber-700 dark:text-amber-400 mt-0.5 tabular-nums">{{ $customersWithBalanceCount }}</p>
            </div>
            <div class="pq-card p-4">
                <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Open Receivables</p>
                <p class="text-2xl font-black text-emerald-700 dark:text-emerald-400 mt-0.5 tabular-nums">₱{{ number_format($totalReceivables, 2) }}</p>
            </div>
        </div>

        <div class="pq-card p-4 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="relative flex-1">
                <flux:icon name="magnifying-glass" class="size-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                    wire:model.live.debounce.200ms="search"
                    type="text"
                    placeholder="Search customers by name or email..."
                    class="w-full pl-10 pr-4 py-2 rounded-xl bg-white dark:bg-slate-950 border border-slate-300 dark:border-slate-700 text-xs sm:text-sm"
                />
            </div>
            <div class="flex items-center gap-2">
                @foreach (['all' => 'All', 'with_balance' => 'With Balance Due', 'repeat' => 'Repeat Customers'] as $fKey => $fLabel)
                    <button
                        type="button"
                        wire:click="$set('filter', '{{ $fKey }}')"
                        class="px-3 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $filter === $fKey ? 'bg-blue-600 text-white' : 'bg-slate-50 dark:bg-slate-950 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-800' }}"
                    >
                        {{ $fLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="pq-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-slate-950/80 border-b border-slate-200 dark:border-slate-800 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="p-4">Customer</th>
                            <th class="p-4">Orders</th>
                            <th class="p-4">Verified Paid</th>
                            <th class="p-4">Balance Due</th>
                            <th class="p-4">Last Order</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse ($filteredCustomers as $row)
                            @php
                                $cust = $row['customer'];
                                $isExpanded = $expanded_customer_id === $cust->id;
                            @endphp
                            <tr wire:key="shop-cust-{{ $cust->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-900/60">
                                <td class="p-4">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $cust->name }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $cust->email }}</div>
                                </td>
                                <td class="p-4 font-bold tabular-nums">{{ $row['orders_count'] }}</td>
                                <td class="p-4 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">₱{{ number_format($row['total_spent'], 2) }}</td>
                                <td class="p-4 font-bold tabular-nums {{ $row['balance_due'] > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500' }}">
                                    ₱{{ number_format($row['balance_due'], 2) }}
                                </td>
                                <td class="p-4 text-[11px] text-slate-500">{{ $row['last_order_at']?->format('M d, Y') }}</td>
                                <td class="p-4 text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button" wire:click="toggleCustomer({{ $cust->id }})" class="px-2.5 py-1.5 rounded-lg border border-slate-300 dark:border-slate-700 text-[11px] font-bold cursor-pointer">
                                            {{ $isExpanded ? 'Hide Orders' : 'History' }}
                                        </button>
                                        <a href="{{ route('messages.index') }}" wire:navigate class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold">
                                            Message
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            @if ($isExpanded)
                                <tr wire:key="shop-cust-detail-{{ $cust->id }}" class="bg-slate-50/70 dark:bg-slate-950/40">
                                    <td colspan="6" class="p-4">
                                        <div class="space-y-1.5">
                                            <p class="text-[11px] font-bold uppercase text-slate-500">Recent Orders for {{ $cust->name }}</p>
                                            @foreach ($row['recent_orders'] as $ord)
                                                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 px-3 py-2 text-xs">
                                                    <span class="font-mono font-bold">{{ $ord->order_number }}</span>
                                                    <span class="text-slate-500">{{ ucwords(str_replace('_', ' ', (string) $ord->order_status)) }}</span>
                                                    <span class="tabular-nums font-bold">₱{{ number_format((float) $ord->total_amount, 2) }}</span>
                                                    <a href="{{ route('orders.receipt', ['order' => $ord->id, 'from' => 'orders']) }}" class="text-blue-600 hover:underline font-bold">Receipt</a>
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="6" class="p-10 text-center text-slate-500 dark:text-slate-400">
                                    No customers found for your print shop yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>
