<x-layouts.app :title="'Mon profil'">
    <x-page-header title="Mon profil" />

    <div class="mt-6 max-w-2xl space-y-6">
        <x-card title="Informations personnelles" heading-id="profile-title">
            <livewire:profile.update-profile />
        </x-card>

        <x-card title="Changer le mot de passe" heading-id="password-title">
            <livewire:profile.update-password />
        </x-card>

        <x-card title="Supprimer mon compte" heading-id="delete-title" tone="danger">
            <livewire:profile.delete-account />
        </x-card>
    </div>
</x-layouts.app>
