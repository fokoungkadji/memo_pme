<div>
    <x-page-header title="Mes documents" description="Déposez vos documents : vous pourrez ensuite les interroger en langage naturel." />

    @if (session('status'))
        <x-focus-notice class="mt-4"><x-alert type="success">{{ session('status') }}</x-alert></x-focus-notice>
    @endif

    {{-- grid-cols-1 = minmax(0, 1fr) et enfants min-w-0 : un nom de fichier tronqué ne peut pas élargir la page. --}}
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-card title="Ajouter un document" heading-id="upload-title" class="min-w-0 lg:col-span-1 lg:self-start">
            <livewire:documents.upload-document />
        </x-card>

        <section class="min-w-0 lg:col-span-2" aria-labelledby="list-title">
            <h2 id="list-title" class="sr-only">Liste de mes documents</h2>

            @if ($hasAnyDocument)
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <x-field for="document_search" label="Rechercher par titre" class="flex-1">
                        <x-input type="search" wire:model.live.debounce.300ms="search" maxlength="255" placeholder="Ex. : contrat" />
                    </x-field>
                    <x-field for="document_sort" label="Trier">
                        <x-input as="select" wire:model.live="sort" class="sm:w-auto">
                            <option value="{{ \App\Livewire\Documents\DocumentIndex::SORT_NEWEST }}">Plus récents d’abord</option>
                            <option value="{{ \App\Livewire\Documents\DocumentIndex::SORT_OLDEST }}">Plus anciens d’abord</option>
                        </x-input>
                    </x-field>
                </div>
            @endif

            @if ($hasProcessing)
                {{-- Rafraîchit la liste tant qu'un document affiché est en cours de lecture ou d'indexation ; absent ensuite. --}}
                <span wire:poll.3s></span>
            @endif

            @if ($documents->isEmpty())
                @if ($isSearching && $hasAnyDocument)
                    <x-empty-state title="Aucun document ne correspond à votre recherche." icon="magnifying-glass" class="mt-4">
                        Essayez un autre mot du titre.
                    </x-empty-state>
                @else
                    <x-empty-state title="Vous n’avez encore aucun document." class="mt-4">
                        Ajoutez votre premier fichier (procédure, contrat, devis…) avec le formulaire : il apparaîtra ici.
                    </x-empty-state>
                @endif
            @else
                <ul class="mt-4 space-y-3" wire:loading.class="opacity-60" wire:target="search,sort,gotoPage,nextPage,previousPage">
                    @foreach ($documents as $document)
                        <li wire:key="document-{{ $document->id }}">
                            <a href="{{ route('documents.show', $document) }}"
                               class="group flex gap-3 rounded-card border border-line bg-surface p-4 transition-colors hover:border-accent">
                                <x-icon name="document-text" size="size-6 mt-0.5" class="text-muted group-hover:text-accent" />
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="min-w-0 break-words font-medium text-ink group-hover:text-accent">{{ $document->title }}</p>
                                        <x-badge :dot="false">{{ __('documents.types.'.$document->type->value) }}</x-badge>
                                    </div>
                                    <x-document-status-badge :progress="$progresses[$document->id]" compact class="mt-2 max-w-full" />
                                    @if ($progresses[$document->id]->isDelayed)
                                        <p class="mt-1 text-sm text-muted">{{ __('documents.progress.delayed_short') }}</p>
                                    @endif
                                    <p class="mt-1 wrap-anywhere text-sm text-muted">{{ $document->original_name }}</p>
                                    <p class="mt-1 text-xs tabular-nums text-muted">
                                        Ajouté le <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                                    </p>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{ $documents->links() }}
            @endif
        </section>
    </div>
</div>
