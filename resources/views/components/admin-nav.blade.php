@props(['current'])

{{--
    Onglets de l'espace d'administration. `current` : dashboard, users, documents,
    purchases, ai-pricing, ai-costs ou activity. L'onglet actif est passé par la page, pas lu dans la route : les requêtes
    Livewire (route livewire.update) recalculent aussi cette vue.
    Les sept onglets font environ 745 px : ils ne tiennent sur une ligne qu'à partir de xl (1280 px, barre latérale
    comprise ; entre 640 et 1150 px ils débordaient). En dessous, ils passent sur deux lignes plutôt que de défiler :
    grille à deux colonnes, puis à quatre dès sm. L'onglet actif reste toujours visible.
--}}
@php
    $sections = [
        'dashboard' => ['route' => 'admin.index', 'label' => 'Tableau de bord', 'icon' => 'shield-check'],
        'users' => ['route' => 'admin.users.index', 'label' => 'Utilisateurs', 'icon' => 'user-circle'],
        'documents' => ['route' => 'admin.documents.index', 'label' => 'Documents', 'icon' => 'document-text'],
        'purchases' => ['route' => 'admin.purchases.index', 'label' => 'Achats', 'icon' => 'credit-card'],
        'ai-pricing' => ['route' => 'admin.ai-pricing.index', 'label' => 'Tarifs IA', 'icon' => 'currency-euro'],
        'ai-costs' => ['route' => 'admin.ai-costs.index', 'label' => 'Coûts IA', 'icon' => 'chart-bar'],
        'activity' => ['route' => 'admin.activity.index', 'label' => 'Journal', 'icon' => 'clock'],
    ];
@endphp

<nav aria-label="Rubriques de l’administration" {{ $attributes->class(['-mx-1']) }}>
    <ul class="grid grid-cols-2 gap-x-1 border-b border-line px-1 sm:grid-cols-4 xl:flex xl:gap-1">
        @foreach ($sections as $key => $section)
            <li>
                <a href="{{ route($section['route']) }}" @if ($key === $current) aria-current="page" @endif
                   @class([
                       '-mb-px flex min-h-11 items-center gap-2 border-b-2 px-3 py-2.5 text-sm transition-colors lg:min-h-10',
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
