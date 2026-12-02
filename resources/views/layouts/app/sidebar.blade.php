<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200/80 bg-zinc-50/90 backdrop-blur-xl dark:border-zinc-800 dark:bg-zinc-950/90">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @php($counts = app(\App\Services\ReadingCounts::class)->for(auth()->id()))
            <flux:sidebar.nav>
                <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>Tableau de bord</flux:sidebar.item>

                <flux:sidebar.group heading="Lecture" class="grid">
                    <flux:sidebar.item icon="sun" :href="route('articles.today')" :current="request()->routeIs('articles.today')" :badge="$counts['today'] ?: null" wire:navigate>Pertinents du jour</flux:sidebar.item>
                    <flux:sidebar.item icon="inbox-stack" :href="route('articles.interesting')" :current="request()->routeIs('articles.interesting')" :badge="$counts['to_sort'] ?: null" wire:navigate>À trier</flux:sidebar.item>
                    <flux:sidebar.item icon="bookmark" :href="route('articles.later')" :current="request()->routeIs('articles.later')" :badge="$counts['later'] ?: null" wire:navigate>À lire plus tard</flux:sidebar.item>
                    <flux:sidebar.item icon="book-open" :href="route('articles.library')" :current="request()->routeIs('articles.library')" :badge="$counts['library'] ?: null" wire:navigate>Ma bibliothèque</flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group heading="Explorer" class="grid">
                    <flux:sidebar.item icon="newspaper" :href="route('articles.all')" :current="request()->routeIs('articles.all')" wire:navigate>Tous les articles</flux:sidebar.item>
                    <flux:sidebar.item icon="archive-box-x-mark" :href="route('articles.irrelevant')" :current="request()->routeIs('articles.irrelevant')" wire:navigate>Écartés par l’IA</flux:sidebar.item>
                    <flux:sidebar.item icon="chart-bar" :href="route('statistics')" :current="request()->routeIs('statistics')" wire:navigate>Statistiques</flux:sidebar.item>
                </flux:sidebar.group>

                <flux:sidebar.group heading="Pilotage" class="grid">
                    <flux:sidebar.item icon="arrow-path" :href="route('history')" :current="request()->routeIs('history')" wire:navigate>Collectes</flux:sidebar.item>
                    @can('manage-watch')
                        <flux:sidebar.item icon="rss" :href="route('sources')" :current="request()->routeIs('sources')" wire:navigate>Sources RSS</flux:sidebar.item>
                        <flux:sidebar.item icon="adjustments-horizontal" :href="route('watch.settings')" :current="request()->routeIs('watch.settings')" wire:navigate>Paramètres de veille</flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />



            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="sticky top-0 z-20 border-b border-zinc-200/70 bg-white/75 backdrop-blur-xl backdrop-saturate-150 lg:hidden dark:border-zinc-800/70 dark:bg-zinc-950/75">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-3" inset="left" aria-label="Ouvrir le menu" />

            <x-app-logo href="{{ route('dashboard') }}" wire:navigate class="ms-2" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog-6-tooth" wire:navigate>
                            Mon compte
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
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-flux-scripts />
    </body>
</html>
