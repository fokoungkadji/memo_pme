@props(['address'])

{{--
    Adresse email qui ne se coupe qu'avant ses points et son arobase (<wbr>) : jamais au
    milieu d'un mot (« recett / e.b@… »). Chaque morceau est échappé par e() avant
    d'être joint par <wbr> : aucune saisie n'arrive brute dans la page. Assemblé en PHP, pas
    par @foreach, pour que Livewire n'ajoute pas ses marqueurs de bloc entre les morceaux.
    Un morceau plus long que la place disponible se coupe quand même (break-words).
--}}
@php
    $parts = preg_split('/(?=[@.])/u', (string) $address) ?: [(string) $address];
    $breakable = new \Illuminate\Support\HtmlString(implode('<wbr>', array_map(e(...), $parts)));
@endphp
<span {{ $attributes->class('break-words') }}>{{ $breakable }}</span>
