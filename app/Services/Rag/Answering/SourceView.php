<?php

namespace App\Services\Rag\Answering;

use App\Enums\SourceAvailability;

/**
 * Une source telle que le chat l'affiche sous une réponse (tâche 21.3). Rien n'y est du HTML : la vue
 * écrit chaque champ par `{{ }}`. `documentUrl`, `dateLabel`, `excerpt` et `passage` sont vides quand
 * le document ou le passage n'existe plus.
 */
final readonly class SourceView
{
    /**
     * @param  string|null  $excerpt  Début du passage, coupé en fin de mot ; null si le passage entier est assez court.
     * @param  string|null  $passage  Passage entier tel qu'il est dans `document_chunks` ; null s'il a disparu.
     */
    public function __construct(
        public int $messageId,
        public int $number,
        public string $title,
        public bool $cited,
        public SourceAvailability $availability,
        public ?string $documentUrl,
        public ?string $dateLabel,
        public ?string $excerpt,
        public ?string $passage,
        public ?int $displayNumber = null,
    ) {}

    /**
     * Numéro montré à l’utilisateur (`number` reste celui de la citation enregistrée).
     */
    public function label(): int
    {
        return $this->displayNumber ?? $this->number;
    }

    public function shownAs(int $displayNumber): self
    {
        return new self($this->messageId, $this->number, $this->title, $this->cited, $this->availability,
            $this->documentUrl, $this->dateLabel, $this->excerpt, $this->passage, $displayNumber);
    }

    /**
     * Identifiant de l'élément de la liste : cible du lien de la citation `[n]` de CE message.
     */
    public function anchor(): string
    {
        return 'source-'.$this->messageId.'-'.$this->number;
    }

    public function isLong(): bool
    {
        return $this->excerpt !== null;
    }
}
