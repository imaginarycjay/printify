<?php

use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public int $shopId;

    public function mount(int $shop): void
    {
        $this->shopId = $shop;
    }

    public function rendering(mixed $view): void
    {
        $view->layout(auth()->check() ? 'layouts.app' : 'layouts.blank');
    }
}; ?>

@php
    $shop = App\Models\PrintShop::publiclyListed()
        ->with(['services', 'thesisBindingConfig', 'tarpaulinConfig', 'rushIdPhotoConfig'])->findOrFail($this->shopId);
    $documentConfig = App\Models\DocumentPrintingConfig::where('print_shop_id', $shop->id)->first();
    $tarpaulinConfig = $shop->tarpaulinConfig;
    $rushIdConfig = $shop->rushIdPhotoConfig;
    $customProducts = $shop->catalogProducts()->readyForSale()->with('variants')->get();
@endphp

<div class="min-h-screen bg-slate-100 text-slate-900 dark:bg-[#0b1120] dark:text-slate-100">
    <x-platform-header title="{{ $shop->name }}" subtitle="Shop directory & services" :back-url="route('shops.index')" back-label="Find Shops" />
    <main class="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
        <x-platform-feedback />
        <section class="space-y-4 rounded-3xl border border-slate-200 bg-white p-6 sm:p-8 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-700 dark:text-blue-400"><flux:icon name="building-storefront" class="size-4" /> Print shop</span>
                <x-workload-badge :status="$shop->workloadStatus()" icon="signal" />
            </div>
            <h1 class="break-words text-3xl font-extrabold tracking-tight sm:text-4xl">{{ $shop->name }}</h1>
            <p class="max-w-2xl whitespace-pre-line text-sm leading-relaxed text-slate-600 dark:text-slate-400">{{ $shop->getAttribute('description') ?: 'Choose a service below to customize your printing order.' }}</p>
            <div class="flex flex-wrap gap-x-6 gap-y-3 border-t border-slate-200 pt-4 text-sm text-slate-600 dark:border-slate-800 dark:text-slate-400">
                <span class="flex items-start gap-2"><flux:icon name="map-pin" class="size-4 shrink-0" /> {{ $shop->getAttribute('address') ?: 'Location not provided' }}</span>
                @if ($shop->getAttribute('contact'))
                    <span class="flex items-start gap-2"><flux:icon name="phone" class="size-4 shrink-0" /> {{ $shop->getAttribute('contact') }}</span>
                @endif
                @if ($shop->operating_hours)
                    <span class="flex items-start gap-2"><flux:icon name="clock" class="size-4 shrink-0" /> {{ $shop->operating_hours }}</span>
                @endif
                @if (auth()->check() && auth()->user()->isCustomer())
                    <a href="{{ route('messages.index', ['shop' => $shop->id]) }}" wire:navigate class="ml-auto inline-flex items-center gap-1.5 font-bold text-blue-700 hover:underline dark:text-blue-400">
                        <flux:icon name="chat-bubble-left-right" class="size-4" />
                        <span>Message Shop</span>
                    </a>
                @endif
            </div>
            @php
                $paymentChannels = $shop->activePaymentChannels();
            @endphp
            @if ($paymentChannels !== [])
                <div class="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <span class="text-xs font-bold text-slate-500 dark:text-slate-400">Accepted Payments:</span>
                    @foreach ($paymentChannels as $channel)
                        <span class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                            <flux:icon name="credit-card" class="size-3.5 text-blue-600 dark:text-blue-400" />
                            <span>{{ $channel['label'] }}</span>
                        </span>
                    @endforeach
                </div>
            @endif
        </section>
        <section wire:poll.30s.visible class="space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div><h2 class="text-xl font-extrabold">What would you like to print?</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Prices and availability below belong to {{ $shop->name }}.</p></div>
                @if ((! auth()->check() || auth()->user()->isCustomer()) && $shop->services->where('is_active', true)->whereIn('service_key', ['thesis_binding', 'document_printing'])->isNotEmpty())
                    <a href="{{ route('customer.shop.checkout', $shop->id) }}" data-theme-keep class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 text-sm font-bold text-white shadow-xs transition-colors hover:bg-slate-800 dark:bg-blue-600 dark:text-white dark:hover:bg-blue-500">
                        <flux:icon name="shopping-cart" class="size-4" />
                        Multi-Item Cart &amp; Checkout
                    </a>
                @endif
            </div>
            <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                @forelse ($shop->services->where('is_active', true)->whereIn('service_key', ['thesis_binding', 'document_printing', 'tarpaulin', 'rush_id_photo']) as $offering)
                    @php
                        $isThesis = $offering->service_key === 'thesis_binding';
                        $isTarpaulin = $offering->service_key === 'tarpaulin';
                        $isRushId = $offering->service_key === 'rush_id_photo';
                        $config = $isThesis ? $shop->thesisBindingConfig : ($isTarpaulin ? $tarpaulinConfig : ($isRushId ? $rushIdConfig : $documentConfig));
                        $tarpMinRate = $isTarpaulin ? collect($tarpaulinConfig ? $tarpaulinConfig->resolvedMaterials() : App\Models\TarpaulinConfig::defaultMaterials())->min('price_per_sqft') : null;
                        $rushIdMinRate = $isRushId ? collect($rushIdConfig ? $rushIdConfig->resolvedIdPackages() : App\Models\RushIdPhotoConfig::defaultIdPackages())->where('is_active', true)->min('price') : null;
                        $orderRoute = $isThesis ? 'customer.shop.order-thesis' : ($isTarpaulin ? 'customer.shop.order-tarpaulin' : ($isRushId ? 'customer.shop.order-rush-id' : 'customer.shop.order-document'));
                        $accentClasses = $isThesis
                            ? 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300'
                            : ($isTarpaulin
                                ? 'border-purple-200 bg-purple-50 text-purple-700 dark:border-purple-800 dark:bg-purple-950/60 dark:text-purple-300'
                                : ($isRushId
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                                    : 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300'));
                        $btnClasses = $isThesis
                            ? 'bg-indigo-600 hover:bg-indigo-700 dark:hover:bg-indigo-500'
                            : ($isTarpaulin
                                ? 'bg-purple-600 hover:bg-purple-700 dark:hover:bg-purple-500'
                                : ($isRushId
                                    ? 'bg-emerald-600 hover:bg-emerald-700 dark:hover:bg-emerald-500'
                                    : 'bg-blue-600 hover:bg-blue-700 dark:hover:bg-blue-500'));
                    @endphp
                    <article wire:key="offering-{{ $offering->id }}" class="flex flex-col gap-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex size-12 items-center justify-center rounded-2xl border {{ $accentClasses }}"><flux:icon :name="$isThesis ? 'book-open' : ($isTarpaulin ? 'photo' : ($isRushId ? 'camera' : 'document-text'))" class="size-6" /></span>
                            <x-service-status :offering="$offering" />
                        </div>
                        <div class="flex-1 space-y-2">
                            <h3 class="text-lg font-extrabold">{{ $isThesis ? 'Thesis binding' : ($isTarpaulin ? 'Tarpaulin printing' : ($isRushId ? 'Rush ID & Photo printing' : 'Document printing')) }}</h3>
                            <p class="text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ $isThesis ? 'Customize your binding, cover, foil and manuscript specifications.' : ($isTarpaulin ? 'Wide-format banners with roll-width validation, DPI check, eyelets, and dowels.' : ($isRushId ? '1x1, 2x2 & Passport gang-sheet ID packages, 2R–A4 photo prints, and live 300 DPI crop preview.' : 'Choose your paper, color mode, copies and finishing options.')) }}</p>
                            @if ($isTarpaulin && $tarpMinRate !== null)
                                <p class="pt-2 text-sm text-slate-500 dark:text-slate-400">From <strong class="text-lg tabular-nums text-slate-900 dark:text-slate-100">₱{{ number_format((float) $tarpMinRate, 2) }}</strong> / sq.ft.</p>
                            @elseif ($isRushId && $rushIdMinRate !== null)
                                <p class="pt-2 text-sm text-slate-500 dark:text-slate-400">ID sets from <strong class="text-lg tabular-nums text-slate-900 dark:text-slate-100">₱{{ number_format((float) $rushIdMinRate, 2) }}</strong> / set</p>
                            @elseif ($config)
                                <p class="pt-2 text-sm text-slate-500 dark:text-slate-400">{{ $isThesis ? 'Hardbound from' : 'A4 black & white from' }} <strong class="text-lg tabular-nums text-slate-900 dark:text-slate-100">₱{{ number_format((float) ($isThesis ? $config->hardbound_base_price : $config->getAttribute('page_price_bw_a4')), 2) }}</strong> {{ $isThesis ? '/ book' : '/ page' }}</p>
                            @endif
                        </div>
                        @if ($offering->isPaused())
                            <div class="rounded-2xl border border-slate-200 bg-slate-100 p-4 text-sm dark:border-slate-700 dark:bg-slate-800">
                                <p class="font-bold">Temporarily unavailable</p>
                                <p class="mt-1 break-words text-slate-600 dark:text-slate-400">{{ $offering->getAttribute('pause_reason') }}</p>
                                <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Scheduled to resume {{ $offering->getAttribute('paused_until')->format('M j, Y · g:i A') }} ({{ config('app.timezone') }}).</p>
                            </div>
                        @elseif (! auth()->check() || auth()->user()->isCustomer())
                            <a href="{{ route($orderRoute, $shop->id) }}" data-theme-keep class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-bold text-white transition-colors {{ $btnClasses }}">Configure order <flux:icon name="arrow-right" class="size-4" /></a>
                        @else
                            <p class="text-sm text-slate-500 dark:text-slate-400">Orders are placed using a customer account.</p>
                        @endif
                    </article>
                @empty
                    <p class="rounded-3xl border border-dashed border-slate-300 p-8 text-sm text-slate-500 md:col-span-2 lg:col-span-3 dark:border-slate-700">This shop is still preparing its online services. Contact the shop for assistance.</p>
                @endforelse
            </div>

            @if ($customProducts->isNotEmpty())
                <div class="space-y-4 pt-4">
                    <div>
                        <h2 class="text-xl font-extrabold">Custom Print Products &amp; Merch</h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Configurable products built with real-time pricing and shop inventory links.</p>
                    </div>
                    <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($customProducts as $cp)
                            <article wire:key="shop-cp-{{ $cp->id }}" class="flex flex-col gap-4 rounded-3xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="flex size-10 items-center justify-center rounded-xl border border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                                        <flux:icon name="squares-plus" class="size-5" />
                                    </span>
                                    <span class="pq-badge-neutral text-[10px]">{{ $cp->category }}</span>
                                </div>
                                <div class="flex-1 space-y-1.5">
                                    <h3 class="text-base font-extrabold text-slate-900 dark:text-white">{{ $cp->name }}</h3>
                                    @if ($cp->description)
                                        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400 line-clamp-2">{{ $cp->description }}</p>
                                    @endif
                                    <p class="pt-1 text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                                        From <strong class="text-base text-slate-900 dark:text-slate-100">₱{{ number_format($cp->startingPrice(), 2) }}</strong> / {{ $cp->unit_label }}
                                    </p>
                                </div>
                                @if (! auth()->check() || auth()->user()->isCustomer())
                                    <a href="{{ route('customer.shop.order-product', ['shop' => $shop->id, 'product' => $cp->id]) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-violet-600 hover:bg-violet-700 px-4 text-xs font-bold text-white transition-colors">
                                        Customize &amp; Order <flux:icon name="arrow-right" class="size-4" />
                                    </a>
                                @endif
                            </article>
                        @endforeach
                    </div>
                </div>
            @endif
            <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">Final prices depend on your specifications. Workload reflects active jobs recorded in PressQueue, not an estimated completion time. Busy and at-capacity services may still accept orders unless paused.</p>
        </section>
    </main>
</div>
