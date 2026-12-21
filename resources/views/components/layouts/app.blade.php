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
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white" x-data="mobileMenu" x-on:keydown.escape.window="close">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('dashboard') }}" class="text-lg font-semibold text-indigo-700">{{ config('app.name') }}</a>

            {{-- Écrans moyens et grands : tous les liens dans la barre. --}}
            <div class="hidden items-center gap-3 sm:flex">
                <a href="{{ route('documents.index') }}" class="text-sm font-medium text-slate-700 hover:text-indigo-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    Mes documents
                </a>
                <a href="{{ route('profile') }}" class="max-w-48 truncate text-sm font-medium text-slate-700 hover:text-indigo-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500" title="Mon profil">
                    <span x-data="headerName"
                          x-on:profile-name-updated.window="name = $event.detail.name"
                          x-text="name">{{ auth()->user()?->name }}</span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Se déconnecter
                    </button>
                </form>
            </div>

            {{-- Petits écrans : un bouton qui déplie le menu. --}}
            <button type="button"
                    class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:hidden"
                    aria-controls="mobile-menu"
                    aria-expanded="false"
                    x-bind:aria-expanded="open"
                    x-on:click="toggle">
                <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M3 5a1 1 0 0 1 1-1h12a1 1 0 1 1 0 2H4a1 1 0 0 1-1-1Zm0 5a1 1 0 0 1 1-1h12a1 1 0 1 1 0 2H4a1 1 0 0 1-1-1Zm1 4a1 1 0 1 0 0 2h12a1 1 0 1 0 0-2H4Z" clip-rule="evenodd" />
                </svg>
                Menu
            </button>
        </div>

        <nav id="mobile-menu" aria-label="Menu principal" class="border-t border-slate-200 px-4 pb-4 pt-2 sm:hidden" x-show="open" x-cloak>
            <ul class="space-y-1">
                <li>
                    <a href="{{ route('documents.index') }}" class="block rounded-md px-3 py-2 text-base font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Mes documents
                    </a>
                </li>
                <li>
                    <a href="{{ route('profile') }}" class="block rounded-md px-3 py-2 text-base font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                        Mon profil
                    </a>
                </li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full rounded-md px-3 py-2 text-left text-base font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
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
