<?php

namespace Tests\Feature\Ai;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Exceptions\InsufficientCreditsException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * Le seul endroit qui transforme une erreur d'IA en message pour l'utilisateur : français,
 * clair, sans aucun détail technique (serveur, code HTTP, texte d'erreur du fournisseur).
 */
class AiErrorMessageTest extends TestCase
{
    private const string TECHNICAL_ERROR = 'model "llama9" not found (cle-secrete-123)';

    /**
     * @return array<string, array{AiProviderException, string}>
     */
    public static function messages(): array
    {
        $busy = AiQuotaExceededException::busy('ollama', 429, 5, self::TECHNICAL_ERROR);

        return [
            'quota' => [$busy, 'L’assistant est très sollicité en ce moment. Réessayez dans une minute.'],
            'file d’attente pleine' => [AiQueueTimeoutException::full(2), 'De nombreuses questions sont en cours. Réessayez dans une minute.'],
            'file d’attente trop longue' => [AiQueueTimeoutException::waitedTooLong(90), 'De nombreuses questions sont en cours. Réessayez dans une minute.'],
            'délai de connexion' => [AiTimeoutException::connecting('ollama'), 'L’assistant met trop de temps à répondre. Réessayez dans un instant.'],
            'silence' => [AiTimeoutException::waitingForResponse('ollama'), 'L’assistant met trop de temps à répondre. Réessayez dans un instant.'],
            'durée totale' => [AiTimeoutException::totalDurationExceeded('ollama'), 'L’assistant met trop de temps à répondre. Réessayez dans un instant.'],
            'connexion refusée' => [AiProviderUnavailableException::connectionRefused('ollama'), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'erreur 5xx' => [AiProviderUnavailableException::serverError('ollama', 500, null, self::TECHNICAL_ERROR), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'modèle introuvable' => [AiProviderUnavailableException::modelNotFound('ollama', self::TECHNICAL_ERROR), 'L’assistant est indisponible pour le moment.'],
            'non authentifié' => [AiProviderUnavailableException::rejected('ollama', 401, self::TECHNICAL_ERROR), 'L’assistant est indisponible pour le moment.'],
            'accès refusé' => [AiProviderUnavailableException::rejected('ollama', 403, self::TECHNICAL_ERROR), 'L’assistant est indisponible pour le moment.'],
            'demande invalide' => [AiProviderUnavailableException::rejected('ollama', 400, self::TECHNICAL_ERROR), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'erreur signalée' => [AiProviderUnavailableException::reportedError('ollama', self::TECHNICAL_ERROR), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'disjoncteur ouvert' => [AiProviderUnavailableException::circuitOpen('ollama'), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'erreur réseau' => [AiNetworkException::failed('ollama'), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'coupure' => [AiNetworkException::dropped('ollama'), 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.'],
            'réponse illisible' => [AiInvalidResponseException::unreadable('ollama'), 'L’assistant a renvoyé une réponse inutilisable. Réessayez dans un instant.'],
            'champ manquant' => [AiInvalidResponseException::missingField('ollama', 'message.content'), 'L’assistant a renvoyé une réponse inutilisable. Réessayez dans un instant.'],
            'flux interrompu' => [AiStreamInterruptedException::after('Le contrat', AiNetworkException::dropped('ollama')), 'La réponse a été interrompue. Voici ce qui a pu être généré :'],
        ];
    }

    #[DataProvider('messages')]
    public function test_each_error_has_a_clear_french_message(AiProviderException $exception, string $expected): void
    {
        $this->assertSame(str_replace(' :', "\u{A0}:", $expected), AiErrorMessage::for($exception));
    }

    #[DataProvider('messages')]
    public function test_no_message_shows_a_technical_detail(AiProviderException $exception, string $expected): void
    {
        $message = AiErrorMessage::for($exception);

        $this->assertNotSame('', $expected);

        foreach (['ollama', 'llama', 'cle-secrete', 'HTTP', 'JSON', 'cURL', 'DNS', 'SSL', 'token', 'message.content', 'EMBED', 'LLM_', 'serveur d’IA'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $message);
        }

        $this->assertSame(0, preg_match('/\d{3}/', $message), 'Aucun code numérique dans le message.');
        $this->assertNotSame($exception->getMessage(), $message);
    }

    public function test_a_configuration_error_promises_no_delay(): void
    {
        $message = AiErrorMessage::for(AiProviderUnavailableException::modelNotFound('ollama'));

        $this->assertStringNotContainsString('Réessayez', $message);
        $this->assertStringNotContainsString('minute', $message);
    }

    public function test_every_exception_class_of_the_ai_layer_is_covered_by_a_message(): void
    {
        $covered = array_map(fn (array $case): string => $case[0]::class, self::messages());

        foreach (glob(app_path('Ai/Exceptions/Ai*Exception.php')) ?: [] as $file) {
            $class = 'App\\Ai\\Exceptions\\'.basename($file, '.php');
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(AiProviderException::class)) {
                continue;
            }

            $this->assertContains($class, $covered, "{$class} n’a pas de message pour l’utilisateur.");
        }
    }

    public function test_an_interrupted_stream_message_introduces_the_partial_text(): void
    {
        $exception = AiStreamInterruptedException::after('Le contrat dure', AiTimeoutException::waitingForResponse('ollama'));

        $this->assertStringEndsWith("généré\u{A0}:", AiErrorMessage::for($exception));
        $this->assertSame('Le contrat dure', $exception->partialText);
    }

    public function test_the_insufficient_credits_error_keeps_its_own_message(): void
    {
        $this->assertNotInstanceOf(AiProviderException::class, new InsufficientCreditsException);
        $this->assertSame(__('credits.insufficient'), (new InsufficientCreditsException)->getMessage());
    }

    public function test_the_messages_come_from_the_french_language_file(): void
    {
        $this->assertSame('fr', app()->getLocale());
        $this->assertIsArray(trans('ai.errors'));
        $this->assertGreaterThanOrEqual(5, count(trans('ai.errors')));
    }
}
