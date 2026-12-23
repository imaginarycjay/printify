<?php

use App\Models\Order;
use App\Models\PrintShop;
use App\Models\ShopMessage;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Messages')] class extends Component {
    #[Url(as: 'shop')]
    public ?int $selected_shop_id = null;

    #[Url(as: 'customer')]
    public ?int $selected_customer_id = null;

    #[Url(as: 'order')]
    public ?int $selected_order_id = null;

    public string $body = '';

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        if ($user->hasRole(User::ROLE_ADMIN)) {
            abort(403, 'Platform administrators do not access private shop-customer messages.');
        }

        if ($user->isOwner() || $user->isStaff()) {
            $shop = $user->operationalShop();
            abort_unless($shop instanceof PrintShop, 403);
            $this->selected_shop_id = $shop->id;

            if ($this->selected_customer_id !== null) {
                $this->markThreadRead($shop->id, $this->selected_customer_id, $user);
            }
        } elseif ($user->isCustomer()) {
            $this->selected_customer_id = $user->id;
            if ($this->selected_shop_id !== null) {
                $shop = PrintShop::publiclyListed()->find($this->selected_shop_id);
                if ($shop instanceof PrintShop) {
                    $this->markThreadRead($shop->id, $user->id, $user);
                } else {
                    $this->selected_shop_id = null;
                }
            }
        }
    }

    public function selectShop(int $shopId): void
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->isCustomer()) {
            return;
        }

        $shop = PrintShop::publiclyListed()->findOrFail($shopId);
        $this->selected_shop_id = $shop->id;
        $this->selected_customer_id = $user->id;
        $this->selected_order_id = null;
        $this->markThreadRead($shop->id, $user->id, $user);
    }

    public function selectCustomer(int $customerId): void
    {
        $user = auth()->user();
        if (! $user instanceof User || (! $user->isOwner() && ! $user->isStaff())) {
            return;
        }

        $shop = $user->operationalShop();
        abort_unless($shop instanceof PrintShop, 403);

        $isKnownCustomer = ShopMessage::query()
            ->where('print_shop_id', $shop->id)
            ->where('customer_id', $customerId)
            ->exists()
            || Order::query()
                ->where('print_shop_id', $shop->id)
                ->where('customer_id', $customerId)
                ->exists();

        abort_unless($isKnownCustomer, 403);

        $this->selected_shop_id = $shop->id;
        $this->selected_customer_id = $customerId;
        $this->selected_order_id = null;
        $this->markThreadRead($shop->id, $customerId, $user);
    }

    public function sendMessage(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $validated = $this->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'selected_order_id' => ['nullable', 'integer'],
        ]);

        if ($user->isCustomer()) {
            abort_unless($this->selected_shop_id !== null, 422, 'Select a print shop first.');
            $shop = PrintShop::publiclyListed()->findOrFail($this->selected_shop_id);
            $customerId = $user->id;
        } elseif ($user->isOwner() || $user->isStaff()) {
            $shop = $user->operationalShop();
            abort_unless($shop instanceof PrintShop && $this->selected_customer_id !== null, 403);
            $customerId = $this->selected_customer_id;

            $isKnownCustomer = ShopMessage::query()
                ->where('print_shop_id', $shop->id)
                ->where('customer_id', $customerId)
                ->exists()
                || Order::query()
                    ->where('print_shop_id', $shop->id)
                    ->where('customer_id', $customerId)
                    ->exists();
            abort_unless($isKnownCustomer, 403);
        } else {
            abort(403);
        }

        $orderId = null;
        if ($this->selected_order_id !== null) {
            $order = Order::query()
                ->whereKey($this->selected_order_id)
                ->where('print_shop_id', $shop->id)
                ->where('customer_id', $customerId)
                ->first();
            $orderId = $order?->id;
        }

        ShopMessage::create([
            'print_shop_id' => $shop->id,
            'customer_id' => $customerId,
            'order_id' => $orderId,
            'sender_id' => $user->id,
            'body' => trim((string) $validated['body']),
        ]);

        $this->body = '';
    }

    private function markThreadRead(int $shopId, int $customerId, User $viewer): void
    {
        $query = ShopMessage::query()
            ->forConversation($shopId, $customerId)
            ->whereNull('read_at');

        if ($viewer->isCustomer()) {
            $query->where('sender_id', '!=', $viewer->id);
        } else {
            $query->whereColumn('sender_id', 'customer_id');
        }

        $query->update(['read_at' => now()]);
    }
}; ?>

