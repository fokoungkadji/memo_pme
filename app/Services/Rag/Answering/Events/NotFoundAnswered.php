<?php

namespace App\Services\Rag\Answering\Events;

use App\Enums\NoSourcesReason;

/**
 * La réponse est « je ne trouve pas » (docs/ai.md § 18) : émis une seule fois, à la place du texte.
 *
 * - le modèle a répondu exactement la phrase (`reason` null) : si la réponse commence par la phrase, rien n'a été
 *   diffusé (le début du flux est retenu tant qu'il pourrait la devenir) ; si elle commence par un libellé
 *   (« Réponse : », une citation), le texte a déjà été diffusé et l'interface le REMPLACE par `text`. Dans les deux cas,
 *   les extraits annoncés par SourcesFound ne doivent pas être affichés ;
 * - aucun extrait n'a pu être cherché ou trouvé (`reason`) : le modèle n'a pas été appelé.
 *
 * `text` est le texte à afficher (la phrase canonique, ou le message de la cause). La requête est rendue.
 */
final readonly class NotFoundAnswered implements AnswerEvent
{
    public function __construct(public string $text, public ?NoSourcesReason $reason = null) {}
}
