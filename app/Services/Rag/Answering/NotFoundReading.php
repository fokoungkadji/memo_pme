<?php

namespace App\Services\Rag\Answering;

use App\Enums\NotFoundKind;

/**
 * Résultat de NotFoundAnswer::read() : la nature de la réponse et le texte à garder (la phrase
 * canonique pour une réponse exacte, la réponse sans la phrase finale, ou le texte reçu tel quel).
 */
final readonly class NotFoundReading
{
    public function __construct(public NotFoundKind $kind, public string $text) {}
}
