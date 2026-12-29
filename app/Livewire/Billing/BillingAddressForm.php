<?php

namespace App\Livewire\Billing;

use App\Enums\ActivityAction;
use App\Livewire\Concerns\DismissesSuccessMessage;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use App\Rules\FrenchVatNumber;
use App\Rules\Siren;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Adresse de facturation du compte connecté (page Profil et page de paiement). Aucun
 * identifiant ne vient du navigateur. Les factures déjà émises gardent leur copie figée.
 */
class BillingAddressForm extends Component
{
    use DismissesSuccessMessage;
    use LimitsAttempts;

    private const MAX_SAVES_PER_MINUTE = 10;

    public string $street = '';

    public string $postalCode = '';

    public string $city = '';

    public string $country = 'FR';

    public string $companyName = '';

    public string $siren = '';

    public string $vatNumber = '';

    public function mount(): void
    {
        $user = $this->currentUser();

        $this->street = (string) $user->billing_street;
        $this->postalCode = (string) $user->billing_postal_code;
        $this->city = (string) $user->billing_city;
        $this->country = $user->billing_country ?? 'FR';
        $this->companyName = (string) $user->billing_company_name;
        $this->siren = (string) $user->billing_siren;
        $this->vatNumber = (string) $user->billing_vat_number;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $this->beginAction();
        $user = $this->currentUser();

        $limits = [['key' => 'billing-address:'.$user->id, 'max' => self::MAX_SAVES_PER_MINUTE, 'decay' => 60]];
        $this->throwIfTooManyAttempts($limits, 'street');
        $this->hitLimits($limits);

        $this->normalize();

        $validated = $this->validate([
            'street' => ['required', 'string', 'max:255'],
            'postalCode' => ['bail', 'required', 'string', 'regex:/^\d{5}$/'],
            'city' => ['required', 'string', 'max:100'],
            'country' => ['required', Rule::in(array_keys((array) config('billing.countries')))],
            'companyName' => ['nullable', 'string', 'max:255'],
            'siren' => ['nullable', 'string', new Siren],
            'vatNumber' => ['nullable', 'string', new FrenchVatNumber($this->siren)],
        ], [
            'postalCode.regex' => __('credits.billing_address.postal_code_format'),
        ]);

        $user->forceFill([
            'billing_street' => $validated['street'],
            'billing_postal_code' => $validated['postalCode'],
            'billing_city' => $validated['city'],
            'billing_country' => $validated['country'],
            'billing_company_name' => $validated['companyName'] ?: null,
            'billing_siren' => $validated['siren'] ?: null,
            'billing_vat_number' => $validated['vatNumber'] ?: null,
        ]);

        if ($user->isDirty()) {
            $user->save();
            $activityLogger->record(ActivityAction::ProfileUpdated, $user);
        }

        $this->saved = true;
        $this->dispatch('billing-address-saved');
    }

    public function render(): View
    {
        return view('livewire.billing.billing-address-form', [
            'countries' => (array) config('billing.countries'),
        ]);
    }

    /**
     * Une seule ligne par champ, sans caractère de contrôle (ces textes iront dans un XML) ;
     * les identifiants sont saisis avec ou sans espaces.
     */
    private function normalize(): void
    {
        $line = fn (string $value): string => Str::squish((string) preg_replace('/(?!\s)\p{C}/u', '', $value));
        $compact = fn (string $value): string => (string) preg_replace('/[\s\p{Z}\p{C}]+/u', '', $value);

        $this->street = $line($this->street);
        $this->city = $line($this->city);
        $this->companyName = $line($this->companyName);
        $this->postalCode = $compact($this->postalCode);
        $this->siren = $compact($this->siren);
        $this->vatNumber = Str::upper($compact($this->vatNumber));
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
