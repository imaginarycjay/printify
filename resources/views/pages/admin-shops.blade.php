<?php

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\PrintShop;
use App\Services\StorageTelemetryService;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    #[Url]
    public string $status = 'pending';

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }
}; ?>

@php
    $settings = PlatformSetting::current();
    $settingsErrors = $errors->getBag('platformSettings');

    $statusCounts = PrintShop::query()
        ->selectRaw('approval_status, COUNT(*) as aggregate')
        ->groupBy('approval_status')
        ->pluck('aggregate', 'approval_status');

    $totalShops = (int) $statusCounts->sum();
    $approvedShops = (int) ($statusCounts['approved'] ?? 0);
    $pendingShops = (int) ($statusCounts['pending'] ?? 0);
    $suspendedShops = (int) ($statusCounts['suspended'] ?? 0);

    $storageTelemetry = app(StorageTelemetryService::class)->platformSummary();
    $activeArtworkCount = $storageTelemetry['total_artwork_files'];
    $paymentProofCount = $storageTelemetry['total_payment_proofs'];
    $storageFootprintLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_used_bytes']);
    $reclaimedSpaceLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_reclaimed_bytes']);
    $purgeEligibleLabel = StorageTelemetryService::formatBytes($storageTelemetry['total_purge_eligible_bytes']);
    $platformQuotaPct = $storageTelemetry['total_quota_bytes'] > 0
        ? min(100, round(($storageTelemetry['total_used_bytes'] / $storageTelemetry['total_quota_bytes']) * 100, 1))
        : 0.0;

    $shops = PrintShop::with('user')
        ->when(
            in_array($this->status, ['pending', 'approved', 'rejected', 'suspended'], true),
            fn ($query) => $query->where('approval_status', $this->status)
        )
        ->latest()
        ->get();

    $recentAudits = AuditLog::with(['actor', 'printShop'])
        ->latest()
        ->limit(10)
        ->get();
@endphp

