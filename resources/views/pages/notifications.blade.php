<?php

use App\Support\Navigation;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Notifications')] class extends Component {
    #[Url]
    public string $filter = 'all';

    public function rendering(mixed $view): void
    {
        $view->layout('layouts.app');
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['all', 'unread'], true) ? $filter : 'all';
    }

    public function markAsRead(string $notificationId): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $notification = $user->notifications()->whereKey($notificationId)->first();
        if ($notification instanceof DatabaseNotification) {
            $notification->markAsRead();
        }
    }

    public function markAllRead(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $user->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('toast', message: 'All notifications marked as read.');
    }
}; ?>

@php
    $user = auth()->user();
    $backTarget = Navigation::backTarget($user, 'notifications.index');
    $unreadCount = $user ? $user->unreadNotifications()->count() : 0;
    $notifications = $user
        ? ($this->filter === 'unread'
            ? $user->unreadNotifications()->latest()->limit(50)->get()
            : $user->notifications()->latest()->limit(50)->get())
        : collect();
@endphp

<div class="min-h-screen bg-slate-100 dark:bg-[#0b1120] text-slate-900 dark:text-slate-100 pb-12">
    <x-workspace-header
        title="Notifications"
        subtitle="Order updates, payment alerts, and operational notices"
        :back-url="$backTarget['url'] ?? null"
        :back-label="$backTarget['label'] ?? 'Back'"
        icon="bell"
    >
        @if ($unreadCount > 0)
            <button
                type="button"
                wire:click="markAllRead"
                class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-3.5 text-xs font-bold text-blue-700 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300 dark:hover:bg-blue-900/60 transition-colors cursor-pointer"
            >
                <flux:icon name="check" class="size-4" />
                <span>Mark all read</span>
            </button>
        @endif
        <x-user-header-controls :user="$user" />
    </x-workspace-header>

    <main class="mx-auto w-full max-w-4xl px-4 sm:px-6 pt-6 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-extrabold tracking-tight">Activity Feed</h2>
                <p class="text-xs text-slate-600 dark:text-slate-400">
                    {{ $unreadCount > 0 ? "{$unreadCount} unread notification".($unreadCount === 1 ? '' : 's') : 'You are all caught up.' }}
                </p>
            </div>

            <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white p-1 dark:border-slate-800 dark:bg-slate-900">
                <button
                    type="button"
                    wire:click="setFilter('all')"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer {{ $this->filter === 'all' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' }}"
                >
                    All
                </button>
                <button
                    type="button"
                    wire:click="setFilter('unread')"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-bold transition-colors cursor-pointer flex items-center gap-1.5 {{ $this->filter === 'unread' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' }}"
                >
                    <span>Unread</span>
                    @if ($unreadCount > 0)
                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-black tabular-nums {{ $this->filter === 'unread' ? 'bg-white text-blue-700' : 'bg-blue-600 text-white' }}">
                            {{ $unreadCount }}
                        </span>
                    @endif
                </button>
            </div>
        </div>

        <div class="space-y-3">
            @forelse ($notifications as $notification)
                @php
                    $data = is_array($notification->data) ? $notification->data : [];
                    $isUnread = $notification->read_at === null;
                @endphp
                <article
                    wire:key="notification-row-{{ $notification->id }}"
                    class="pq-card p-5 transition-colors {{ $isUnread ? '!border-blue-300 dark:!border-blue-700 bg-blue-50/40 dark:bg-blue-950/25' : '' }}"
                >
                    <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($isUnread)
                                    <span class="size-2 rounded-full bg-blue-600 shrink-0" aria-hidden="true"></span>
                                @endif
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white">
                                    {{ $data['title'] ?? 'System Notification' }}
                                </h3>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                    {{ $notification->created_at?->diffForHumans() }}
                                </span>
                            </div>
                            <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                {{ $data['message'] ?? '' }}
                            </p>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if (! empty($data['action_url']))
                                <a
                                    href="{{ $data['action_url'] }}"
                                    class="inline-flex min-h-9 items-center gap-1 rounded-xl bg-blue-600 px-3 text-xs font-bold text-white hover:bg-blue-700 transition-colors"
                                >
                                    <span>Open</span>
                                    <flux:icon name="arrow-right" class="size-3.5" />
                                </a>
                            @endif
                            @if ($isUnread)
                                <button
                                    type="button"
                                    wire:click="markAsRead('{{ $notification->id }}')"
                                    class="inline-flex min-h-9 items-center rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 hover:border-blue-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 cursor-pointer transition-colors"
                                >
                                    Mark read
                                </button>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="pq-card p-12 text-center border-dashed space-y-3">
                    <flux:icon name="bell-slash" class="size-10 mx-auto text-slate-400 dark:text-slate-600" />
                    <p class="text-sm font-bold text-slate-800 dark:text-slate-200">
                        {{ $this->filter === 'unread' ? 'No unread notifications' : 'No notifications yet' }}
                    </p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Order status updates, payment verifications, prepress alerts, and inventory notices appear here automatically.
                    </p>
                </div>
            @endforelse
        </div>
    </main>
</div>
