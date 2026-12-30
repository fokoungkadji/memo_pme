@props(['title', 'message', 'link' => null, 'linkText' => 'Retour à l’accueil'])

{{--
    Page d'erreur HTTP (resources/views/errors/*) : même mise en page que les pages invités, texte
    français sans détail technique. url('/') et non route('home') : certaines erreurs (404, 500, 503)
    sont rendues avant que les routes existent. Mode « page d'erreur » du layout : ni base, ni session
    (une 500 peut venir d'une base injoignable).
--}}
<x-layouts.guest :title="$title" error-page>
    <h1 class="text-xl font-semibold tracking-tight">{{ $title }}</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">{{ $message }}</p>
    <a href="{{ $link ?? url('/') }}" class="link mt-4 inline-flex min-h-11 items-center text-sm lg:mt-6 lg:min-h-0">{{ $linkText }}</a>
</x-layouts.guest>
