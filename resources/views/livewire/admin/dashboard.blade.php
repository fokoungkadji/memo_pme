<div>
    @php
        $count = \App\Support\NumberFormat::integer(...);
        $waitMinutes = (int) config('documents.indexing.watch_minutes');
    @endphp

    <x-page-header title="Administration" description="Vue d’ensemble de la plateforme : comptes, documents, achats et sécurité." />

    <x-admin-nav current="dashboard" class="mt-6" />

    <div class="mt-6 space-y-8">
        <section aria-labelledby="stats-users-title">
            <h2 id="stats-users-title" class="text-lg font-semibold text-ink">Utilisateurs</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Comptes" :value="$count($users['total'])" :href="route('admin.users.index')" />
                <x-stat label="Actifs" :value="$count($users['active'])" :href="route('admin.users.index', ['statut' => 'active'])" />
                <x-stat label="Désactivés" :value="$count($users['inactive'])" :href="route('admin.users.index', ['statut' => 'inactive'])" />
                <x-stat label="Email non validé" :value="$count($users['unverified'])" :href="route('admin.users.index', ['email' => 'unverified'])" />
            </div>
        </section>

        <section aria-labelledby="stats-documents-title">
            <h2 id="stats-documents-title" class="text-lg font-semibold text-ink">Documents</h2>
            @if ($documents['waitingTooLong'] > 0)
                <x-alert type="warning" class="mt-3">{{ trans_choice('admin.documents_waiting', $documents['waitingTooLong'], ['count' => $count($documents['waitingTooLong']), 'minutes' => $waitMinutes]) }}</x-alert>
            @endif
            @if ($documents['stalled'] > 0)
                <x-alert type="warning" class="mt-3">{{ trans_choice('admin.documents_stalled', $documents['stalled'], ['count' => $count($documents['stalled'])]) }}</x-alert>
            @endif
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Documents" :value="$count($documents['total'])" :href="route('admin.documents.index')">
                    @foreach ($documents['byType'] as $type => $total)
                        {{ __('documents.types.'.$type) }} : {{ $count($total) }}@if (! $loop->last) · @endif
                    @endforeach
                </x-stat>
                <x-stat label="Espace disque utilisé" :value="\App\Support\ByteSize::format($documents['bytes'])">
                    @if ($documents['withoutSize'] > 0)
                        Taille inconnue pour {{ $count($documents['withoutSize']) }} {{ $documents['withoutSize'] > 1 ? 'documents' : 'document' }}
                    @endif
                </x-stat>
                <x-stat label="Échecs de lecture du texte" :value="$count($documents['failed'])"
                        :tone="$documents['failed'] > 0 ? 'danger' : 'default'"
                        :href="route('admin.documents.index', ['statut' => 'failed'])" />
                <x-stat :label="'En attente depuis plus de '.$waitMinutes.' min'" :value="$count($documents['waitingTooLong'])"
                        :tone="$documents['waitingTooLong'] > 0 ? 'danger' : 'default'" />
            </div>
        </section>

        <section aria-labelledby="stats-activity-title">
            <h2 id="stats-activity-title" class="text-lg font-semibold text-ink">Activité récente</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Inscriptions (7 jours)" :value="$count($activity['registrations']['last7Days'])" />
                <x-stat label="Inscriptions (30 jours)" :value="$count($activity['registrations']['last30Days'])" />
                <x-stat label="Dépôts (7 jours)" :value="$count($activity['uploads']['last7Days'])" />
                <x-stat label="Dépôts (30 jours)" :value="$count($activity['uploads']['last30Days'])" />
            </div>
        </section>

        <section aria-labelledby="stats-security-title">
            <h2 id="stats-security-title" class="text-lg font-semibold text-ink">Sécurité</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Connexions échouées (24 h)" :value="$count($security['failedLogins']['last24Hours'])"
                        :href="route('admin.activity.index', ['action' => \App\Enums\ActivityAction::LoginFailed->value])" />
                <x-stat label="Connexions échouées (7 jours)" :value="$count($security['failedLogins']['last7Days'])"
                        :href="route('admin.activity.index', ['action' => \App\Enums\ActivityAction::LoginFailed->value])" />
                <x-stat label="Connexions bloquées (24 h)" :value="$count($security['lockouts']['last24Hours'])"
                        :tone="$security['lockouts']['last24Hours'] > 0 ? 'danger' : 'default'"
                        :href="route('admin.activity.index', ['action' => \App\Enums\ActivityAction::LoginLocked->value])" />
                <x-stat label="Connexions bloquées (7 jours)" :value="$count($security['lockouts']['last7Days'])"
                        :href="route('admin.activity.index', ['action' => \App\Enums\ActivityAction::LoginLocked->value])" />
            </div>
        </section>

        <section aria-labelledby="stats-purchases-title">
            <h2 id="stats-purchases-title" class="text-lg font-semibold text-ink">Achats (paiement simulé)</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Achats payés" :value="$count($purchases['paid'])"
                        :href="route('admin.purchases.index', ['statut' => 'paid'])" />
                <x-stat label="Chiffre d’affaires simulé" :value="\App\Support\Money::format($purchases['revenueCents'])"
                        :href="route('admin.purchases.index', ['statut' => 'paid'])">achats payés seulement</x-stat>
                <x-stat label="Abonnements actifs" :value="$count($purchases['activeSubscriptions'])" />
                <x-stat label="Paiements échoués" :value="$count($purchases['failed'])"
                        :href="route('admin.purchases.index', ['statut' => 'failed'])" />
            </div>
        </section>

        <section aria-labelledby="ai-costs-title">
            <h2 id="ai-costs-title" class="text-lg font-semibold text-ink">Requêtes IA et coûts</h2>
            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat label="Requêtes IA (30 jours)" :value="$count($aiCosts->requests)" :href="route('admin.ai-costs.index')" />
                <x-stat label="Coût IA (30 jours)" :value="$aiCosts->hasKnownCost() ? \App\Support\MicroEuros::format($aiCosts->costMicros) : '—'"
                        :href="route('admin.ai-costs.index')">
                    génération seulement{{ $aiCosts->withoutCost > 0 ? ', dont '.$count($aiCosts->withoutCost).($aiCosts->withoutCost > 1 ? ' requêtes' : ' requête').' sans coût' : '' }}
                </x-stat>
            </div>
        </section>
    </div>
</div>
