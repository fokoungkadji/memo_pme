<?php

namespace App\Support;

/**
 * Ce que la réponse en direct demande à PHP au sujet de la connexion du navigateur (docs/ai.md § 20).
 *
 * Une classe à part pour que les tests puissent simuler un onglet fermé, et pour que la durée
 * maximale d'exécution ne soit jamais changée dans le processus de PHPUnit (une limite posée par
 * `set_time_limit()` y resterait active jusqu'à la fin de la suite).
 */
class ClientConnection
{
    /**
     * PHP ne doit pas s'arrêter brutalement quand le navigateur part : la chaîne de réponse doit finir
     * proprement (requête réglée, réponse enregistrée, place de la file rendue, connexion à Ollama fermée).
     * Le départ est constaté par `isAborted()` après chaque envoi.
     */
    public function prepareLongResponse(int $timeLimitSeconds): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        ignore_user_abort(true);
        set_time_limit($timeLimitSeconds);
    }

    /**
     * Vrai une fois qu'un envoi au navigateur a échoué (onglet fermé, rechargement, réseau coupé).
     */
    public function isAborted(): bool
    {
        return connection_aborted() === 1;
    }
}
