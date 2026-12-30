<x-legal-page
    title="Politique de confidentialité"
    description="Données collectées par Mémo_PME, finalités, durées de conservation, destinataires et droits. Projet de démonstration.">

    <h2>Responsable du traitement et contact</h2>
    <p>
        {{ config('legal.publisher.name') }}, {{ config('legal.publisher.quality') }}. Contact par courrier, à l’attention de
        {{ config('legal.publisher.name') }}, projet {{ config('app.name') }}&nbsp;: {{ config('legal.contact_address') }}.
    </p>

    <h2>Données enregistrées</h2>
    <ul>
        <li><strong>Compte</strong>&nbsp;: nom, adresse email, mot de passe (seule son empreinte est gardée), choix du thème. Ces données, sauf le thème, sont nécessaires pour créer un compte.</li>
        <li><strong>Facturation</strong>&nbsp;: adresse (nécessaire pour acheter)&nbsp;; raison sociale, SIREN et numéro de TVA (facultatifs).</li>
        <li><strong>Documents</strong> (PDF, DOCX ou TXT, {{ $maxUploadSize }} au plus)&nbsp;: le fichier, son nom, son titre, la description que vous saisissez, la date du document, le texte qui en est extrait, découpé en passages avec leur représentation numérique.</li>
        <li><strong>Conversations</strong>&nbsp;: vos questions, les réponses et la liste des passages utilisés (titre du document et position).</li>
        <li><strong>Suivi de l’IA</strong>&nbsp;: date, modèle, statut, nombre de tokens, durée et coût estimé de chaque réponse, sans le texte.</li>
        <li><strong>Achats</strong>&nbsp;: offres, montants, abonnement et factures.</li>
        <li><strong>Jetons d’API</strong>, si vous en créez&nbsp;: leur nom, leur empreinte et leurs dates.</li>
        <li><strong>Sessions</strong>&nbsp;: adresse IP et navigateur.</li>
        <li><strong>Journal d’activité</strong>&nbsp;: date, adresse IP, compte, action (connexion, dépôt, achat, etc.) et cible, avec le titre du document concerné. Ni mot de passe, ni question, ni réponse.</li>
        <li><strong>Journaux techniques</strong> du serveur et de l’application&nbsp;: adresses IP, pages demandées, erreurs.</li>
    </ul>

    <h2>Finalités et bases légales</h2>
    <ul>
        <li>Fournir le compte, le dépôt de documents, l’assistant et les achats&nbsp;: exécution du contrat.</li>
        <li>Établir et conserver les factures&nbsp;: obligation légale.</li>
        <li>Protéger le service (journal, limites de débit, journaux techniques) et suivre son coût&nbsp;: intérêt légitime.</li>
    </ul>

    <h2>Intelligence artificielle</h2>
    <p>
        Les modèles d’IA tournent sur notre propre serveur. Vos documents et vos questions ne sont envoyés à
        <strong>aucun service d’IA tiers</strong>.
    </p>

    <h2>Qui peut accéder aux données</h2>
    <ul>
        <li><strong>Les autres utilisateurs</strong> n’accèdent ni à vos documents ni à vos conversations.</li>
        <li>
            <strong>L’administrateur du service</strong> voit la liste des comptes et des documents (avec leurs titres), les
            achats et les factures, le coût de l’IA par compte (avec l’adresse email, exportable en fichier) et le journal
            d’activité. Il peut ouvrir la fiche d’un document, avec un <strong>aperçu de son texte</strong>, et le supprimer,
            désactiver ou supprimer un compte. La consultation d’une fiche de document, le téléchargement d’une facture,
            l’export des coûts et chaque action d’administration sont <strong>journalisés</strong>. Aucune page
            d’administration ne permet de lire vos conversations.
        </li>
        <li>La personne qui exploite le serveur peut techniquement accéder à ce qu’il contient.</li>
        <li><strong>L’hébergeur</strong>&nbsp;: {{ config('legal.host.name') }}, {{ config('legal.host.address') }}.</li>
        <li>
            <strong>Brevo</strong>, sous-traitant pour l’envoi des emails (validation de l’adresse, mot de passe oublié,
            changement d’adresse, factures jointes)&nbsp;: il reçoit l’adresse du destinataire et le contenu de l’email. Il peut
            réécrire les liens pour compter les clics.
        </li>
    </ul>

    <h2>Durées de conservation</h2>
    <ul>
        <li>Compte, documents et conversations&nbsp;: jusqu’à ce que vous les supprimiez.</li>
        <li>Journal d’activité&nbsp;: {{ $journalMonths }}&nbsp;mois.</li>
        <li>Factures&nbsp;: 10&nbsp;ans à partir de la clôture de l’exercice, même après la suppression du compte. Aucune purge automatique n’est encore en place.</li>
        <li>Suivi de l’IA et achats&nbsp;: gardés sans limite fixée, détachés du compte après sa suppression.</li>
        <li>Session&nbsp;: {{ $sessionDuration }} sans activité, ou {{ $rememberDays }}&nbsp;jours avec «&nbsp;Rester connecté&nbsp;».</li>
        <li>Lien de réinitialisation du mot de passe&nbsp;: valable {{ $resetLinkMinutes }}&nbsp;minutes.</li>
        <li>
            Journaux techniques&nbsp;:
            @if ($applicationLogDays === null)
                sans suppression automatique pour l’application,
            @else
                {{ $applicationLogDays }}&nbsp;jours pour l’application,
            @endif
            {{ $webServerLogDays }}&nbsp;jours pour le serveur web.
        </li>
    </ul>

    <h2>Suppression du compte</h2>
    <p>Depuis la page Profil, avec votre mot de passe. Sont effacés&nbsp;: le compte, l’adresse de facturation, les documents et leurs fichiers, les conversations, les sessions et les jetons d’API.</p>
    <p>Restent&nbsp;:</p>
    <ul>
        <li>les factures, avec votre nom, votre email et les informations de facturation qu’elles portent&nbsp;;</li>
        <li>les achats et le suivi de l’IA, qui ne sont plus rattachés à un compte&nbsp;;</li>
        <li>le journal, détaché du compte et sans les titres de vos documents, mais avec l’adresse IP jusqu’à sa purge&nbsp;;</li>
        <li>si vous avez demandé une réinitialisation de mot de passe sans l’utiliser, votre adresse email dans la table de ces demandes.</li>
    </ul>
    <p>Supprimer un document ne modifie pas les anciennes réponses qui le reprenaient&nbsp;: supprimez la conversation pour les effacer.</p>

    <h2>Vos droits</h2>
    <p>
        Vous disposez des droits d’accès, de rectification, d’effacement, de limitation, d’opposition et de portabilité de vos
        données. Vous pouvez déjà modifier votre profil et supprimer vos documents, vos conversations ou votre compte. Il n’existe
        pas d’export automatique&nbsp;: pour toute autre demande, écrivez à l’adresse ci-dessus. Une réponse vous est due sous un mois.
    </p>
    <p>
        Vous pouvez aussi adresser une réclamation à la CNIL (Commission nationale de l’informatique et des libertés),
        sur <a href="https://www.cnil.fr" class="link" rel="noopener">cnil.fr</a>.
    </p>

    <h2>Cookies</h2>
    <p>Aucun cookie publicitaire ni de mesure d’audience. Voir la page <a href="{{ route('legal.cookies') }}" class="link">Cookies</a>.</p>
</x-legal-page>