@php
    /** @var User $user */
    $user = auth()->user();
    $backTarget = Navigation::backTarget($user, 'messages.index');
    $isCustomer = $user->isCustomer();
    $operationalShop = $user->operationalShop();

    /** @var Collection<int, array{id: int, label: string, subtitle: string, unread: int, last_at: string|null}> $threads */
    $threads = collect();
    $approvedShops = collect();
    $contextOrders = collect();
    $activeMessages = collect();
    $activeThreadTitle = null;
    $activeThreadSubtitle = null;

    if ($isCustomer) {
        $approvedShops = PrintShop::publiclyListed()->orderBy('name')->get(['id', 'name', 'address']);
        $messagedShopIds = ShopMessage::query()
            ->where('customer_id', $user->id)
            ->pluck('print_shop_id')
            ->merge(Order::query()->where('customer_id', $user->id)->pluck('print_shop_id'))
            ->unique()
            ->values();

        $threadShops = PrintShop::query()
            ->whereIn('id', $messagedShopIds)
            ->orderBy('name')
            ->get();

        foreach ($threadShops as $shop) {
            $latest = ShopMessage::forConversation($shop->id, $user->id)->latest()->first();
            $unread = ShopMessage::forConversation($shop->id, $user->id)
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();

            $threads->push([
                'id' => $shop->id,
                'label' => $shop->name,
                'subtitle' => $latest ? Str::limit($latest->body, 48) : ($shop->address ?: 'Start a conversation'),
                'unread' => $unread,
                'last_at' => $latest?->created_at?->diffForHumans(),
            ]);
        }

        if ($this->selected_shop_id !== null) {
            $activeShop = PrintShop::publiclyListed()->find($this->selected_shop_id);
            if ($activeShop) {
                $activeThreadTitle = $activeShop->name;
                $activeThreadSubtitle = $activeShop->address ?: 'Approved Print Shop';
                $activeMessages = ShopMessage::forConversation($activeShop->id, $user->id)
                    ->with(['sender', 'order'])
                    ->orderBy('created_at')
                    ->get();
                $contextOrders = Order::query()
                    ->where('print_shop_id', $activeShop->id)
                    ->where('customer_id', $user->id)
                    ->latest()
                    ->limit(15)
                    ->get(['id', 'order_number', 'tracking_code']);
            }
        }
    } elseif ($operationalShop) {
        $customerIds = ShopMessage::query()
            ->where('print_shop_id', $operationalShop->id)
            ->pluck('customer_id')
            ->merge(Order::query()->where('print_shop_id', $operationalShop->id)->pluck('customer_id'))
            ->unique()
            ->values();

        $customers = User::query()->whereIn('id', $customerIds)->orderBy('name')->get();
        foreach ($customers as $customer) {
            $latest = ShopMessage::forConversation($operationalShop->id, $customer->id)->latest()->first();
            $unread = ShopMessage::forConversation($operationalShop->id, $customer->id)
                ->where('sender_id', $customer->id)
                ->whereNull('read_at')
                ->count();

            $threads->push([
                'id' => $customer->id,
                'label' => $customer->name,
                'subtitle' => $latest ? Str::limit($latest->body, 48) : $customer->email,
                'unread' => $unread,
                'last_at' => $latest?->created_at?->diffForHumans(),
            ]);
        }

        if ($this->selected_customer_id !== null) {
            $activeCustomer = User::query()->find($this->selected_customer_id);
            if ($activeCustomer) {
                $activeThreadTitle = $activeCustomer->name;
                $activeThreadSubtitle = $activeCustomer->email;
                $activeMessages = ShopMessage::forConversation($operationalShop->id, $activeCustomer->id)
                    ->with(['sender', 'order'])
                    ->orderBy('created_at')
                    ->get();
                $contextOrders = Order::query()
                    ->where('print_shop_id', $operationalShop->id)
                    ->where('customer_id', $activeCustomer->id)
                    ->latest()
                    ->limit(15)
                    ->get(['id', 'order_number', 'tracking_code']);
            }
        }
    }
@endphp

