<?php

use App\Http\Controllers\Api\V1\AiHistoryController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST v1 (préfixe /api/v1, voir bootstrap/app.php ; documentation : docs/api.md)
|--------------------------------------------------------------------------
|
| Jetons personnels Sanctum seulement (le cookie du site est refusé : config/sanctum.php).
| Ordre des middlewares :
|   1. api.ip           limite par IP, avant l'authentification (essais de jetons au hasard) ;
|   2. auth:sanctum     jeton Bearer valide, non expiré, non révoqué (sinon 401) ;
|   3. api.account      compte actif et email validé (sinon 403) ;
|   4. throttle:api     limite par jeton ;
|   5. abilities:…      droit du jeton exigé par la route (sinon 403).
|
*/

Route::middleware(['api.ip', 'auth:sanctum', 'api.account', 'throttle:api'])
    ->name('api.v1.')
    ->group(function (): void {
        // 18 chiffres au plus : au-delà, le paramètre int lèverait une TypeError (500) au lieu d'un 404.
        $documentId = '[0-9]{1,18}';

        Route::get('/me', MeController::class)->name('me');

        Route::middleware('abilities:documents:read')->group(function () use ($documentId): void {
            Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
            Route::get('/documents/{document}', [DocumentController::class, 'show'])
                ->where('document', $documentId)
                ->name('documents.show');
        });

        Route::middleware('abilities:documents:write')->group(function () use ($documentId): void {
            Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
            Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])
                ->where('document', $documentId)
                ->name('documents.destroy');
        });

        Route::get('/ai/history', AiHistoryController::class)
            ->middleware('abilities:ai:read')
            ->name('ai.history');
    });
