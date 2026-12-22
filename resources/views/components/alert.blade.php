@props(['type' => 'info'])

{{--
    Message de succès, d'information, d'alerte ou d'erreur. Rôle par défaut :
    `status` (annonce discrète) pour success et info, `alert` (annonce immédiate)
    pour warning et error ; un attribut role="…" passé au composant l'emporte.
    L'icône double la couleur : celle-ci n'est jamais le seul signal.
--}}
@php
    $styles = [
        'success' => ['bg-success-soft text-success', 'check-circle', 'status'],
        'info' => ['bg-accent-soft text-accent', 'information-circle', 'status'],
        'warning' => ['bg-warning-soft text-warning', 'exclamation-triangle', 'alert'],
        'error' => ['bg-danger-soft text-danger', 'x-circle', 'alert'],
    ];

    [$colours, $icon, $role] = $styles[$type] ?? throw new InvalidArgumentException("Type de message inconnu : {$type}");
@endphp

<div {{ $attributes->merge(['role' => $role])->class(['flex items-start gap-2.5 rounded-lg px-3.5 py-3 text-sm', $colours]) }}>
    <x-icon :name="$icon" size="size-5 -mt-px" />
    <div class="min-w-0 break-words">{{ $slot }}</div>
</div>
