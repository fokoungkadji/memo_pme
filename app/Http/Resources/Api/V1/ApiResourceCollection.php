<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Liste paginée de l'API v1 : `data`, `links` (first, last, prev, next) et `meta`
 * (current_page, from, last_page, path, per_page, to, total).
 *
 * La liste `meta.links` de Laravel (boutons de pagination HTML, libellés traduits)
 * est retirée : elle ne sert à rien à un client d'API.
 */
class ApiResourceCollection extends AnonymousResourceCollection
{
    /**
     * @param  array<string, mixed>  $paginated
     * @param  array{links: array<string, mixed>, meta: array<string, mixed>}  $default
     * @return array{links: array<string, mixed>, meta: array<string, mixed>}
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        unset($default['meta']['links']);

        return $default;
    }
}
