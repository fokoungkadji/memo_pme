<?php

namespace App\Enums;

/**
 * Statut d'une réponse de l'assistant (docs/ai.md § 17) ; vide pour le message de l'utilisateur.
 *
 * - complète : le modèle est allé au bout ;
 * - interrompue : une erreur est survenue après les premiers mots, le texte partiel est gardé ;
 * - échouée : aucune réponse utilisable (la question est gardée, avec le message d'erreur français) ;
 * - arrêtée : l'utilisateur a arrêté la génération (texte partiel gardé s'il y en avait) ;
 * - introuvable : « je ne trouve pas » (docs/ai.md § 18), dit par le modèle ou donné sans l'appeler.
 */
enum MessageStatus: string
{
    case Completed = 'completed';
    case Interrupted = 'interrupted';
    case Failed = 'failed';
    case Stopped = 'stopped';
    case NotFound = 'not_found';

    public static function fromOutcome(AnswerOutcome $outcome): self
    {
        return match ($outcome) {
            AnswerOutcome::Answered => self::Completed,
            AnswerOutcome::Interrupted => self::Interrupted,
            AnswerOutcome::EmptyAnswer, AnswerOutcome::Failed => self::Failed,
            AnswerOutcome::StoppedBeforeText, AnswerOutcome::StoppedAfterText => self::Stopped,
            AnswerOutcome::NotFound, AnswerOutcome::NoSources => self::NotFound,
        };
    }
}
