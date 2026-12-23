<!DOCTYPE html>
{{--
    Thème (Clair, Sombre, Système) : cookie `theme`, ou compte sur l'accueil (App\Support\ThemePreference).
    Page d'erreur ($errorPage) : rendue parfois parce que la base ou les sessions ne répondent plus ; elle
    ne lit alors ni le compte en base ni la session, et son sélecteur de thème marche sans serveur.
--}}
@props(['title' => null, 'errorPage' => false])
@php
    $themePreference = app(\App\Support\ThemePreference::class);
    $theme = $errorPage ? $themePreference->forErrorPage(request()) : $themePreference->for(request());
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" {{ new \Illuminate\View\ComponentAttributeBag($theme->htmlAttributes()) }}>
<head>
    <meta charset="utf-8">
    <x-theme-script :theme="$theme" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ filled($title) ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
    <x-skip-link />

    <main class="flex min-h-screen flex-col items-center justify-center px-4 py-10 sm:px-6">
        {{-- url('/') et non route('home') : les pages 500 et 503 sont parfois rendues avant les routes. --}}
        <x-brand :href="url('/')" class="mb-6 text-lg" />

        {{-- Cible du lien d'évitement : le contenu de la page, après le logo. --}}
        <div id="contenu" tabindex="-1" class="w-full max-w-md rounded-sheet border border-line bg-surface p-6 outline-none sm:p-8">
            {{ $slot }}
        </div>

        @if ($errorPage)
            <x-theme-picker :theme="$theme" variant="compact" standalone class="mt-6" />
        @elseif (request()->hasSession())
            {{-- Sans session, le formulaire ne pourrait pas être envoyé. --}}
            <x-theme-picker :theme="$theme" variant="compact" class="mt-6" />
        @endif
    </main>

    <x-connection-alert />
</body>
</html>
