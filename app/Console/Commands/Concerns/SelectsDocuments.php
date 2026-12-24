<?php

namespace App\Console\Commands\Concerns;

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
            $this->error('Choisissez exactement une cible : --document=ID, --user=ID ou --all.');

            return null;
        }

        $query = Document::query();

        if ($document !== null) {
            $id = $this->positiveIdentifier($document, '--document');

            return $id === null ? null : $query->whereKey($id);
        }

        if ($user !== null) {
            $id = $this->positiveIdentifier($user, '--user');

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

    private function positiveIdentifier(mixed $value, string $option): ?int
    {
        // 18 chiffres au plus : au-delà, l'entier déborde (même limite que les routes).
        if (! is_string($value) || preg_match('/^[1-9][0-9]{0,17}$/', $value) !== 1) {
            $this->error("{$option} doit être un numéro de compte ou de document (entier positif).");

            return null;
        }

        return (int) $value;
    }
}
