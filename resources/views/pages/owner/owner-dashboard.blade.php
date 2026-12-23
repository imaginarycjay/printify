<?php

use App\Models\CatalogProduct;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Printer;
use App\Models\PrintShop;
use App\Models\ShopService;
use App\Services\CatalogProductTemplateService;
use App\Services\PrintServiceCatalog;
use App\Services\StorageTelemetryService;
use Illuminate\Support\Carbon;
use Livewire\Component;

new class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public string $search = '';

    public bool $show_more_services_modal = false;

    public function toggleServiceStatus(string $serviceKey): void
    {
        if (PrintServiceCatalog::isPreinstalled($serviceKey)) {
            $this->dispatch('toast', message: 'Pre-installed system apps cannot be removed.');

            return;
        }

        $user = auth()->user();
        if (! $user || ! $user->printShop) {
            return;
        }

        /** @var PrintShop $shop */
        $shop = $user->printShop;

        $existing = ShopService::where('print_shop_id', $shop->id)
            ->where('service_key', $serviceKey)
            ->first();

        $nowActive = true;
        if ($existing) {
            $nowActive = ! $existing->is_active;
            $existing->update(['is_active' => $nowActive]);
        } else {
            ShopService::create([
                'print_shop_id' => $shop->id,
                'service_key' => $serviceKey,
                'is_active' => true,
            ]);
        }

        if ($nowActive && in_array($serviceKey, PrintServiceCatalog::tier2TemplateKeys(), true)) {
            app(CatalogProductTemplateService::class)->ensureTemplateForAppStoreKey($shop, $serviceKey);
        }

        $this->dispatch('toast', message: 'Services updated successfully.');
    }

    public function openMoreServicesModal(): void
    {
        $this->show_more_services_modal = true;
    }

    public function closeMoreServicesModal(): void
    {
        $this->show_more_services_modal = false;
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $user?->printShop;
        $catalog = PrintServiceCatalog::all();

        // Installed services (always includes pre-installed core apps)
        $dbActiveKeys = $shop ? $shop->services()->where('is_active', true)->pluck('service_key')->toArray() : [];
        $activeServiceKeys = array_values(array_unique(array_merge(PrintServiceCatalog::preinstalledKeys(), $dbActiveKeys)));

        // Filter by search query
        $installedApps = collect($catalog)->filter(function ($item) use ($activeServiceKeys) {
            return in_array($item['key'], $activeServiceKeys, true);
        })->filter(function ($item) {
            if (empty($this->search)) {
                return true;
            }

            return str_contains(strtolower($item['name']), strtolower($this->search))
                || str_contains(strtolower($item['description']), strtolower($this->search));
        });

        // Executive Command Center Live Telemetry (strictly scoped to $shop)
        $todaySales = $shop
            ? (float) Order::where('print_shop_id', $shop->id)
                ->whereDate('created_at', Carbon::today())
                ->whereNotIn('payment_status', [Order::PAYMENT_REJECTED, 'cancelled'])
                ->where('order_status', '!=', Order::STATUS_CANCELLED)
                ->sum('total_amount')
            : 0.0;

        $activeOrdersCount = $shop
            ? Order::where('print_shop_id', $shop->id)
                ->whereNotIn('order_status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])
                ->count()
            : 0;

        $workloadStatus = $shop ? $shop->workloadStatus() : 'Normal';
        $activeWorkloadItems = $shop ? $shop->activeWorkloadItemCount() : 0;

        $pendingProofs = $shop
            ? Payment::where('print_shop_id', $shop->id)
                ->where('status', Payment::STATUS_PENDING)
                ->with(['order.customer'])
                ->orderBy('submitted_at')
                ->orderBy('created_at')
                ->take(5)
                ->get()
            : collect();

        $pendingProofsTotal = $shop
            ? Payment::where('print_shop_id', $shop->id)->where('status', Payment::STATUS_PENDING)->count()
            : 0;

        $readyPickupOrders = $shop
            ? Order::where('print_shop_id', $shop->id)
                ->whereIn('order_status', [Order::STATUS_READY_FOR_PICKUP, Order::STATUS_PARTIALLY_READY])
                ->with('customer')
                ->latest('updated_at')
                ->take(5)
                ->get()
            : collect();

        $allInventory = $shop ? $shop->inventoryItems()->get() : collect();
        $criticalInventory = $allInventory
            ->filter(fn ($i) => $i->isOutOfStock() || $i->isLowStock())
            ->sortBy('stock_qty')
            ->values();

        $printers = $shop ? $shop->printers()->get() : collect();
        $onlinePrintersCount = $printers->where('status', Printer::STATUS_ONLINE)->count();
        $bridgeOnlineCount = $printers->filter(fn (Printer $p) => $p->isBridgeMode() && $p->isBridgeOnline())->count();

        $tier2ProductsByKey = $shop
            ? CatalogProduct::where('print_shop_id', $shop->id)
                ->whereNotNull('template_key')
                ->pluck('id', 'template_key')
            : collect();

        $storageSummary = $shop ? app(StorageTelemetryService::class)->shopSummary($shop) : null;

        // Readiness checklist (guides new shops cleanly without cluttering mature shops)
        $hasProfileDetails = $shop && trim((string) $shop->address) !== '' && trim((string) $shop->contact) !== '';
        $hasActiveCustomerService = count(array_diff($activeServiceKeys, PrintServiceCatalog::preinstalledKeys())) > 0;
        $hasPrinters = $printers->isNotEmpty();
        $readinessSteps = [
            ['label' => 'Shop profile & contact details', 'done' => (bool) $hasProfileDetails, 'href' => route('owner.platform').'#profile'],
            ['label' => 'Active print service enabled', 'done' => (bool) $hasActiveCustomerService, 'href' => route('owner.wizard')],
            ['label' => 'At least one printer workstation registered', 'done' => (bool) $hasPrinters, 'href' => route('owner.platform').'#printers'],
        ];
        $completedReadinessCount = collect($readinessSteps)->where('done', true)->count();
        $showReadinessBanner = $shop && $completedReadinessCount < count($readinessSteps);
    @endphp

    <!-- Command Center Top Navigation Bar -->
    <x-workspace-header
        :title="$shop ? $shop->name : config('app.name', 'PressQueue')"
        subtitle="Executive Command Center & App Launcher"
        badge="Owner"
        :show-brand-logo="true"
        :full-width="true"
    >
        @if ($shop && $shop->isApproved() && $shop->is_setup_completed)
            <a href="{{ route('shops.show', $shop->id) }}" wire:navigate class="hidden md:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors">
                <flux:icon name="globe-alt" class="size-4" />
                <span>View Storefront</span>
            </a>
        @endif
        @if (\Illuminate\Support\Facades\Route::has('owner.pos'))
            <a href="{{ route('owner.pos') }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 px-3.5 text-xs font-bold text-white transition-colors shadow-xs">
                <flux:icon name="plus" class="size-4" />
                <span>Walk-In POS</span>
            </a>
        @endif
        @if ($shop)
            <a href="{{ route('owner.platform') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors">
                <flux:icon name="cog-6-tooth" class="size-4" />
                <span>Shop Settings</span>
            </a>
        @endif
        <a href="{{ route('owner.wizard') }}" wire:navigate class="hidden sm:inline-flex min-h-10 items-center gap-1.5 px-3 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors">
            <flux:icon name="adjustments-horizontal" class="size-3.5 text-slate-500 dark:text-slate-400" />
            <span>Re-run Setup Wizard</span>
        </a>
        <x-user-header-controls :user="$user" />
    </x-workspace-header>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 flex-1">
        <!-- Approval Notice Banner -->
        @if ($shop && $shop->getAttribute('approval_status') !== 'approved')
            <aside class="flex w-full flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm dark:border-amber-800 dark:bg-amber-950/50">
                <p class="text-amber-900 dark:text-amber-200">
                    <strong>{{ match ($shop->getAttribute('approval_status')) { 'rejected' => 'Application needs changes.', 'suspended' => 'Shop suspended.', default => 'Shop approval pending.' } }}</strong>
                    Your shop is hidden from customers until approved.
                </p>
                <a href="{{ route('owner.platform') }}" wire:navigate class="inline-flex min-h-10 items-center gap-2 font-bold text-amber-800 hover:underline dark:text-amber-300">
                    Review shop profile <flux:icon name="arrow-right" class="size-4" />
                </a>
            </aside>
        @endif

        <!-- Smart Shop Readiness Banner -->
        @if ($showReadinessBanner)
            <section class="rounded-2xl border border-blue-200 bg-blue-50/70 p-4 sm:p-5 dark:border-blue-900/60 dark:bg-blue-950/30 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-8 items-center justify-center rounded-xl bg-blue-600 text-white">
                            <flux:icon name="rocket-launch" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">Complete Your Print Shop Setup</h2>
                            <p class="text-xs text-slate-600 dark:text-slate-400">{{ $completedReadinessCount }} of {{ count($readinessSteps) }} operational steps ready for live customers</p>
                        </div>
                    </div>
                    <span class="pq-badge-brand tabular-nums">{{ $completedReadinessCount }}/{{ count($readinessSteps) }} Ready</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    @foreach ($readinessSteps as $step)
                        <a href="{{ $step['href'] }}" wire:navigate class="flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors {{ $step['done'] ? 'border-emerald-200 bg-white/80 text-emerald-800 dark:border-emerald-800/60 dark:bg-slate-900/60 dark:text-emerald-300' : 'border-blue-200 bg-white text-slate-800 hover:border-blue-500 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200' }}">
                            <span class="flex items-center gap-2 min-w-0">
                                <flux:icon :name="$step['done'] ? 'check-circle' : 'arrow-right-circle'" class="size-4 shrink-0 {{ $step['done'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-blue-600 dark:text-blue-400' }}" />
                                <span class="truncate">{{ $step['label'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        <!-- 6 Executive Health KPI Cards -->
        <section aria-label="Shop health overview" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-3.5">
            <a href="{{ route('owner.analytics-hub') }}" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-blue-600 dark:hover:border-blue-400 transition-colors">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <span>Today</span>
                    <flux:icon name="banknotes" class="size-4 text-emerald-600 dark:text-emerald-400" />
                </div>
                <div class="text-xl font-black text-emerald-700 dark:text-emerald-400 tabular-nums">₱{{ number_format($todaySales, 2) }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Analytics Hub &rarr;</div>
            </a>

            <a href="{{ route('owner.production-hub') }}" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-blue-600 dark:hover:border-blue-400 transition-colors">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <span>Active Floor</span>
                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ match ($workloadStatus) { 'At capacity' => 'pq-badge-danger', 'Busy' => 'pq-badge-warning', default => 'pq-badge-success' } }}">{{ $workloadStatus }}</span>
                </div>
                <div class="text-xl font-black text-slate-900 dark:text-white tabular-nums">{{ $activeOrdersCount }} <span class="text-xs font-semibold text-slate-500">{{ Str::plural('job', $activeOrdersCount) }}</span></div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ $activeWorkloadItems }} in-flight items</div>
            </a>

            <a href="{{ route('owner.analytics-hub', ['tab' => 'payments']) }}" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-amber-500 transition-colors {{ $pendingProofsTotal > 0 ? '!border-amber-300 dark:!border-amber-600/50 bg-amber-50/40 dark:bg-amber-950/20' : '' }}">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400">
                    <span>Payment Audit</span>
                    <flux:icon name="clock" class="size-4" />
                </div>
                <div class="text-xl font-black tabular-nums {{ $pendingProofsTotal > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $pendingProofsTotal }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Pending proofs</div>
            </a>

            <a href="{{ route('owner.inventory-hub') }}" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-emerald-600 transition-colors {{ $criticalInventory->isNotEmpty() ? '!border-rose-300 dark:!border-rose-600/50' : '' }}">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <span>Stock Alerts</span>
                    <flux:icon name="exclamation-triangle" class="size-4 {{ $criticalInventory->isNotEmpty() ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }}" />
                </div>
                <div class="text-xl font-black tabular-nums {{ $criticalInventory->isNotEmpty() ? 'text-rose-700 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">{{ $criticalInventory->count() }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Low / out of stock</div>
            </a>

            <a href="{{ route('owner.platform') }}#printers" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-blue-600 dark:hover:border-blue-400 transition-colors">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <span>Printers</span>
                    <flux:icon name="printer" class="size-4 text-blue-600 dark:text-blue-400" />
                </div>
                <div class="text-xl font-black text-slate-900 dark:text-white tabular-nums">{{ $onlinePrintersCount }}/{{ $printers->count() }} <span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">Online</span></div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ $bridgeOnlineCount }} Bridge active</div>
            </a>

            <a href="{{ route('owner.platform') }}#storage-health" wire:navigate class="pq-card p-4 flex flex-col justify-between gap-2 hover:border-blue-600 dark:hover:border-blue-400 transition-colors">
                <div class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <span>Storage</span>
                    <flux:icon name="server-stack" class="size-4 {{ ($storageSummary['is_full'] ?? false) ? 'text-rose-600' : (($storageSummary['is_warning'] ?? false) ? 'text-amber-500' : 'text-blue-600 dark:text-blue-400') }}" />
                </div>
                <div class="text-xl font-black text-slate-900 dark:text-white tabular-nums">{{ $storageSummary['usage_percent'] ?? 0 }}%</div>
                <div class="h-1.5 w-full rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full {{ ($storageSummary['is_full'] ?? false) ? 'bg-rose-600' : (($storageSummary['is_warning'] ?? false) ? 'bg-amber-500' : 'bg-blue-600') }}" style="width: {{ min(100, $storageSummary['usage_percent'] ?? 0) }}%"></div>
                </div>
            </a>
        </section>

        <!-- 2-Column Live Operations Attention Panel -->
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="pq-card p-5 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">Needs Attention Now</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Pending payment proofs and orders staged for counter release</p>
                    </div>
                    <a href="{{ route('owner.orders') }}" wire:navigate class="text-xs font-bold text-blue-700 dark:text-blue-400 hover:underline">All Orders &rarr;</a>
                </div>

                <div class="space-y-2">
                    @foreach ($pendingProofs as $proof)
                        <a href="{{ route('owner.analytics-hub', ['tab' => 'payments']) }}" wire:navigate class="pq-well p-3 flex items-center justify-between gap-3 hover:border-amber-400 transition-colors">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-warning">Verify Proof</span>
                                    <span class="font-mono text-xs font-bold text-slate-900 dark:text-white truncate">{{ $proof->order?->order_number ?? 'Order' }}</span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    {{ $proof->order?->customer?->name ?? 'Customer' }} &bull; Ref {{ $proof->reference_no }}
                                </p>
                            </div>
                            <span class="text-xs font-extrabold text-amber-700 dark:text-amber-400 tabular-nums shrink-0">₱{{ number_format((float) $proof->amount, 2) }}</span>
                        </a>
                    @endforeach

                    @foreach ($readyPickupOrders->take(max(0, 5 - $pendingProofs->count())) as $readyOrder)
                        <a href="{{ route('owner.production-hub', ['search' => $readyOrder->order_number]) }}" wire:navigate class="pq-well p-3 flex items-center justify-between gap-3 hover:border-emerald-400 transition-colors">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold pq-badge-success">Ready for Pickup</span>
                                    <span class="font-mono text-xs font-bold text-slate-900 dark:text-white truncate">{{ $readyOrder->order_number }}</span>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    {{ $readyOrder->customer?->name ?? 'Customer' }}
                                    @if ((float) $readyOrder->balance_due > 0)
                                        &bull; Balance ₱{{ number_format((float) $readyOrder->balance_due, 2) }}
                                    @else
                                        &bull; Fully Paid
                                    @endif
                                </p>
                            </div>
                            <span class="text-xs font-bold text-blue-700 dark:text-blue-400 shrink-0">Release &rarr;</span>
                        </a>
                    @endforeach

                    @if ($pendingProofs->isEmpty() && $readyPickupOrders->isEmpty())
                        <div class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                            All payment proofs are verified and no unclaimed orders are waiting.
                        </div>
                    @endif
                </div>
            </div>

            <div class="pq-card p-5 space-y-3">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">Inventory &amp; Supply Health</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Materials below reorder point requiring restock</p>
                    </div>
                    <a href="{{ route('owner.inventory-hub') }}" wire:navigate class="text-xs font-bold text-emerald-700 dark:text-emerald-400 hover:underline">Inventory Hub &rarr;</a>
                </div>

                <div class="space-y-2">
                    @forelse ($criticalInventory->take(4) as $inv)
                        <div class="pq-well p-3 flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $inv->name }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                    Available: <strong>{{ max(0, (float) $inv->stock_qty - (float) ($inv->reserved_qty ?? 0)) }} {{ $inv->unit }}</strong> &bull; Reorder at {{ $inv->reorder_level }}
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold shrink-0 {{ $inv->isOutOfStock() ? 'pq-badge-danger' : 'pq-badge-warning' }}">
                                {{ $inv->isOutOfStock() ? 'Out of Stock' : 'Low Stock' }}
                            </span>
                        </div>
                    @empty
                        <div class="py-6 text-center text-xs text-slate-500 dark:text-slate-400">
                            All tracked materials are above safety reorder thresholds.
                        </div>
                    @endforelse
                </div>
            </div>
        </section>

        <!-- Preserved Modular App Launcher Section -->
        <section class="space-y-5 pt-2">
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                <div>
                    <h2 class="text-2xl font-extrabold tracking-tight text-slate-900 dark:text-slate-100">App Launcher</h2>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400">
                        {{ count($activeServiceKeys) }} active printing applications available in your shop
                    </p>
                </div>

                <div class="w-full sm:w-80">
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <flux:icon name="magnifying-glass" class="size-4" />
                        </div>
                        <input
                            wire:model.live.debounce.150ms="search"
                            type="text"
                            placeholder="Search installed printing applications..."
                            class="w-full pl-10 pr-14 py-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-slate-900 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 text-xs sm:text-sm focus:outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20"
                        />
                        @if (! empty($search))
                            <button type="button" wire:click="$set('search', '')" class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-500 hover:text-slate-900 dark:hover:text-white text-xs font-semibold cursor-pointer">
                                Clear
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Editorial Module Card Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($installedApps as $app)
                    @php
                        $isPreinstalled = ! empty($app['is_preinstalled']);
                        $seededProductId = $tier2ProductsByKey->get($app['key']);
                        $route = match ($app['key']) {
                            'analytics_hub' => route('owner.analytics-hub'),
                            'inventory_hub' => route('owner.inventory-hub'),
                            'production_hub' => route('owner.production-hub'),
                            'product_catalog' => route('owner.catalog.index'),
                            'tarpaulin' => route('owner.tarpaulin'),
                            'rush_id_photo' => route('owner.rush-id-photo'),
                            'thesis_binding' => route('owner.thesis-binding'),
                            'document_printing' => route('owner.document-printing'),
                            default => $seededProductId ? route('owner.catalog.edit', $seededProductId) : route('owner.catalog.index'),
                        };
                    @endphp
                    @if ($route)
                        <a href="{{ $route }}" wire:navigate class="pq-card group flex flex-col justify-between p-5 text-left transition-colors hover:border-blue-600 dark:hover:border-blue-400 cursor-pointer">
                    @else
                        <div class="pq-card group flex flex-col justify-between p-5 text-left">
                    @endif
                        <div class="flex items-start justify-between gap-3">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl border {{ $app['badge_color'] }}">
                                <flux:icon name="{{ $app['icon'] }}" class="size-5" />
                            </span>
                            @if ($isPreinstalled)
                                <span class="pq-badge-neutral">Core</span>
                            @else
                                <span class="pq-badge-success">Active</span>
                            @endif
                        </div>

                        <div class="mt-4 space-y-1">
                            <h3 class="text-sm font-extrabold text-slate-900 dark:text-slate-100 group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">
                                {{ $app['name'] }}
                            </h3>
                            <p class="text-xs text-slate-600 dark:text-slate-400 line-clamp-2 leading-relaxed">
                                {{ $app['description'] }}
                            </p>
                        </div>
                    @if ($route)
                        </a>
                    @else
                        </div>
                    @endif
                @endforeach

                <!-- Special "+ More Services" App Tile -->
                <button
                    type="button"
                    wire:click="openMoreServicesModal"
                    class="group flex flex-col justify-between p-5 text-left rounded-2xl border-2 border-dashed border-slate-300 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/50 hover:border-blue-600 hover:bg-white dark:hover:border-blue-400 dark:hover:bg-slate-900 transition-colors cursor-pointer"
                >
                    <div class="flex items-start justify-between gap-3 w-full">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300">
                            <flux:icon name="squares-plus" class="size-5" />
                        </span>
                        <span class="pq-badge-brand">App Store</span>
                    </div>

                    <div class="mt-4 space-y-1">
                        <h3 class="text-sm font-extrabold text-blue-700 dark:text-blue-400">
                            + More Services
                        </h3>
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                            Install or remove optional printing modules for your shop.
                        </p>
                    </div>
                </button>
            </div>

            @if ($installedApps->isEmpty() && ! empty($search))
                <div class="text-center py-8 text-slate-500 dark:text-slate-400 text-xs">
                    No installed applications found matching "{{ $search }}".
                </div>
            @endif
        </section>
    </main>

    <!-- Footer Bar -->
    <footer class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500 dark:text-slate-400 border-t border-slate-200 dark:border-slate-800 py-4 gap-2">
        <span>&copy; {{ date('Y') }} {{ config('app.name', 'PressQueue') }} &bull; {{ $shop ? $shop->name : 'Print Shop' }}</span>
        <span class="font-medium tabular-nums">
            {{ count($activeServiceKeys) }} installed {{ Str::plural('app', count($activeServiceKeys)) }} &bull; {{ count($catalog) - count($activeServiceKeys) }} available in More Services
        </span>
    </footer>

    <!-- More Services Modal / App Store Drawer -->
    @if ($show_more_services_modal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-3xl rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-6 sm:p-7 shadow-xl space-y-6 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-4">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 items-center justify-center rounded-xl bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800">
                            <flux:icon name="squares-plus" class="size-5" />
                        </span>
                        <div>
                            <h3 class="text-lg font-extrabold text-slate-900 dark:text-slate-100">More Services App Store</h3>
                            <p class="text-xs text-slate-600 dark:text-slate-400">Install or remove printing applications for {{ $shop ? $shop->name : 'your shop' }}</p>
                        </div>
                    </div>

                    <button type="button" wire:click="closeMoreServicesModal" aria-label="Close modal" class="size-9 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center transition-colors cursor-pointer">
                        <flux:icon name="x-mark" class="size-4" />
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    @foreach ($catalog as $key => $service)
                        @php
                            $isInstalled = in_array($key, $activeServiceKeys, true);
                            $isPreinstalled = PrintServiceCatalog::isPreinstalled($key);
                        @endphp
                        <div class="flex items-start justify-between p-4 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/60 gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <div class="size-10 rounded-xl border {{ $service['badge_color'] }} flex shrink-0 items-center justify-center">
                                    <flux:icon name="{{ $service['icon'] }}" class="size-5" />
                                </div>
                                <div class="space-y-1 min-w-0">
                                    <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ $service['name'] }}</h4>
                                    <p class="text-[11px] text-slate-600 dark:text-slate-400 leading-relaxed">{{ $service['description'] }}</p>
                                </div>
                            </div>

                            @if ($isPreinstalled)
                                <span class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400 select-none">
                                    Pre-installed
                                </span>
                            @else
                                <button
                                    type="button"
                                    wire:click="toggleServiceStatus('{{ $key }}')"
                                    class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer {{ $isInstalled ? 'bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 dark:bg-rose-950/60 dark:border-rose-800 dark:text-rose-300' : 'bg-blue-600 hover:bg-blue-700 text-white dark:hover:bg-blue-500' }}"
                                >
                                    {{ $isInstalled ? 'Remove' : 'Install' }}
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end border-t border-slate-200 dark:border-slate-800 pt-4">
                    <flux:button wire:click="closeMoreServicesModal" variant="primary" class="!bg-blue-600 hover:!bg-blue-700 !text-white font-bold px-6 dark:hover:!bg-blue-500">
                        Done Managing Services
                    </flux:button>
                </div>
            </div>
        </div>
    @endif
</div>
