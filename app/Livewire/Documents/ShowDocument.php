<?php

namespace App\Livewire\Documents;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Services\Rag\DocumentProgressResolver;
use App\Support\DocumentDateDetector;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'un document : métadonnées, état de l'extraction du texte (aperçu,
 * nombre de mots, « Réessayer »), modification du titre et de la description,
 * téléchargement et suppression.
 *
 * Le document est toujours chargé par la relation de l'utilisateur connecté : celui
 * d'un autre utilisateur (administrateur compris) donne la même erreur 404 qu'un
 * document inexistant, sans révéler qu'il existe. L'identifiant est verrouillé et
 * chaque action recharge le document puis redemande la DocumentPolicy (un compte
 * désactivé n'a aucun droit, même sur ses documents).
 */
#[Layout('components.layouts.app')]
class ShowDocument extends Component
{
    use LimitsAttempts;

    /**
     * Colonnes chargées à chaque requête : jamais le texte extrait entier (la page
     * se recharge toutes les quelques secondes pendant l'extraction).
     */
    private const COLUMNS = [
        'id', 'user_id', 'title', 'description', 'original_name', 'file_path', 'type', 'size_bytes',
        'extraction_status', 'extraction_failure', 'word_count', 'extracted_at', 'detected_date', 'user_date', 'created_at', 'updated_at',
        'indexing_status', 'indexing_failure', 'indexing_processed', 'indexing_total', 'indexing_run', 'indexed_at',
    ];

    private const RETRY_DECAY_SECONDS = 60;

    #[Locked]
    public int $documentId;

    public string $title = '';

    public string $description = '';

    /**
     * Date saisie par l'utilisateur (Y-m-d, celle d'un <input type="date">) ; vide : la date
     * trouvée dans le texte, sinon la date d'ajout, est transmise à l'assistant.
     */
    public string $documentDate = '';

    #[Locked]
    public bool $saved = false;

    public function mount(int $document): void
    {
        $this->documentId = $document;
        $document = $this->document();

        $this->documentId = $document->id;
        $this->title = $document->title;
        $this->description = $document->description ?? '';
        $this->documentDate = $document->user_date?->toDateString() ?? '';
    }

    public function save(): void
    {
        $document = $this->document();
        $this->authorize('update', $document);
        $this->saved = false;

        $this->title = trim($this->title);
        $this->description = trim($this->description);

        $this->documentDate = trim($this->documentDate);
        $latestDate = today()->addYear();

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.(int) config('documents.description_max_length')],
            'documentDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.DocumentDateDetector::MIN_YEAR.'-01-01', 'before_or_equal:'.$latestDate->toDateString()],
        ], [
            'documentDate.date_format' => __('documents.date.invalid'),
            'documentDate.after_or_equal' => __('documents.date.too_old'),
            'documentDate.before_or_equal' => __('documents.date.too_far', ['date' => $latestDate->locale('fr')->translatedFormat('j F Y')]),
        ]);

        // user_date n'est pas dans #[Fillable] : écrite ici seulement, après validation.
        $document->forceFill([
            'title' => $validated['title'],
            'description' => $validated['description'] !== '' ? $validated['description'] : null,
            'user_date' => $validated['documentDate'] !== '' ? $validated['documentDate'] : null,
        ])->save();

        $this->saved = true;
        // Le <title> est hors du composant : le navigateur le met à jour (resources/js/app.js).
        $this->dispatch('page-title-updated', title: $document->title);
    }

    /**
     * Relance l'extraction après un échec (bouton « Réessayer »), avec une limite
     * de clics par utilisateur : chaque relance met un job en file.
     */
    public function retryExtraction(DocumentService $documents): void
    {
        $document = $this->document();
        $this->authorize('update', $document);

        /** @var User $user */
        $user = Auth::user();
        $limits = [[
            'key' => 'extraction-retry:'.$user->id,
            'max' => (int) config('documents.extraction.retries_per_minute'),
            'decay' => self::RETRY_DECAY_SECONDS,
        ]];

        $this->throwIfTooManyAttempts($limits, 'extraction');
        $this->hitLimits($limits);

        $documents->retryExtraction($document, $user);
    }

    /**
     * Relance l'indexation après un échec (embeddings), avec sa propre limite de clics.
     * Le document vient de la relation de l'utilisateur : 404 pour celui d'un autre compte.
     */
    public function retryIndexing(DocumentService $documents): void
    {
        $document = $this->document();
        $this->authorize('update', $document);

        /** @var User $user */
        $user = Auth::user();
        $limits = [[
            'key' => 'indexing-retry:'.$user->id,
            'max' => (int) config('documents.indexing.retries_per_minute'),
            'decay' => self::RETRY_DECAY_SECONDS,
        ]];

        $this->throwIfTooManyAttempts($limits, 'indexing');
        $this->hitLimits($limits);

        $documents->retryIndexing($document, $user);
    }

    public function delete(DocumentService $documents): void
    {
        $document = $this->document();
        $this->authorize('delete', $document);

        /** @var User $user */
        $user = Auth::user();
        $documents->delete($document, $user);

        session()->flash('status', __('documents.deleted'));
        $this->redirectRoute('documents.index');

        // Le document n'existe plus : la vue ne doit pas être recalculée.
        $this->skipRender();
    }

    public function render(): View
    {
        $document = $this->document();
        $progress = app(DocumentProgressResolver::class)->for($document);

        return view('livewire.documents.show-document', [
            'document' => $document,
            'preview' => app(DocumentService::class)->preview($document),
            'progress' => $progress,
            // Seul un document déjà indexé a des morceaux à compter (un COUNT, jamais le contenu).
            'chunkCount' => $progress->isUsableByAssistant ? $document->chunks()->count() : null,
        ])->title($document->title);
    }

    /**
     * Recharge le document à chaque requête (rien n'est gardé côté navigateur hormis
     * l'identifiant verrouillé) et redemande le droit de le voir : même une simple mise
     * à jour de propriété, qui ne fait que recalculer la vue, passe par ici. Les actions
     * vérifient en plus leur propre droit (modifier, supprimer). Passer par la relation
     * donne une 404 pour le document d'un autre, identique à celle d'un document absent.
     */
    private function document(): Document
    {
        /** @var User $user */
        $user = Auth::user();
        $document = $user->documents()->select(self::COLUMNS)->findOrFail($this->documentId);
        $this->authorize('view', $document);

        return $document;
    }
}
