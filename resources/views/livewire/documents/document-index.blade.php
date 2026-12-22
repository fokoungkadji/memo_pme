<div>
    @if (session('status'))
        <div role="status" class="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <h1 class="text-2xl font-semibold">Mes documents</h1>
    <p class="mt-1 text-slate-600">Déposez vos documents : vous pourrez ensuite les interroger en langage naturel.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6 lg:col-span-1 lg:self-start" aria-labelledby="upload-title">
            <h2 id="upload-title" class="text-lg font-semibold">Ajouter un document</h2>
            <livewire:documents.upload-document />
        </section>

        <section class="lg:col-span-2" aria-labelledby="list-title">
            <h2 id="list-title" class="sr-only">Liste de mes documents</h2>

            @if ($hasAnyDocument)
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label for="document_search" class="block text-sm font-medium">Rechercher par titre</label>
                        <input id="document_search" type="search" wire:model.live.debounce.300ms="search" maxlength="255"
                               placeholder="Ex. : contrat"
                               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                    </div>
                    <div>
                        <label for="document_sort" class="block text-sm font-medium">Trier</label>
                        <select id="document_sort" wire:model.live="sort"
                                class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30 sm:w-auto">
                            <option value="{{ \App\Livewire\Documents\DocumentIndex::SORT_NEWEST }}">Plus récents d’abord</option>
                            <option value="{{ \App\Livewire\Documents\DocumentIndex::SORT_OLDEST }}">Plus anciens d’abord</option>
                        </select>
                    </div>
                </div>
            @endif

            @if ($hasExtractionInProgress)
                {{-- Rafraîchit la liste tant qu'un document affiché est en cours de lecture. --}}
                <span wire:poll.3s></span>
            @endif

            @if ($documents->isEmpty())
                <div class="mt-4 rounded-xl border-2 border-dashed border-slate-300 bg-white px-6 py-10 text-center">
                    @if ($isSearching && $hasAnyDocument)
                        <p class="font-medium">Aucun document ne correspond à votre recherche.</p>
                        <p class="mt-1 text-sm text-slate-600">Essayez un autre mot du titre.</p>
                    @else
                        <p class="font-medium">Vous n’avez encore aucun document.</p>
                        <p class="mt-1 text-sm text-slate-600">Ajoutez votre premier fichier (procédure, contrat, devis…) avec le formulaire : il apparaîtra ici.</p>
                    @endif
                </div>
            @else
                <ul class="mt-4 space-y-3" wire:loading.class="opacity-60" wire:target="search,sort,gotoPage,nextPage,previousPage">
                    @foreach ($documents as $document)
                        <li wire:key="document-{{ $document->id }}">
                            <a href="{{ route('documents.show', $document) }}"
                               class="block rounded-xl bg-white p-4 shadow-sm ring-1 ring-slate-200 hover:ring-indigo-300 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="min-w-0 break-words font-medium text-indigo-700">{{ $document->title }}</p>
                                    <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">{{ __('documents.types.'.$document->type->value) }}</span>
                                </div>
                                <x-extraction-status :status="$document->extraction_status" class="mt-2" />
                                <p class="mt-1 truncate text-sm text-slate-600">{{ $document->original_name }}</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    Ajouté le <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                                </p>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{ $documents->links() }}
            @endif
        </section>
    </div>
</div>
