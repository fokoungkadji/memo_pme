<?php

namespace App\Ai\Exceptions;

/**
 * La réponse a commencé puis s'est arrêtée sur une erreur. Garde le texte déjà reçu
 * pour que le chat l'affiche (échappé) avec un message ; la cause est dans getPrevious().
 */
final class AiStreamInterruptedException extends AiProviderException
{
    private function __construct(public readonly string $partialText, AiProviderException $cause)
    {
        parent::__construct(
            "La réponse du serveur d’IA « {$cause->provider} » a été interrompue après le début ({$cause->kind()}).",
            $cause->provider,
            $cause->status,
            previous: $cause,
        );
        $this->recordAttempts($cause->attempts);
    }

    public static function after(string $partialText, AiProviderException $cause): self
    {
        return new self($partialText, $cause);
    }

    /**
     * La cause de l'interruption (délai, réseau, réponse invalide…).
     */
    public function cause(): AiProviderException
    {
        $cause = $this->getPrevious();
        assert($cause instanceof AiProviderException);

        return $cause;
    }

    public function kind(): string
    {
        return 'stream_interrupted';
    }
}
