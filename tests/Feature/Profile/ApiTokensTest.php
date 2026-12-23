<?php

namespace Tests\Feature\Profile;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Livewire\Profile\ApiTokens;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ApiTokensTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Mot-de-passe-solide42';

    private function user(): User
    {
        return User::factory()->create(['password' => self::PASSWORD]);
    }

    /**
     * @param  list<string>  $abilities
     */
    private function createToken(User $user, string $name = 'Script de sauvegarde', array $abilities = ['documents:read'], string $lifetime = '30', string $password = self::PASSWORD): Testable
    {
        return Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->set('tokenName', $name)
            ->set('abilities', $abilities)
            ->set('lifetime', $lifetime)
            ->set('current_password', $password)
            ->call('create');
    }

    public function test_the_profile_page_shows_the_api_access_section(): void
    {
        $this->actingAs($this->user())
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('Accès API')
            ->assertSeeLivewire(ApiTokens::class);
    }

    public function test_a_token_is_created_with_its_name_abilities_and_expiry(): void
    {
        $user = $this->user();

        $component = $this->createToken($user, abilities: ['documents:read', 'ai:read'], lifetime: '90')
            ->assertHasNoErrors();

        $token = PersonalAccessToken::query()->sole();
        $this->assertTrue($token->tokenable->is($user));
        $this->assertSame('Script de sauvegarde', $token->name);
        $this->assertSame(['documents:read', 'ai:read'], $token->abilities);
        $this->assertNotNull($token->expires_at);
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $token->expires_at->timestamp, 5);

        $plainText = $component->get('plainTextToken');
        $this->assertIsString($plainText);
        $this->assertStringStartsWith($token->id.'|memo_', $plainText);
        $this->assertTrue(PersonalAccessToken::findToken($plainText)?->is($token));
        $component->assertSee($plainText)
            ->assertSet('tokenName', '')
            ->assertSet('current_password', '');
    }

    public function test_a_token_can_be_created_without_expiry(): void
    {
        $this->createToken($this->user(), lifetime: 'never')->assertHasNoErrors();

        $this->assertNull(PersonalAccessToken::query()->sole()->expires_at);
    }

    public function test_the_creation_is_logged(): void
    {
        $user = $this->user();

        $this->createToken($user);

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivityAction::ApiTokenCreated, $log->action);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(ActivityChannel::Web, $log->channel);
    }

    public function test_a_wrong_password_creates_no_token(): void
    {
        $this->createToken($this->user(), password: 'Faux-mot-de-passe1')
            ->assertHasErrors('current_password')
            ->assertSet('plainTextToken', null);

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_name_and_at_least_one_ability_are_required(): void
    {
        $this->createToken($this->user(), name: '', abilities: [])
            ->assertHasErrors(['tokenName' => 'required', 'abilities' => 'required']);

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_an_unknown_ability_or_lifetime_is_refused(): void
    {
        $this->createToken($this->user(), abilities: ['*'], lifetime: '3650')
            ->assertHasErrors(['abilities.0', 'lifetime']);

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_number_of_tokens_per_account_is_limited(): void
    {
        config(['api.max_tokens_per_user' => 2]);
        $user = $this->user();
        $user->createToken('Un', ['documents:read']);
        $user->createToken('Deux', ['documents:read']);

        $this->createToken($user)
            ->assertHasErrors('tokenName')
            ->assertSee('Vous avez atteint le nombre maximal de jetons (2). Révoquez-en un pour en créer un autre.');

        $this->assertSame(2, $user->tokens()->count());
    }

    public function test_the_creations_per_minute_are_limited(): void
    {
        config(['api.token_creations_per_minute' => 1]);
        $user = $this->user();

        $this->createToken($user, name: 'Premier')->assertHasNoErrors();
        $this->createToken($user, name: 'Second')->assertHasErrors('tokenName');

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_an_account_with_an_unverified_email_cannot_create_a_token(): void
    {
        $user = User::factory()->unverified()->create(['password' => self::PASSWORD]);

        $this->createToken($user)->assertForbidden();

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_token_is_shown_only_once(): void
    {
        $component = $this->createToken($this->user());
        $plainText = (string) $component->get('plainTextToken');

        $component->call('dismissToken')
            ->assertSet('plainTextToken', null)
            ->assertDontSee($plainText);
    }

    public function test_the_token_disappears_when_another_profile_form_is_used(): void
    {
        $component = $this->createToken($this->user());

        $component->dispatch('profile-action-started', source: 'autre-composant')
            ->assertSet('plainTextToken', null);
    }

    public function test_the_list_shows_my_tokens_with_their_details_and_never_their_secret(): void
    {
        $user = $this->user();
        $created = $user->createToken('Intégration comptable', ['documents:read', 'documents:write'], now()->addDays(30));
        $created->accessToken->forceFill(['last_used_at' => now()])->save();
        User::factory()->create()->createToken('Jeton d’un autre compte', ['ai:read']);

        Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->assertSee('Intégration comptable')
            ->assertSee('Lire mes documents')
            ->assertSee('Ajouter et supprimer des documents')
            ->assertSee(now()->addDays(30)->timezone((string) config('app.display_timezone'))->format('d/m/Y'))
            ->assertDontSee('Jeton d’un autre compte')
            ->assertDontSee($created->accessToken->token)
            ->assertDontSee($created->plainTextToken);
    }

    public function test_an_expired_token_is_marked_as_such(): void
    {
        $user = $this->user();
        $user->createToken('Ancien', ['documents:read'], now()->subDay());

        Livewire::actingAs($user)->test(ApiTokens::class)->assertSee('Expiré');
    }

    public function test_a_token_without_expiry_says_so_plainly(): void
    {
        $user = $this->user();
        $user->createToken('Permanent', ['documents:read']);

        Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->assertSee('Sans expiration')
            ->assertDontSee('Expire le');
    }

    public function test_a_token_can_be_revoked_and_the_revocation_is_logged(): void
    {
        $user = $this->user();
        $token = $user->createToken('À révoquer', ['documents:read'])->accessToken;

        Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->call('revoke', $token->id)
            ->assertHasNoErrors()
            ->assertViewHas('tokens', fn ($tokens): bool => $tokens->isEmpty());

        $this->assertModelMissing($token);
        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivityAction::ApiTokenRevoked, $log->action);
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_the_token_of_another_account_cannot_be_revoked(): void
    {
        $token = User::factory()->create()->createToken('Autre', ['documents:read'])->accessToken;

        Livewire::actingAs($this->user())
            ->test(ApiTokens::class)
            ->call('revoke', $token->id)
            ->assertNotFound();

        $this->assertModelExists($token);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_a_confirmation_names_the_revoked_token_until_the_next_action(): void
    {
        $user = $this->user();
        $token = $user->createToken('Script <b>nuit</b>', ['documents:read'])->accessToken;

        Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->call('revoke', $token->id)
            ->assertSee('Le jeton « Script &lt;b&gt;nuit&lt;/b&gt; » a été révoqué.', false)
            ->call('dismissSuccessMessage', 'autre-composant')
            ->assertDontSee('a été révoqué.');
    }

    public function test_the_revoked_token_name_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($this->user())->test(ApiTokens::class)->set('revokedTokenName', 'Faux');
    }

    public function test_each_revoke_button_names_its_token_for_screen_readers(): void
    {
        $user = $this->user();
        $user->createToken('Sauvegarde nocturne', ['documents:read']);

        Livewire::actingAs($user)
            ->test(ApiTokens::class)
            ->assertSeeInOrder(['Révoquer', '<span class="sr-only">le jeton « Sauvegarde nocturne »</span>'], false);
    }

    public function test_the_abilities_error_uses_the_label_of_the_field(): void
    {
        $this->createToken($this->user(), abilities: [])
            ->assertHasErrors(['abilities'])
            ->assertSee('Le champ droits du jeton est obligatoire.');
    }
}