<div class="min-h-screen bg-slate-100 dark:bg-[#0b1120] text-slate-900 dark:text-slate-100 pb-10">
    <x-workspace-header
        title="Messages"
        :subtitle="$isCustomer ? 'Direct inquiries with approved print shops' : (($operationalShop?->name ?? 'Shop') . ' customer inbox')"
        :back-url="$backTarget['url'] ?? null"
        :back-label="$backTarget['label'] ?? 'Back'"
        icon="chat-bubble-left-right"
    >
        <x-user-header-controls :user="$user" />
    </x-workspace-header>

    <main class="mx-auto w-full max-w-6xl px-4 sm:px-6 pt-6" wire:poll.10s.visible>
        <div class="grid gap-5 lg:grid-cols-[320px_minmax(0,1fr)] items-start">
            <!-- Left Conversation List -->
            <aside class="pq-card overflow-hidden">
                <div class="p-4 border-b border-slate-200 dark:border-slate-800 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold">Conversations</h2>
                        <span class="pq-badge-neutral tabular-nums">{{ $threads->count() }}</span>
                    </div>

                    @if ($isCustomer && $approvedShops->isNotEmpty())
                        <div>
                            <label for="start-shop-chat" class="sr-only">Start conversation with a print shop</label>
                            <select
                                id="start-shop-chat"
                                wire:change="selectShop($event.target.value)"
                                class="w-full min-h-10 rounded-xl border border-slate-300 bg-slate-50 px-3 text-xs font-semibold text-slate-800 focus:border-blue-600 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                            >
                                <option value="">Start a new shop inquiry...</option>
                                @foreach ($approvedShops as $shopOption)
                                    <option value="{{ $shopOption->id }}" @selected($this->selected_shop_id === $shopOption->id)>
                                        {{ $shopOption->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="divide-y divide-slate-200 dark:divide-slate-800 max-h-[65vh] overflow-y-auto">
                    @forelse ($threads as $thread)
                        @php
                            $isSelected = $isCustomer
                                ? ($this->selected_shop_id === $thread['id'])
                                : ($this->selected_customer_id === $thread['id']);
                        @endphp
                        <button
                            type="button"
                            wire:key="thread-{{ $thread['id'] }}"
                            wire:click="{{ $isCustomer ? 'selectShop' : 'selectCustomer' }}({{ $thread['id'] }})"
                            class="w-full text-left p-4 transition-colors cursor-pointer {{ $isSelected ? 'bg-blue-50/80 dark:bg-blue-950/50' : 'hover:bg-slate-50 dark:hover:bg-slate-800/50' }}"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <p class="truncate text-xs font-bold {{ $isSelected ? 'text-blue-700 dark:text-blue-300' : 'text-slate-900 dark:text-white' }}">
                                    {{ $thread['label'] }}
                                </p>
                                @if ($thread['unread'] > 0)
                                    <span class="rounded-full bg-blue-600 px-1.5 py-0.5 text-[10px] font-black text-white tabular-nums shrink-0">
                                        {{ $thread['unread'] }}
                                    </span>
                                @elseif ($thread['last_at'])
                                    <span class="text-[10px] text-slate-500 shrink-0">{{ $thread['last_at'] }}</span>
                                @endif
                            </div>
                            <p class="mt-1 truncate text-[11px] text-slate-500 dark:text-slate-400">
                                {{ $thread['subtitle'] }}
                            </p>
                        </button>
                    @empty
                        <div class="p-6 text-center space-y-2">
                            <flux:icon name="chat-bubble-left-ellipsis" class="size-8 mx-auto text-slate-400" />
                            <p class="text-xs font-semibold text-slate-600 dark:text-slate-400">No conversations yet.</p>
                            @if ($isCustomer)
                                <p class="text-[11px] text-slate-500">Pick a shop above to ask about paper stock, binding specs, or turnaround.</p>
                            @endif
                        </div>
                    @endforelse
                </div>
            </aside>

            <!-- Right Active Thread Panel -->
            <section class="pq-card flex flex-col min-h-[65vh] overflow-hidden">
                @if ($activeThreadTitle)
                    <div class="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="text-sm font-extrabold truncate">{{ $activeThreadTitle }}</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400 truncate">{{ $activeThreadSubtitle }}</p>
                        </div>
                        @if ($isCustomer && $this->selected_shop_id)
                            <a
                                href="{{ route('shops.show', $this->selected_shop_id) }}"
                                wire:navigate
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 transition-colors"
                            >
                                <flux:icon name="building-storefront" class="size-3.5" />
                                <span>View Shop</span>
                            </a>
                        @endif
                    </div>

                    <div class="flex-1 p-5 space-y-3 overflow-y-auto max-h-[52vh] bg-slate-50/70 dark:bg-slate-950/40">
                        @forelse ($activeMessages as $msg)
                            @php
                                $isMine = $msg->sender_id === $user->id;
                            @endphp
                            <div wire:key="msg-{{ $msg->id }}" class="flex {{ $isMine ? 'justify-end' : 'justify-start' }}">
                                <div class="max-w-[82%] rounded-2xl px-4 py-2.5 text-xs shadow-xs {{ $isMine ? 'bg-blue-600 text-white' : 'bg-white border border-slate-200 text-slate-800 dark:bg-slate-900 dark:border-slate-700 dark:text-slate-100' }}">
                                    <div class="flex items-center justify-between gap-3 mb-1">
                                        <span class="font-bold {{ $isMine ? 'text-blue-100' : 'text-slate-600 dark:text-slate-400' }}">
                                            {{ $isMine ? 'You' : ($msg->sender?->name ?? 'Shop') }}
                                        </span>
                                        <span class="text-[10px] {{ $isMine ? 'text-blue-200' : 'text-slate-400' }} tabular-nums">
                                            {{ $msg->created_at?->format('M j, g:i A') }}
                                        </span>
                                    </div>
                                    @if ($msg->order)
                                        <div class="mb-1.5 inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[10px] font-mono font-bold {{ $isMine ? 'bg-blue-700/70 text-blue-100' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300' }}">
                                            Order {{ $msg->order->order_number }}
                                        </div>
                                    @endif
                                    <p class="whitespace-pre-line leading-relaxed">{{ $msg->body }}</p>
                                </div>
                            </div>
                        @empty
                            <div class="py-12 text-center text-xs text-slate-500 dark:text-slate-400">
                                No messages in this thread yet. Send a message below to start the conversation.
                            </div>
                        @endforelse
                    </div>

                    <form wire:submit="sendMessage" class="p-4 border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 space-y-3">
                        @if ($contextOrders->isNotEmpty())
                            <div class="flex items-center gap-2">
                                <label for="msg-order-ref" class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 shrink-0">Reference order:</label>
                                <select
                                    id="msg-order-ref"
                                    wire:model="selected_order_id"
                                    class="min-h-8 rounded-lg border border-slate-300 bg-slate-50 px-2.5 text-xs text-slate-800 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                                >
                                    <option value="">General inquiry (no specific order)</option>
                                    @foreach ($contextOrders as $ctxOrder)
                                        <option value="{{ $ctxOrder->id }}">
                                            {{ $ctxOrder->order_number }}{{ $ctxOrder->tracking_code ? ' (' . $ctxOrder->tracking_code . ')' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div class="flex items-end gap-2">
                            <textarea
                                wire:model="body"
                                rows="2"
                                required
                                maxlength="2000"
                                placeholder="Write a message about specifications, stock availability, or pickup..."
                                class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-900 placeholder-slate-400 focus:border-blue-600 focus:outline-none dark:border-slate-700 dark:bg-slate-950 dark:text-white"
                            ></textarea>
                            <button
                                type="submit"
                                class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-blue-600 px-4 text-xs font-bold text-white hover:bg-blue-700 transition-colors cursor-pointer shrink-0"
                            >
                                <flux:icon name="paper-airplane" class="size-4" />
                                <span>Send</span>
                            </button>
                        </div>
                        @error('body')
                            <p class="text-xs font-semibold text-rose-600 dark:text-rose-400">{{ $message }}</p>
                        @enderror
                    </form>
                @else
                    <div class="flex-1 flex flex-col items-center justify-center p-10 text-center space-y-3">
                        <flux:icon name="chat-bubble-left-right" class="size-12 text-slate-300 dark:text-slate-700" />
                        <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Select a conversation</h3>
                        <p class="max-w-sm text-xs text-slate-500 dark:text-slate-400">
                            {{ $isCustomer ? 'Choose an existing shop thread on the left or pick an approved print shop to ask a question.' : 'Choose a customer thread on the left to answer pre-order or production questions.' }}
                        </p>
                    </div>
                @endif
            </section>
        </div>
    </main>
</div>
