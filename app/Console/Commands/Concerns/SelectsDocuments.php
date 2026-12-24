<?php

namespace App\Console\Commands\Concerns;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Options communes des commandes de maintenance : `--document=ID`, `--user=ID` ou `--all`
 * (exactement une des trois). Les documents choisis sont toujours ceux d'un compte existant :
 * aucun contenu n'est jamais affiché.
 */
trait SelectsDocuments
{
    /**
     * @return Builder<Document>|null null si les options sont invalides (l'erreur est déjà affichée)
     */
    protected function selectDocuments(): ?Builder
    {
        $document = $this->option('document');
        $user = $this->option('user');
        $all = (bool) $this->option('all');

        if (((int) ($document !== null) + (int) ($user !== null) + (int) $all) !== 1) {
            $this->error('Choisissez exactement une cible : --document=ID, --user=ID ou --all.');

            return null;
        }

        $query = Document::query();

        if ($document !== null) {
            $id = $this->positiveIdentifier($document, '--document', 'document');

            if ($id === null) {
                return null;
            }

            if (! Document::query()->whereKey($id)->exists()) {
                $this->error("Le document {$id} n’existe pas.");

                return null;
            }

            return $query->whereKey($id);
        }

        if ($user !== null) {
            $id = $this->positiveIdentifier($user, '--user', 'compte');

            if ($id === null) {
                return null;
            }

            if (! User::query()->whereKey($id)->exists()) {
                $this->error("Le compte {$id} n’existe pas.");

                return null;
            }

            return $query->where('user_id', $id);
        }

        return $query;
    }

    /**
     * Avec `--document`, quand les filtres de la commande écartent ce document, dit pourquoi
     * (sinon « Aucun document à traiter » laisse croire qu'il n'existe pas).
     *
     * @param  Builder<Document>  $filtered  la requête avec tous les filtres de la commande
     * @param  string|null  $optionReason  raison propre à une option de la commande (`--type`, `--stale`)
     */
    protected function explainLeftAsideDocument(Builder $filtered, ?string $optionReason = null): void
    {
        $id = $this->option('document');

        if ($id === null || (clone $filtered)->exists()) {
            return;
        }

        $document = Document::query()->find((int) $id);

        if ($document === null) {
            return;
        }

        $reason = match (true) {
            $document->extraction_status !== ExtractionStatus::Completed => 'n’a pas de texte lu (lecture en attente, en cours ou en échec)',
            $document->indexing_status === IndexingStatus::Processing => 'est en cours d’indexation'.' ; relancez la commande quand elle sera finie',
            $optionReason !== null => $optionReason,
            default => 'ne correspond pas aux options choisies',
        };

        $this->warn("Le document {$document->id} {$reason} : il n’est pas traité.");
    }

    private function positiveIdentifier(mixed $value, string $option, string $noun): ?int
    {
        // 18 chiffres au plus : au-delà, l'entier déborde (même limite que les routes).
        if (! is_string($value) || preg_match('/^[1-9][0-9]{0,17}$/', $value) !== 1) {
            $this->error("{$option} doit être un numéro de {$noun} (entier positif).");

            return null;
        }

        return (int) $value;
    }
}
