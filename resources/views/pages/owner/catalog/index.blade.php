<?php

use App\Models\CatalogProduct;
use App\Models\PrintShop;
use App\Services\CatalogProductTemplateService;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Product Catalog & Builder')] class extends Component
{
    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'category', except: 'all')]
    public string $category_filter = 'all';

    #[Url(as: 'status', except: 'all')]
    public string $status_filter = 'all';

    public bool $show_template_modal = false;

    public function getShopProperty(): ?PrintShop
    {
        return auth()->user()?->operationalShop();
    }

    public function openTemplateModal(): void
    {
        $this->show_template_modal = true;
    }

    public function closeTemplateModal(): void
    {
        $this->show_template_modal = false;
    }

    public function createFromTemplate(?string $templateKey = null): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $key = ($templateKey !== null && trim($templateKey) !== '') ? trim($templateKey) : null;
        $product = app(CatalogProductTemplateService::class)->instantiateForShop($shop, $key);

        $this->show_template_modal = false;
        $this->redirect(route('owner.catalog.edit', $product->id), navigate: true);
    }

    public function toggleProductActive(int $productId): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $product = CatalogProduct::where('print_shop_id', $shop->id)->findOrFail($productId);
        $product->update(['is_active' => ! $product->is_active]);

        Flux::toast(
            text: $product->is_active
                ? "{$product->name} is now visible on your storefront."
                : "{$product->name} has been hidden from customers.",
            heading: 'Visibility Updated',
            variant: 'success'
        );
    }

    public function duplicateProduct(int $productId): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $source = CatalogProduct::where('print_shop_id', $shop->id)
            ->with(['variants', 'optionGroups', 'addons', 'formFields', 'bomItems'])
            ->findOrFail($productId);

        $baseSlug = $source->slug.'-copy';
        $slug = $baseSlug;
        $n = 2;
        while (CatalogProduct::where('print_shop_id', $shop->id)->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$n}";
            $n++;
        }

        $copy = $source->replicate();
        $copy->name = $source->name.' (Copy)';
        $copy->slug = $slug;
        $copy->is_active = false;
        $copy->save();

        $variantMap = [];
        foreach ($source->variants as $variant) {
            $vCopy = $variant->replicate();
            $vCopy->catalog_product_id = $copy->id;
            $vCopy->save();
            $variantMap[$variant->id] = $vCopy->id;
        }
        foreach ($source->optionGroups as $group) {
            $gCopy = $group->replicate();
            $gCopy->catalog_product_id = $copy->id;
            $gCopy->save();
        }
        foreach ($source->addons as $addon) {
            $aCopy = $addon->replicate();
            $aCopy->catalog_product_id = $copy->id;
            $aCopy->save();
        }
        foreach ($source->formFields as $field) {
            $fCopy = $field->replicate();
            $fCopy->catalog_product_id = $copy->id;
            $fCopy->save();
        }
        foreach ($source->bomItems as $bom) {
            $bCopy = $bom->replicate();
            $bCopy->catalog_product_id = $copy->id;
            $bCopy->catalog_product_variant_id = $bom->catalog_product_variant_id !== null
                ? ($variantMap[$bom->catalog_product_variant_id] ?? null)
                : null;
            $bCopy->save();
        }

        Flux::toast(text: "Duplicated {$source->name} as draft.", heading: 'Product Duplicated', variant: 'success');
    }

    public function deleteProduct(int $productId): void
    {
        $shop = $this->shop;
        if (! $shop) {
            return;
        }

        $product = CatalogProduct::where('print_shop_id', $shop->id)->findOrFail($productId);
        $name = $product->name;
        $product->delete();

        Flux::toast(text: "{$name} removed from your catalog.", heading: 'Product Deleted', variant: 'warning');
    }
}; ?>

