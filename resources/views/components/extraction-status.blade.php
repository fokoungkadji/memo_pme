@props(['status'])

{{-- Badge de l'état de l'extraction du texte (liste et détail d'un document). --}}
@php
    $colors = match ($status) {
        \App\Enums\ExtractionStatus::Completed => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        \App\Enums\ExtractionStatus::Failed => 'bg-red-50 text-red-800 ring-red-200',
        \App\Enums\ExtractionStatus::Processing => 'bg-indigo-50 text-indigo-800 ring-indigo-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-200',
    };
@endphp

<span {{ $attributes->class(['inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset', $colors]) }}>
    <span class="sr-only">Lecture du texte :</span>
    {{ $status->label() }}
</span>
