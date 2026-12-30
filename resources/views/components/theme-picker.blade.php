@props(['theme', 'variant' => 'compact', 'standalone' => false])

{{--
    Sélecteur du thème : Clair, Sombre, Système. Un vrai formulaire (POST /theme), qui
    marche sans JavaScript : la page revient, déjà rendue dans le nouveau thème. Avec
    Alpine (`themePicker`, resources/js/app.js), le thème s'applique tout de suite et le
    choix part en arrière-plan ; les autres sélecteurs de la page suivent (`theme-changed`).

    Boutons à bascule (aria-pressed) : le choix en cours est annoncé par les lecteurs
    d'écran et mis en valeur par la variante `aria-pressed:`.
    Variantes : compact (icônes seules, pages invitées), list (menu de la barre latérale),
    cards (page Profil).

    url() et non route() : les pages 500 et 503 utilisent ce composant et sont parfois
    rendues avant le chargement des routes.

    Autonome (`standalone`, pages d'erreur) : Alpine n'y est pas chargé et une page 500 ou 503
    peut n'avoir ni base ni session. Un script de resources/js/app.js applique le thème et l'écrit
    dans le cookie `theme` ; il l'envoie aussi au serveur si la page a un jeton CSRF (session active).
--}}
@php
    $variants = [
        'compact' => [
            'group' => 'inline-flex gap-0.5 rounded-lg border border-line bg-canvas p-0.5',
            'button' => 'grid size-11 place-items-center rounded-md lg:size-8 text-muted transition-colors hover:bg-hover hover:text-ink aria-pressed:bg-surface aria-pressed:text-accent aria-pressed:shadow-sm',
            'icon' => 'size-4',
        ],
        'list' => [
            'group' => 'flex flex-col gap-0.5',
            'button' => 'flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-sm text-ink-soft transition-colors hover:bg-hover hover:text-ink aria-pressed:bg-accent-soft aria-pressed:font-medium aria-pressed:text-accent',
            'icon' => 'size-5',
        ],
        'cards' => [
            'group' => 'grid grid-cols-3 gap-2 sm:gap-3',
            'button' => 'flex flex-col items-center gap-2 rounded-card border border-line bg-surface px-2 py-4 text-sm font-medium text-ink-soft transition-colors hover:bg-hover hover:text-ink aria-pressed:border-accent aria-pressed:bg-accent-soft aria-pressed:text-accent',
            'icon' => 'size-6',
        ],
    ];

    $classes = $variants[$variant] ?? throw new InvalidArgumentException("Variante de sélecteur de thème inconnue : {$variant}");
@endphp

@if ($standalone)
<form method="POST" action="{{ url('/theme') }}" data-standalone-theme-picker {{ $attributes }}>
    @if (request()->hasSession() && request()->session()->isStarted())
        @csrf
    @endif
@else
<form method="POST" action="{{ url('/theme') }}"
      x-data="themePicker('{{ $theme->value }}')"
      x-on:submit.prevent="choose($event)"
      x-on:theme-changed.window="sync($event)"
      {{ $attributes }}>
    @csrf
@endif

    <div role="group" aria-label="Thème de l’interface" class="{{ $classes['group'] }}">
        @foreach (\App\Enums\Theme::cases() as $option)
            <button type="submit" name="theme" value="{{ $option->value }}" aria-pressed="{{ $option === $theme ? 'true' : 'false' }}"
                    @unless ($standalone) x-bind:aria-pressed="pressed('{{ $option->value }}')" @endunless
                    @if ($variant === 'compact') title="{{ $option->label() }}" @endif
                    class="{{ $classes['button'] }}">
                <x-icon :name="$option->icon()" :size="$classes['icon']" />
                <span @class(['sr-only' => $variant === 'compact'])>{{ $option->label() }}</span>
            </button>
        @endforeach
    </div>

    @if ($standalone)
        {{-- Rempli par le script autonome (app.js) si le serveur n'a pas enregistré le choix. --}}
        <p role="status" class="mt-2 text-xs text-danger empty:hidden" data-theme-status></p>
    @else
        <p role="status" class="mt-2 text-xs text-danger empty:hidden" x-text="statusMessage"></p>
    @endif
</form>
