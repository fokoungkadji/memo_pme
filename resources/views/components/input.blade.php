@aware(['for' => null, 'error' => null, 'help' => null])
@props(['as' => 'input', 'id' => null])

{{--
    Contrôle de saisie : <input> (par défaut), <textarea> ou <select> (as="…",
    options dans le slot). Placé dans <x-field>, il en reprend l'id, l'aide et la clé
    d'erreur : aria-describedby et aria-invalid sont posés sans rien répéter.
--}}
@php
    $controlId = $id ?? $for;
    $hasError = $error !== null && (bool) ($errors ?? null)?->has($error);
    $describedBy = array_filter([
        $help !== null ? $controlId.'-help' : null,
        $hasError ? $controlId.'-error' : null,
    ]);

    $controlAttributes = $attributes->merge(array_filter([
        'id' => $controlId,
        'aria-describedby' => $describedBy === [] ? null : implode(' ', $describedBy),
        'aria-invalid' => $hasError ? 'true' : null,
    ]))->class(['form-control mt-1']);
@endphp

@if ($as === 'textarea')
    <textarea {{ $controlAttributes }}>{{ $slot }}</textarea>
@elseif ($as === 'select')
    <select {{ $controlAttributes }}>{{ $slot }}</select>
@else
    <input {{ $controlAttributes }}>
@endif
