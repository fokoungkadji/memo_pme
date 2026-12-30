<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Enums\PurchaseType;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Billing\BillingAddressForm;
use App\Livewire\Profile\UpdateProfile;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\ActivityLogger;
use App\Support\InvoiceData;
use App\Support\SubscriptionPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Textes et parcours d'un nouvel utilisateur (tâche 14.3).
 */
class OnboardingTextsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_offers_both_next_steps(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Déposez vos documents, puis posez vos questions')
            ->assertSee('href="'.route('documents.index').'"', false)
            ->assertSee('Poser une question')
            ->assertDontSee('bientôt');
    }

    public function test_deleting_the_account_says_what_is_lost_and_what_is_kept(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertSee('Vos requêtes restantes et votre abonnement seront perdus.')
            ->assertSee("Vos factures sont conservées 10\u{00A0}ans, avec votre nom et votre adresse.");
    }

    public function test_registration_refuses_an_address_without_a_domain_extension(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Alice')
            ->set('email', 'alice@exemple')
            ->set('password', 'Motdepasse1234')
            ->set('password_confirmation', 'Motdepasse1234')
            ->call('register')
            ->assertHasErrors('email');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_profile_refuses_an_address_without_a_domain_extension(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(UpdateProfile::class)
            ->set('email', 'alice@exemple')
            ->set('current_password', 'password')
            ->call('save')
            ->assertHasErrors('email');

        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_an_account_with_an_older_form_of_address_can_still_change_its_name(): void
    {
        $user = User::factory()->create(['email' => 'josé@exemple.fr']);

        Livewire::actingAs($user)->test(UpdateProfile::class)
            ->set('name', 'José Martin')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('José Martin', $user->fresh()->name);
    }

    public function test_an_unverified_administrator_sees_no_administration_link(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->get(route('profile'))
            ->assertDontSee('href="'.route('admin.index').'"', false);
    }

    public function test_the_validation_email_welcomes_a_new_account(): void
    {
        $user = User::factory()->unverified()->create();

        $mail = (new VerifyEmailNotification)->toMail($user);

        $this->assertStringContainsString('Bienvenue', implode(' ', $mail->introLines));
    }

    public function test_the_validation_email_after_an_address_change_does_not_welcome_again(): void
    {
        $user = User::factory()->unverified()->create();
        app(ActivityLogger::class)->record(ActivityAction::EmailChanged, $user);

        $mail = (new VerifyEmailNotification)->toMail($user);

        $this->assertStringContainsString('Confirmez votre nouvelle adresse email', implode(' ', $mail->introLines));
        $this->assertStringNotContainsString('Bienvenue', implode(' ', $mail->introLines));
    }

    public function test_a_disabled_account_is_told_whom_to_write_to(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_active' => false])->save();

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertSee((string) config('legal.contact_email'));
    }

    public function test_the_address_change_warning_gives_a_contact_address(): void
    {
        $mail = (new EmailChangedNotification(now()))->toMail((object) []);

        $this->assertStringContainsString((string) config('legal.contact_email'), implode(' ', $mail->introLines));
    }

    public function test_an_unverified_account_sees_no_menu_link_that_bounces_back(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('profile'))
            ->assertOk()
            ->assertDontSee('href="'.route('documents.index').'"', false)
            ->assertDontSee('href="'.route('assistant').'"', false)
            ->assertDontSee('href="'.route('credits.index').'"', false)
            ->assertSee('href="'.route('profile').'"', false);
    }

    public function test_the_credits_screens_speak_of_requests(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('credits.index'))
            ->assertSee('<title>Requêtes et achats — ', false)
            ->assertSee('au total')
            ->assertDontSee('toutes sources confondues')
            ->assertDontSee('Crédits et achats');
    }

    public function test_the_checkout_of_a_subscription_says_it_renews_itself(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $purchase = Purchase::factory()->for($user)->create([
            'type' => PurchaseType::Subscription,
            'amount_cents' => 990,
            'status' => 'pending',
            'paid_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('credits.checkout', $purchase))
            ->assertSee("9,90\u{00A0}€ par mois, renouvelé automatiquement, résiliable à tout moment.")
            ->assertSee('Enregistrez votre adresse pour pouvoir payer.')
            ->assertSeeLivewire(BillingAddressForm::class);
    }

    public function test_the_end_of_a_subscription_is_the_last_full_day_as_on_the_invoice(): void
    {
        $this->travelTo(Carbon::parse('2026-12-30 14:00:00', 'UTC'));
        $user = User::factory()->create();
        $endsAt = Carbon::parse('2027-01-30 14:00:00', 'UTC');
        Subscription::factory()->for($user)->cancelled()->create(['current_period_ends_at' => $endsAt]);

        $this->assertSame('29/01/2027', SubscriptionPeriod::lastDay($endsAt)->format('d/m/Y'));

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertSee('jusqu’au 29/01/2027 inclus')
            ->assertDontSee('30/01/2027');

        $purchase = Purchase::factory()->make([
            'type' => PurchaseType::Subscription,
            'paid_at' => now(),
            'expires_at' => $endsAt,
        ]);
        $purchase->setRelation('user', $user);

        $this->assertSame('29/01/2027', InvoiceData::fromPurchase($purchase, 'MEMO-2026-000001', now())
            ->periodEndsAt?->timezone(config('app.display_timezone'))->format('d/m/Y'));
    }

    public function test_a_new_invoice_gives_the_project_contact_address(): void
    {
        $purchase = Purchase::factory()->make(['paid_at' => now()]);
        $purchase->setRelation('user', User::factory()->make());

        $data = InvoiceData::fromPurchase($purchase, 'MEMO-2026-000001', now());

        $this->assertSame(config('legal.contact_email'), $data->sellerEmail);
    }

    public function test_emails_say_the_project_is_a_demonstration_and_use_the_accent_colour(): void
    {
        $user = User::factory()->unverified()->create();
        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();
        $css = (string) file_get_contents(resource_path('views/vendor/mail/html/themes/memo.css'));
        preg_match('/--mp-accent: (#[0-9a-f]{6});/', (string) file_get_contents(resource_path('css/app.css')), $accent);

        $this->assertStringContainsString('société fictive', $html);
        $this->assertStringNotContainsString('Tous droits réservés', $html);
        $this->assertMatchesRegularExpression('/\.button-primary \{\s*background-color: '.$accent[1].';/', $css);
    }

    public function test_token_scopes_are_named_in_french_with_a_link_to_the_documentation(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertDontSee('documents:read</code>', false)
            ->assertSee('docs/api.md');
    }

    public function test_one_remaining_request_is_written_in_the_singular(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create(['requests_left' => 1]);

        $this->actingAs($admin)
            ->get(route('admin.users.show', $user))
            ->assertSee('1 requête restante sur 300')
            ->assertDontSee('1 requêtes restantes');
    }
}
