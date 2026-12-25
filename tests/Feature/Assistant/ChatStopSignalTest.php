<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use App\Support\ChatStopSignal;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Le drapeau « arrêter cette réponse » (tâche 21.2). La base est validée pour de vrai : un second
 * processus PHP (le vrai cas de PHP-FPM, où l'arrêt et la réponse sont deux requêtes) doit la voir.
 */
class ChatStopSignalTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const string TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    public function test_a_requested_stop_is_seen_for_this_account_and_this_token_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $signal = new ChatStopSignal;

        $this->assertFalse($signal->isRequested($user, self::TOKEN));

        $signal->request($user, self::TOKEN);

        $this->assertTrue($signal->isRequested($user, self::TOKEN));
        $this->assertFalse($signal->isRequested($other, self::TOKEN), 'Le jeton d’un autre compte n’arrête rien.');
        $this->assertFalse($signal->isRequested($user, 'ffffffffffffffffffffffffffffffff'), 'Un autre envoi n’est pas arrêté.');
    }

    public function test_a_stop_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $signal = new ChatStopSignal;

        $signal->request($user, self::TOKEN);
        $signal->clear($user, self::TOKEN);

        $this->assertFalse($signal->isRequested($user, self::TOKEN));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidTokens(): array
    {
        return [
            'vide' => [''],
            'trop court' => ['abc123'],
            'trop long' => [str_repeat('a', 65)],
            'caractères interdits' => ['abcdefghijklmnop/../x'],
            'espace' => ['abcdefghijklmnop qrstuvwx'],
            'retour à la ligne final' => [self::TOKEN."\n"],
        ];
    }

    #[DataProvider('invalidTokens')]
    public function test_an_invalid_token_is_never_recorded(string $token): void
    {
        config(['cache.default' => 'database']);
        $user = User::factory()->create();
        $signal = new ChatStopSignal;

        $signal->request($user, $token);

        $this->assertFalse(ChatStopSignal::isValidToken($token));
        $this->assertFalse($signal->isRequested($user, $token));
        $this->assertSame(0, DB::table('cache')->count());
    }

    /**
     * Garde du cache partagé : en production, l'arrêt et la réponse sont traités par deux processus
     * PHP-FPM différents. Ce test lance un VRAI second processus avec `CACHE_STORE=database` : il échoue
     * si `ChatStopSignal` passe un jour par un cache propre au processus (`array`).
     */
    public function test_a_stop_requested_by_another_php_process_is_seen_through_the_shared_cache(): void
    {
        config(['cache.default' => 'database']);
        $user = User::factory()->create();

        $this->runInAnotherProcess($user, 'database');

        $this->assertTrue((new ChatStopSignal)->isRequested($user, self::TOKEN));
    }

    /**
     * Preuve que le test précédent peut échouer : avec le cache `array`, l'autre processus écrit dans sa
     * propre mémoire et rien n'est partagé (c'est pourquoi la production refuse ce cache).
     */
    public function test_a_stop_requested_with_the_array_cache_is_not_shared_between_processes(): void
    {
        config(['cache.default' => 'database']);
        $user = User::factory()->create();

        $this->runInAnotherProcess($user, 'array');

        $this->assertFalse((new ChatStopSignal)->isRequested($user, self::TOKEN));
    }

    private function runInAnotherProcess(User $user, string $cacheStore): void
    {
        $process = proc_open(
            [PHP_BINARY, base_path('tests/Fixtures/request-chat-stop.php'), (string) $user->id, self::TOKEN],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            [...getenv(), 'CACHE_STORE' => $cacheStore],
        );
        $this->assertIsResource($process);

        $output = trim((string) stream_get_contents($pipes[1]));
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertSame('DONE', $output, 'Le second processus a échoué : '.$errors);
    }
}
