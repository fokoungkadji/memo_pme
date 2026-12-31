<?php

namespace App\Enums;

/**
 * Issue d'une question, et règle de la requête réservée (docs/ai.md § 14) :
 *
 * - réponse complète et non vide : la requête est gardée ;
 * - réponse vide, erreur avant le premier mot (IA, file pleine, délai, recherche) : rendue ;
 * - réponse interrompue par une erreur après les premiers mots : rendue (la personne n'a pas
 *   eu sa réponse ; le texte partiel reste affiché comme interrompu) ;
 * - arrêt demandé par l'utilisateur : rendue s'il n'a reçu aucun mot, gardée sinon (le modèle
 *   a déjà travaillé).
 *
 * - « je ne trouve pas » (docs/ai.md § 18) : rendue, que le modèle ait dit la phrase (NotFound, ses tokens
 *   restent dans ai_requests) ou qu'aucun extrait n'ait pu être cherché ou trouvé (NoSources, le modèle
 *   n'est pas appelé). L'utilisateur n'a reçu aucune information.
 */
enum AnswerOutcome: string
{
    case Answered = 'answered';
    case EmptyAnswer = 'empty_answer';
    case Failed = 'failed';
    case Interrupted = 'interrupted';
    case StoppedBeforeText = 'stopped_before_text';
    case StoppedAfterText = 'stopped_after_text';
    case NotFound = 'not_found';
    case NoSources = 'no_sources';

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
            self::EmptyAnswer, self::Failed, self::Interrupted, self::StoppedBeforeText, self::NotFound, self::NoSources => false,
        };
    }

    /**
     * Faux : le modèle n'a pas été appelé (aucun extrait à lui donner) : ni requête IA, ni ligne `ai.request`.
     */
    public function calledModel(): bool
    {
        return $this !== self::NoSources;
    }

    /**
     * Faux : les extraits envoyés ne sont ni gardés ni montrés (réponse « je ne trouve pas »).
     */
    public function showsSources(): bool
    {
        return ! in_array($this, [self::NotFound, self::NoSources], true);
    }
}
