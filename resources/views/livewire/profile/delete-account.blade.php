<div class="mt-2">
    <p class="text-sm text-muted">
        Cette action est définitive : votre compte, vos documents et vos conversations seront supprimés.
        Vos requêtes restantes et votre abonnement seront perdus. Vos factures sont conservées 10 ans, avec votre nom et votre adresse.
    </p>

    {{-- Rouverte après un envoi refusé (mot de passe faux) pour montrer l'erreur. --}}
    <x-confirm-modal id="delete-account-dialog" title="Supprimer définitivement mon compte ?"
                     :controller="'deleteAccount('.($errors->isNotEmpty() ? 'true' : 'false').')'">
        <x-slot:trigger>
            <x-button variant="danger" x-on:click="show()" aria-haspopup="dialog" aria-controls="delete-account-dialog" class="mt-4 w-full sm:w-auto">
                <x-icon name="trash" />
                Supprimer mon compte
            </x-button>
        </x-slot:trigger>

        <form id="delete-form" wire:submit="delete" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="space-y-5" novalidate>
            <p class="text-sm text-muted">Votre compte, vos documents et vos conversations seront effacés. Il ne sera pas possible de les récupérer. Vos requêtes restantes et votre abonnement seront perdus.</p>

            <x-field for="delete_password" label="Saisissez votre mot de passe pour confirmer" error="password">
                <x-input type="password" wire:model="password" autocomplete="current-password" required />
            </x-field>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-button variant="secondary" x-on:click="cancel()">Annuler</x-button>
                <x-button type="submit" variant="danger" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="delete">Supprimer définitivement mon compte</span>
                    <span wire:loading wire:target="delete">Suppression…</span>
                </x-button>
            </div>
        </form>
    </x-confirm-modal>
</div>
