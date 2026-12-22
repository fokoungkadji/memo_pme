<?php

namespace App\Livewire\Admin;

use App\Enums\ActivityAction;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Document;
use App\Services\ActivityLogger;
use App\Services\DocumentService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Détail d'un document vu par un administrateur : métadonnées, propriétaire, état de
 * l'extraction, aperçu du texte, suppression.
 *
 * Respect de la vie privée : l'ouverture du détail d'un document d'un autre compte est
 * journalisée (`admin.document_viewed`), une seule fois par ouverture de la page (au
 * mount, pas à chaque requête Livewire). L'administrateur ne peut ni modifier le
 * document ni télécharger le fichier d'origine.
 */
#[Layout('components.layouts.app')]
class ShowDocument extends Component
{
    use AuthorizesAdmin;

    /**
     * Colonnes chargées : jamais le texte extrait entier (l'aperçu en lit seulement le début).
     */
    private const COLUMNS = [
        'id', 'user_id', 'title', 'description', 'original_name', 'file_path', 'type', 'size_bytes',
        'extraction_status', 'extraction_failure', 'word_count', 'extracted_at', 'created_at', 'updated_at',
    ];

    #[Locked]
    public int $documentId;

    public function mount(int $document, ActivityLogger $activityLogger): void
    {
        $this->documentId = $document;
        $loaded = $this->document();

        if ($loaded->user_id !== $this->admin()->id) {
            $activityLogger->record(ActivityAction::AdminDocumentViewed, $this->admin(), $loaded);
        }
    }

    public function delete(DocumentService $documents): void
    {
        $document = $this->document();
        $this->authorize('delete', $document);
        $this->limitAdminAction();

        $documents->delete($document, $this->admin());

        session()->flash('status', __('admin.document_deleted'));
        $this->redirectRoute('admin.documents.index');

        // Le document n'existe plus : la vue ne doit pas être recalculée.
        $this->skipRender();
    }

    public function render(): View
    {
        $document = $this->document();

        return view('livewire.admin.show-document', [
            'document' => $document,
            'preview' => app(DocumentService::class)->preview($document),
        ])->title($document->title);
    }

    /**
     * Recharge le document à chaque requête et redemande le droit de le voir (DocumentPolicy).
     */
    private function document(): Document
    {
        $document = Document::query()
            ->select(self::COLUMNS)
            ->with('user:id,name,email')
            ->findOrFail($this->documentId);
        $this->authorize('view', $document);

        return $document;
    }
}
