<div>
    <a href="{{ route('documents.index') }}" class="text-sm font-medium text-indigo-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">← Mes documents</a>

    <h1 class="mt-3 break-words text-2xl font-semibold">{{ $document->title }}</h1>

    <div class="mt-6 max-w-2xl space-y-6">
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" aria-labelledby="details-title">
            <h2 id="details-title" class="text-lg font-semibold">Fichier</h2>

            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                <dt class="font-medium text-slate-600">Nom d’origine</dt>
                <dd class="break-words sm:col-span-2">{{ $document->original_name }}</dd>

                <dt class="font-medium text-slate-600">Format</dt>
                <dd class="sm:col-span-2">{{ __('documents.types.'.$document->type->value) }}</dd>

                <dt class="font-medium text-slate-600">Ajouté le</dt>
                <dd class="sm:col-span-2">
                    <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                </dd>

                @if ($document->description !== null)
                    <dt class="font-medium text-slate-600">Description</dt>
                    <dd class="whitespace-pre-line break-words sm:col-span-2">{{ $document->description }}</dd>
                @endif
            </dl>

            <a href="{{ route('documents.download', $document) }}"
               class="mt-5 inline-block w-full rounded-md border border-slate-300 px-4 py-2.5 text-center text-sm font-semibold text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:w-auto">
                Télécharger le fichier d’origine
            </a>
        </section>

        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" aria-labelledby="text-title">
            @if ($document->extraction_status->isInProgress())
                {{-- Rafraîchit la page tant que l'extraction tourne ; disparaît une fois terminée. --}}
                <span wire:poll.3s></span>
            @endif

            <div class="flex items-start justify-between gap-3">
                <h2 id="text-title" class="text-lg font-semibold">Texte du document</h2>
                <x-extraction-status :status="$document->extraction_status" />
            </div>

            <div aria-live="polite">
                @if ($document->extraction_status->isInProgress())
                    <p class="mt-3 text-sm text-slate-600">{{ __('documents.extraction.in_progress') }}</p>
                @elseif ($document->extraction_status === \App\Enums\ExtractionStatus::Failed)
                    @php($failure = $document->extraction_failure ?? \App\Enums\ExtractionFailure::Unknown)
                    <p class="mt-3 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $failure->message() }}</p>

                    @if ($failure->canBeRetried() && auth()->user()?->can('update', $document))
                        <button type="button" wire:click="retryExtraction" wire:loading.attr="disabled"
                                @error('extraction') aria-describedby="extraction-error" @enderror
                                class="mt-4 w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
                            <span wire:loading.remove wire:target="retryExtraction">{{ __('documents.extraction.retry') }}</span>
                            <span wire:loading wire:target="retryExtraction">Relance…</span>
                        </button>
                    @endif

                    @error('extraction')
                        <p id="extraction-error" role="alert" class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                @elseif ($preview !== null)
                    @php($wordCount = $document->word_count ?? 0)
                    <p class="mt-3 text-sm text-slate-600">
                        {{ number_format($wordCount, 0, ',', "\u{00A0}") }} {{ $wordCount > 1 ? 'mots' : 'mot' }}
                    </p>

                    <h3 class="mt-4 text-sm font-medium text-slate-700">Aperçu des premières lignes</h3>
                    <div class="mt-2 max-h-80 overflow-y-auto whitespace-pre-line break-words rounded-md bg-slate-50 p-3 text-sm text-slate-800 ring-1 ring-inset ring-slate-200">{{ $preview['text'] }}@if ($preview['isTruncated'])<span class="text-slate-500"> …</span>@endif</div>
                @endif
            </div>
        </section>

        @can('update', $document)
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6" aria-labelledby="edit-title">
                <h2 id="edit-title" class="text-lg font-semibold">Modifier les informations</h2>

                <form wire:submit="save" class="mt-4 space-y-5" novalidate>
                    <div>
                        <label for="edit_title" class="block text-sm font-medium">Titre</label>
                        <input id="edit_title" type="text" wire:model="title" required maxlength="255"
                               @error('title') aria-invalid="true" aria-describedby="edit_title-error" @enderror
                               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                        @error('title')
                            <p id="edit_title-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="edit_description" class="block text-sm font-medium">Description <span class="font-normal text-slate-500">(facultative)</span></label>
                        <textarea id="edit_description" wire:model="description" rows="4" maxlength="{{ config('documents.description_max_length') }}"
                                  @error('description') aria-invalid="true" aria-describedby="edit_description-error" @enderror
                                  class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30"></textarea>
                        @error('description')
                            <p id="edit_description-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($saved)
                        <p role="status" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ __('documents.saved') }}</p>
                    @endif

                    <button type="submit" wire:loading.attr="disabled"
                            class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
                        <span wire:loading.remove wire:target="save">Enregistrer</span>
                        <span wire:loading wire:target="save">Enregistrement…</span>
                    </button>
                </form>
            </section>
        @endcan

        @can('delete', $document)
            <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-red-200 sm:p-6" aria-labelledby="delete-title" x-data="confirmPanel">
                <h2 id="delete-title" class="text-lg font-semibold text-red-800">Supprimer le document</h2>
                <p class="mt-2 text-sm text-slate-600">Le fichier et tout ce qui a été tiré de son contenu seront supprimés définitivement.</p>

                <button type="button" x-show="! open" x-on:click="show()" aria-controls="delete-confirmation"
                        class="mt-4 w-full rounded-md border border-red-300 px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 sm:w-auto">
                    Supprimer ce document
                </button>

                <div id="delete-confirmation" x-show="open" x-cloak class="mt-4">
                    <p class="text-sm font-medium">Voulez-vous vraiment supprimer « {{ $document->title }} » ?</p>
                    <div class="mt-3 flex flex-col gap-3 sm:flex-row">
                        <button type="button" wire:click="delete" wire:loading.attr="disabled"
                                class="w-full rounded-md bg-red-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
                            <span wire:loading.remove wire:target="delete">Oui, supprimer définitivement</span>
                            <span wire:loading wire:target="delete">Suppression…</span>
                        </button>
                        <button type="button" x-on:click="cancel()"
                                class="w-full rounded-md border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:w-auto">
                            Annuler
                        </button>
                    </div>
                </div>
            </section>
        @endcan
    </div>
</div>
