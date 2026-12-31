<?php

namespace App\Enums;

/**
 * Ce que la phrase « je ne trouve pas » est dans une réponse du modèle (docs/ai.md § 18) :
 *
 * - exacte : la réponse ENTIÈRE est la phrase (après normalisation) ;
 * - finale : une vraie réponse, suivie de la phrase (la phrase est retirée, la réponse est gardée) ;
 * - aucune : la phrase est absente, ou seulement au milieu d'un texte, ou une autre formulation.
 */
enum NotFoundKind
{
    case Exact;
    case Trailing;
    case None;
}
