<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement du fichier d'origine d'un document, seule porte de sortie du
 * disque privé : la DocumentPolicy est contrôlée avant toute lecture.
 */
class DownloadDocumentController extends Controller
{
    public function __invoke(Document $document, DocumentService $documents): StreamedResponse
    {
        Gate::authorize('view', $document);

        $disk = $documents->disk();
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->download($document->file_path, $document->original_name);
    }
}
