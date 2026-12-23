<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-slate-100 dark:bg-[#0b1120] font-sans antialiased text-slate-900 dark:text-slate-100 selection:bg-blue-600 selection:text-white">
        @php
            $sidebarUser = auth()->user();
            $sidebarHome = \App\Support\Navigation::workspaceHome($sidebarUser);
            $sidebarRole = \App\Support\Navigation::roleLabel($sidebarUser);
            $sidebarGroups = $sidebarUser ? \App\Support\Navigation::sidebarGroups($sidebarUser) : [];
        @endphp

        <flux:sidebar sticky collapsible="mobile" class="border-e border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <flux:sidebar.header>
                <div class="flex min-w-0 items-center gap-2.5">
                    <x-app-logo :sidebar="true" href="{{ $sidebarHome['url'] }}" wire:navigate />
                </div>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @if ($sidebarUser)
                <div class="px-2 pb-1">
                    <span class="pq-badge-brand w-full justify-center text-[11px]">{{ $sidebarRole }}</span>
                </div>
            @endif

            <flux:sidebar.nav>
                @foreach ($sidebarGroups as $group)
                    <flux:sidebar.group :heading="$group['heading']" class="grid">
                        @foreach ($group['items'] as $navItem)
                            <flux:sidebar.item
                                :icon="$navItem['icon']"
                                :href="$navItem['href']"
                                :current="$navItem['current']"
                                :badge="$navItem['badge']"
                                badge:color="blue"
                                wire:navigate
                            >
                                {{ $navItem['label'] }}
                            </flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endforeach
            </flux:sidebar.nav>
        </flux:sidebar>

        <!-- Mobile Top Bar -->
        <flux:header class="lg:hidden border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <a href="{{ $sidebarHome['url'] }}" wire:navigate class="ml-2 flex items-center gap-2 font-extrabold tracking-tight text-slate-900 dark:text-white">
                <x-app-logo-icon class="size-5" />
                <span class="text-sm">{{ config('app.name', 'PressQueue') }}</span>
            </a>

            <flux:spacer />

            <x-theme-toggle class="mr-2" />

            @if ($sidebarUser)
                <flux:dropdown position="top" align="end">
                    <flux:profile
                        :initials="$sidebarUser->initials()"
                        icon-trailing="chevron-down"
                    />

                    <flux:menu>
                        <flux:menu.radio.group>
                            <div class="p-0 text-sm font-normal">
                                <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                    <flux:avatar
                                        :name="$sidebarUser->name"
                                        :initials="$sidebarUser->initials()"
                                    />

                                    <div class="grid flex-1 text-start text-sm leading-tight">
                                        <flux:heading class="truncate">{{ $sidebarUser->name }}</flux:heading>
                                        <flux:text class="truncate">{{ $sidebarUser->email }}</flux:text>
                                    </div>
                                </div>
                            </div>
                        </flux:menu.radio.group>

                        <flux:menu.separator />

                        <flux:menu.radio.group>
                            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                                {{ __('Settings') }}
                            </flux:menu.item>
                        </flux:menu.radio.group>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item
                                as="button"
                                type="submit"
                                icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer"
                                data-test="logout-button"
                            >
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            @endif
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
