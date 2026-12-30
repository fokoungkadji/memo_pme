<div>
    <x-page-header title="Tous les documents" description="Les documents de tous les comptes. L’ouverture du détail d’un document est inscrite au journal." />

    @if (session('status'))
        <x-focus-notice class="mt-4"><x-alert type="success">{{ session('status') }}</x-alert></x-focus-notice>
    @endif

    <x-admin-nav current="documents" class="mt-6" />

    <div class="mt-6 flex flex-wrap gap-3 *:min-w-0 *:grow">
        <x-field for="document_search" label="Rechercher (titre, propriétaire)" class="basis-64">
            <x-input type="search" wire:model.live.debounce.300ms="search" maxlength="255" placeholder="Ex. : contrat ou martin" />
        </x-field>
        <x-field for="document_type" label="Format">
            <x-input as="select" wire:model.live="type">
                <option value="">Tous</option>
                @foreach (\App\Enums\DocumentType::cases() as $documentType)
                    <option value="{{ $documentType->value }}">{{ __('documents.types.'.$documentType->value) }}</option>
                @endforeach
            </x-input>
        </x-field>
        <x-field for="document_status" label="Lecture du texte">
            <x-input as="select" wire:model.live="status">
                <option value="">Tous</option>
                @foreach (\App\Enums\ExtractionStatus::cases() as $extractionStatus)
                    <option value="{{ $extractionStatus->value }}">{{ $extractionStatus->label() }}</option>
                @endforeach
            </x-input>
        </x-field>
        <x-field for="document_indexing" label="Préparation de la recherche">
            <x-input as="select" wire:model.live="indexing">
                <option value="">Tous</option>
                @foreach (\App\Enums\IndexingStatus::cases() as $indexingStatus)
                    <option value="{{ $indexingStatus->value }}">{{ $indexingStatus === \App\Enums\IndexingStatus::Failed ? 'Échec de la préparation' : $indexingStatus->label() }}</option>
                @endforeach
            </x-input>
        </x-field>
    </div>

    @if ($ownerId !== null)
        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>
                Documents de
                @if ($ownerFilter !== null)
                    <a href="{{ route('admin.users.show', $ownerFilter->id) }}" class="link wrap-anywhere">{{ $ownerFilter->name }}</a>
                @else
                    compte n° {{ $ownerId }} (supprimé)
                @endif
                seulement.
            </span>
            <button type="button" wire:click="clearOwner" class="link link-tap rounded-md">Voir tous les comptes</button>
        </div>
    @endif

    <p class="mt-4 text-sm text-muted" aria-live="polite">
        {{ \App\Support\NumberFormat::integer($documents->total()) }} {{ $documents->total() > 1 ? 'documents' : 'document' }}
    </p>

    @if ($documents->isEmpty())
        <x-empty-state :title="$isFiltering ? 'Aucun document ne correspond à ces critères.' : 'Aucun document déposé.'" icon="magnifying-glass" class="mt-3">
            @if ($isFiltering)
                Modifiez la recherche ou les filtres.
            @endif
        </x-empty-state>
    @else
        <div wire:loading.class="opacity-60" wire:target="search,type,status,indexing,owner,clearOwner,gotoPage,nextPage,previousPage">
            {{-- Ordinateur : tableau. --}}
            <div class="relative mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3">Titre</th>
                            <th scope="col" class="px-4 py-3">Propriétaire</th>
                            <th scope="col" class="px-4 py-3">Format</th>
                            <th scope="col" class="px-4 py-3">Lecture du texte</th>
                            <th scope="col" class="px-4 py-3">Préparation de la recherche</th>
                            <th scope="col" class="px-4 py-3 text-right">Passages</th>
                            <th scope="col" class="px-4 py-3">Ajouté le</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($documents as $document)
                            <tr wire:key="document-row-{{ $document->id }}" class="hover:bg-surface-muted">
                                <td class="px-4 py-3 font-medium">
                                    <span class="table-main-cell"><a href="{{ route('admin.documents.show', $document) }}" class="link wrap-anywhere">{{ $document->title }}</a></span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="table-main-cell wrap-anywhere text-ink">{{ $document->user?->name }}</span>
                                    @if ($document->user !== null)
                                        <x-email-address :address="$document->user->email" class="block text-xs wrap-anywhere text-muted" />
                                    @endif
                                </td>
                                <td class="px-4 py-3"><x-badge :dot="false">{{ __('documents.types.'.$document->type->value) }}</x-badge></td>
                                <td class="px-4 py-3"><x-extraction-status :status="$document->extraction_status" /></td>
                                <td class="px-4 py-3"><x-indexing-status :status="$document->indexing_status" :extraction="$document->extraction_status" /></td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\NumberFormat::integer($document->chunks_count) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                    <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile : cartes. --}}
            <ul class="mt-3 space-y-3 xl:hidden">
                @foreach ($documents as $document)
                    <li wire:key="document-card-{{ $document->id }}">
                        <a href="{{ route('admin.documents.show', $document) }}" class="group block rounded-card border border-line bg-surface p-4 transition-colors hover:border-accent">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 wrap-anywhere font-medium text-ink group-hover:text-accent">{{ $document->title }}</p>
                                <x-badge :dot="false">{{ __('documents.types.'.$document->type->value) }}</x-badge>
                            </div>
                            <p class="mt-1 wrap-anywhere text-sm text-ink-soft">{{ $document->user?->name }}</p>
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <x-extraction-status :status="$document->extraction_status" />
                                <x-indexing-status :status="$document->indexing_status" :extraction="$document->extraction_status" />
                            </div>
                            <p class="mt-2 text-xs tabular-nums text-muted">{{ \App\Support\NumberFormat::integer($document->chunks_count) }} {{ $document->chunks_count > 1 ? 'passages' : 'passage' }}</p>
                            <p class="mt-2 text-xs tabular-nums text-muted">
                                Ajouté le <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                            </p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>

        {{ $documents->links() }}
    @endif
</div>
