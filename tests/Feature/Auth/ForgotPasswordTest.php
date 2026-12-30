<?php

namespace Tests\Feature\Auth;

use App\Enums\ActivityAction;
use App\Livewire\Auth\ForgotPassword;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const SAME_MESSAGE = 'Si un compte existe pour cette adresse, un lien de réinitialisation vient d’être envoyé (un envoi par minute au plus).';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        Notification::fake();
    }

    public function test_the_page_is_displayed_to_guests(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Mot de passe oublié');
    }

    public function test_the_login_page_links_to_it(): void
    {
        $this->get(route('login'))->assertSee(route('password.request'));
    }

    public function test_authenticated_users_are_redirected_away(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('password.request'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_known_email_receives_a_link_and_the_message_is_shown(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        Livewire::test(ForgotPassword::class)
            ->set('email', 'awa@example.com')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSee(self::SAME_MESSAGE);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_an_unknown_email_gets_exactly_the_same_message_and_no_mail(): void
    {
        Livewire::test(ForgotPassword::class)
            ->set('email', 'inconnu@example.com')
            ->call('sendLink')
            ->assertHasNoErrors()
            ->assertSee(self::SAME_MESSAGE);

        Notification::assertNothingSent();
    }

    public function test_known_and_unknown_emails_give_the_same_response_state(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        $known = Livewire::test(ForgotPassword::class)->set('email', 'awa@example.com')->call('sendLink');
        $unknown = Livewire::test(ForgotPassword::class)->set('email', 'inconnu@example.com')->call('sendLink');

        $this->assertSame(
            array_diff_key($known->instance()->all(), ['email' => true]),
            array_diff_key($unknown->instance()->all(), ['email' => true]),
        );
    }

    public function test_the_email_is_matched_ignoring_case_and_spaces(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        Livewire::test(ForgotPassword::class)
            ->set('email', '  AWA@Example.com ')
            ->call('sendLink');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_a_second_request_within_the_broker_delay_shows_the_same_message(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        $component = Livewire::test(ForgotPassword::class)->set('email', 'awa@example.com');
        $component->call('sendLink');
        $component->call('sendLink')->assertHasNoErrors()->assertSee(self::SAME_MESSAGE);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
    }

    public function test_an_invalid_email_is_rejected(): void
    {
        Livewire::test(ForgotPassword::class)
            ->set('email', 'pas-un-email')
            ->call('sendLink')
            ->assertHasErrors(['email' => 'email']);
    }

    public function test_requests_are_rate_limited_per_email_and_ip(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);
        $component = Livewire::test(ForgotPassword::class)->set('email', 'awa@example.com');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $component->call('sendLink')->assertHasNoErrors();
        }

        $component->call('sendLink')->assertHasErrors(['email']);
    }

    public function test_requests_are_rate_limited_per_ip_whatever_the_email(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            Livewire::test(ForgotPassword::class)
                ->set('email', "inconnu{$attempt}@example.com")
                ->call('sendLink')
                ->assertHasNoErrors();
        }

        Livewire::test(ForgotPassword::class)
            ->set('email', 'encore@example.com')
            ->call('sendLink')
            ->assertHasErrors(['email']);
    }

    public function test_the_rate_limit_message_does_not_depend_on_the_account(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        $messages = [];
        foreach (['awa@example.com', 'inconnu@example.com'] as $email) {
            $component = Livewire::test(ForgotPassword::class)->set('email', $email);
            for ($attempt = 1; $attempt <= 6; $attempt++) {
                $component->call('sendLink');
            }
            $messages[] = preg_replace('/\d+/', 'N', $component->errors()->first('email'));
        }

        $this->assertSame($messages[0], $messages[1]);
    }

    public function test_a_sent_link_is_logged_without_any_secret(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        Livewire::test(ForgotPassword::class)->set('email', 'awa@example.com')->call('sendLink');

        $log = ActivityLog::where('action', ActivityAction::PasswordResetRequested)->sole();
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_an_unknown_email_writes_nothing_in_the_log(): void
    {
        Livewire::test(ForgotPassword::class)->set('email', 'inconnu@example.com')->call('sendLink');

        $this->assertSame(0, ActivityLog::where('action', ActivityAction::PasswordResetRequested)->count());
    }
}
