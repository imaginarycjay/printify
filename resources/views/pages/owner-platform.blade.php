<?php

use Livewire\Component;

new class extends Component {
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }
}; ?>

<div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-[#0b1120] dark:text-slate-100">
    @php
        $shop = auth()->user()->operationalShop();
        abort_unless($shop, 403);
        $approval = $shop->getAttribute('approval_status');
    @endphp
    <x-platform-header title="Shop Settings" :subtitle="$shop->name" :back-url="route('owner.dashboard')" back-label="App Launcher">
        @if ($approval === 'approved' && $shop->is_setup_completed)
            <a href="{{ route('shops.show', $shop->id) }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 px-3 text-sm font-semibold hover:border-blue-600 dark:border-slate-800 dark:hover:border-blue-400"><flux:icon name="globe-alt" class="size-4" /> View storefront</a>
        @endif
    </x-platform-header>
    <main class="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <x-platform-feedback />
        <div class="space-y-2">
            <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Manage your shop</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Your public profile, service availability and production team, in one place.</p>
        </div>
        <nav aria-label="Shop settings sections" class="flex flex-wrap gap-2">
            @foreach (['profile' => 'Profile & approval', 'printers' => 'Printer fleet', 'availability' => 'Service availability', 'team' => 'Team access'] as $section => $label)
                <a href="#{{ $section }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-blue-400">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <section id="profile" class="scroll-mt-6 space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs lg:col-span-2 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-lg font-extrabold"><flux:icon name="building-storefront" class="size-5 text-blue-600 dark:text-blue-400" /> Shop profile</h2>
                    <flux:badge :color="match ($approval) { 'approved' => 'emerald', 'rejected' => 'red', 'suspended' => 'zinc', default => 'amber' }" size="sm">{{ ucfirst($approval) }}</flux:badge>
                </div>
                <p class="text-sm leading-relaxed text-slate-500 dark:text-slate-400">
                    @if ($approval === 'approved')
                        Your approved shop is listed for customers once setup is complete.
                    @elseif ($approval === 'suspended')
                        Your shop is currently suspended and hidden from the marketplace. Contact the platform administrator for assistance.
                    @elseif ($approval === 'rejected')
                        Your application needs changes. Update the details below and resubmit for review.
                    @else
                        Your shop stays hidden from customers until setup is complete and an administrator approves it.
                    @endif
                </p>
                @if ($shop->getAttribute('rejection_reason'))
                    <flux:callout variant="danger" icon="exclamation-circle">{{ $shop->getAttribute('rejection_reason') }}</flux:callout>
                @endif
                <form method="POST" action="{{ route('owner.platform.save') }}" class="space-y-4">
                    @csrf
                    <flux:input name="address" label="Shop address" value="{{ old('address', $shop->getAttribute('address')) }}" required />
                    <flux:input name="contact" label="Contact information" value="{{ old('contact', $shop->getAttribute('contact')) }}" required />
                    <flux:input name="operating_hours" label="Operating hours" value="{{ old('operating_hours', $shop->operating_hours) }}" placeholder="e.g. Mon-Sat 8:00 AM - 6:00 PM" />
                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:input type="number" min="1" max="500" name="busy_threshold" label="Busy queue threshold (items)" value="{{ old('busy_threshold', $shop->busy_threshold) }}" />
                        <flux:input type="number" min="1" max="1000" name="at_capacity_threshold" label="At capacity threshold (items)" value="{{ old('at_capacity_threshold', $shop->at_capacity_threshold) }}" />
                        <flux:input type="number" min="1" max="365" name="file_retention_days" label="Completed file retention (days)" value="{{ old('file_retention_days', $shop->file_retention_days) }}" placeholder="Platform default ({{ App\Models\PlatformSetting::current()->default_retention_days }}d)" />
                    </div>
                    <flux:textarea name="description" label="About your shop" rows="3">{{ old('description', $shop->getAttribute('description')) }}</flux:textarea>
                    <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800">
                        <flux:button type="submit" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">{{ $approval === 'rejected' ? 'Save & resubmit application' : 'Save shop profile' }}</flux:button>
                    </div>
                </form>
            </section>
            <aside class="space-y-4">
                @php
                    $shopStorage = app(App\Services\StorageTelemetryService::class)->shopSummary($shop);
                @endphp
                <div id="storage-health" class="scroll-mt-6 space-y-3 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-extrabold text-sm">Storage &amp; Auto-Purge Health</h2>
                        <flux:badge :color="$shopStorage['is_full'] ? 'red' : ($shopStorage['is_warning'] ? 'amber' : 'emerald')" size="sm">
                            {{ $shopStorage['usage_percent'] }}%
                        </flux:badge>
                    </div>
                    <p class="text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-300">
                        {{ App\Services\StorageTelemetryService::formatBytes($shopStorage['total_used_bytes']) }} used of {{ $shopStorage['quota_mb'] }} MB quota
                    </p>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                        <div class="h-full rounded-full {{ $shopStorage['is_full'] ? 'bg-rose-600' : ($shopStorage['is_warning'] ? 'bg-amber-500' : 'bg-blue-600') }}" style="width: {{ min(100, $shopStorage['usage_percent']) }}%"></div>
                    </div>
                    <dl class="grid grid-cols-2 gap-2 pt-1 text-xs">
                        <div class="pq-well p-2.5">
                            <dt class="text-[10px] font-semibold uppercase text-slate-500">Active Files</dt>
                            <dd class="mt-0.5 font-extrabold tabular-nums">{{ $shopStorage['active_artwork_files'] + $shopStorage['payment_proof_files'] }}</dd>
                        </div>
                        <div class="pq-well p-2.5">
                            <dt class="text-[10px] font-semibold uppercase text-slate-500">Reclaimed</dt>
                            <dd class="mt-0.5 font-extrabold tabular-nums text-emerald-700 dark:text-emerald-400">{{ App\Services\StorageTelemetryService::formatBytes($shopStorage['reclaimed_bytes_total']) }}</dd>
                        </div>
                    </dl>
                    <p class="text-[11px] leading-relaxed text-slate-500 dark:text-slate-400">
                        Completion-gated retention: artwork auto-purges <strong>{{ $shopStorage['retention_days'] }} days</strong> after all order items are claimed ({{ $shopStorage['purge_eligible_files'] }} eligible, {{ $shopStorage['expiring_soon_files'] }} expiring within 72h). Receipts stay archived.
                    </p>
                </div>

                <div class="space-y-4 rounded-3xl border border-blue-200 bg-blue-50/70 p-6 dark:border-blue-800 dark:bg-blue-950/40">
                    <h2 class="font-extrabold">Get your shop ready</h2>
                    <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">Set up your services and rates, complete your contact details, then wait for application review. Approval makes your storefront visible to customers.</p>
                    <a href="{{ route('owner.wizard') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 text-sm font-bold text-blue-700 dark:text-blue-400">Review shop setup <flux:icon name="arrow-right" class="size-4" /></a>
                </div>
            </aside>
        </div>
        <section id="printers" class="scroll-mt-6 space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div>
                <h2 class="flex items-center gap-2 text-xl font-extrabold"><flux:icon name="printer" class="size-5 text-blue-600 dark:text-blue-400" /> Printer fleet, Local Print Bridge &amp; failover</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Register your physical workstations, enable silent hardware spooling via PressQueue Local Print Bridge, and configure failover routing during maintenance.</p>
            </div>

            @if (session('bridge_token_plaintext'))
                @php
                    $pairedPrinterId = session('bridge_token_printer_id');
                    $pairedPrinter = $shop->printers()->find($pairedPrinterId);
                    $tokenValue = (string) session('bridge_token_plaintext');
                    $queueArg = $pairedPrinter?->bridge_device_name ? ' --printer="' . $pairedPrinter->bridge_device_name . '"' : ' --simulate';
                @endphp
                <div class="rounded-2xl border border-emerald-300 bg-emerald-50 p-4 text-xs space-y-2 dark:border-emerald-800 dark:bg-emerald-950/40">
                    <p class="font-bold text-emerald-900 dark:text-emerald-200">One-Time Local Print Bridge Pairing Command ({{ $pairedPrinter?->name ?? 'Printer' }})</p>
                    <p class="text-emerald-800 dark:text-emerald-300">Run this on your counter PC to receive silent direct print jobs without opening a browser print dialog:</p>
                    <pre class="overflow-x-auto rounded-xl bg-slate-900 p-3 font-mono text-[11px] text-emerald-300">node tools/print-bridge/agent.mjs --url={{ url('/') }} --token={{ $tokenValue }}{{ $queueArg }}</pre>
                </div>
            @endif

            <form method="POST" action="{{ route('owner.printers.store') }}" class="grid items-end gap-4 border-b border-slate-200 pb-5 sm:grid-cols-2 lg:grid-cols-6 dark:border-slate-800">
                @csrf
                <flux:input name="name" :error:bag="'printers'" label="Printer name" placeholder="Canon Laser Pro 1" required />
                <flux:input name="supported_sizes_input" :error:bag="'printers'" label="Supported sizes" placeholder="A4, Letter, Legal" />
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Dispatch mode</label>
                    <select name="connection_mode" class="w-full min-h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                        <option value="browser">Inline Browser Print</option>
                        <option value="bridge">Direct Print Bridge</option>
                    </select>
                </div>
                <flux:input name="bridge_device_name" :error:bag="'printers'" label="OS printer queue name" placeholder="e.g. Canon_G3010" />
                <label class="flex min-h-11 items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300">
                    <input type="checkbox" name="is_wide_format" value="1" class="rounded border-slate-300 text-blue-600 dark:border-slate-700 dark:bg-slate-900" />
                    Wide-format / RIP
                </label>
                <flux:button type="submit" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">Add printer</flux:button>
            </form>

            @php
                $shopPrinters = $shop->printers()->get();
                $onlinePrinters = $shopPrinters->where('status', App\Models\Printer::STATUS_ONLINE);
            @endphp

            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @forelse ($shopPrinters as $printer)
                    <div wire:key="printer-{{ $printer->id }}" class="grid gap-3 py-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold">{{ $printer->name }}</span>
                                <flux:badge :color="match ($printer->status) { 'online' => 'emerald', 'maintenance' => 'amber', default => 'red' }" size="sm">{{ ucfirst($printer->status) }}</flux:badge>
                                @if ($printer->isBridgeMode())
                                    <flux:badge :color="$printer->isBridgeOnline() ? 'emerald' : 'zinc'" size="sm">
                                        {{ $printer->isBridgeOnline() ? 'Bridge Online' : 'Bridge Offline' }}
                                    </flux:badge>
                                @else
                                    <flux:badge color="blue" size="sm">Browser Mode</flux:badge>
                                @endif
                                @if ($printer->is_wide_format)
                                    <flux:badge color="sky" size="sm">Wide Format (RIP)</flux:badge>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                Sizes: {{ ! empty($printer->supported_sizes) ? implode(', ', $printer->supported_sizes) : 'All sizes' }}
                                @if ($printer->bridge_device_name)
                                    &bull; Queue: <span class="font-mono">{{ $printer->bridge_device_name }}</span>
                                @endif
                                &bull; Active queued items: <span class="tabular-nums">{{ $printer->activeJobsCount() }}</span>
                                @if ($printer->bridge_last_seen_at)
                                    &bull; Heartbeat {{ $printer->bridge_last_seen_at->diffForHumans() }}
                                @endif
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <form method="POST" action="{{ route('owner.printers.update', $printer->id) }}" class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="connection_mode" class="min-h-10 rounded-xl border border-slate-300 bg-white px-2.5 text-xs font-semibold text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                    <option value="browser" @selected(! $printer->isBridgeMode())>Browser</option>
                                    <option value="bridge" @selected($printer->isBridgeMode())>Print Bridge</option>
                                </select>
                                <select name="status" class="min-h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                    @foreach (['online' => 'Online', 'maintenance' => 'Maintenance', 'offline' => 'Offline'] as $statusKey => $statusLabel)
                                        <option value="{{ $statusKey }}" @selected($printer->status === $statusKey)>{{ $statusLabel }}</option>
                                    @endforeach
                                </select>
                                @if ($onlinePrinters->where('id', '!=', $printer->id)->isNotEmpty())
                                    <select name="target_printer_id" class="min-h-10 max-w-[14rem] rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100">
                                        <option value="">Failover target (unassign)</option>
                                        @foreach ($onlinePrinters->where('id', '!=', $printer->id) as $candidate)
                                            <option value="{{ $candidate->id }}">Failover: {{ $candidate->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <flux:button type="submit" size="sm" class="shrink-0 whitespace-nowrap">Save</flux:button>
                            </form>
                            <form method="POST" action="{{ route('owner.printers.bridge-token', $printer->id) }}">
                                @csrf
                                <flux:button type="submit" size="sm" class="shrink-0 whitespace-nowrap">Pair Bridge</flux:button>
                            </form>
                            <form method="POST" action="{{ route('owner.printers.destroy', $printer->id) }}" x-data x-on:submit="if (! confirm('Remove this printer workstation?')) $event.preventDefault()">
                                @csrf
                                @method('DELETE')
                                <flux:button type="submit" size="sm" variant="danger" class="shrink-0 whitespace-nowrap">Delete</flux:button>
                            </form>
                        </div>
                    </div>
                @empty
                    <p class="py-4 text-sm text-slate-500 dark:text-slate-400">No printers registered yet. Add printers above to enable item-level machine scheduling and maintenance failover.</p>
                @endforelse
            </div>
        </section>

        <section id="availability" class="scroll-mt-6 space-y-4">
            <div><h2 class="text-xl font-extrabold">Service availability</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Workload updates automatically. Pause a service when you need to stop accepting new orders.</p></div>
            <div class="grid items-start gap-5 md:grid-cols-2">
                @forelse ($shop->services()->whereIn('service_key', ['thesis_binding', 'document_printing'])->get() as $offering)
                    @php
                        $restoring = (string) old('availability_service') === (string) $offering->id;
                        $errorBag = 'availability-'.$offering->id;
                        $serviceErrors = $errors->getBag($errorBag);
                    @endphp
                    <form wire:key="availability-{{ $offering->id }}" method="POST" action="{{ route('owner.availability', $offering->id) }}" class="space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        @csrf
                        <input type="hidden" name="availability_service" value="{{ $offering->id }}" />
                        <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-extrabold">{{ ucwords(str_replace('_', ' ', $offering->service_key)) }}</h3><x-service-status :offering="$offering" /></div>
                        @if (! $offering->is_active)
                            <p class="text-sm text-slate-500 dark:text-slate-400">This service is disabled in your shop setup.</p>
                        @endif
                        <flux:input type="number" min="1" max="100000" name="capacity" :error:bag="$errorBag" :invalid="$serviceErrors->has('capacity')" label="Active-job workload threshold" value="{{ $restoring ? old('capacity') : $offering->getAttribute('capacity') }}" required />
                        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">The number of active jobs that displays “At capacity.” This is separate from a daily production quota and does not block new orders.</p>
                        <details class="rounded-2xl border border-slate-200 p-4 dark:border-slate-700" @if($offering->isPaused() || $serviceErrors->any()) open @endif>
                            <summary class="cursor-pointer text-sm font-bold">Pause new orders</summary>
                            <div class="mt-4 space-y-4">
                                <flux:input name="pause_reason" :error:bag="$errorBag" :invalid="$serviceErrors->has('pause_reason')" label="Reason shown to customers" value="{{ $restoring ? old('pause_reason') : ($offering->isPaused() ? $offering->getAttribute('pause_reason') : '') }}" placeholder="For example, printer maintenance" />
                                <flux:input type="datetime-local" name="paused_until" :error:bag="$errorBag" :invalid="$serviceErrors->has('paused_until')" label="Resume automatically at" value="{{ $restoring ? old('paused_until') : ($offering->isPaused() ? $offering->getAttribute('paused_until')->format('Y-m-d\TH:i') : '') }}" />
                                <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">Times use {{ config('app.timezone') }}. A new pause lasts 24 hours if no time is selected. Leave the reason empty to keep automatic availability.</p>
                            </div>
                        </details>
                        <div class="flex flex-wrap gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <flux:button type="submit" variant="primary" class="!bg-blue-600 !text-white hover:!bg-blue-700 dark:hover:!bg-blue-500">Save availability</flux:button>
                            @if ($offering->isPaused())
                                <flux:button type="submit" name="resume" value="1">Resume automatic status</flux:button>
                            @endif
                        </div>
                        <a href="{{ route($offering->service_key === 'thesis_binding' ? 'owner.thesis-binding' : 'owner.document-printing') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-slate-500 hover:text-blue-700 dark:text-slate-400 dark:hover:text-blue-400">Configure service & rates <flux:icon name="arrow-right" class="size-4" /></a>
                    </form>
                @empty
                    <p class="text-sm text-slate-500">Select services in your shop setup to manage availability.</p>
                @endforelse
            </div>
        </section>
        <section id="team" class="scroll-mt-6 space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div><h2 class="flex items-center gap-2 text-xl font-extrabold"><flux:icon name="users" class="size-5 text-blue-600 dark:text-blue-400" /> Production team</h2><p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Invite staff to this shop's production workspace. Invitations expire after 48 hours.</p></div>
            <form method="POST" action="{{ route('owner.staff.invite') }}" class="flex flex-col items-start gap-3 sm:flex-row sm:items-end">
                @csrf
                <div class="w-full sm:max-w-sm"><flux:input name="email" type="email" label="Staff email" value="{{ old('email') }}" placeholder="staff@example.com" required /></div>
                <flux:button type="submit" icon="envelope">Send invitation</flux:button>
            </form>
            <div class="divide-y divide-slate-200 border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                @forelse (App\Models\User::where('staff_shop_id', $shop->id)->orderBy('name')->get() as $staff)
                    <div wire:key="staff-{{ $staff->id }}" class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0"><p class="font-bold">{{ $staff->name }}</p><p class="break-words text-sm text-slate-500 dark:text-slate-400">{{ $staff->email }}</p></div>
                        <form method="POST" action="{{ route('owner.staff.revoke', $staff->id) }}" x-data x-on:submit="if (! confirm('Remove this staff member’s access to your shop?')) $event.preventDefault()">
                            @csrf @method('DELETE')
                            <flux:button type="submit" variant="danger">Remove access</flux:button>
                        </form>
                    </div>
                @empty
                    <p class="py-5 text-sm text-slate-500 dark:text-slate-400">No staff members yet. Send an invitation to add your first team member.</p>
                @endforelse
            </div>
        </section>
    </main>
</div>
