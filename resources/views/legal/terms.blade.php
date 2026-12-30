<x-legal-page
    title="Conditions générales de vente"
    description="Offres, prix, paiement simulé et facturation de Mémo_PME, réservées aux professionnels. Projet de démonstration.">

    <h2>1. Objet et clients</h2>
    <p>
        Ces conditions décrivent les offres de {{ config('app.name') }}, un assistant qui répond à des questions à partir des
        documents déposés par le client. Elles s’adressent aux <strong>professionnels</strong>, qui agissent pour les besoins
        de leur activité.
    </p>

    <h2>2. Offres et prix</h2>
    <p>
        Une question posée à l’assistant consomme une requête. Chaque nouveau compte reçoit {{ $freeRequestsLabel }}.
        Les prix sont en euros, toutes taxes comprises (TVA à {{ $vatPercent }}&nbsp;%)&nbsp;:
    </p>
    <ul>
        @foreach ($packs as $pack)
            <li>{{ $pack->label }}&nbsp;: {{ $pack->formattedPrice() }}. Sans date d’expiration.</li>
        @endforeach
        <li>
            {{ $subscription->label }}&nbsp;: {{ $subscription->formattedPrice() }} {{ $subscriptionPeriod }}, pour
            {{ \App\Support\NumberFormat::integer($subscription->requests) }}&nbsp;requêtes. Le quota est remis à zéro à chaque
            renouvellement&nbsp;: les requêtes non utilisées ne sont pas reportées.
        </li>
    </ul>
    <p>Les requêtes sont consommées dans cet ordre&nbsp;: requêtes offertes, puis abonnement, puis packs.</p>
    <p>
        La requête est rendue quand aucune réponse n’est produite ou quand l’assistant ne trouve pas l’information dans vos
        documents.
    </p>

    <h2>3. Commande et paiement</h2>
    <p>
        Une adresse de facturation en France est demandée avant le premier achat. Le paiement est exigé à la commande.
        <strong>Il est simulé</strong>&nbsp;: aucune carte bancaire n’est demandée, aucun argent n’est prélevé et le client
        choisit lui-même le résultat du paiement.
    </p>
    <p>
        En cas de retard de paiement, qui ne peut pas se produire avec ce paiement simulé, les pénalités seraient égales à trois
        fois le taux d’intérêt légal, avec une indemnité forfaitaire de 40&nbsp;€ pour frais de recouvrement.
    </p>

    <h2>4. Abonnement et résiliation</h2>
    <p>
        L’abonnement se renouvelle automatiquement {{ $renewalPeriod }}. Il se résilie à tout moment depuis la page Requêtes
        et achats. Il reste utilisable jusqu’à la fin de la période en cours, puis s’arrête.
    </p>

    <h2>5. Factures</h2>
    <p>
        Chaque achat payé donne lieu à une facture au format PDF, envoyée par email et téléchargeable depuis le compte,
        accompagnée quand c’est possible d’une facture électronique. Ces factures sont des documents de démonstration.
    </p>

    <h2>6. Ce que le service ne garantit pas</h2>
    <p>
        Les réponses sont produites par une intelligence artificielle et peuvent être fausses ou incomplètes&nbsp;: vérifiez-les
        avec les sources affichées avant de vous en servir. Le service est une démonstration&nbsp;: il peut être interrompu,
        et ses données peuvent être effacées. Ne lui confiez pas de documents dont vous n’avez pas une copie.
    </p>

    <h2>7. Et pour un particulier&nbsp;?</h2>
    <p>
        Ces conditions ne sont pas faites pour les consommateurs. Si un service comme celui-ci leur était vendu à distance, ils
        disposeraient en principe d’un droit de rétractation de 14&nbsp;jours, avec des exceptions prévues par la loi, et le
        vendeur devrait leur désigner un médiateur de la consommation. Aucun médiateur n’est désigné ici.
    </p>

    <h2>8. Données personnelles et droit applicable</h2>
    <p>
        Le traitement des données est décrit dans la <a href="{{ route('legal.privacy') }}" class="link">politique de confidentialité</a>.
        Ces conditions sont soumises au droit français.
    </p>
</x-legal-page>
