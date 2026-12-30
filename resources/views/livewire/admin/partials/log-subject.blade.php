{{--
    Cible d'une action du journal (compte, document, facture ou conversation) : lien si elle existe
    encore, sinon son numéro et « supprimé ». Un document est nommé par son titre au
    moment de l'action (`subject_label`), ou par son titre actuel pour une ligne plus ancienne.
    Compte supprimé : le titre a été remplacé par un texte neutre, affiché tel quel.
--}}
@if ($log->subject_type === \App\Enums\ActivitySubject::User)
    @if (isset($subjects['user'][$log->subject_id]))
        <a href="{{ route('admin.users.show', $log->subject_id) }}" class="link link-tap wrap-anywhere">{{ $subjects['user'][$log->subject_id]->name }}</a>
    @else
        <span class="text-muted">Compte n° {{ $log->subject_id }} (supprimé)</span>
    @endif
@elseif ($log->subject_type === \App\Enums\ActivitySubject::Document)
    @if (isset($subjects['document'][$log->subject_id]))
        <a href="{{ route('admin.documents.show', $log->subject_id) }}" class="link link-tap wrap-anywhere">{{ $log->subject_label ?? $subjects['document'][$log->subject_id]->title }}</a>
    @elseif ($log->subject_label === \App\Models\ActivityLog::ANONYMIZED_DOCUMENT_LABEL)
        <span class="text-muted">{{ $log->subject_label }}</span>
    @elseif ($log->subject_label !== null)
        <span class="wrap-anywhere text-muted">« {{ $log->subject_label }} » (supprimé)</span>
    @else
        <span class="text-muted">Document n° {{ $log->subject_id }} (supprimé)</span>
    @endif
@elseif ($log->subject_type === \App\Enums\ActivitySubject::Invoice)
    @if (isset($subjects['invoice'][$log->subject_id]))
        <span class="break-words">Facture {{ $subjects['invoice'][$log->subject_id]->number }}</span>
    @else
        <span class="text-muted">Facture n° {{ $log->subject_id }} (supprimée)</span>
    @endif
@elseif ($log->subject_type === \App\Enums\ActivitySubject::Conversation)
    {{-- Jamais de titre : l'identifiant seulement (la conversation n'existe plus). --}}
    <span class="text-muted">Conversation n° {{ $log->subject_id }} (supprimée)</span>
@elseif ($log->subject_type === \App\Enums\ActivitySubject::AiPricing)
    {{-- Jamais le modèle ni les montants : le numéro de la ligne, qui se lit dans l'historique de la grille. --}}
    <a href="{{ route('admin.ai-pricing.index') }}" class="link link-tap">Ligne n° {{ $log->subject_id }} de la grille</a>
@else
    <span class="text-muted">—</span>
@endif
