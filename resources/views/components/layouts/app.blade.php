<!DOCTYPE html>
{{-- Thème (Clair, Sombre, Système) : compte de l'utilisateur, sinon cookie (App\Support\ThemePreference). --}}
@php
    $theme = app(\App\Support\ThemePreference::class)->for(request());
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {{ new \Illuminate\View\ComponentAttributeBag($theme->htmlAttributes()) }}>
<head>
    <meta charset="utf-8">
    <x-theme-script :theme="$theme" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    {{-- Lu par resources/js/app.js pour refaire le titre de l'onglet après une modification. --}}
    <meta name="application-name" content="{{ config('app.name') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Explicites : sans composant Livewire sur la page, Livewire n'injecte pas ses scripts,
         donc pas Alpine, et la barre latérale ne répondrait plus. Le nonce CSP est repris de Vite. --}}
    @livewireStyles
</head>
@php
    $user = auth()->user();
    // Même source que la mise à jour en direct du chat (événement `balance-updated`).
    $balanceLines = \App\Support\BalanceSummary::lines($user);
    // Barre repliée sur ordinateur : cookie `sidebar` écrit par le navigateur (non chiffré,
    // bootstrap/app.php). Seule la valeur '1' la replie ; le cookie n'est jamais affiché.
    $sidebarCollapsed = request()->cookie('sidebar') === '1';
@endphp
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <x-skip-link />

    <div x-data="sidebar({{ $sidebarCollapsed ? 'true' : 'false' }})"
         x-on:keydown.escape.window="closeMobile()"
         x-on:resize.window="closeMobileOnDesktop()"
         class="lg:flex lg:min-h-screen">

        {{-- Téléphone et tablette : barre du haut, la barre latérale s'ouvre par-dessus la page. --}}
        <header class="flex items-center justify-between gap-3 border-b border-line bg-surface px-4 py-3 sm:px-6 lg:hidden">
            <x-brand :href="route('dashboard')" />
            <x-button variant="secondary" size="sm"
                      aria-controls="sidebar"
                      aria-expanded="false"
                      x-ref="menuButton"
                      x-bind:aria-expanded="mobileOpen"
                      x-on:click="openMobile()">
                <x-icon name="bars-3" />
                Menu
            </x-button>
        </header>

        <div x-show="mobileOpen" x-cloak x-on:click="closeMobile()" class="fixed inset-0 z-30 bg-backdrop lg:hidden"></div>

        {{--
            Petit écran : panneau fermé par défaut (invisible, donc hors de l'ordre de tabulation),
            focus piégé une fois ouvert, fermé par Échap, le fond ou le bouton « Fermer le menu ».
            Ordinateur (lg) : colonne fixe à gauche, repliable en rail d'icônes (variante `collapsed`).
            Défilement interne pour les écrans peu hauts (téléphone à l'horizontale), sauf en rail :
            il est court, et un défilement couperait les infobulles qui débordent à droite.
        --}}
        <aside id="sidebar" aria-label="Barre latérale" x-ref="panel"
               data-collapsed="{{ $sidebarCollapsed ? 'true' : 'false' }}"
               x-bind:data-collapsed="collapsedState"
               data-open="false"
               x-bind:data-open="mobileOpenState"
               x-trap.noscroll.noautofocus.noreturn="mobileOpen"
               class="invisible fixed inset-y-0 left-0 z-40 flex w-72 max-w-[85vw] -translate-x-full flex-col overflow-x-hidden overflow-y-auto overscroll-contain bg-canvas py-4 pl-3 shadow-xl motion-safe:transition-[translate,visibility] data-[open=true]:visible data-[open=true]:translate-x-0 lg:visible lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:w-64 lg:max-w-none lg:translate-x-0 lg:shadow-none collapsed:w-[4.5rem] collapsed:overflow-visible">

            <div class="mb-4 flex min-h-11 items-center justify-between gap-2 px-3 collapsed:flex-col collapsed:items-start collapsed:gap-3">
                <x-brand :href="route('dashboard')" />

                <button type="button"
                        class="hidden size-8 shrink-0 place-items-center rounded-md border border-line text-muted transition-colors hover:bg-hover hover:text-ink lg:grid"
                        aria-controls="sidebar"
                        aria-label="{{ $sidebarCollapsed ? 'Agrandir le menu' : 'Réduire le menu' }}"
                        x-bind:aria-label="toggleLabel"
                        x-on:click="toggleCollapsed()">
                    <x-icon name="chevron-double-left" size="size-4" class="collapsed:hidden" />
                    <x-icon name="chevron-double-right" size="size-4" class="hidden collapsed:block" />
                </button>

                <button type="button"
                        class="grid size-11 shrink-0 place-items-center rounded-md text-muted transition-colors hover:bg-hover hover:text-ink lg:hidden"
                        aria-label="Fermer le menu"
                        x-on:click="closeMobile()">
                    <x-icon name="x-mark" />
                </button>
            </div>

            <nav aria-label="Menu principal" class="flex-1">
                <ul class="space-y-1">
                    {{-- Adresse non validée : ces pages renverraient à la validation. --}}
                    @if ($user?->hasVerifiedEmail())
                        <x-sidebar-link :href="route('documents.index')" icon="document-text" label="Documents"
                                        :active="request()->routeIs('documents.*')" />
                        <x-sidebar-link :href="route('assistant')" icon="chat-bubble-left-right" label="Assistant"
                                        :active="request()->routeIs('assistant', 'assistant.*')" />
                        <x-sidebar-link :href="route('credits.index')" icon="credit-card" label="Requêtes et achats"
                                        :active="request()->routeIs('credits.*')" />
                    @endif
                    <x-sidebar-link :href="route('profile')" icon="user-circle" label="Profil"
                                    :active="request()->routeIs('profile')" />
                    @if ($user?->hasVerifiedEmail() && $user->can('access-admin'))
                        <x-sidebar-link :href="route('admin.index')" icon="shield-check" label="Administration"
                                        :active="request()->routeIs('admin.*')" />
                    @endif
                </ul>
            </nav>

            <div class="mt-4 mr-3 space-y-3 border-t border-line px-3 pt-4">
                <div class="min-w-0 collapsed:hidden">
                    <a href="{{ route('profile') }}" class="flex min-h-11 items-center truncate rounded-md text-sm font-medium text-ink hover:text-accent hover:underline">
                        <span x-data="headerName"
                              x-on:profile-name-updated.window="name = $event.detail.name"
                              x-text="name">{{ $user?->name }}</span>
                    </a>
                    {{-- Remplacé en direct par `balance-updated` (resources/js/app.js) : une ligne = un <p>. --}}
                    <div class="mt-0.5" data-balance-list data-balance-tag="p" data-balance-class="text-xs text-muted tabular-nums">
                        @foreach ($balanceLines as $line)
                            <p class="text-xs text-muted tabular-nums">{{ $line }}</p>
                        @endforeach
                    </div>
                </div>

                {{--
                    Barre repliée : l'initiale du nom, lien vers le profil ; le nom et les soldes sont
                    lus par les lecteurs d'écran et montrés dans une infobulle au survol ou au focus.
                --}}
                <a href="{{ route('profile') }}" x-data="userBadge"
                   x-on:profile-name-updated.window="rename($event)"
                   class="group/user relative hidden size-9 items-center justify-center rounded-full bg-accent-soft text-sm font-semibold text-accent transition-colors hover:bg-hover collapsed:flex">
                    <span aria-hidden="true" x-text="initial">{{ mb_strtoupper(mb_substr(trim($user?->name ?? ''), 0, 1)) }}</span>
                    <span class="sr-only"><span x-ref="name" x-text="name">{{ $user?->name }}</span><span data-balance-text>, {{ implode(', ', $balanceLines) }}</span></span>
                    <span aria-hidden="true"
                          class="pointer-events-none absolute top-1/2 left-full z-50 ml-3 hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-ink px-2.5 py-1.5 text-left text-xs font-normal text-surface shadow-md group-hover/user:block group-focus-visible/user:block">
                        <span class="block font-medium" x-text="name">{{ $user?->name }}</span>
                        <span class="block" data-balance-list data-balance-tag="span" data-balance-class="block tabular-nums">
                            @foreach ($balanceLines as $line)
                                <span class="block tabular-nums">{{ $line }}</span>
                            @endforeach
                        </span>
                    </span>
                </a>

                {{--
                    Thème : un bouton compact (icône du choix en cours) qui ouvre un petit menu au-dessus
                    de lui. Barre repliée : icône seule, nom dans l'infobulle, menu qui déborde à droite.
                    Échap ferme le menu et rend le focus au bouton, sans fermer la barre sur mobile.
                --}}
                <div class="relative"
                     x-data="themeMenu('{{ $theme->value }}')"
                     x-on:keydown.escape="escape($event)"
                     x-on:click.outside="close()"
                     x-on:focusout="closeOnFocusLeave($event)"
                     x-on:theme-changed.window="sync($event)">
                    <button type="button" x-ref="button"
                            aria-controls="theme-menu" aria-expanded="false" x-bind:aria-expanded="expandedState"
                            x-on:click="toggle()"
                            class="group/theme relative inline-flex min-h-11 w-full lg:min-h-9 items-center gap-2 rounded-md border border-line-strong bg-surface px-3 py-1.5 text-sm font-medium text-ink transition-colors hover:bg-hover collapsed:w-auto">
                        @foreach (\App\Enums\Theme::cases() as $option)
                            <x-icon :name="$option->icon()" size="size-4"
                                    x-show="is('{{ $option->value }}')" :x-cloak="$option !== $theme" />
                        @endforeach
                        <span class="collapsed:sr-only">Thème : <span x-text="currentLabel">{{ $theme->label() }}</span></span>
                        <span aria-hidden="true"
                              class="pointer-events-none absolute top-1/2 left-full z-50 ml-3 hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-ink px-2.5 py-1 text-xs font-medium text-surface shadow-md collapsed:group-hover/theme:block collapsed:group-focus-visible/theme:block">
                            Thème
                        </span>
                    </button>

                    <div id="theme-menu" x-show="open" x-cloak
                         class="absolute inset-x-0 bottom-full z-50 mb-2 rounded-card border border-line bg-surface p-1.5 shadow-lg collapsed:right-auto collapsed:w-56">
                        <p class="px-3 pt-1.5 pb-1 text-xs font-medium text-muted">Thème de l’interface</p>
                        <x-theme-picker :theme="$theme" variant="list" />
                    </div>
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm" class="w-full collapsed:w-auto">
                        <x-icon name="arrow-right-start-on-rectangle" size="size-4" />
                        <span class="collapsed:sr-only">Se déconnecter</span>
                    </x-button>
                </form>
            </div>
        </aside>

        <main id="contenu" tabindex="-1"
              class="min-w-0 flex-1 px-4 py-8 focus:outline-none sm:px-6 lg:mt-3 lg:rounded-tl-sheet lg:border-t lg:border-l lg:border-line lg:bg-surface lg:px-10 lg:py-10">
            <div class="mx-auto max-w-5xl">
                {{ $slot }}
            </div>
        </main>
    </div>

    <x-connection-alert />

    @livewireScripts
</body>
</html>
