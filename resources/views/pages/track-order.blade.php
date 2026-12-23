<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\QrCodeService;
use App\Support\Navigation;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Track Order Status')] class extends Component {
    public string $code = '';

    public string $searched_code = '';

    public function rendering(mixed $view): void
    {
        $view->layout(auth()->check() ? 'layouts.app' : 'layouts.blank');
    }

    public function mount(?string $code = null): void
    {
        if (is_string($code) && trim($code) !== '') {
            $normalized = strtoupper(trim($code));
            $this->code = $normalized;
            $this->searched_code = $normalized;
        }
    }

    public function lookup(): void
    {
        $this->searched_code = strtoupper(trim($this->code));
    }
}; ?>

@php
    $user = auth()->user();
    $backTarget = Navigation::backTarget($user, 'orders.track');
    $trackedOrder = null;
    $qrDataUri = null;

    if ($this->searched_code !== '') {
        $trackedOrder = Order::query()
            ->with(['printShop:id,name,address,operating_hours', 'items.printer:id,name'])
            ->where(function ($query): void {
                $query->whereRaw('UPPER(tracking_code) = ?', [$this->searched_code])
                    ->orWhereRaw('UPPER(order_number) = ?', [$this->searched_code]);
            })
            ->first();

        if ($trackedOrder instanceof Order) {
            $claimCode = $trackedOrder->tracking_code ?: $trackedOrder->order_number;
            $qrDataUri = app(QrCodeService::class)->renderSvgDataUri(route('orders.track', ['code' => $claimCode]));
        }
    }

    $stages = [
        OrderItem::STAGE_QUEUE => 'In Queue',
        OrderItem::STAGE_PRINTING => 'Printing',
        OrderItem::STAGE_BINDING => 'Binding',
        OrderItem::STAGE_QUALITY_CHECK => 'Quality Check',
        OrderItem::STAGE_READY_FOR_PICKUP => 'Ready for Pickup',
        OrderItem::STAGE_CLAIMED => 'Claimed',
    ];
    $stageOrder = array_keys($stages);
@endphp

