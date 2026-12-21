<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('dashboard') }}" class="text-lg font-semibold text-indigo-700">{{ config('app.name') }}</a>

            <div class="flex items-center gap-3">
                <a href="{{ route('documents.index') }}" class="text-sm font-medium text-slate-700 hover:text-indigo-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                    <span class="sm:hidden">Documents</span>
                    <span class="hidden sm:inline">Mes documents</span>
                </a>
                <a href="{{ route('profile') }}" class="max-w-32 truncate text-sm font-medium text-slate-700 hover:text-indigo-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:max-w-48" title="Mon profil">
                    <span class="sm:hidden">Profil</span>
                    <span class="hidden sm:inline"
                          x-data="headerName"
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
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>
</body>
</html>