<div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-[#0b1120] dark:text-slate-100">
    <x-platform-header title="Platform Administration" subtitle="Tenant governance, retention & storage health" :brand-url="route('admin.shops')" />
    <main class="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
        <x-platform-feedback />

        <div class="space-y-2">
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Tenant Governance &amp; Storage Health</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Approve, moderate, or suspend print shops and configure platform-wide file retention without accessing private shop financial ledgers.</p>
        </div>

        <section aria-label="Storage health and tenant summary" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Registered Tenants</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ $totalShops }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $approvedShops }} approved &bull; {{ $pendingShops }} pending &bull; {{ $suspendedShops }} suspended</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Private Order Files</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ $activeArtworkCount + $paymentProofCount }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $activeArtworkCount }} artwork files &bull; {{ $paymentProofCount }} payment proofs</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Private Disk Footprint</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ $storageFootprintLabel }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $reclaimedSpaceLabel }} reclaimed &bull; {{ $storageTelemetry['total_purge_eligible_files'] }} ready to purge</p>
            </div>

            <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Active Retention Window</p>
                <p class="mt-2 text-2xl font-extrabold tabular-nums">{{ $settings->default_retention_days }} days</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Allowed {{ $settings->min_retention_days }}&ndash;{{ $settings->max_retention_days }}d &bull; Quota {{ $settings->default_shop_storage_quota_mb }} MB/shop</p>
            </div>
        </section>

        <section id="storage-health" aria-labelledby="storage-health-heading" class="scroll-mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs space-y-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 id="storage-health-heading" class="text-lg font-extrabold">Storage Telemetry, Quotas &amp; Reclaimed Space</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Live per-tenant file disk measurement, expiring-soon counters, and manual completion-gated cleanup. Private financial ledgers remain isolated.</p>
                </div>
                <form method="POST" action="{{ route('admin.storage.purge') }}">
                    @csrf
                    <flux:button type="submit" variant="primary" size="sm" class="!bg-blue-600 !text-white hover:!bg-blue-700">
                        Purge Expired Now ({{ $storageTelemetry['total_purge_eligible_files'] }} &bull; {{ $purgeEligibleLabel }})
                    </flux:button>
                </form>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between text-xs font-semibold text-slate-600 dark:text-slate-400 tabular-nums">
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

        <section aria-labelledby="retention-policy-heading" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 id="retention-policy-heading" class="text-lg font-extrabold">Global File Retention &amp; Upload Policy</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Controls default artwork purge TTL, allowable per-shop retention bounds, and maximum customer upload size.</p>
                </div>
                <flux:badge color="blue" size="sm">System-wide defaults</flux:badge>
            </div>

            <form method="POST" action="{{ route('admin.settings.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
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
                <div class="flex items-center justify-between gap-3 sm:col-span-2 lg:col-span-4 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <p class="text-xs text-slate-500 dark:text-slate-400">Financial ledgers and revenue figures remain isolated per shop tenant.</p>
                    <flux:button type="submit" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">Save retention policy</flux:button>
                </div>
            </form>
        </section>

        <section aria-labelledby="shop-applications-heading" class="space-y-4">
            <div>
                <h2 id="shop-applications-heading" class="text-xl font-extrabold">Shop Applications &amp; Tenant Moderation</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Review each shop's setup and contact details before publishing, or suspend non-compliant tenants.</p>
            </div>

            <nav aria-label="Filter applications" class="flex flex-wrap gap-2">
                @foreach (['pending' => 'Pending review', 'approved' => 'Approved', 'rejected' => 'Needs changes', 'suspended' => 'Suspended', '' => 'All shops'] as $key => $label)
                    <a href="{{ route('admin.shops', ['status' => $key]) }}" wire:navigate @if($this->status === $key) aria-current="page" @endif class="inline-flex min-h-11 items-center rounded-xl border px-4 text-sm font-bold transition-colors {{ $this->status === $key ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400' }}">{{ $label }}</a>
                @endforeach
            </nav>

            <div class="grid items-start gap-5 lg:grid-cols-2">
                @forelse ($shops as $shop)
                    @php
                        $shopStatus = (string) $shop->getAttribute('approval_status');
                    @endphp
                    <article wire:key="application-{{ $shop->id }}" class="space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="break-words text-lg font-extrabold">{{ $shop->name }}</h3>
                                <p class="break-words text-sm text-slate-500 dark:text-slate-400">{{ $shop->user?->email }}</p>
                            </div>
                            <flux:badge :color="match ($shopStatus) { 'approved' => 'emerald', 'rejected' => 'red', 'suspended' => 'zinc', default => 'amber' }" size="sm">{{ ucfirst($shopStatus) }}</flux:badge>
                        </div>

                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div><dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Address</dt><dd class="mt-1">{{ $shop->getAttribute('address') ?: 'Not provided' }}</dd></div>
                            <div><dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Contact</dt><dd class="mt-1">{{ $shop->getAttribute('contact') ?: 'Not provided' }}</dd></div>
                        </dl>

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
                    <div class="rounded-3xl border border-dashed border-slate-300 p-12 text-center lg:col-span-2 dark:border-slate-700">
                        <flux:icon name="check-circle" class="mx-auto mb-3 size-10 text-slate-400" />
                        <h3 class="font-bold">No applications in this view</h3>
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Choose another status to see other shop applications.</p>
                    </div>
                @endforelse
            </div>
        </section>

        <section aria-labelledby="audit-log-heading" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-4 dark:border-slate-800">
                <div>
                    <h2 id="audit-log-heading" class="text-lg font-extrabold">Recent Governance Audit Log</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Immutable record of tenant moderation decisions and global policy changes.</p>
                </div>
            </div>

            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($recentAudits as $audit)
                    @php
                        $auditReason = is_array($audit->metadata) ? ($audit->metadata['reason'] ?? null) : null;
                    @endphp
                    <div wire:key="audit-{{ $audit->id }}" class="flex flex-col gap-1 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-0.5 text-sm">
                            <p class="font-bold">
                                <span class="font-mono text-xs uppercase text-blue-700 dark:text-blue-400">{{ $audit->action }}</span>
                                &bull; {{ $audit->printShop?->name ?? 'Platform Policy' }}
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                By {{ $audit->actor?->name ?? 'System' }}
                                @if ($auditReason)
                                    &mdash; {{ $auditReason }}
                                @endif
                            </p>
                        </div>
                        <span class="text-xs text-slate-500 dark:text-slate-400">{{ $audit->created_at?->diffForHumans() }}</span>
                    </div>
                @empty
                    <p class="py-5 text-sm text-slate-500 dark:text-slate-400">No governance actions recorded yet.</p>
                @endforelse
            </div>
        </section>
    </main>
</div>
