{{-- Auteur d'une action du journal : lien vers sa fiche, ou mention s'il n'y en a pas (email inconnu, compte supprimé). --}}
@if ($log->user !== null)
    <a href="{{ route('admin.users.show', $log->user) }}" class="link link-tap"><x-email-address :address="$log->user->email" /></a>
@else
    <span class="text-muted">Aucun compte</span>
@endif
