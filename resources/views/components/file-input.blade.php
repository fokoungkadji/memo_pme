@aware(['for' => null, 'error' => null, 'help' => null])
@props(['id' => null, 'model' => 'file'])

{{--
    Choix d'un fichier aux couleurs de l'application, à la place du champ natif (dont le texte
    se coupait et dont le bouton n'avait pas de frontière visible). Le vrai <input type="file">
    reste en place, transparent, par-dessus tout le cadre : un clic n'importe où l'ouvre, le
    clavier l'atteint, le lecteur d'écran l'annonce avec son libellé (<x-field>) et le nom du
    fichier choisi. Le bouton et le nom visibles sont donc masqués aux lecteurs d'écran.
    Logique : Alpine.data('fileInput') dans resources/js/app.js (`model` = propriété Livewire,
    pour effacer le nom affiché quand le serveur abandonne le fichier ; un refus le signale par
    l'événement `file-input-reset`, avec le même `model`).
--}}
@php
    $controlId = $id ?? $for;
    $hasError = $error !== null && (bool) ($errors ?? null)?->has($error);
    $describedBy = array_filter([
        $help !== null ? $controlId.'-help' : null,
        $hasError ? $controlId.'-error' : null,
    ]);
@endphp

<div x-data="fileInput" data-model="{{ $model }}" x-on:file-input-reset.window="forget($event)"
     class="group relative mt-1 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-md border border-line-strong bg-surface p-1.5 transition-colors hover:border-accent has-[[aria-invalid=true]]:border-danger has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-focus">
    <input type="file" x-ref="input" x-on:change="sync()" x-on:livewire-upload-error="clear()"
           {{ $attributes->merge(array_filter([
               'id' => $controlId,
               'aria-describedby' => $describedBy === [] ? null : implode(' ', $describedBy),
               'aria-invalid' => $hasError ? 'true' : null,
           ]))->class(['absolute inset-0 size-full cursor-pointer opacity-0']) }}>

    <span aria-hidden="true"
          class="pointer-events-none inline-flex min-h-11 shrink-0 items-center gap-2 rounded-md bg-accent-soft px-3 text-sm font-medium text-accent lg:min-h-9">
        <x-icon name="arrow-up-tray" size="size-4" />
        Choisir un fichier
    </span>
    <span aria-hidden="true" x-text="label" x-bind:class="name === '' ? 'text-muted' : 'text-ink'"
          class="pointer-events-none min-w-0 flex-1 basis-40 px-1 text-sm [overflow-wrap:anywhere]">Aucun fichier choisi</span>
</div>
