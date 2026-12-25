<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Ce qu'on a observé pendant un essai, avant tout jugement (tâche 20.6).
 */
final readonly class Trial
{
    /**
     * @param  string  $answer  Texte enregistré (après retrait d'une phrase « je ne trouve pas » finale).
     * @param  string|null  $outcome  Issue de la chaîne (valeur d'App\Enums\AnswerOutcome).
     * @param  list<string>  $sources  Nom de fichier du document de chaque extrait envoyé, dans l'ordre ([1] = indice 0).
     * @param  list<int>  $cited  Numéros d'extraits cités (valables seulement).
     * @param  int  $invalidCitations  Numéros cités qui ne correspondent à aucun extrait envoyé.
     * @param  string|null  $error  Classe de l'exception levée par la chaîne (essai en échec), pour le diagnostic.
     */
    public function __construct(
        public string $questionId,
        public int $run,
        public string $answer,
        public ?string $outcome,
        public array $sources,
        public array $cited,
        public int $invalidCitations,
        public ?int $firstWordMs,
        public int $totalMs,
        public ?string $error = null,
    ) {}

    /**
     * @return list<string>
     */
    public function citedDocuments(): array
    {
        $documents = [];

        foreach ($this->cited as $number) {
            if (isset($this->sources[$number - 1])) {
                $documents[] = $this->sources[$number - 1];
            }
        }

        return array_values(array_unique($documents));
    }
}
