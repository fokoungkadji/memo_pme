<x-layouts.app :title="'Mon profil'">
    <h1 class="text-2xl font-semibold">Mon profil</h1>

    <div class="mt-6 max-w-2xl space-y-6">
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" aria-labelledby="profile-title">
            <h2 id="profile-title" class="text-lg font-semibold">Informations personnelles</h2>
            <livewire:profile.update-profile />
        </section>

        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" aria-labelledby="password-title">
            <h2 id="password-title" class="text-lg font-semibold">Changer le mot de passe</h2>
            <livewire:profile.update-password />
        </section>

        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-red-200 sm:p-6" aria-labelledby="delete-title">
            <h2 id="delete-title" class="text-lg font-semibold text-red-800">Supprimer mon compte</h2>
            <livewire:profile.delete-account />
        </section>
    </div>
</x-layouts.app>
