<?php

namespace App\Services;

use App\Enums\AnswerOutcome;
use Carbon\CarbonImmutable;

/**
 * Critères de la page « Coûts IA » (docs/ai.md § 27) : une période (début inclus, fin EXCLUE, en UTC,
 * déjà calée sur des jours du fuseau d'affichage), puis des filtres facultatifs. Immuable : chaque
 * `with…()` rend une copie.
 */
final readonly class AiCostFilters
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?int $userId = null,
        public ?string $userSearch = null,
        public ?string $model = null,
        public ?AnswerOutcome $status = null,
    ) {}

    public function withUserId(?int $userId): self
    {
        return new self($this->from, $this->to, $userId, $this->userSearch, $this->model, $this->status);
    }

    public function withUserSearch(?string $userSearch): self
    {
        return new self($this->from, $this->to, $this->userId, $userSearch, $this->model, $this->status);
    }

    public function withModel(?string $model): self
    {
        return new self($this->from, $this->to, $this->userId, $this->userSearch, $model, $this->status);
    }

    public function withStatus(?AnswerOutcome $status): self
    {
        return new self($this->from, $this->to, $this->userId, $this->userSearch, $this->model, $status);
    }

    /**
     * Vrai quand un filtre autre que la période est posé.
     */
    public function isNarrowed(): bool
    {
        return $this->userId !== null || ($this->userSearch !== null && $this->userSearch !== '') || $this->model !== null || $this->status !== null;
    }
}
