<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    {{-- Lu par resources/js/app.js pour refaire le titre de l'onglet après une modification. --}}
    <meta name="application-name" content="{{ config('app.name') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <header class="border-b border-line bg-surface" x-data="mobileMenu" x-on:keydown.escape.window="close">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <x-brand :href="route('dashboard')" />

            {{-- Écrans moyens et grands : tous les liens dans la barre. --}}
            <div class="hidden items-center gap-4 sm:flex">
                <a href="{{ route('documents.index') }}" class="rounded-md text-sm font-medium text-ink-soft hover:text-accent hover:underline">
                    Mes documents
                </a>
                <a href="{{ route('profile') }}" class="max-w-48 truncate rounded-md text-sm font-medium text-ink-soft hover:text-accent hover:underline" title="Mon profil">
                    <span x-data="headerName"
                          x-on:profile-name-updated.window="name = $event.detail.name"
                          x-text="name">{{ auth()->user()?->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <x-button type="submit" variant="secondary" size="sm">
                        <x-icon name="arrow-right-start-on-rectangle" size="size-4" />
                        Se déconnecter
                    </x-button>
                </form>
            </div>

            {{-- Petits écrans : un bouton qui déplie le menu. --}}
            <x-button variant="secondary" size="sm" class="sm:hidden"
                      aria-controls="mobile-menu"
                      aria-expanded="false"
                      x-bind:aria-expanded="open"
                      x-on:click="toggle">
                <x-icon name="bars-3" />
                Menu
            </x-button>
        </div>

        <nav id="mobile-menu" aria-label="Menu principal" class="border-t border-line px-4 pb-4 pt-2 sm:hidden" x-show="open" x-cloak>
            <ul class="space-y-1">
                <li>
                    <a href="{{ route('documents.index') }}" class="flex items-center gap-3 rounded-md px-3 py-2 text-base font-medium text-ink-soft hover:bg-hover">
                        <x-icon name="document-text" />
                        Mes documents
                    </a>
                </li>
                <li>
                    <a href="{{ route('profile') }}" class="flex items-center gap-3 rounded-md px-3 py-2 text-base font-medium text-ink-soft hover:bg-hover">
                        <x-icon name="user-circle" />
                        Mon profil
                    </a>
                </li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-base font-medium text-ink-soft hover:bg-hover">
                            <x-icon name="arrow-right-start-on-rectangle" />
                            Se déconnecter
                        </button>
                    </form>
                </li>
            </ul>
        </nav>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>
</body>
</html>
