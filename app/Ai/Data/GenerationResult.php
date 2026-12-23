<?php

namespace App\Ai\Data;

use InvalidArgumentException;

/**
 * Réponse complète du modèle de génération. Les tokens sont ceux que le
 * fournisseur annonce (null s'il ne les donne pas) ; la durée est en millisecondes.
 */
final readonly class GenerationResult
{
    public function __construct(
        public string $text,
        public string $model,
        public ?int $inputTokens,
        public ?int $outputTokens,
        public int $durationMs,
    ) {
        if (($inputTokens ?? 0) < 0 || ($outputTokens ?? 0) < 0 || $durationMs < 0) {
            throw new InvalidArgumentException('Les tokens et la durée d\'une génération ne peuvent pas être négatifs.');
        }
    }
}
