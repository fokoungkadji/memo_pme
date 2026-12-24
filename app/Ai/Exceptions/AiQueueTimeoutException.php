<?php

namespace App\Ai\Exceptions;

/**
 * Trop de questions en cours : la file d'attente est pleine, ou l'attente a duré trop
 * longtemps. Aucun appel n'a été fait au fournisseur.
 */
final class AiQueueTimeoutException extends AiProviderException
{
    public const string PROVIDER = 'file d’attente';

    public static function full(int $maxWaiting): self
    {
        return new self("La file d’attente des questions est pleine ({$maxWaiting} personnes en attente).", self::PROVIDER);
    }

    public static function waitedTooLong(int $seconds): self
    {
        return new self("Le tour de la question n’est pas venu après {$seconds} s d’attente.", self::PROVIDER);
    }

    /**
     * Le ticket n'existe plus (processus trop lent, ticket purgé) : le tour ne peut plus être pris.
     */
    public static function lostPlace(): self
    {
        return new self('La place dans la file d’attente a été perdue (ticket supprimé pendant l’attente).', self::PROVIDER);
    }

    /**
     * Le verrou de prise de place est resté occupé : problème de cache ou rafale, pas une file pleine.
     */
    public static function lockContended(): self
    {
        return new self('Le verrou de la file d’attente est resté occupé : impossible de prendre une place.', self::PROVIDER);
    }

    public function kind(): string
    {
        return 'queue_timeout';
    }
}
