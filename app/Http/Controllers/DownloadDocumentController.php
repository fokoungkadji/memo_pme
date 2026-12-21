<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement du fichier d'origine d'un document, seule porte de sortie du
 * disque privé. Le document est chargé par la relation de l'utilisateur connecté :
 * celui d'un autre donne la même 404 qu'un document inexistant. La DocumentPolicy
 * est ensuite contrôlée (compte désactivé) avant toute lecture.
 */
class DownloadDocumentController extends Controller
{
    public function __invoke(Request $request, int $document, DocumentService $documents): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $owned = $user->documents()->findOrFail($document);
        Gate::authorize('view', $owned);

        $disk = $documents->disk();
        abort_unless($disk->exists($owned->file_path), 404);

        return $disk->download($owned->file_path, $owned->original_name);
    }
}
