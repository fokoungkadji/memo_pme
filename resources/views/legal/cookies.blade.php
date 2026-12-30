<x-legal-page
    title="Cookies"
    description="Les cookies utilisés par Mémo_PME : connexion, sécurité et préférences d’affichage. Aucun traceur publicitaire.">

    <p>
        {{ config('app.name') }} n’utilise que des cookies nécessaires à son fonctionnement ou à vos préférences d’affichage.
        Aucun cookie publicitaire, aucune mesure d’audience, aucun service tiers. Il n’y a donc <strong>aucun bandeau</strong>
        de consentement.
    </p>

    <h2>Connexion et sécurité</h2>
    <ul>
        <li><code>{{ $sessionCookie }}</code>&nbsp;: votre session. Expire après {{ $sessionDuration }} sans activité.</li>
        <li><code>XSRF-TOKEN</code>&nbsp;: protège les formulaires contre les envois forgés. Même durée.</li>
        <li><code>remember_web_…</code>&nbsp;: seulement si vous cochez «&nbsp;Rester connecté&nbsp;». {{ $rememberDays }}&nbsp;jours.</li>
    </ul>

    <h2>Préférences d’affichage</h2>
    <ul>
        <li><code>theme</code>&nbsp;: clair, sombre ou système, créé quand vous choisissez un thème. Un an.</li>
        <li><code>sidebar</code>&nbsp;: barre latérale repliée ou non, créé quand vous la repliez. Un an.</li>
    </ul>

    <p>Vous pouvez les supprimer ou les bloquer dans les réglages de votre navigateur. Sans les cookies de connexion, vous ne pourrez pas vous connecter.</p>
</x-legal-page>