<div class="pq-page flex flex-col justify-between">
    @php
        $user = auth()->user();
        $shop = $this->shop;
        abort_unless($shop, 403);

        $allProducts = CatalogProduct::where('print_shop_id', $shop->id)
            ->with(['variants'])
            ->withCount(['optionGroups', 'addons', 'bomItems'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $categories = $allProducts->pluck('category')->filter()->unique()->sort()->values();
        $readyCount = $allProducts->filter(fn (CatalogProduct $p) => $p->isReadyForSale())->count();
        $needsSetupCount = $allProducts->filter(fn (CatalogProduct $p) => $p->variants->where('is_active', true)->isEmpty())->count();
        $bomLinkedCount = $allProducts->filter(fn (CatalogProduct $p) => (int) $p->bom_items_count > 0)->count();

        $filteredProducts = $allProducts->filter(function (CatalogProduct $p): bool {
            if ($this->category_filter !== 'all' && $p->category !== $this->category_filter) {
                return false;
            }
            if ($this->status_filter === 'ready' && ! $p->isReadyForSale()) {
                return false;
            }
            if ($this->status_filter === 'setup_required' && $p->variants->where('is_active', true)->isNotEmpty()) {
                return false;
            }
            if ($this->status_filter === 'inactive' && $p->is_active) {
                return false;
            }
            if (trim($this->search) !== '') {
                $needle = strtolower(trim($this->search));

                return str_contains(strtolower($p->name), $needle)
                    || str_contains(strtolower($p->category), $needle)
                    || str_contains(strtolower((string) $p->description), $needle);
            }

            return true;
        });

        $templates = CatalogProductTemplateService::templates();
    @endphp

    <x-workspace-header
        title="Product Catalog & Builder"
        :subtitle="$shop->name.' · Custom Print Products, Starter Templates & Composite BOM Recipes'"
        badge="Catalog"
        icon="squares-plus"
        icon-classes="border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300"
        :back-url="route('owner.dashboard')"
        back-label="App Launcher"
        :full-width="true"
    >
        <a
            href="{{ route('owner.tarpaulin') }}"
            wire:navigate
            class="hidden md:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 transition-colors"
        >
            <flux:icon name="photo" class="size-4 text-purple-600 dark:text-purple-400" />
            <span>Tarpaulin Module</span>
        </a>
        <a
            href="{{ route('owner.rush-id-photo') }}"
            wire:navigate
            class="hidden md:inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300 dark:hover:border-blue-400 transition-colors"
        >
            <flux:icon name="camera" class="size-4 text-emerald-600 dark:text-emerald-400" />
            <span>Rush ID &amp; Photo</span>
        </a>
        <button
            type="button"
            wire:click="openTemplateModal"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 px-4 text-xs font-bold text-white shadow-xs transition-colors cursor-pointer"
        >
            <flux:icon name="plus" class="size-4" />
            <span>New Product</span>
        </button>
        <x-user-header-controls :user="$user" profile-subtitle="Owner" />
    </x-workspace-header>

    <main class="w-full max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6 flex-1">
        <!-- KPI Cards -->
        <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="pq-card p-5 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Published Products</p>
                    <p class="mt-1 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ $readyCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-success flex items-center justify-center">
                    <flux:icon name="check-circle" class="size-5" />
                </span>
            </div>
            <div class="pq-card p-5 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider {{ $needsSetupCount > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400' }}">Setup Required</p>
                    <p class="mt-1 text-2xl font-black tabular-nums {{ $needsSetupCount > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $needsSetupCount }}</p>
                </div>
                <span class="size-10 rounded-xl {{ $needsSetupCount > 0 ? 'pq-badge-warning' : 'pq-badge-neutral' }} flex items-center justify-center">
                    <flux:icon name="wrench-screwdriver" class="size-5" />
                </span>
            </div>
            <div class="pq-card p-5 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">BOM-Linked Products</p>
                    <p class="mt-1 text-2xl font-black text-blue-700 dark:text-blue-400 tabular-nums">{{ $bomLinkedCount }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-brand flex items-center justify-center">
                    <flux:icon name="cube" class="size-5" />
                </span>
            </div>
            <div class="pq-card p-5 flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Categories</p>
                    <p class="mt-1 text-2xl font-black text-slate-900 dark:text-white tabular-nums">{{ $categories->count() }}</p>
                </div>
                <span class="size-10 rounded-xl pq-badge-info flex items-center justify-center">
                    <flux:icon name="tag" class="size-5" />
                </span>
            </div>
        </section>

        <!-- Search & Filters -->
        <section class="pq-card p-4 flex flex-col gap-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="relative w-full sm:w-80">
                    <flux:icon name="magnifying-glass" class="size-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                    <input
                        wire:model.live.debounce.200ms="search"
                        type="search"
                        placeholder="Search products or categories..."
                        class="w-full min-h-10 rounded-xl border border-slate-300 bg-white pl-10 pr-3.5 text-xs text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select
                        wire:model.live="category_filter"
                        aria-label="Filter by category"
                        class="min-h-10 rounded-xl border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200"
                    >
                        <option value="all">All Categories</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>

                    @foreach (['all' => 'All', 'ready' => 'Ready', 'setup_required' => 'Setup Required', 'inactive' => 'Hidden'] as $sKey => $sLabel)
                        <button
                            type="button"
                            wire:click="$set('status_filter', '{{ $sKey }}')"
                            class="min-h-9 px-3 rounded-xl text-xs font-bold border transition-colors cursor-pointer {{ $status_filter === $sKey ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-blue-500 dark:border-slate-800 dark:bg-slate-950 dark:text-slate-300' }}"
                        >
                            {{ $sLabel }}
                        </button>
                    @endforeach
                </div>
            </div>
        </section>

        <!-- Product Catalog Table -->
        <section class="pq-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:bg-slate-950/70 dark:text-slate-400">
                        <tr>
                            <th class="p-4">Product</th>
                            <th class="p-4">Category</th>
                            <th class="p-4">Pricing Mode</th>
                            <th class="p-4">Variants &amp; Start</th>
                            <th class="p-4">BOM Links</th>
                            <th class="p-4">Status</th>
                            <th class="p-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse ($filteredProducts as $product)
                            @php
                                $activeVariantsCount = $product->variants->where('is_active', true)->count();
                                $needsSetup = $activeVariantsCount === 0;
                            @endphp
                            <tr wire:key="catalog-row-{{ $product->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-900/70 transition-colors">
                                <td class="p-4">
                                    <div class="font-extrabold text-slate-900 dark:text-white">{{ $product->name }}</div>
                                    @if ($product->template_key)
                                        <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">Template: {{ $product->template_key }}</span>
                                    @endif
                                </td>
                                <td class="p-4 text-slate-600 dark:text-slate-300 font-medium">{{ $product->category }}</td>
                                <td class="p-4">
                                    <span class="pq-badge-info text-[10px]">{{ $product->pricingModeLabel() }}</span>
                                </td>
                                <td class="p-4 tabular-nums">
                                    @if ($needsSetup)
                                        <span class="pq-badge-warning text-[10px]">Setup Required</span>
                                    @else
                                        <div class="font-bold text-slate-900 dark:text-white">{{ $activeVariantsCount }} {{ Str::plural('variant', $activeVariantsCount) }}</div>
                                        <div class="text-[10px] text-slate-500 dark:text-slate-400">From ₱{{ number_format($product->startingPrice(), 2) }} / {{ $product->unit_label }}</div>
                                    @endif
                                </td>
                                <td class="p-4 tabular-nums">
                                    @if ((int) $product->bom_items_count > 0)
                                        <span class="pq-badge-brand text-[10px]">{{ (int) $product->bom_items_count }} {{ Str::plural('material', (int) $product->bom_items_count) }}</span>
                                    @else
                                        <span class="text-slate-400">No BOM linked</span>
                                    @endif
                                </td>
                                <td class="p-4">
                                    <button
                                        type="button"
                                        wire:click="toggleProductActive({{ $product->id }})"
                                        class="px-2.5 py-1 rounded-full text-[10px] font-bold border cursor-pointer transition-colors {{ $product->is_active ? 'pq-badge-success' : 'pq-badge-neutral' }}"
                                    >
                                        {{ $product->is_active ? 'Active' : 'Hidden' }}
                                    </button>
                                </td>
                                <td class="p-4 text-right whitespace-nowrap space-x-1.5">
                                    <a
                                        href="{{ route('owner.catalog.edit', $product->id) }}"
                                        wire:navigate
                                        class="inline-flex items-center gap-1 rounded-lg bg-blue-600 hover:bg-blue-700 px-3 py-1.5 text-[11px] font-bold text-white transition-colors"
                                    >
                                        <flux:icon name="pencil-square" class="size-3.5" />
                                        <span>Edit</span>
                                    </a>
                                    <button
                                        type="button"
                                        wire:click="duplicateProduct({{ $product->id }})"
                                        class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-700 hover:border-blue-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-300 cursor-pointer"
                                        title="Duplicate product"
                                    >
                                        Copy
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="deleteProduct({{ $product->id }})"
                                        wire:confirm="Delete {{ $product->name }}? Existing orders remain preserved."
                                        class="inline-flex items-center rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] font-bold text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300 cursor-pointer"
                                        title="Delete product"
                                    >
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-12 text-center space-y-3">
                                    <flux:icon name="squares-plus" class="mx-auto size-10 text-slate-400" />
                                    <div class="space-y-1">
                                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">No custom products yet</h3>
                                        <p class="text-xs text-slate-500 dark:text-slate-400">Launch a ready-made Philippine print shop template or start from a blank product.</p>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="openTemplateModal"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 px-4 py-2 text-xs font-bold text-white cursor-pointer"
                                    >
                                        <flux:icon name="plus" class="size-4" />
                                        <span>Create from Starter Template</span>
                                    </button>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Note on Dedicated Print-Physics Engines -->
        <section class="rounded-2xl border border-blue-200 bg-blue-50/70 p-4 dark:border-blue-900/60 dark:bg-blue-950/30 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div class="space-y-0.5">
                <p class="font-extrabold text-slate-900 dark:text-white">Looking for PDF Preflight, Thesis Binding, or Wide-Format Tarpaulin?</p>
                <p class="text-slate-600 dark:text-slate-400">Those flagship print engines run in dedicated modules for duplex sheet math, spine width calculation, image DPI validation, and roll-width BOQ.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('owner.document-printing') }}" wire:navigate class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white font-bold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Document Printing</a>
                <a href="{{ route('owner.thesis-binding') }}" wire:navigate class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white font-bold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Thesis Binding</a>
                <a href="{{ route('owner.tarpaulin') }}" wire:navigate class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white font-bold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Tarpaulin Printing</a>
                <a href="{{ route('owner.rush-id-photo') }}" wire:navigate class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white font-bold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Rush ID &amp; Photo</a>
            </div>
        </section>
    </main>

    <!-- Starter Template Picker Modal -->
    @if ($show_template_modal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
            <div class="w-full max-w-4xl max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 pb-4 dark:border-slate-800">
                    <div>
                        <h3 class="text-lg font-extrabold text-slate-900 dark:text-white">Create New Catalog Product</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Pick one of 10 pre-configured Philippine print shop templates or start blank.</p>
                    </div>
                    <button type="button" wire:click="closeTemplateModal" aria-label="Close modal" class="size-9 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-center text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 cursor-pointer">
                        <flux:icon name="x-mark" class="size-4" />
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                    <button
                        type="button"
                        wire:click="createFromTemplate(null)"
                        class="flex flex-col items-start gap-2 rounded-2xl border-2 border-dashed border-blue-300 bg-blue-50/50 p-4 text-left hover:border-blue-600 hover:bg-blue-50 dark:border-blue-800 dark:bg-blue-950/30 transition-colors cursor-pointer"
                    >
                        <span class="flex size-10 items-center justify-center rounded-xl bg-blue-600 text-white">
                            <flux:icon name="plus" class="size-5" />
                        </span>
                        <div class="space-y-1">
                            <h4 class="text-xs font-extrabold text-blue-800 dark:text-blue-300">Blank Custom Product</h4>
                            <p class="text-[11px] text-slate-600 dark:text-slate-400">Start fresh for keychains, button pins, tote bags, calendars, or any custom service.</p>
                        </div>
                    </button>

                    @foreach ($templates as $tpl)
                        <button
                            type="button"
                            wire:key="tpl-{{ $tpl['key'] }}"
                            wire:click="createFromTemplate('{{ $tpl['key'] }}')"
                            class="pq-card flex flex-col items-start justify-between gap-2 p-4 text-left hover:border-blue-600 dark:hover:border-blue-400 transition-colors cursor-pointer"
                        >
                            <div class="flex w-full items-center justify-between gap-2">
                                <span class="flex size-9 items-center justify-center rounded-xl border border-violet-200 bg-violet-50 text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                                    <flux:icon :name="$tpl['icon']" class="size-4" />
                                </span>
                                <span class="pq-badge-neutral text-[10px]">{{ $tpl['category'] }}</span>
                            </div>
                            <div class="space-y-1">
                                <h4 class="text-xs font-extrabold text-slate-900 dark:text-white">{{ $tpl['name'] }}</h4>
                                <p class="text-[11px] text-slate-600 dark:text-slate-400 line-clamp-2">{{ $tpl['description'] }}</p>
                            </div>
                            <span class="text-[10px] font-bold text-blue-700 dark:text-blue-400 tabular-nums">
                                {{ count($tpl['variants']) }} variants &bull; {{ match ($tpl['pricing_mode']) { 'area_formula' => 'W x H Area', 'tiered' => 'Bulk Tiers', default => 'Fixed' } }}
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
