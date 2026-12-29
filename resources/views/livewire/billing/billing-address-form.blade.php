<form wire:submit="save" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-4 space-y-5" novalidate>
    <x-field for="billing_street" label="Adresse" error="street">
        <x-input type="text" wire:model="street" autocomplete="street-address" required maxlength="255" />
    </x-field>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-field for="billing_postal_code" label="Code postal" error="postalCode">
            <x-input type="text" wire:model="postalCode" autocomplete="postal-code" inputmode="numeric" required maxlength="10" />
        </x-field>

        <x-field for="billing_city" label="Ville" error="city" class="sm:col-span-2">
            <x-input type="text" wire:model="city" autocomplete="address-level2" required maxlength="100" />
        </x-field>
    </div>

    <x-field for="billing_country" label="Pays" error="country">
        <x-input as="select" wire:model="country" autocomplete="country" required>
            @foreach ($countries as $code => $countryName)
                <option value="{{ $code }}">{{ $countryName }}</option>
            @endforeach
        </x-input>
    </x-field>

    <fieldset class="space-y-5">
        <legend class="text-sm font-semibold text-ink">Client professionnel (facultatif)</legend>

        <x-field for="billing_company_name" label="Raison sociale" error="companyName"
                 help="Si elle est saisie, elle devient le nom de l’acheteur sur vos factures.">
            <x-input type="text" wire:model="companyName" autocomplete="organization" maxlength="255" />
        </x-field>

        <x-field for="billing_siren" label="Numéro SIREN" error="siren" help="9 chiffres.">
            <x-input type="text" wire:model="siren" inputmode="numeric" maxlength="20" />
        </x-field>

        <x-field for="billing_vat_number" label="Numéro de TVA" error="vatNumber" help="« FR » suivi de 11 chiffres.">
            <x-input type="text" wire:model="vatNumber" maxlength="20" />
        </x-field>
    </fieldset>

    @if ($saved)
        <x-focus-notice><x-alert type="success">{{ __('credits.billing_address.saved') }}</x-alert></x-focus-notice>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" wire:target="save" class="w-full sm:w-auto">
        <span wire:loading.remove wire:target="save">Enregistrer l’adresse</span>
        <span wire:loading wire:target="save">Enregistrement…</span>
    </x-button>
</form>
