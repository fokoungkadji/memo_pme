@props(['theme'])

{{--
    Mode Système : seul le navigateur connaît le réglage clair ou sombre de l'appareil.
    Ce script, en tête du <head> (avant le titre et les feuilles de style), le lit et pose
    data-theme avant le premier affichage : aucun « flash » clair puis sombre. Il porte le
    nonce de la CSP (SecurityHeaders) ; Clair et Sombre n'en ont pas besoin, le serveur
    écrit directement data-theme sur <html>. Le suivi en direct d'un changement de réglage
    est dans resources/js/app.js.
--}}
@if ($theme === \App\Enums\Theme::System)
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.documentElement.dataset.theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';</script>
@endif
