@props(['tone' => 'neutral', 'dot' => true, 'pulse' => false])

{{--
    Badge court (état, format de fichier). Tons : neutral, accent, success, danger,
    warning. Le point de couleur pulse avec `pulse`, sauf si l'utilisateur a demandé
    moins d'animations (motion-safe).
--}}
@php
    $tones = [
        'neutral' => ['bg-neutral-soft text-ink-soft', 'bg-muted'],
        'accent' => ['bg-accent-soft text-accent', 'bg-accent'],
        'success' => ['bg-success-soft text-success', 'bg-success'],
        'danger' => ['bg-danger-soft text-danger', 'bg-danger'],
        'warning' => ['bg-warning-soft text-warning', 'bg-warning'],
    ];

    [$colours, $dotColour] = $tones[$tone] ?? throw new InvalidArgumentException("Ton de badge inconnu : {$tone}");
@endphp

<span {{ $attributes->class(['inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium', $colours]) }}>
    @if ($dot)
        <span aria-hidden="true" @class(['size-1.5 rounded-full', $dotColour, 'motion-safe:animate-pulse' => $pulse])></span>
    @endif
    {{ $slot }}
</span>
