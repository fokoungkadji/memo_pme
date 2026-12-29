<!DOCTYPE html>
{{--
    Pages publiques de présentation (accueil) : en-tête, contenu pleine largeur, pied de page.
    Aucun composant Livewire : le sélecteur de thème est la version autonome (resources/js/app.js).
--}}
@props(['title', 'description'])
@php
    $theme = app(\App\Support\ThemePreference::class)->for(request());
    $pageTitle = $title.' — '.config('app.name');
    // Adresse de partage tirée de la configuration : l'hôte de la requête peut être une IP ou forgé.
    $pageUrl = rtrim(rtrim((string) config('app.url'), '/').request()->getPathInfo(), '/');
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {{ new \Illuminate\View\ComponentAttributeBag($theme->htmlAttributes()) }}>
<head>
    <meta charset="utf-8">
    <x-theme-script :theme="$theme" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $pageUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    <meta name="twitter:card" content="summary">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-canvas font-sans text-ink antialiased">
    <x-skip-link />

    <header class="border-b border-line bg-surface">
        <div class="mx-auto flex w-full max-w-5xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 sm:px-6">
            <x-brand :href="route('home')" />

            {{-- Email non validé : la seule action est dans le bloc principal, donc pas de navigation vide. --}}
            @if (auth()->guest())
                <nav aria-label="Compte" class="flex items-center gap-2">
                    <x-button :href="route('login')" variant="secondary" size="sm">Se connecter</x-button>
                    {{-- Sur mobile, « Créer un compte » reste seulement dans le bloc principal. --}}
                    <span class="hidden sm:contents">
                        <x-button :href="route('register')" size="sm">Créer un compte</x-button>
                    </span>
                </nav>
            @elseif (auth()->user()->hasVerifiedEmail())
                <nav aria-label="Compte">
                    <x-button :href="route('dashboard')" variant="secondary" size="sm">Tableau de bord</x-button>
                </nav>
            @endif
        </div>
    </header>

    {{-- Cible du lien d'évitement. --}}
    <main id="contenu" tabindex="-1" class="flex-1 outline-none">
        {{ $slot }}
    </main>

    <x-public-footer :theme="$theme" />
</body>
</html>
