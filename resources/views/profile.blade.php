<x-layouts.app :title="'Mon profil'">
    <x-page-header title="Mon profil" />

    <div class="mt-6 max-w-2xl space-y-6">
        <x-card title="Informations personnelles" heading-id="profile-title">
            <livewire:profile.update-profile />
        </x-card>

        <x-card title="Adresse de facturation" heading-id="billing-title">
            <p class="mt-1 text-sm text-muted">Elle figure sur vos prochaines factures et elle est demandée avant un achat. Les factures déjà émises ne changent pas.</p>
            <livewire:billing.billing-address-form />
        </x-card>

        <x-card title="Changer le mot de passe" heading-id="password-title">
            <livewire:profile.update-password />
        </x-card>

        <x-card title="Apparence" heading-id="theme-title">
            <p class="mt-1 text-sm text-muted">Thème de l’interface. « Système » suit le réglage clair ou sombre de votre appareil.</p>
            <x-theme-picker :theme="auth()->user()->theme" variant="cards" class="mt-4" />
        </x-card>

        <x-card title="Accès API" heading-id="api-tokens-title">
            <livewire:profile.api-tokens />
        </x-card>

        <x-card title="Supprimer mon compte" heading-id="delete-title" tone="danger">
            <livewire:profile.delete-account />
        </x-card>
    </div>
</x-layouts.app>
