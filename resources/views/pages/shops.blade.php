<?php

use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    #[Url]
    public string $service = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $workload = '';

    public function rendering(mixed $view): void
    {
        $view->layout(auth()->check() ? 'layouts.app' : 'layouts.blank');
    }
}; ?>

<div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-[#0b1120] dark:text-slate-100">
    <x-platform-header :auto-back="auth()->check()" />
    <main class="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6 sm:py-10">
        <x-platform-feedback />
        @php
            $searchTerm = trim($this->search);
            $shops = App\Models\PrintShop::publiclyListed()
                ->when($this->service !== '', fn ($q) => $q->whereHas('services', fn ($q) => $q->where('service_key', $this->service)->where('is_active', true)))
                ->when($searchTerm !== '', function ($q) use ($searchTerm): void {
                    $q->where(function ($sub) use ($searchTerm): void {
                        $sub->where('name', 'like', '%'.$searchTerm.'%')
                            ->orWhere('address', 'like', '%'.$searchTerm.'%')
                            ->orWhere('description', 'like', '%'.$searchTerm.'%');
                    });
                })
                ->with(['services' => fn ($q) => $q->where('is_active', true)->whereIn('service_key', ['thesis_binding', 'document_printing'])])
                ->orderBy('name')->get();

            if ($this->workload === 'normal') {
                $shops = $shops->filter(fn (App\Models\PrintShop $shop): bool => $shop->workloadStatus() === 'Normal')->values();
            } elseif ($this->workload === 'accepting') {
                $shops = $shops->filter(fn (App\Models\PrintShop $shop): bool => $shop->services->contains(fn ($offering): bool => $offering->acceptsOrders()))->values();
            }
        @endphp
        <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
            <div class="max-w-2xl space-y-2">
                <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Find your print shop</h1>
                <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">Compare approved shops, live queue workload, and service availability before configuring your order.</p>
            </div>
            <div class="w-full lg:w-80">
                <label for="shop-directory-search" class="sr-only">Search print shops by name or location</label>
                <div class="relative">
                    <flux:icon name="magnifying-glass" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-slate-400" />
                    <input
                        id="shop-directory-search"
                        type="search"
                        wire:model.live.debounce.250ms="search"
                        placeholder="Search by shop name or location..."
                        class="w-full min-h-11 rounded-xl border border-slate-200 bg-white pl-10 pr-4 text-sm text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100"
                    />
                </div>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav aria-label="Filter shops by service" class="flex flex-wrap gap-2">
                @foreach (['' => 'All services', 'thesis_binding' => 'Thesis binding', 'document_printing' => 'Document printing'] as $key => $label)
                    <a href="{{ route('shops.index', array_filter(['service' => $key, 'search' => $this->search, 'workload' => $this->workload])) }}" @if($this->service === $key) aria-current="page" @endif class="inline-flex min-h-10 items-center rounded-xl border px-4 text-xs font-bold transition-colors {{ $this->service === $key ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['' => 'Any workload', 'normal' => 'Normal load only', 'accepting' => 'Accepting orders'] as $wKey => $wLabel)
                    <button
                        type="button"
                        wire:click="$set('workload', '{{ $wKey }}')"
                        class="inline-flex min-h-10 items-center rounded-xl border px-3.5 text-xs font-bold transition-colors cursor-pointer {{ $this->workload === $wKey ? 'border-slate-900 bg-slate-900 text-white dark:border-blue-500 dark:bg-blue-600' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-400 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300' }}"
                    >
                        {{ $wLabel }}
                    </button>
                @endforeach
            </div>
        </div>
        <div wire:poll.30s.visible class="space-y-4">
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} available</p>
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @forelse ($shops as $shop)
                    <article wire:key="shop-{{ $shop->id }}" class="flex flex-col gap-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300"><flux:icon name="building-storefront" class="size-6" /></span>
                                <div class="min-w-0 space-y-1">
                                    <h2 class="break-words text-lg font-extrabold">{{ $shop->name }}</h2>
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $shop->getAttribute('address') ?: 'Contact the shop for its location' }}</p>
                                    @if ($shop->operating_hours)
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $shop->operating_hours }}</p>
                                    @endif
                                </div>
                            </div>
                            <x-workload-badge :status="$shop->workloadStatus()" class="shrink-0" />
                        </div>
                        <div class="flex-1 space-y-3 border-t border-slate-200 pt-4 dark:border-slate-800">
                            @forelse ($shop->services as $offering)
                                <div wire:key="service-{{ $offering->id }}" class="space-y-1.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-sm font-semibold">{{ ucwords(str_replace('_', ' ', $offering->service_key)) }}</span>
                                        <x-service-status :offering="$offering" />
                                    </div>
                                    @if ($offering->isPaused())
                                        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ $offering->getAttribute('pause_reason') }}</p>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-slate-500">Online services are being configured.</p>
                            @endforelse
                        </div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('shops.show', $shop->id) }}" class="flex-1 inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white transition-colors hover:bg-blue-700 dark:hover:bg-blue-500">View shop &amp; services <flux:icon name="arrow-right" class="size-4" /></a>
                            @if (auth()->check() && auth()->user()->isCustomer())
                                <a href="{{ route('messages.index', ['shop' => $shop->id]) }}" wire:navigate aria-label="Message {{ $shop->name }}" title="Message {{ $shop->name }}" class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 hover:border-blue-600 hover:text-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 transition-colors">
                                    <flux:icon name="chat-bubble-left-right" class="size-4" />
                                </a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-300 p-10 text-center md:col-span-2 lg:col-span-3 dark:border-slate-700">
                        <flux:icon name="building-storefront" class="mx-auto mb-3 size-10 text-slate-400" />
                        <h2 class="font-bold">No shops match these filters yet</h2>
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Try clearing your search or selecting another service filter.</p>
                        <a href="{{ route('shops.index') }}" class="mt-4 inline-flex min-h-11 items-center font-bold text-blue-700 dark:text-blue-400">Browse all shops &rarr;</a>
                    </div>
                @endforelse
            </div>
        </div>
        <p class="flex items-start gap-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400"><flux:icon name="information-circle" class="size-4 shrink-0" /> Workload updates every 30 seconds from active jobs recorded in PressQueue. It is not a promised completion time. A busy shop may still accept orders.</p>
    </main>
</div>
