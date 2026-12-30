<x-legal-page
    title="Mentions légales"
    description="Éditeur, directeur de la publication et hébergeur du site Mémo_PME, un projet de démonstration.">

    <h2>Éditeur du site</h2>
    <p>{{ config('legal.publisher.name') }}, {{ config('legal.publisher.quality') }}. Le site est édité à titre non professionnel.</p>

    <h2>Directeur de la publication</h2>
    <p>{{ config('legal.publisher.name') }}.</p>

    <h2>Hébergeur</h2>
    <p>
        {{ config('legal.host.name') }}<br>
        {{ config('legal.host.address') }}<br>
        Téléphone&nbsp;: {{ config('legal.host.phone') }}
    </p>

    <h2>Contact</h2>
    <p>
        Par courrier, à l’attention de {{ config('legal.publisher.name') }}, projet {{ config('app.name') }}&nbsp;:
        {{ config('legal.contact_address') }}.
    </p>

    <h2>Vendeur affiché sur les offres et les factures</h2>
    <p>
        «&nbsp;{{ config('billing.seller.name') }}&nbsp;» est une société fictive. Son adresse, son SIREN et son numéro de TVA
        sont des valeurs de démonstration. Les factures produites n’ont aucune valeur comptable.
    </p>
</x-legal-page>
