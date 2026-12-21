<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Exceptions\PropertyNotFoundException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Une requête Livewire modifiée à la main (empreinte cassée, propriété verrouillée,
 * méthode qui n'existe pas) est refusée par un 403 ou un 419, jamais par une erreur 500,
 * et n'est pas journalisée comme une panne : sinon, n'importe qui remplirait le journal.
 * Ces tests passent par une vraie requête HTTP, comme le navigateur : `Livewire::test()`
 * relance les exceptions sans passer par le gestionnaire d'erreurs.
 */
class ForgedLivewireRequestTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<MessageLogged> */
    private array $loggedMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(MessageLogged::class, function (MessageLogged $message): void {
            $this->loggedMessages[] = $message;
        });
    }

    private function assertNothingLogged(): void
    {
        $this->assertSame([], array_map(
            fn (MessageLogged $message): string => $message->level.' '.$message->message,
            $this->loggedMessages,
        ));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function debugModes(): array
    {
        return [
            'en développement' => [true],
            'en production' => [false],
        ];
    }

    #[DataProvider('debugModes')]
    public function test_a_snapshot_with_a_broken_checksum_gets_a_page_expired_response(bool $debug): void
    {
        config(['app.debug' => $debug]);
        $user = User::factory()->create(['name' => 'Alice']);
        $snapshot = $this->profileSnapshot($user);
        $snapshot['data']['name'] = 'Mallory';

        $this->sendUpdate($user, $snapshot)->assertStatus(419);

        $this->assertNothingLogged();
        $this->assertSame('Alice', $user->refresh()->name);
    }

    #[DataProvider('debugModes')]
    public function test_updating_a_locked_property_is_forbidden(bool $debug): void
    {
        config(['app.debug' => $debug]);
        $user = User::factory()->create();

        $this->sendUpdate($user, $this->profileSnapshot($user), updates: ['verificationRetryAfter' => 1])
            ->assertForbidden();

        $this->assertNothingLogged();
    }

    #[DataProvider('debugModes')]
    public function test_calling_a_method_that_does_not_exist_is_forbidden(bool $debug): void
    {
        config(['app.debug' => $debug]);
        $user = User::factory()->create();

        $this->sendUpdate($user, $this->profileSnapshot($user), calls: [['method' => 'methodeInconnue', 'params' => []]])
            ->assertForbidden();

        $this->assertNothingLogged();
    }

    #[DataProvider('debugModes')]
    public function test_calling_a_lifecycle_hook_from_the_browser_is_forbidden(bool $debug): void
    {
        config(['app.debug' => $debug]);
        $user = User::factory()->create();

        $this->sendUpdate($user, $this->profileSnapshot($user), calls: [['method' => 'mount', 'params' => []]])
            ->assertForbidden();

        $this->assertNothingLogged();
    }

    #[DataProvider('debugModes')]
    public function test_updating_a_property_that_does_not_exist_is_forbidden(bool $debug): void
    {
        config(['app.debug' => $debug]);
        $user = User::factory()->create();

        $this->sendUpdate($user, $this->profileSnapshot($user), updates: ['proprieteInconnue' => 'x'])
            ->assertForbidden();

        $this->assertNothingLogged();
    }

    /**
     * Lire une propriété qui n'existe pas (faute de frappe dans un composant ou une vue) est
     * un bogue, pas une requête forgée : l'erreur reste une 500 rapportée.
     */
    public function test_reading_an_unknown_property_stays_a_reported_error(): void
    {
        config(['app.debug' => false]);
        Route::get('/test-erreur-livewire', fn () => throw new PropertyNotFoundException('documnetId', 'documents.show-document'))
            ->middleware('web');

        $this->get('/test-erreur-livewire')->assertStatus(500);

        $this->assertNotSame([], $this->loggedMessages);
    }

    public function test_an_untouched_request_still_works(): void
    {
        $user = User::factory()->create(['name' => 'Alice']);

        $this->sendUpdate($user, $this->profileSnapshot($user), updates: ['name' => 'Alice Martin'], calls: [['method' => 'save', 'params' => []]])
            ->assertOk();

        $this->assertSame('Alice Martin', $user->refresh()->name);
    }

    /**
     * Snapshot du formulaire de profil tel que le navigateur le reçoit.
     *
     * @return array<string, mixed>
     */
    private function profileSnapshot(User $user): array
    {
        $html = $this->actingAs($user)->get(route('profile'))->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $matches);

        foreach ($matches[1] as $encoded) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES), true);

            if (($snapshot['memo']['name'] ?? null) === 'profile.update-profile') {
                return $snapshot;
            }
        }

        $this->fail('Formulaire de profil introuvable dans la page.');
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $updates
     * @param  list<array{method: string, params: list<mixed>}>  $calls
     */
    private function sendUpdate(User $user, array $snapshot, array $updates = [], array $calls = []): TestResponse
    {
        return $this->actingAs($user)->postJson(
            app('livewire')->getUpdateUri(),
            ['components' => [[
                'snapshot' => json_encode($snapshot),
                'updates' => $updates,
                'calls' => $calls,
            ]]],
            ['X-Livewire' => '1'],
        );
    }
}
