{{--
    Page d'accueil (tâche 14.1). Chaque affirmation sur les données reprend ce que fait
    l'application (docs/security.md § 10, docs/ai.md § 6) : à mettre à jour avec elle.
--}}
@php
    $member = auth()->user();
    $isVerified = $member?->hasVerifiedEmail() === true;
@endphp

<x-layouts.public
    title="Assistant documentaire pour PME"
    description="Déposez les documents de votre PME, posez vos questions en français et obtenez des réponses avec leurs sources. L’IA tourne sur notre propre serveur.">

    @if (session('status'))
        <div class="mx-auto w-full max-w-5xl px-4 pt-6 sm:px-6">
            <x-alert type="success">{{ session('status') }}</x-alert>
        </div>
    @endif

    <section class="mx-auto grid w-full max-w-5xl grid-cols-1 items-center gap-10 px-4 py-12 sm:px-6 sm:py-16 lg:grid-cols-2 lg:py-20" aria-labelledby="hero-title">
        <div class="min-w-0">
            <h1 id="hero-title" class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">Posez vos questions à vos propres documents</h1>
            <p class="mt-4 text-base leading-relaxed text-ink-soft">
                {{ config('app.name') }} est l’assistant documentaire des PME. Déposez vos procédures, contrats et devis, puis interrogez-les en français&nbsp;: les réponses renvoient aux passages de vos documents, pour que vous puissiez les vérifier.
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                @if ($member === null)
                    <x-button :href="route('register')">Créer un compte</x-button>
                    <x-button :href="route('login')" variant="secondary">Se connecter</x-button>
                @elseif ($isVerified)
                    <x-button :href="route('assistant')">Ouvrir l’assistant</x-button>
                    <x-button :href="route('dashboard')" variant="secondary">Tableau de bord</x-button>
                @else
                    <x-button :href="route('verification.notice')">Valider mon adresse email</x-button>
                @endif
            </div>

            @if ($member === null)
                <p class="mt-3 text-sm text-muted">{{ $freeRequestsLabel }}, sans carte bancaire.</p>
            @endif
        </div>

        <figure class="min-w-0 rounded-sheet border border-line bg-surface p-4 sm:p-6">
            <figcaption class="text-xs font-medium text-muted">Exemple avec un document fictif</figcaption>

            <p class="mt-4 ml-auto w-fit max-w-[85%] rounded-card bg-accent-soft px-4 py-2 text-sm text-ink">
                <span class="sr-only">Question&nbsp;:</span>
                Dans quel délai faut-il déposer une note de frais&nbsp;?
            </p>

            <p class="mt-4 text-sm leading-relaxed text-ink">
                <span class="sr-only">Réponse&nbsp;:</span>
                La note de frais doit être remplie dans les 30&nbsp;jours qui suivent la dépense.&nbsp;<span class="font-medium text-accent">[1]</span>
            </p>

            <div class="mt-4 rounded-card border border-line bg-surface-muted p-3">
                <p class="flex items-start gap-2 text-sm font-medium text-ink">
                    <x-icon name="document-text" class="mt-0.5" />
                    <span class="min-w-0">[1] Procédure de remboursement des frais professionnels</span>
                </p>
                <p class="mt-2 text-sm text-muted">«&nbsp;Le salarié remplit la note de frais dans les 30&nbsp;jours qui suivent la dépense. Au-delà, la demande est refusée.&nbsp;»</p>
                <p class="mt-2 text-xs text-muted">Ébénisterie Marnavelle (fictive)</p>
            </div>
        </figure>
    </section>

    <section class="border-t border-line bg-surface" aria-labelledby="steps-title">
        <div class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6 sm:py-16">
            <h2 id="steps-title" class="text-2xl font-semibold tracking-tight">Comment ça marche</h2>

            <ol class="mt-8 grid grid-cols-1 gap-8 md:grid-cols-3">
                @foreach ([
                    ['title' => 'Déposez vos documents', 'text' => "Fichiers PDF, DOCX ou TXT, {$maxUploadSize} au plus par fichier. Les PDF scannés (des images de pages) ne sont pas lus."],
                    ['title' => 'Posez votre question', 'text' => "Écrivez comme à un collègue. La réponse s’écrit en direct\u{00A0}; elle peut mettre près d’une minute à commencer (davantage si d’autres questions sont en cours), car l’IA tourne sur notre propre serveur."],
                    ['title' => 'Vérifiez la réponse', 'text' => "Ouvrez les passages affichés sous la réponse\u{00A0}: ceux que l’assistant cite, ou à défaut ceux qu’il a consultés. Il peut se tromper, les sources servent à le contrôler."],
                ] as $step)
                    <li class="min-w-0">
                        <span aria-hidden="true" class="grid size-9 place-items-center rounded-full bg-accent-soft text-sm font-semibold text-accent">{{ $loop->iteration }}</span>
                        <h3 class="mt-4 text-base font-semibold text-ink">{{ $step['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-muted">{{ $step['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6 sm:py-16" aria-labelledby="data-title">
        <h2 id="data-title" class="text-2xl font-semibold tracking-tight">Vos données</h2>

        <ul class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ([
                ['icon' => 'shield-check', 'title' => 'IA sur notre serveur', 'text' => 'Vos documents et vos questions ne sont envoyés à aucun service d’IA tiers.'],
                ['icon' => 'user-circle', 'title' => 'Un espace par compte', 'text' => 'Les autres utilisateurs n’accèdent ni à vos documents ni à vos conversations.'],
                ['icon' => 'information-circle', 'title' => 'Accès administrateur, en clair', 'text' => 'L’administrateur du service peut consulter la fiche d’un document, avec un aperçu de son texte, et le supprimer. Chaque consultation est journalisée.'],
                ['icon' => 'trash', 'title' => 'Vous gardez la main', 'text' => "Supprimer votre compte efface vos documents et vos conversations. Les factures, elles, sont conservées 10\u{00A0}ans."],
            ] as $guarantee)
                <li class="flex min-w-0 gap-4 rounded-card border border-line bg-surface p-5">
                    <x-icon :name="$guarantee['icon']" size="size-6" class="text-accent" />
                    <div class="min-w-0">
                        <h3 class="text-base font-semibold text-ink">{{ $guarantee['title'] }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-muted">{{ $guarantee['text'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="border-t border-line bg-surface" aria-labelledby="offers-title">
        <div class="mx-auto w-full max-w-5xl px-4 py-12 sm:px-6 sm:py-16">
            <h2 id="offers-title" class="text-2xl font-semibold tracking-tight">Offres</h2>
            <p class="mt-2 text-sm text-muted">
                Une question posée à l’assistant consomme une requête. {{ $freeRequestsLabel }} à la création du compte. Prix TTC.
            </p>

            <ul class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($packs as $pack)
                    <li class="flex min-w-0 flex-col rounded-card border border-line bg-surface p-5">
                        <h3 class="text-base font-semibold text-ink">{{ $pack->label }}</h3>
                        <p class="mt-3 text-2xl font-semibold tabular-nums text-ink">{{ $pack->formattedPrice() }}</p>
                        <p class="mt-1 text-sm text-muted">soit environ {{ $pack->formattedUnitPrice() }} la requête</p>
                        <p class="mt-3 text-sm text-muted">Sans date d’expiration.</p>
                    </li>
                @endforeach

                <li class="flex min-w-0 flex-col rounded-card border border-accent bg-surface p-5">
                    <h3 class="text-base font-semibold text-ink">{{ $subscription->label }}</h3>
                    <p class="mt-3 text-2xl font-semibold tabular-nums text-ink">{{ $subscription->formattedPrice() }}
                        <span class="text-sm font-normal text-muted">{{ $subscriptionPeriod }}</span>
                    </p>
                    <p class="mt-1 text-sm text-muted">{{ \App\Support\NumberFormat::integer($subscription->requests) }} requêtes {{ $subscriptionPeriod }}, soit environ {{ $subscription->formattedUnitPrice() }} la requête</p>
                    <p class="mt-3 text-sm text-muted">Quota remis à zéro à chaque renouvellement. Résiliable à tout moment.</p>
                </li>
            </ul>

            <p class="mt-6 text-sm text-muted">Paiement de démonstration&nbsp;: aucun argent n’est prélevé et aucune carte bancaire n’est demandée.</p>

            @if ($member === null)
                <x-button :href="route('register')" class="mt-4 w-full sm:w-auto">Créer un compte</x-button>
            @elseif ($isVerified)
                <x-button :href="route('credits.index')" variant="secondary" class="mt-4 w-full sm:w-auto">Voir mes requêtes</x-button>
            @endif
        </div>
    </section>
</x-layouts.public>
