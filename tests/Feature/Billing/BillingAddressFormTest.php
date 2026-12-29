<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Livewire\Billing\BillingAddressForm;
use App\Livewire\Credits\Checkout;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingAddressFormTest extends TestCase
{
    use RefreshDatabase;

    private const VALID = [
        'street' => '3 rue des Essais',
        'postalCode' => '69000',
        'city' => 'Lyon',
    ];

    private function save(User $user, array $values): mixed
    {
        $component = Livewire::actingAs($user)->test(BillingAddressForm::class);

        foreach ([...self::VALID, ...$values] as $property => $value) {
            $component->set($property, $value);
        }

        return $component->call('save');
    }

    public function test_the_address_is_saved_trimmed_with_france_by_default(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();

        $this->save($user, ['street' => "  3 rue   des\nEssais\u{0007} ", 'siren' => '000 000 018', 'vatNumber' => 'fr 66 000000018'])
            ->assertHasNoErrors()
            ->assertDispatched('billing-address-saved');

        $user->refresh();
        $this->assertSame('3 rue des Essais', $user->billing_street);
        $this->assertSame('FR', $user->billing_country);
        $this->assertSame('000000018', $user->billing_siren);
        $this->assertSame('FR66000000018', $user->billing_vat_number);
        $this->assertNull($user->billing_company_name);
        $this->assertTrue($user->hasBillingAddress());
        $this->assertTrue(ActivityLog::query()->where('action', ActivityAction::ProfileUpdated)->where('user_id', $user->id)->exists());
    }

    public function test_saving_the_same_address_again_writes_nothing_in_the_journal(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $this->save($user, []);
        $this->save($user->fresh(), []);

        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::ProfileUpdated)->count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidValues(): array
    {
        return [
            'adresse vide' => ['street', '', 'Le champ adresse est obligatoire.'],
            'code postal vide' => ['postalCode', '', 'Le champ code postal est obligatoire.'],
            'code postal trop court' => ['postalCode', '6900', 'Le code postal doit comporter 5 chiffres.'],
            'ville vide' => ['city', '  ', 'Le champ ville est obligatoire.'],
            'pays refusé' => ['country', 'BE', "La valeur choisie pour pays n\u{2019}est pas valide."],
            'SIREN trop court' => ['siren', '12345678', 'Le numéro SIREN doit comporter 9 chiffres.'],
            'SIREN à la clé fausse' => ['siren', '000000019', "Ce numéro SIREN n\u{2019}existe pas. Vérifiez les chiffres saisis."],
            'TVA mal formée' => ['vatNumber', 'DE123456789', "Le numéro de TVA doit s\u{2019}écrire «\u{00A0}FR\u{00A0}» suivi de 11 chiffres."],
            'TVA à la clé fausse' => ['vatNumber', 'FR00000000018', 'La clé de ce numéro de TVA ne correspond pas à son SIREN.'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_refused_in_french(string $property, string $value, string $message): void
    {
        $user = User::factory()->withoutBillingAddress()->create();

        $this->save($user, [$property => $value])
            ->assertHasErrors($property)
            ->assertSee($message, false);

        $this->assertNull($user->fresh()->billing_street);
    }

    public function test_a_value_made_of_invisible_joiners_only_counts_as_empty(): void
    {
        $user = User::factory()->create();

        $this->save($user, ['street' => "\u{200D}", 'city' => " \u{200C}\u{200D} "])->assertHasErrors(['street', 'city']);
        $this->save($user, ['companyName' => "\u{200C}"])->assertHasNoErrors();
        $this->assertNull($user->fresh()->billing_company_name);
    }

    public function test_a_siren_of_nine_zeros_is_refused_alone_or_inside_a_vat_number(): void
    {
        $user = User::factory()->create();

        $this->save($user, ['siren' => '000000000'])->assertHasErrors('siren');
        $this->save($user, ['vatNumber' => 'FR12000000000'])->assertHasErrors('vatNumber');
        $this->assertNull($user->fresh()->billing_siren);
        $this->assertNull($user->fresh()->billing_vat_number);
    }

    public function test_the_vat_number_must_match_the_siren_entered_next_to_it(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();

        $this->save($user, ['siren' => '000000026', 'vatNumber' => 'FR66000000018'])->assertHasErrors('vatNumber');
        $this->save($user, ['siren' => '000000026', 'vatNumber' => 'FR90000000026'])->assertHasNoErrors();
    }

    public function test_a_vat_key_below_ten_keeps_its_leading_zero(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();

        $this->save($user, ['vatNumber' => 'FR02000003327'])->assertHasNoErrors();
    }

    public function test_saving_is_rate_limited(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->save($user, [])->assertHasNoErrors();
        }

        $this->save($user, ['city' => 'Nantes'])->assertHasErrors('street');
        $this->assertSame('Lyon', $user->fresh()->billing_city);
    }

    public function test_the_profile_page_shows_the_form(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile'))
            ->assertOk()
            ->assertSee('Adresse de facturation')
            ->assertSeeLivewire(BillingAddressForm::class);
    }

    public function test_the_help_texts_are_not_escaped_twice(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertDontSee('&amp;nbsp;', false);
    }

    public function test_the_form_moves_the_focus_to_the_first_invalid_field(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertSee('x-data="focusFirstInvalid" x-on:submit="watchSubmit"', false);
    }

    public function test_the_checkout_asks_for_the_address_before_offering_to_pay(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $purchase = app(PurchaseService::class)->start($user, 'pack-50');

        $this->actingAs($user)->get(route('credits.checkout', $purchase))
            ->assertOk()
            ->assertSeeLivewire(BillingAddressForm::class)
            ->assertDontSee('Simuler un paiement réussi')
            ->assertSee('Simuler un échec');
    }

    public function test_the_checkout_offers_to_pay_once_the_address_is_saved(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $purchase = app(PurchaseService::class)->start($user, 'pack-50');
        $checkout = Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id]);

        $this->save($user, []);

        $checkout->dispatch('billing-address-saved')
            ->assertSee('Simuler un paiement')
            ->assertSee('3 rue des Essais')
            ->call('succeed')
            ->assertRedirect(route('credits.index'));
        $this->assertSame(PaymentStatus::Paid, $purchase->fresh()->status);
    }

    public function test_a_forged_payment_without_address_shows_an_error(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $purchase = app(PurchaseService::class)->start($user, 'pack-50');

        Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id])
            ->call('succeed')
            ->assertHasErrors('payment')
            ->assertNoRedirect();

        $this->assertSame(PaymentStatus::Pending, $purchase->fresh()->status);
    }
}
