@props(['for', 'label', 'error' => null, 'help' => null, 'optional' => false])

{{--
    Champ de formulaire : libellé, contrôle (slot, en général <x-input>), aide et
    erreur de validation. Les identifiants suivent une seule règle : le contrôle a
    l'id `for`, l'aide `for-help`, l'erreur `for-error` ; <x-input> lit ces valeurs
    (@aware) pour poser aria-describedby et aria-invalid.

    `error` est la clé du sac d'erreurs (souvent le nom de la propriété Livewire,
    différent de l'id quand deux formulaires de la page ont un champ du même nom).
--}}
<div {{ $attributes }}>
    <label for="{{ $for }}" class="block text-sm font-medium text-ink">
        {{ $label }}@if ($optional) <span class="font-normal text-muted">(facultative)</span>@endif
    </label>

    {{ $slot }}

    @if ($help !== null)
        <p id="{{ $for }}-help" class="mt-1 text-xs text-muted">{{ $help }}</p>
    @endif

    @php($errorMessage = $error !== null ? ($errors ?? null)?->first($error) : null)
    @if (filled($errorMessage))
        <p id="{{ $for }}-error" role="alert" class="mt-1 flex items-start gap-1.5 text-sm text-danger">
            <x-icon name="exclamation-circle" size="size-4 mt-0.5" />
            <span>{{ $errorMessage }}</span>
        </p>
    @endif
</div>
