{{--
    Cible d'une action du journal (compte ou document visé par un administrateur) :
    lien si elle existe encore, sinon son numéro et « supprimé ».
--}}
@if ($log->subject_type === \App\Enums\ActivitySubject::User)
    @if (isset($subjects['user'][$log->subject_id]))
        <a href="{{ route('admin.users.show', $log->subject_id) }}" class="link break-words">{{ $subjects['user'][$log->subject_id]->name }}</a>
    @else
        <span class="text-muted">Compte n° {{ $log->subject_id }} (supprimé)</span>
    @endif
@elseif ($log->subject_type === \App\Enums\ActivitySubject::Document)
    @if (isset($subjects['document'][$log->subject_id]))
        <a href="{{ route('admin.documents.show', $log->subject_id) }}" class="link break-words">{{ $subjects['document'][$log->subject_id]->title }}</a>
    @else
        <span class="text-muted">Document n° {{ $log->subject_id }} (supprimé)</span>
    @endif
@elseif ($log->subject_type === \App\Enums\ActivitySubject::Invoice)
    @if (isset($subjects['invoice'][$log->subject_id]))
        <span class="break-words">Facture {{ $subjects['invoice'][$log->subject_id]->number }}</span>
    @else
        <span class="text-muted">Facture n° {{ $log->subject_id }} (supprimée)</span>
    @endif
@else
    <span class="text-muted">—</span>
@endif
