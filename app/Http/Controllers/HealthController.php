<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\JsonResponse;

/** État de l'application (`/up`), lu par le script de déploiement (docs/deploy.md). */
class HealthController extends Controller
{
    /**
     * Réponse de supervision minimale : ni page, ni police, ni script externe.
     * L'événement `DiagnosingHealth` reste émis pour d'éventuels contrôles ajoutés plus tard.
     */
    public function __invoke(): JsonResponse
    {
        event(new DiagnosingHealth);

        return response()->json(['status' => 'ok']);
    }
}
