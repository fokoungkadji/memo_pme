@props(['user'])

{{-- Badges d'un compte dans l'administration : rôle, statut, email non validé. --}}
<div {{ $attributes->class(['flex flex-wrap gap-1.5']) }}>
    @if ($user->role === \App\Enums\UserRole::Admin)
        <x-badge tone="accent" :dot="false">Administrateur</x-badge>
    @endif

    @if ($user->is_active)
        <x-badge tone="success">Actif</x-badge>
    @else
        <x-badge tone="danger">Désactivé</x-badge>
    @endif

    @if ($user->email_verified_at === null)
        <x-badge tone="warning" :dot="false">Email non validé</x-badge>
    @endif
</div>
