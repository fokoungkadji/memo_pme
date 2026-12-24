<?php

namespace App\Ai\Exceptions;

use App\Enums\AiRetry;
use RuntimeException;
use Throwable;

/**
 * Le fournisseur d'IA n'a pas donné de réponse utilisable. Une sous-classe par cas
 * (quota, délai, indisponibilité, réseau, réponse invalide, flux interrompu, file
 * d'attente) : App\Ai\AiErrorMessage en tire le message français pour l'utilisateur.
 *
 * Le message de l'exception est technique : il ne va que dans les journaux. Il ne cite
 * jamais le prompt, les textes envoyés ni le corps de la réponse (ils peuvent contenir
 * le contenu des documents des utilisateurs). Seul `$providerError` reprend le champ
 * « error » du serveur, filtré et tronqué : pour les journaux, jamais pour l'écran.
 */
abstract class AiProviderException extends RuntimeException
{
    /** Nombre d'appels faits au fournisseur avant d'abandonner (1 = aucune nouvelle tentative). */
    public private(set) int $attempts = 1;

    public function __construct(
        string $message,
        public readonly string $provider,
        public readonly ?int $status = null,
        public readonly AiRetry $retry = AiRetry::Never,
        public readonly ?string $providerError = null,
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Le type d'erreur, tel qu'il est écrit dans les journaux.
     */
    abstract public function kind(): string;

    /**
     * Le serveur semble en panne ou injoignable (et non mal réglé ou seulement lent) :
     * seules ces erreurs comptent pour le disjoncteur.
     */
    public function isOutage(): bool
    {
        return false;
    }

    /**
     * La demande ne peut pas réussir tant que la configuration n'est pas corrigée
     * (modèle introuvable, accès refusé) : réessayer ne sert à rien, et le message
     * affiché ne promet aucun délai.
     */
    public function isMisconfiguration(): bool
    {
        return false;
    }

    public function recordAttempts(int $attempts): static
    {
        $this->attempts = max(1, $attempts);

        return $this;
    }
}
