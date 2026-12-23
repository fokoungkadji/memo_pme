<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base des Resources de l'API v1 : une liste paginée passe par ApiResourceCollection
 * (format de pagination documenté dans docs/api.md).
 *
 * Chaque Resource liste ses champs un à un : jamais `parent::toArray()`, qui
 * exposerait toutes les colonnes (chemin du fichier, user_id, texte extrait…).
 */
abstract class ApiResource extends JsonResource
{
    /**
     * @param  mixed  $resource
     */
    protected static function newCollection($resource): ApiResourceCollection
    {
        return new ApiResourceCollection($resource, static::class);
    }
}
