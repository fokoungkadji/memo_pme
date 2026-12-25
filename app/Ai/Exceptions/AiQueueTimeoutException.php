<?php

namespace App\Ai\Exceptions;

/**
 * Trop de questions en cours : la file d'attente est pleine, ou l'attente a duré trop
 * longtemps. Aucun appel n'a été fait au fournisseur.
 */
final class AiQueueTimeoutException extends AiProviderException
{
    public const string PROVIDER = 'file d’attente';

    /**
     * Cause du refus, écrite dans le journal : full, waited_too_long, lost_place, lock_contended, draining.
     */
    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message, self::PROVIDER);
    }

    public static function full(int $maxWaiting): self
    {
        return new self("La file d’attente des questions est pleine ({$maxWaiting} personnes en attente).", 'full');
    }

    public static function waitedTooLong(int $seconds): self
    {
        return new self("Le tour de la question n’est pas venu après {$seconds} s d’attente.", 'waited_too_long');
    }

    /**
     * Le ticket n'existe plus (processus trop lent, ticket purgé) : le tour ne peut plus être pris.
     */
    public static function lostPlace(): self
    {
        return new self('La place dans la file d’attente a été perdue (ticket supprimé pendant l’attente).', 'lost_place');
    }

    /**
     * Le verrou de prise de place est resté occupé : problème de cache ou rafale, pas une file pleine.
     */
    public static function lockContended(): self
    {
        return new self('Le verrou de la file d’attente est resté occupé : impossible de prendre une place.', 'lock_contended');
    }

    /**
     * Déploiement en cours (ai:drain) : la file ne prend plus de nouvelles questions le temps
     * que celles en cours finissent, avant le rechargement de PHP-FPM.
     */
    public static function draining(): self
    {
        return new self('La file d’attente est fermée le temps d’une mise à jour du site.', 'draining');
    }

    public function kind(): string
    {
        return 'queue_timeout';
    }
}
