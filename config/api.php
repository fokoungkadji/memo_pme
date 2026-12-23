<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Limites de débit de l'API REST (/api/v1)
    |--------------------------------------------------------------------------
    |
    | `requests_per_minute` : par jeton, une fois authentifié.
    | `requests_per_minute_per_ip` : avant l'authentification, contre les essais de
    | jetons au hasard (un jeton faux ne consomme pas la limite d'un vrai).
    |
    */

    'requests_per_minute' => 60,

    'requests_per_minute_per_ip' => 120,

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    'per_page' => 15,

    'max_per_page' => 100,

    /*
    |--------------------------------------------------------------------------
    | Jetons personnels (page Profil, section « Accès API »)
    |--------------------------------------------------------------------------
    */

    'max_tokens_per_user' => 10,

    'token_creations_per_minute' => 5,

    'token_name_max_length' => 100,

];
