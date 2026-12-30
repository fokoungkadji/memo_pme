@props(['title', 'description'])

{{--
    Page légale (tâche 14.2) : titre, encadré « projet de démonstration » commun aux quatre
    pages, date de mise à jour, puis le texte. La mise en forme des titres et des listes est
    portée ici, pour que les vues ne contiennent que du texte.
--}}
<x-layouts.public :title="$title" :description="$description">
    <article class="mx-auto w-full max-w-3xl px-4 py-10 wrap-anywhere sm:px-6 sm:py-14">
        <h1 class="text-3xl font-semibold tracking-tight text-balance">{{ $title }}</h1>
        <p class="mt-2 text-sm text-muted">Mise à jour le {{ config('legal.updated_on') }}.</p>

        <x-alert type="warning" role="note" class="mt-6">
            <strong class="font-semibold">Projet de démonstration</strong> réalisé par un étudiant de l’EPITA.
            Le vendeur, «&nbsp;{{ config('billing.seller.name') }}&nbsp;», n’existe pas&nbsp;:
            aucune vente réelle n’a lieu et aucun paiement réel n’est prélevé.
        </x-alert>

        <div class="text-sm leading-relaxed text-ink-soft [&_h2]:mt-10 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-ink [&_h3]:mt-6 [&_h3]:font-semibold [&_h3]:text-ink [&_li]:mt-1 [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5">
            {{ $slot }}
        </div>
    </article>
</x-layouts.public>
