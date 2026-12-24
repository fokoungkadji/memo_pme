<?php

namespace App\Ai;

use App\Ai\Exceptions\AiConfigurationException;
use Illuminate\Support\Facades\DB;

/**
 * Compare EMBED_DIM à la taille de la colonne VECTOR de document_chunks.
 * Lié en singleton : la colonne n'est lue qu'une fois par processus (requête web
 * ou worker de la file), au premier usage des embeddings, jamais au démarrage.
 * Non finale pour que les tests de ai:check la remplacent (colonne absente, base injoignable).
 */
class VectorColumnDimension
{
    private const string TABLE = 'document_chunks';

    private const string COLUMN = 'embedding';

    private ?int $verifiedDimensions = null;

    /**
     * Taille de la colonne, ou null si elle n'existe pas (migrations non lancées).
     */
    public function current(): ?int
    {
        $column = DB::selectOne(
            'SELECT COLUMN_TYPE AS column_type FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [self::TABLE, self::COLUMN],
        );

        if ($column === null || preg_match('/^vector\((\d+)\)$/i', (string) $column->column_type, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    public function assertMatches(int $configuredDimensions): void
    {
        if ($this->verifiedDimensions === $configuredDimensions) {
            return;
        }

        $columnDimensions = $this->current() ?? throw AiConfigurationException::missingVectorColumn();

        if ($columnDimensions !== $configuredDimensions) {
            throw AiConfigurationException::dimensionMismatch($configuredDimensions, $columnDimensions);
        }

        $this->verifiedDimensions = $configuredDimensions;
    }
}
