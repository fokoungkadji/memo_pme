@props(['current'])

{{--
    Onglets de l'espace d'administration. `current` : dashboard, users, documents ou
    activity. L'onglet actif est passé par la page, pas lu dans la route : les requêtes
    Livewire (route livewire.update) recalculent aussi cette vue.
--}}
@php
    $sections = [
        'dashboard' => ['route' => 'admin.index', 'label' => 'Tableau de bord', 'icon' => 'shield-check'],
        'users' => ['route' => 'admin.users.index', 'label' => 'Utilisateurs', 'icon' => 'user-circle'],
        'documents' => ['route' => 'admin.documents.index', 'label' => 'Documents', 'icon' => 'document-text'],
        'activity' => ['route' => 'admin.activity.index', 'label' => 'Journal', 'icon' => 'clock'],
    ];
@endphp

<nav aria-label="Rubriques de l’administration" {{ $attributes->class(['-mx-1 overflow-x-auto']) }}>
    <ul class="flex min-w-max gap-1 border-b border-line px-1">
        @foreach ($sections as $key => $section)
            <li>
                <a href="{{ route($section['route']) }}" @if ($key === $current) aria-current="page" @endif
                   @class([
                       '-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm transition-colors',
                       'border-accent font-semibold text-accent' => $key === $current,
                       'border-transparent font-medium text-ink-soft hover:border-line-strong hover:text-ink' => $key !== $current,
                   ])>
                    <x-icon :name="$section['icon']" size="size-4" />
                    {{ $section['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
