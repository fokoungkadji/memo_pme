<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListDocumentsRequest;
use App\Http\Requests\Api\V1\StoreDocumentRequest;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Models\User;
use App\Services\DocumentService;
use App\Support\ApiErrorResponse;
use App\Support\DocumentTypeDetector;
use App\Support\DocumentUploadRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Documents du propriétaire du jeton, et de lui seul : toute requête part de
 * `$user->documents()`, puis la DocumentPolicy est redemandée. Le document d'un autre
 * compte répond 404, administrateur compris (comme les pages /documents du site).
 */
class DocumentController extends Controller
{
    public function index(ListDocumentsRequest $request): AnonymousResourceCollection
    {
        $search = $request->search();

        $documents = $this->user($request)->documents()
            ->when($search !== '', fn ($query) => $query->whereTitleContains($search))
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return DocumentResource::collection($documents);
    }

    public function show(Request $request, int $document): DocumentResource
    {
        $owned = $this->user($request)->documents()->findOrFail($document);
        Gate::authorize('view', $owned);

        return new DocumentResource($owned);
    }

    /**
     * Dépôt d'un document : enregistrement, journal (`document.upload`, canal `api`) et
     * lancement de l'extraction du texte, exactement comme sur le site.
     */
    public function store(StoreDocumentRequest $request, DocumentService $documents, DocumentTypeDetector $detector): JsonResponse
    {
        $user = $this->user($request);
        $limit = DocumentUploadRules::limit($user);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $type = $detector->detect($file->getRealPath());

        if ($type === null) {
            throw ValidationException::withMessages(['file' => __('documents.invalid_type')]);
        }

        // Compter puis comparer, en une opération atomique : deux dépôts parallèles ne
        // peuvent pas tous deux prendre la dernière place (StoreDocumentRequest refuse déjà
        // plus tôt quand la limite est atteinte).
        if (RateLimiter::hit($limit['key'], $limit['decay']) > $limit['max']) {
            return ApiErrorResponse::uploadLimitReached($limit['key']);
        }

        $description = $request->string('description')->toString();
        $document = $documents->store($user, $file, $type, $request->string('title')->toString(), $description !== '' ? $description : null);

        return (new DocumentResource($document->refresh()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED)
            ->header('Location', route('api.v1.documents.show', $document));
    }

    /**
     * Suppression du document et de son fichier (journal `document.delete`, canal `api`).
     */
    public function destroy(Request $request, int $document, DocumentService $documents): Response
    {
        $user = $this->user($request);
        $owned = $user->documents()->findOrFail($document);
        Gate::authorize('delete', $owned);

        $documents->delete($owned, $user);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
