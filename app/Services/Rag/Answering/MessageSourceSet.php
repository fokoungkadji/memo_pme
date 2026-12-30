<?php

namespace App\Services\Rag\Answering;

/**
 * Les sources à montrer sous une réponse (tâche 21.3) : les sources citées dans le texte ou, si la
 * réponse n'en cite aucune, les extraits consultés (bloc replié « non cités par l'assistant »).
 * Jamais les deux à la fois.
 */
final readonly class MessageSourceSet
{
    /**
     * @param  list<SourceView>  $cited  Dans l'ordre des numéros.
     * @param  list<SourceView>  $consulted  Tous les extraits envoyés, seulement si rien n'est cité.
     */
    public function __construct(
        public array $cited = [],
        public array $consulted = [],
    ) {}

    public function isEmpty(): bool
    {
        return $this->cited === [] && $this->consulted === [];
    }

    /**
     * @return array<int, int> Numéro affiché de chaque source citée, par numéro de citation.
     */
    public function displayNumbers(): array
    {
        $numbers = [];

        foreach ($this->cited as $source) {
            $numbers[$source->number] = $source->label();
        }

        return $numbers;
    }

    /**
     * @return list<int>
     */
    public function citedNumbers(): array
    {
        return array_map(static fn (SourceView $source): int => $source->number, $this->cited);
    }
}
