<?php

namespace App\Livewire\Documents;

use App\Enums\ExtractionStatus;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'un document : métadonnées, état de l'extraction du texte (aperçu,
 * nombre de mots, « Réessayer »), modification du titre et de la description,
 * téléchargement et suppression.
 *
 * Le document est toujours chargé par la relation de l'utilisateur connecté : celui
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
     * Colonnes chargées à chaque requête : jamais le texte extrait entier (la page
     * se recharge toutes les quelques secondes pendant l'extraction).
     */
    private const COLUMNS = [
        'id', 'user_id', 'title', 'description', 'original_name', 'file_path', 'type',
        'extraction_status', 'extraction_failure', 'word_count', 'extracted_at', 'created_at', 'updated_at',
    ];

    private const RETRY_DECAY_SECONDS = 60;

    #[Locked]
    public int $documentId;

    public string $title = '';

    public string $description = '';

    #[Locked]
    public bool $saved = false;

    public function mount(int $document): void
    {
        $this->documentId = $document;
        $document = $this->document();

        $this->documentId = $document->id;
        $this->title = $document->title;
        $this->description = $document->description ?? '';
    }

    public function save(): void
    {
        $document = $this->document();
        $this->authorize('update', $document);
        $this->saved = false;

        $this->title = trim($this->title);
        $this->description = trim($this->description);

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.(int) config('documents.description_max_length')],
        ]);

        $document->update([
            'title' => $validated['title'],
            'description' => $validated['description'] !== '' ? $validated['description'] : null,
        ]);

        $this->saved = true;
        // Le <title> est hors du composant : le navigateur le met à jour (resources/js/app.js).
        $this->dispatch('page-title-updated', title: $document->title);
    }

    /**
     * Relance l'extraction après un échec (bouton « Réessayer »), avec une limite
     * de clics par utilisateur : chaque relance met un job en file.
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

        $documents->retryExtraction($document);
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

        // Le document n'existe plus : la vue ne doit pas être recalculée.
        $this->skipRender();
    }

    public function render(): View
    {
        $document = $this->document();

        return view('livewire.documents.show-document', [
            'document' => $document,
            'preview' => $this->preview($document),
        ])->title($document->title);
    }

    /**
     * Recharge le document à chaque requête (rien n'est gardé côté navigateur hormis
     * l'identifiant verrouillé) et redemande le droit de le voir : même une simple mise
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

    /**
     * Premières lignes du texte extrait : seul le début du texte est lu en base.
     *
     * @return array{text: string, isTruncated: bool}|null
     */
    private function preview(Document $document): ?array
    {
        if ($document->extraction_status !== ExtractionStatus::Completed) {
            return null;
        }

        $maxCharacters = (int) config('documents.extraction.preview_characters');
        $maxLines = (int) config('documents.extraction.preview_lines');

        /** @var User $user */
        $user = Auth::user();
        $start = (string) $user->documents()
            ->whereKey($document->id)
            ->toBase()
            ->selectRaw('SUBSTRING(extracted_text, 1, ?) AS preview', [$maxCharacters + 1])
            ->value('preview');

        $lines = explode("\n", mb_substr($start, 0, $maxCharacters));
        $isTruncated = mb_strlen($start) > $maxCharacters || count($lines) > $maxLines;

        return [
            'text' => rtrim(implode("\n", array_slice($lines, 0, $maxLines))),
            'isTruncated' => $isTruncated,
        ];
    }
}
