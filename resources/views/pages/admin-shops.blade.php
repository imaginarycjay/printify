<?php

use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\PrintShop;
use App\Services\StorageTelemetryService;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Tenant Governance & Storage Health')] class extends Component
{
    #[Url]
    public string $status = 'pending';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public string $auditCategory = 'all';

    public int $auditLimit = 10;

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public function setAuditCategory(string $category): void
    {
        if (in_array($category, ['all', 'moderation', 'policy', 'purge'], true)) {
            $this->auditCategory = $category;
        }
    }

    public function setAuditLimit(int $limit): void
    {
        if (in_array($limit, [10, 25, 50], true)) {
            $this->auditLimit = $limit;
        }
    }
}; ?>

@php
    $user = auth()->user();
    $settings = PlatformSetting::current();
    $settingsErrors = $errors->getBag('platformSettings');

    $statusCounts = PrintShop::query()
        ->selectRaw('approval_status, COUNT(*) as aggregate')
        ->groupBy('approval_status')
        ->pluck('aggregate', 'approval_status');

    $totalShops = (int) $statusCounts->sum();
    $approvedShops = (int) ($statusCounts['approved'] ?? 0);
    $pendingShops = (int) ($statusCounts['pending'] ?? 0);
    $rejectedShops = (int) ($statusCounts['rejected'] ?? 0);
    $suspendedShops = (int) ($statusCounts['suspended'] ?? 0);

    $storageTelemetry = app(StorageTelemetryService::class)->platformSummary();
    $storageByShopId = collect($storageTelemetry['shops'])->keyBy('shop_id');
    $activeArtworkCount = $storageTelemetry['total_artwork_files'];
    $paymentProofCount = $storageTelemetry['total_payment_proofs'];
    $storageFootprintLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_used_bytes']);
    $reclaimedSpaceLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_reclaimed_bytes']);
    $purgeEligibleLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_purge_eligible_bytes']);
    $platformQuotaPct = $storageTelemetry['total_quota_bytes'] > 0
        ? min(100, round(($storageTelemetry['total_used_bytes'] / $storageTelemetry['total_quota_bytes']) * 100, 1))
        : 0.0;
    $quotaAlertShopCount = collect($storageTelemetry['shops'])
        ->filter(fn (array $row): bool => (bool) ($row['is_warning'] || $row['is_full']))
        ->count();

    $shops = PrintShop::query()
        ->with('user')
        ->withCount([
            'services as active_services_count' => fn ($query) => $query->where('is_active', true),
            'printers',
        ])
        ->when(
            in_array($this->status, ['pending', 'approved', 'rejected', 'suspended'], true),
            fn ($query) => $query->where('approval_status', $this->status)
        )
        ->when(trim($this->search) !== '', function ($query): void {
            $term = '%'.trim($this->search).'%';
            $query->where(function ($nested) use ($term): void {
                $nested->where('name', 'like', $term)
                    ->orWhere('address', 'like', $term)
                    ->orWhere('contact', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            });
        })
        ->latest()
        ->get();

    $auditQuery = AuditLog::query()->with(['actor', 'printShop'])->latest();
    if ($this->auditCategory === 'moderation') {
        $auditQuery->whereIn('action', ['shop.approved', 'shop.rejected', 'shop.suspended', 'shop.reactivated']);
    } elseif ($this->auditCategory === 'policy') {
        $auditQuery->whereIn('action', ['platform_settings.updated', 'shop.storage_quota_updated']);
    } elseif ($this->auditCategory === 'purge') {
        $auditQuery->where('action', 'files.purged');
    }

    $recentAudits = $auditQuery->limit($this->auditLimit)->get();
@endphp

<div class="pq-page flex flex-col justify-between">
    <x-workspace-header
        title="Tenant Governance & Storage Health"
        subtitle="Multi-tenant moderation, retention policy & platform storage telemetry"
        badge="Super Admin"
        icon="shield-check"
        :full-width="true"
    >
        <a
            href="{{ route('shops.index') }}"
            wire:navigate
            class="hidden sm:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 hover:text-slate-950 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-white transition-colors"
        >
            <flux:icon name="building-storefront" class="size-4" />
            <span>Public Directory</span>
        </a>
        <x-user-header-controls
            :user="$user"
            profile-subtitle="Super Admin"
        />
    </x-workspace-header>

    <main class="mx-auto w-full max-w-6xl flex-1 space-y-6 px-4 py-6 sm:px-6">
        <x-platform-feedback />

        <!-- Executive Intro & Quick Section Jump Strip -->
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="space-y-1 min-w-0">
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white sm:text-2xl">
                    Platform Governance Console
                </h2>
                <p class="max-w-xl text-sm text-slate-600 dark:text-slate-400">
                    Approve, moderate, or suspend print shops and govern platform-wide file retention while keeping private shop financial ledgers strictly isolated.
                </p>
            </div>

            <nav aria-label="Jump to governance section" class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="#applications" class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-blue-400 transition-colors">
                    <flux:icon name="building-storefront" class="size-3.5" />
                    <span>Moderation</span>
                    @if ($pendingShops > 0)
                        <span class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800 dark:bg-amber-500/20 dark:text-amber-300 tabular-nums">{{ $pendingShops }}</span>
                    @endif
                </a>
                <a href="#storage-health" class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-blue-400 transition-colors">
                    <flux:icon name="server-stack" class="size-3.5" />
                    <span>Storage</span>
                    @if ($quotaAlertShopCount > 0)
                        <span class="rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-800 dark:bg-rose-500/20 dark:text-rose-300 tabular-nums">{{ $quotaAlertShopCount }}</span>
                    @endif
                </a>
                <a href="#retention-policy" class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-blue-400 transition-colors">
                    <flux:icon name="adjustments-horizontal" class="size-3.5" />
                    <span>Retention Policy</span>
                </a>
                <a href="#audit-log" class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-bold text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 dark:hover:text-blue-400 transition-colors">
                    <flux:icon name="clipboard-document-list" class="size-3.5" />
                    <span>Audit Log</span>
                </a>
            </nav>
        </div>

        <!-- Top Governance & Storage KPI Cards -->
        <section aria-label="Storage health and tenant summary" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="pq-card p-5 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Registered Tenants</p>
                    <p class="mt-1.5 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ $totalShops }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                        {{ $approvedShops }} approved &bull; {{ $pendingShops }} pending &bull; {{ $suspendedShops }} suspended
                    </p>
                </div>
                <div class="size-10 rounded-xl pq-badge-brand flex items-center justify-center shrink-0">
                    <flux:icon name="building-storefront" class="size-5" />
                </div>
            </div>

            <div class="pq-card p-5 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider {{ $pendingShops > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400' }}">Pending Moderation</p>
                    <p class="mt-1.5 text-2xl font-black tabular-nums {{ $pendingShops > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $pendingShops }}</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                        {{ $activeArtworkCount }} artwork files &bull; {{ $paymentProofCount }} payment proofs
                    </p>
                </div>
                <div class="size-10 rounded-xl {{ $pendingShops > 0 ? 'pq-badge-warning' : 'pq-badge-success' }} flex items-center justify-center shrink-0">
                    <flux:icon name="{{ $pendingShops > 0 ? 'clock' : 'check-circle' }}" class="size-5" />
                </div>
            </div>

            <div class="pq-card p-5 space-y-2">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Private Disk Footprint</p>
                        <p class="mt-1.5 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ $storageFootprintLabel }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                            {{ $reclaimedSpaceLabel }} reclaimed &bull; {{ $storageTelemetry['total_purge_eligible_files'] }} ready to purge
                        </p>
                    </div>
                    <div class="size-10 rounded-xl {{ $platformQuotaPct >= 80 ? 'pq-badge-warning' : 'pq-badge-info' }} flex items-center justify-center shrink-0">
                        <flux:icon name="server-stack" class="size-5" />
                    </div>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                    <div class="h-full rounded-full {{ $platformQuotaPct >= 80 ? 'bg-amber-500' : 'bg-blue-600' }}" style="width: {{ min(100, $platformQuotaPct) }}%"></div>
                </div>
            </div>

            <div class="pq-card p-5 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Active Retention Window</p>
                    <p class="mt-1.5 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ $settings->default_retention_days }} days</p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                        Allowed {{ $settings->min_retention_days }}&ndash;{{ $settings->max_retention_days }}d &bull; Quota {{ $settings->default_shop_storage_quota_mb }} MB/shop
                    </p>
                </div>
                <div class="size-10 rounded-xl pq-badge-neutral flex items-center justify-center shrink-0">
                    <flux:icon name="shield-check" class="size-5" />
                </div>
            </div>
        </section>

        <!-- Shop Applications & Tenant Moderation -->
        <section id="applications" aria-labelledby="shop-applications-heading" class="scroll-mt-20 space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 id="shop-applications-heading" class="text-lg font-extrabold text-slate-900 dark:text-white">Shop Applications &amp; Tenant Moderation</h2>
                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">Review each shop's setup and contact details before publishing, or suspend non-compliant tenants.</p>
                </div>

                <div class="relative w-full sm:w-72">
                    <flux:icon name="magnifying-glass" class="size-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                        wire:model.live.debounce.200ms="search"
                        type="search"
                        aria-label="Search print shops"
                        placeholder="Search shop, owner, email, address..."
                        class="w-full min-h-10 rounded-xl border border-slate-300 bg-white pl-10 pr-3.5 text-xs text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-700 dark:bg-slate-900 dark:text-white dark:placeholder-slate-500 dark:focus:border-blue-400"
                    />
                </div>
            </div>

            @php
                $statusTabs = [
                    'pending' => ['label' => 'Pending review', 'count' => $pendingShops],
                    'approved' => ['label' => 'Approved', 'count' => $approvedShops],
                    'rejected' => ['label' => 'Needs changes', 'count' => $rejectedShops],
                    'suspended' => ['label' => 'Suspended', 'count' => $suspendedShops],
                    '' => ['label' => 'All shops', 'count' => $totalShops],
                ];
            @endphp

            <nav aria-label="Filter applications" class="flex flex-wrap gap-2">
                @foreach ($statusTabs as $key => $meta)
                    <a
                        href="{{ route('admin.shops', array_filter(['status' => $key, 'q' => $this->search], fn ($v) => $v !== '')) }}"
                        wire:navigate
                        @if($this->status === $key) aria-current="page" @endif
                        class="inline-flex min-h-10 items-center gap-2 rounded-xl border px-3.5 text-xs font-bold transition-colors {{ $this->status === $key ? 'border-blue-600 bg-blue-600 text-white shadow-xs' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400' }}"
                    >
                        <span>{{ $meta['label'] }}</span>
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] tabular-nums {{ $this->status === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">
                            {{ $meta['count'] }}
                        </span>
                    </a>
                @endforeach
            </nav>

            <div class="grid items-start gap-5 lg:grid-cols-2">
                @forelse ($shops as $shop)
                    @php
                        $shopStatus = (string) $shop->getAttribute('approval_status');
                        $shopStorage = $storageByShopId->get($shop->id);
                        $shopRetentionDays = $shop->effectiveFileRetentionDays($settings);
                    @endphp
                    <article wire:key="application-{{ $shop->id }}" class="pq-card p-6 space-y-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="break-words text-base font-extrabold text-slate-900 dark:text-white">{{ $shop->name }}</h3>
                                    @if ($shop->is_setup_completed)
                                        <span class="pq-badge-success text-[10px]">Setup Complete</span>
                                    @else
                                        <span class="pq-badge-neutral text-[10px]">Setup Incomplete</span>
                                    @endif
                                </div>
                                <p class="mt-0.5 break-words text-xs text-slate-500 dark:text-slate-400">
                                    {{ $shop->user?->name ? $shop->user->name.' · ' : '' }}{{ $shop->user?->email }}
                                </p>
                            </div>
                            <flux:badge :color="match ($shopStatus) { 'approved' => 'emerald', 'rejected' => 'red', 'suspended' => 'zinc', default => 'amber' }" size="sm">{{ ucfirst($shopStatus) }}</flux:badge>
                        </div>

                        <dl class="grid gap-3 text-xs sm:grid-cols-2">
                            <div class="pq-well p-3">
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Address</dt>
                                <dd class="mt-1 font-medium text-slate-800 dark:text-slate-200">{{ $shop->getAttribute('address') ?: 'Not provided' }}</dd>
                            </div>
                            <div class="pq-well p-3">
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Contact</dt>
                                <dd class="mt-1 font-medium text-slate-800 dark:text-slate-200">{{ $shop->getAttribute('contact') ?: 'Not provided' }}</dd>
                            </div>
                        </dl>

                        <!-- Non-Financial Operational Telemetry Strip -->
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3.5 py-2.5 text-[11px] text-slate-600 dark:border-slate-800 dark:bg-slate-950/60 dark:text-slate-400 tabular-nums">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="inline-flex items-center gap-1 font-semibold text-slate-700 dark:text-slate-300">
                                    <flux:icon name="squares-2x2" class="size-3.5 text-blue-600 dark:text-blue-400" />
                                    {{ (int) $shop->active_services_count }} {{ Str::plural('service', (int) $shop->active_services_count) }}
                                </span>
                                <span class="inline-flex items-center gap-1 font-semibold text-slate-700 dark:text-slate-300">
                                    <flux:icon name="printer" class="size-3.5 text-slate-500" />
                                    {{ (int) $shop->printers_count }} {{ Str::plural('printer', (int) $shop->printers_count) }}
                                </span>
                                <span>{{ $shopRetentionDays }}d file TTL</span>
                                @if (is_array($shopStorage))
                                    <span class="{{ $shopStorage['is_full'] ? 'text-rose-600 dark:text-rose-400 font-bold' : ($shopStorage['is_warning'] ? 'text-amber-600 dark:text-amber-400 font-bold' : '') }}">
                                        {{ StorageTelemetryService::formatBytes($shopStorage['total_used_bytes']) }} / {{ $shopStorage['quota_mb'] }} MB
                                    </span>
                                @endif
                            </div>

                            @if ($shop->isApproved() && $shop->is_setup_completed)
                                <a href="{{ route('shops.show', $shop->id) }}" wire:navigate class="inline-flex items-center gap-1 font-bold text-blue-700 hover:underline dark:text-blue-400">
                                    <span>View Storefront</span>
                                    <flux:icon name="arrow-top-right-on-square" class="size-3" />
                                </a>
                            @endif
                        </div>

                        @if ($shop->getAttribute('description'))
                            <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $shop->getAttribute('description') }}</p>
                        @endif

                        @if ($shop->getAttribute('rejection_reason'))
                            <flux:callout variant="danger" icon="exclamation-circle">
                                {{ $shopStatus === 'suspended' ? 'Suspension reason: ' : 'Review feedback: ' }}{{ $shop->getAttribute('rejection_reason') }}
                            </flux:callout>
                        @endif

                        @if (! $shop->is_setup_completed)
                            <flux:callout icon="information-circle">Setup incomplete. This owner must finish shop setup before the application can be reviewed.</flux:callout>
                        @else
                            <form method="POST" action="{{ route('admin.shops.review', $shop->id) }}" class="space-y-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                                @csrf
                                <flux:textarea name="reason" label="Feedback or suspension reason" rows="2" placeholder="Required when requesting changes or suspending a shop" />
                                <div class="flex flex-wrap gap-2">
                                    @if ($shop->isSuspended())
                                        <flux:button type="submit" name="decision" value="reactivated" variant="primary" class="!bg-emerald-600 !text-white hover:!bg-emerald-700">Reactivate shop</flux:button>
                                    @elseif ($shop->isApproved())
                                        <flux:button type="submit" name="decision" value="suspended" variant="danger">Suspend shop</flux:button>
                                        <flux:button type="submit" name="decision" value="rejected">Request changes</flux:button>
                                    @else
                                        <flux:button type="submit" name="decision" value="approved" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">Approve shop</flux:button>
                                        <flux:button type="submit" name="decision" value="rejected" variant="danger">Request changes</flux:button>
                                        <flux:button type="submit" name="decision" value="suspended">Suspend shop</flux:button>
                                    @endif
                                </div>
                            </form>
                        @endif
                    </article>
                @empty
                    <div class="pq-card border-dashed p-12 text-center lg:col-span-2">
                        <flux:icon name="check-circle" class="mx-auto mb-3 size-10 text-slate-400" />
                        <h3 class="font-bold text-slate-900 dark:text-white">No applications in this view</h3>
                        <p class="mt-1.5 text-sm text-slate-500 dark:text-slate-400">
                            {{ trim($this->search) !== '' ? 'Try clearing your search query or switching to another status filter.' : 'Choose another status filter to view other registered shops.' }}
                        </p>
                    </div>
                @endforelse
            </div>
        </section>

        <!-- Storage Telemetry, Quotas & Reclaimed Space -->
        <section id="storage-health" aria-labelledby="storage-health-heading" class="scroll-mt-20 pq-card p-6 space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 id="storage-health-heading" class="text-lg font-extrabold text-slate-900 dark:text-white">Storage Telemetry, Quotas &amp; Reclaimed Space</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Live per-tenant file disk measurement, expiring-soon counters, and manual completion-gated cleanup. Private financial ledgers remain isolated.</p>
                </div>
                <form method="POST" action="{{ route('admin.storage.purge') }}">
                    @csrf
                    <flux:button type="submit" variant="primary" size="sm" class="!bg-blue-600 !text-white hover:!bg-blue-700">
                        Purge Expired Now ({{ $storageTelemetry['total_purge_eligible_files'] }} &bull; {{ $purgeEligibleLabel }})
                    </flux:button>
                </form>
            </div>

            <div class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold text-slate-600 dark:text-slate-400 tabular-nums">
                    <span>Platform-wide allocated usage: {{ $storageFootprintLabel }} / {{ StorageTelemetryService::formatBytes($storageTelemetry['total_quota_bytes']) }}</span>
                    <span>{{ $platformQuotaPct }}% used &bull; {{ $storageTelemetry['total_expiring_soon_files'] }} expiring within 72h</span>
                </div>
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                    <div class="h-full rounded-full {{ $platformQuotaPct >= 80 ? 'bg-amber-500' : 'bg-blue-600' }}" style="width: {{ min(100, $platformQuotaPct) }}%"></div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                        <tr>
                            <th class="py-2.5 pr-4">Print Shop</th>
                            <th class="py-2.5 pr-4">Used / Quota</th>
                            <th class="py-2.5 pr-4">Files</th>
                            <th class="py-2.5 pr-4">Purge Eligible</th>
                            <th class="py-2.5 pr-4">Reclaimed</th>
                            <th class="py-2.5">Quota Override (MB)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse ($storageTelemetry['shops'] as $row)
                            <tr wire:key="storage-row-{{ $row['shop_id'] }}">
                                <td class="py-3 pr-4 font-bold text-slate-900 dark:text-white">
                                    {{ $row['shop_name'] }}
                                    <span class="ml-1.5 text-[10px] font-semibold text-slate-500">({{ $row['retention_days'] }}d TTL)</span>
                                </td>
                                <td class="py-3 pr-4 tabular-nums">
                                    <span class="font-semibold {{ $row['is_full'] ? 'text-rose-600 dark:text-rose-400' : ($row['is_warning'] ? 'text-amber-600 dark:text-amber-400' : 'text-slate-700 dark:text-slate-200') }}">
                                        {{ StorageTelemetryService::formatBytes($row['total_used_bytes']) }} / {{ $row['quota_mb'] }} MB
                                    </span>
                                    <span class="text-slate-500">({{ $row['usage_percent'] }}%)</span>
                                </td>
                                <td class="py-3 pr-4 tabular-nums text-slate-600 dark:text-slate-300">
                                    {{ $row['active_artwork_files'] }} artwork &bull; {{ $row['payment_proof_files'] }} proofs
                                </td>
                                <td class="py-3 pr-4 tabular-nums text-slate-600 dark:text-slate-300">
                                    {{ $row['purge_eligible_files'] }} ({{ StorageTelemetryService::formatBytes($row['purge_eligible_bytes']) }})
                                </td>
                                <td class="py-3 pr-4 tabular-nums text-emerald-700 dark:text-emerald-400 font-semibold">
                                    {{ StorageTelemetryService::formatBytes($row['reclaimed_bytes_total']) }}
                                </td>
                                <td class="py-3">
                                    <form method="POST" action="{{ route('admin.shops.quota', $row['shop_id']) }}" class="flex items-center gap-1.5">
                                        @csrf
                                        @method('PATCH')
                                        <input
                                            type="number"
                                            min="1"
                                            max="102400"
                                            name="storage_quota_mb"
                                            value="{{ $row['quota_mb'] }}"
                                            class="w-24 min-h-8 rounded-lg border border-slate-300 bg-white px-2 text-xs tabular-nums dark:border-slate-700 dark:bg-slate-950"
                                        />
                                        <flux:button type="submit" size="xs">Save</flux:button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-4 text-center text-slate-500">No tenant storage records yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Global File Retention & Upload Policy -->
        <section id="retention-policy" aria-labelledby="retention-policy-heading" class="scroll-mt-20 pq-card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 id="retention-policy-heading" class="text-lg font-extrabold text-slate-900 dark:text-white">Global File Retention &amp; Upload Policy</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Controls default artwork purge TTL, allowable per-shop retention bounds, and maximum customer upload size.</p>
                </div>
                <flux:badge color="blue" size="sm">System-wide defaults</flux:badge>
            </div>

            <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @csrf
                <flux:input
                    type="number"
                    min="1"
                    max="365"
                    name="min_retention_days"
                    label="Minimum retention (days)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('min_retention_days')"
                    value="{{ old('min_retention_days', $settings->min_retention_days) }}"
                    required
                />
                <flux:input
                    type="number"
                    min="1"
                    max="365"
                    name="default_retention_days"
                    label="Default retention (days)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('default_retention_days')"
                    value="{{ old('default_retention_days', $settings->default_retention_days) }}"
                    required
                />
                <flux:input
                    type="number"
                    min="1"
                    max="365"
                    name="max_retention_days"
                    label="Maximum retention (days)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('max_retention_days')"
                    value="{{ old('max_retention_days', $settings->max_retention_days) }}"
                    required
                />
                <flux:input
                    type="number"
                    min="1"
                    max="250"
                    name="max_upload_mb"
                    label="Max upload size (MB)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('max_upload_mb')"
                    value="{{ old('max_upload_mb', $settings->max_upload_mb) }}"
                    required
                />
                <flux:input
                    type="number"
                    min="10"
                    max="102400"
                    name="default_shop_storage_quota_mb"
                    label="Default shop quota (MB)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('default_shop_storage_quota_mb')"
                    value="{{ old('default_shop_storage_quota_mb', $settings->default_shop_storage_quota_mb) }}"
                />
                <flux:input
                    type="number"
                    min="50"
                    max="99"
                    name="storage_warning_threshold_percent"
                    label="Quota alert threshold (%)"
                    :error:bag="'platformSettings'"
                    :invalid="$settingsErrors->has('storage_warning_threshold_percent')"
                    value="{{ old('storage_warning_threshold_percent', $settings->storage_warning_threshold_percent) }}"
                />
                <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2 lg:col-span-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Financial ledgers and revenue figures remain isolated per shop tenant.</p>
                    <flux:button type="submit" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">Save retention policy</flux:button>
                </div>
            </form>
        </section>

        <!-- Recent Governance Audit Log -->
        <section id="audit-log" aria-labelledby="audit-log-heading" class="scroll-mt-20 pq-card p-6">
            <div class="flex flex-col gap-3 border-b border-slate-200 pb-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800">
                <div>
                    <h2 id="audit-log-heading" class="text-lg font-extrabold text-slate-900 dark:text-white">Recent Governance Audit Log</h2>
                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">Immutable record of tenant moderation decisions, quota overrides, file purges, and global policy changes.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-50 p-1 dark:border-slate-800 dark:bg-slate-950">
                        @foreach (['all' => 'All', 'moderation' => 'Moderation', 'policy' => 'Policy & Quotas', 'purge' => 'Purges'] as $catKey => $catLabel)
                            <button
                                type="button"
                                wire:click="setAuditCategory('{{ $catKey }}')"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-bold transition-colors cursor-pointer {{ $this->auditCategory === $catKey ? 'bg-blue-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' }}"
                            >
                                {{ $catLabel }}
                            </button>
                        @endforeach
                    </div>

                    <select
                        wire:change="setAuditLimit($event.target.value)"
                        aria-label="Audit entries to display"
                        class="rounded-xl border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200"
                    >
                        @foreach ([10, 25, 50] as $lim)
                            <option value="{{ $lim }}" @selected($this->auditLimit === $lim)>Last {{ $lim }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($recentAudits as $audit)
                    @php
                        $meta = is_array($audit->metadata) ? $audit->metadata : [];
                        $auditReason = $meta['reason'] ?? null;
                        $freedBytes = isset($meta['freed_bytes']) && is_numeric($meta['freed_bytes']) ? (int) $meta['freed_bytes'] : null;
                        $prevStatus = $meta['previous_status'] ?? null;
                        $nextStatus = $meta['new_status'] ?? null;
                        $newQuota = $meta['new_quota_mb'] ?? null;
                    @endphp
                    <div wire:key="audit-{{ $audit->id }}" class="flex flex-col gap-2 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-1 text-sm min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-[11px] font-bold uppercase text-blue-700 dark:text-blue-400">{{ $audit->action }}</span>
                                <span class="text-slate-300 dark:text-slate-700">&bull;</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ $audit->printShop?->name ?? 'Platform Policy' }}</span>
                                @if (is_string($prevStatus) && is_string($nextStatus))
                                    <span class="pq-badge-neutral text-[10px]">{{ $prevStatus }} &rarr; {{ $nextStatus }}</span>
                                @endif
                                @if (is_numeric($newQuota))
                                    <span class="pq-badge-info text-[10px] tabular-nums">Quota: {{ (int) $newQuota }} MB</span>
                                @endif
                                @if ($freedBytes !== null && $freedBytes > 0)
                                    <span class="pq-badge-success text-[10px] tabular-nums">Reclaimed {{ StorageTelemetryService::formatBytes($freedBytes) }}</span>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                By {{ $audit->actor?->name ?? 'System' }}
                                @if ($audit->ip_address)
                                    <span class="font-mono text-[10px] text-slate-400 dark:text-slate-500">({{ $audit->ip_address }})</span>
                                @endif
                                @if (is_string($auditReason) && $auditReason !== '')
                                    &mdash; {{ $auditReason }}
                                @endif
                            </p>
                        </div>
                        <span class="text-xs text-slate-500 dark:text-slate-400 shrink-0 tabular-nums">{{ $audit->created_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">No governance actions recorded for this filter yet.</p>
                @endforelse
            </div>
        </section>
    </main>
</div>
