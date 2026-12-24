<?php

namespace App\Enums;

/**
 * Issue d'une question, et règle de la requête réservée (tâche 20.1) :
 *
 * - réponse complète et non vide : la requête est gardée ;
 * - réponse vide, erreur avant le premier mot (IA, file pleine, délai, recherche) : rendue ;
 * - réponse interrompue par une erreur après les premiers mots : rendue (la personne n'a pas
 *   eu sa réponse ; le texte partiel reste affiché comme interrompu) ;
 * - arrêt demandé par l'utilisateur : rendue s'il n'a reçu aucun mot, gardée sinon (le modèle
 *   a déjà travaillé).
 *
 * « Je ne trouve pas » sera ajouté par la tâche 20.5.
 */
enum AnswerOutcome: string
{
    case Answered = 'answered';
    case EmptyAnswer = 'empty_answer';
    case Failed = 'failed';
    case Interrupted = 'interrupted';
    case StoppedBeforeText = 'stopped_before_text';
    case StoppedAfterText = 'stopped_after_text';

    public static function fromAnswer(string $text): self
    {
        return trim($text) === '' ? self::EmptyAnswer : self::Answered;
    }

    public static function fromError(string $receivedText): self
    {
        return $receivedText === '' ? self::Failed : self::Interrupted;
    }

    public static function fromStop(string $receivedText): self
    {
        return trim($receivedText) === '' ? self::StoppedBeforeText : self::StoppedAfterText;
    }

    /**
     * Vrai : la requête réservée est confirmée ; faux : elle est rendue.
     */
    public function keepsRequest(): bool
    {
        return match ($this) {
            self::Answered, self::StoppedAfterText => true,
            self::EmptyAnswer, self::Failed, self::Interrupted, self::StoppedBeforeText => false,
        };
    }
}