<div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-[#0b1120] dark:text-slate-100 pb-14">
    @if ($user)
        <x-workspace-header
            title="Track an Order"
            subtitle="Live queue stage &amp; shelf pickup status by tracking code"
            :back-url="$backTarget['url'] ?? null"
            :back-label="$backTarget['label'] ?? 'Back'"
            icon="magnifying-glass"
        >
            <x-user-header-controls :user="$user" />
        </x-workspace-header>
    @else
        <x-platform-header title="Order Tracker" subtitle="No login required — check live queue and pickup readiness" />
    @endif

    <main class="mx-auto w-full max-w-4xl px-4 sm:px-6 pt-8 space-y-6">
        <section class="pq-card p-6 sm:p-8 space-y-5">
            <div class="space-y-1.5">
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">Check your print order status</h1>
                <p class="text-sm text-slate-600 dark:text-slate-400">
                    Enter the Tracking Code printed on your Official Receipt or scan its QR code. No login is required.
                </p>
            </div>

            <form wire:submit="lookup" class="flex flex-col sm:flex-row gap-3">
                <label for="tracking-code-input" class="sr-only">Tracking Code or Order Number</label>
                <input
                    id="tracking-code-input"
                    type="text"
                    wire:model="code"
                    placeholder="e.g. TRK-8F4A2B9C or PQ-2026-0001"
                    required
                    class="flex-1 min-h-12 rounded-xl border border-slate-300 bg-slate-50 px-4 font-mono text-sm font-bold uppercase text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                />
                <button
                    type="submit"
                    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-blue-600 px-6 text-sm font-bold text-white hover:bg-blue-700 transition-colors cursor-pointer shrink-0"
                >
                    <flux:icon name="magnifying-glass" class="size-4" />
                    <span>Find Order</span>
                </button>
            </form>
        </section>

        @if ($this->searched_code !== '' && ! $trackedOrder)
            <section class="pq-card p-8 text-center border-dashed space-y-2">
                <flux:icon name="exclamation-circle" class="size-10 mx-auto text-amber-500" />
                <h2 class="text-base font-bold">No order matched <span class="font-mono">{{ $this->searched_code }}</span></h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Double-check the Tracking Code printed on your Official Receipt or ask the print shop counter.
                </p>
            </section>
        @elseif ($trackedOrder)
            @php
                $claimCode = $trackedOrder->tracking_code ?: $trackedOrder->order_number;
                $remainingBalance = max(0.0, round((float) $trackedOrder->balance_due, 2));
            @endphp
            <section class="pq-card p-6 sm:p-8 space-y-6" wire:poll.20s.visible>
                <div class="flex flex-col md:flex-row md:items-start justify-between gap-6 border-b border-slate-200 pb-6 dark:border-slate-800">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-lg font-extrabold text-blue-700 dark:text-blue-400">{{ $claimCode }}</span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $trackedOrder->statusBadgeColor() }}">
                                {{ ucwords(str_replace('_', ' ', $trackedOrder->order_status)) }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold border {{ $trackedOrder->paymentStatusBadgeColor() }}">
                                {{ $trackedOrder->paymentStatusLabel() }}
                            </span>
                        </div>
                        <h2 class="text-xl font-extrabold">{{ $trackedOrder->printShop?->name ?? 'Print Shop' }}</h2>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                            @if ($trackedOrder->printShop?->address)
                                <span>{{ $trackedOrder->printShop->address }}</span>
                            @endif
                            @if ($trackedOrder->printShop?->operating_hours)
                                <span>&bull; {{ $trackedOrder->printShop->operating_hours }}</span>
                            @endif
                        </div>
                        <div class="pt-2 flex flex-wrap items-center gap-4 text-xs">
                            <div>
                                <span class="text-slate-500">Order Ref:</span>
                                <span class="font-mono font-bold">{{ $trackedOrder->order_number }}</span>
                            </div>
                            <div>
                                <span class="text-slate-500">Pickup Balance Due:</span>
                                <span class="font-extrabold tabular-nums {{ $remainingBalance > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                                    &#8369;{{ number_format($remainingBalance, 2) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    @if ($qrDataUri)
                        <div class="flex flex-col items-center rounded-2xl border border-slate-200 bg-white p-3 shrink-0 dark:border-slate-700">
                            <img src="{{ $qrDataUri }}" alt="Claim QR Code for {{ $claimCode }}" class="size-24" />
                            <span class="mt-1.5 font-mono text-[10px] font-bold text-slate-700">Counter Claim QR</span>
                        </div>
                    @endif
                </div>

                <div class="space-y-4">
                    <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        Line Item Production Progress ({{ $trackedOrder->items->count() }})
                    </h3>

                    @foreach ($trackedOrder->items as $item)
                        @php
                            $currentStage = $item->production_stage ?? OrderItem::STAGE_QUEUE;
                            $currentIndex = array_search($currentStage, $stageOrder, true);
                            $currentIndex = is_int($currentIndex) ? $currentIndex : 0;
                        @endphp
                        <div wire:key="tracked-item-{{ $item->id }}" class="pq-well p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="space-y-0.5">
                                    <p class="text-sm font-bold text-slate-900 dark:text-white">
                                        {{ $item->isThesisBinding() ? 'Thesis Binding (' . ucfirst((string) $item->binding_type) . ')' : 'Document Printing' }}
                                        &middot; {{ $item->paper_size }} &middot; {{ $item->copies_count }} {{ Str::plural('copy', (int) $item->copies_count) }}
                                    </p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">
                                        Stage: <strong class="text-slate-800 dark:text-slate-200">{{ $item->stageLabel() }}</strong>
                                        @if ($item->printer?->name)
                                            &bull; Assigned Workstation: {{ $item->printer->name }}
                                        @endif
                                    </p>
                                </div>

                                @if ($item->shelf_bin_code && $item->isReadyForPickup())
                                    <span class="pq-badge-success font-mono font-bold">
                                        Shelf / Bin: {{ $item->shelf_bin_code }}
                                    </span>
                                @elseif ($item->isClaimed())
                                    <span class="pq-badge-neutral font-bold">Claimed</span>
                                @elseif ($currentStage === OrderItem::STAGE_ON_HOLD)
                                    <span class="pq-badge-warning font-bold">On Hold (Action Required)</span>
                                @endif
                            </div>

                            <ol class="grid grid-cols-3 sm:grid-cols-6 gap-2 pt-1">
                                @foreach ($stages as $stageKey => $stageText)
                                    @php
                                        $stepIdx = array_search($stageKey, $stageOrder, true);
                                        $isDone = is_int($stepIdx) && $stepIdx <= $currentIndex && $currentStage !== OrderItem::STAGE_ON_HOLD;
                                    @endphp
                                    <li class="rounded-lg border px-2 py-1.5 text-center text-[10px] font-bold {{ $isDone ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400' }}">
                                        {{ $stageText }}
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    @endforeach
                </div>

                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    For your privacy, personal contact details, payment receipts, and uploaded artwork files are never shown on public tracking pages.
                </p>
            </section>
        @endif
    </main>
</div>
