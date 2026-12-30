<div>
    <a href="{{ route('documents.index') }}" class="link inline-flex min-h-11 items-center gap-1.5 rounded-md text-sm lg:min-h-0">
        <x-icon name="arrow-left" size="size-4" />
        Mes documents
    </a>

    <x-page-header :title="$document->title" class="mt-3" />

    <div class="mt-6 max-w-2xl space-y-6">
        <x-card title="Fichier" heading-id="details-title">
            <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                <dt class="font-medium text-muted">Nom d’origine</dt>
                <dd class="break-words sm:col-span-2">{{ $document->original_name }}</dd>

                <dt class="font-medium text-muted">Format</dt>
                <dd class="sm:col-span-2">{{ __('documents.types.'.$document->type->value) }}</dd>

                <dt class="font-medium text-muted">Taille</dt>
                <dd class="tabular-nums sm:col-span-2">{{ $document->size_bytes !== null ? \App\Support\ByteSize::format($document->size_bytes) : 'Inconnue' }}</dd>

                <dt class="font-medium text-muted">Ajouté le</dt>
                <dd class="tabular-nums sm:col-span-2">
                    <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y à H:i') }}</time>
                </dd>

                @php($documentDate = $document->documentDate())
                @if ($documentDate !== null)
                    <dt class="font-medium text-muted">{{ __('documents.date.label') }}</dt>
                    <dd class="sm:col-span-2">
                        <time datetime="{{ $documentDate->date->toDateString() }}" class="tabular-nums">{{ $documentDate->label() }}</time>
                        <span class="text-muted">· {{ __('documents.date.sources.'.$documentDate->source->value) }}</span>
                    </dd>
                @endif

                @if ($document->description !== null)
                    <dt class="font-medium text-muted">Description</dt>
                    <dd class="whitespace-pre-line break-words sm:col-span-2">{{ $document->description }}</dd>
                @endif
            </dl>

            <x-button :href="route('documents.download', $document)" variant="secondary" class="mt-5 w-full sm:w-auto">
                <x-icon name="arrow-down-tray" />
                Télécharger le fichier d’origine
            </x-button>
        </x-card>

        <x-card aria-labelledby="assistant-title">
            @if ($progress->isInProgress())
                {{-- Rafraîchit la page tant qu'un traitement tourne (extraction ou indexation) ; absent ensuite. --}}
                <span wire:poll.3s></span>
            @endif

            <div class="flex flex-wrap items-start justify-between gap-3">
                <h2 id="assistant-title" class="text-lg font-semibold text-ink">{{ __('documents.progress.card_title') }}</h2>
                <x-document-status-badge :progress="$progress" />
            </div>

            {{-- Annonce aux lecteurs d'écran : l'étape seulement, jamais le compteur de morceaux ni la barre. --}}
            <p id="indexing-announcement" class="sr-only" aria-live="polite">{{ __('documents.progress.announcements.'.$progress->stage->value) }}</p>

            <p class="mt-3 text-sm text-ink">
                @if ($progress->isReindexing)
                    {{ __('documents.progress.previous_version_updating') }}
                @elseif ($progress->isUsableByAssistant && $progress->stage === \App\Enums\DocumentStage::IndexingFailed)
                    {{ __('documents.progress.previous_version_failed') }}
                @elseif ($progress->isUsableByAssistant)
                    {{ __('documents.progress.usable') }}
                @else
                    {{ __('documents.progress.not_usable') }}
                @endif
            </p>

            <x-document-stages :progress="$progress" class="mt-4" />

            <div aria-live="polite">
                @if ($progress->isDelayed)
                    <x-alert type="warning" role="none" class="mt-3">{{ __('documents.progress.not_watched', ['email' => config('legal.contact_email')]) }}</x-alert>
                @endif
            </div>

            @if ($progress->stage === \App\Enums\DocumentStage::Indexing || $progress->stage === \App\Enums\DocumentStage::IndexingPaused)
                <div class="mt-4">
                    @if ($progress->total)
                        <p class="text-sm tabular-nums text-ink">
                            {{ __('documents.progress.counter', ['processed' => \App\Support\NumberFormat::integer($progress->processed), 'total' => \App\Support\NumberFormat::integer($progress->total)]) }}
                        </p>
                        <x-progress-bar class="mt-2" :value="$progress->processed" :max="$progress->total"
                                        :label="__('documents.progress.bar_label')"
                                        :text="__('documents.progress.bar_text', ['processed' => \App\Support\NumberFormat::integer($progress->processed), 'total' => \App\Support\NumberFormat::integer($progress->total)])" />
                    @else
                        <p class="text-sm text-muted">{{ __('documents.progress.starting') }}</p>
                    @endif

                    @if ($progress->stage === \App\Enums\DocumentStage::IndexingPaused)
                        <x-alert type="info" role="none" class="mt-3">{{ __('documents.progress.paused') }}</x-alert>
                    @elseif ($progress->estimatedSecondsRemaining !== null)
                        <p class="mt-2 text-sm text-muted">{{ __('documents.progress.estimate', ['duration' => \App\Support\Duration::approximate($progress->estimatedSecondsRemaining)]) }}</p>
                    @endif
                </div>
            @endif

            @if ($progress->stage === \App\Enums\DocumentStage::IndexingFailed)
                <div class="mt-4">
                    <x-alert type="error" role="none">{{ $progress->failureMessage }}</x-alert>

                    @if (auth()->user()?->can('update', $document))
                        <x-button wire:click="retryIndexing" wire:loading.attr="disabled"
                                  :aria-describedby="$errors->has('indexing') ? 'indexing-error' : null"
                                  class="mt-4 w-full sm:w-auto">
                            <x-icon name="arrow-path" />
                            <span wire:loading.remove wire:target="retryIndexing">{{ __('documents.indexing.retry') }}</span>
                            <span wire:loading wire:target="retryIndexing">Relance…</span>
                        </x-button>
                    @endif

                    @error('indexing')
                        <p id="indexing-error" role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                    @enderror
                </div>
            @endif

            @if ($progress->isUsableByAssistant && $chunkCount !== null && $document->indexed_at !== null)
                <p class="mt-4 text-sm tabular-nums text-muted">
                    {{ trans_choice('documents.progress.chunks', $chunkCount, ['count' => \App\Support\NumberFormat::integer($chunkCount)]) }}
                    ·
                    {{ __('documents.progress.indexed_on', [
                        'date' => $document->indexed_at->timezone(config('app.display_timezone'))->format('d/m/Y'),
                        'time' => $document->indexed_at->timezone(config('app.display_timezone'))->format('H:i'),
                    ]) }}
                </p>
            @endif
        </x-card>

        <x-card aria-labelledby="text-title">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h2 id="text-title" class="text-lg font-semibold text-ink">Texte du document</h2>
                <x-extraction-status :status="$document->extraction_status" />
            </div>

            <div aria-live="polite">
                @if ($progress->isDelayed && $document->extraction_status->isInProgress())
                    <p class="mt-3 text-sm text-muted">{{ __('documents.extraction.delayed') }}</p>
                @elseif ($document->extraction_status === \App\Enums\ExtractionStatus::Pending)
                    <p class="mt-3 text-sm text-muted">{{ __('documents.extraction.waiting') }}</p>
                @elseif ($document->extraction_status->isInProgress())
                    <p class="mt-3 text-sm text-muted">{{ __('documents.extraction.in_progress') }}</p>
                @elseif ($document->extraction_status === \App\Enums\ExtractionStatus::Failed)
                    @php($failure = $document->extraction_failure ?? \App\Enums\ExtractionFailure::Unknown)
                    {{-- Déjà annoncé par la région aria-live : pas de rôle en plus. --}}
                    <x-alert type="error" role="none" class="mt-3">{{ $failure->message() }}</x-alert>

                    @if ($failure->canBeRetried() && auth()->user()?->can('update', $document))
                        <x-button wire:click="retryExtraction" wire:loading.attr="disabled"
                                  :aria-describedby="$errors->has('extraction') ? 'extraction-error' : null"
                                  class="mt-4 w-full sm:w-auto">
                            <x-icon name="arrow-path" />
                            <span wire:loading.remove wire:target="retryExtraction">{{ __('documents.extraction.retry') }}</span>
                            <span wire:loading wire:target="retryExtraction">Relance…</span>
                        </x-button>
                    @endif

                    @error('extraction')
                        <p id="extraction-error" role="alert" class="mt-2 text-sm text-danger">{{ $message }}</p>
                    @enderror
                @elseif ($preview !== null)
                    @php($wordCount = $document->word_count ?? 0)
                    <p class="mt-3 text-sm tabular-nums text-muted">
                        {{ number_format($wordCount, 0, ',', "\u{00A0}") }} {{ $wordCount > 1 ? 'mots' : 'mot' }}
                    </p>

                    <h3 class="mt-4 text-sm font-medium text-ink-soft">Aperçu des premières lignes</h3>
                    <div class="mt-2 max-h-80 overflow-y-auto whitespace-pre-line break-words rounded-md border border-line bg-surface-muted p-3 text-sm text-ink">{{ $preview['text'] }}@if ($preview['isTruncated'])<span class="text-muted"> …</span>@endif</div>
                @endif
            </div>
        </x-card>

        @can('update', $document)
            <x-card title="Modifier les informations" heading-id="edit-title">
                <form wire:submit="save" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-4 space-y-5" novalidate>
                    <x-field for="edit_title" label="Titre" error="title">
                        <x-input type="text" wire:model="title" required maxlength="255" />
                    </x-field>

                    <x-field for="edit_description" label="Description" error="description" optional>
                        <x-input as="textarea" wire:model="description" rows="4" maxlength="{{ config('documents.description_max_length') }}" />
                    </x-field>

                    <x-field for="edit_document_date" :label="__('documents.date.label')" error="documentDate" optional
                             :help="trim(__('documents.date.help').($document->detected_date !== null ? ' '.__('documents.date.found_hint', ['date' => \App\Support\DocumentDate::resolve(null, $document->detected_date, null)?->label()]) : ''))">
                        <x-input type="date" wire:model="documentDate" min="{{ \App\Support\DocumentDateDetector::MIN_YEAR }}-01-01" max="{{ today()->addYear()->toDateString() }}" />
                    </x-field>

                    @if ($saved)
                        <x-focus-notice><x-alert type="success">{{ __('documents.saved') }}</x-alert></x-focus-notice>
                    @endif

                    <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
                        <span wire:loading.remove wire:target="save">Enregistrer</span>
                        <span wire:loading wire:target="save">Enregistrement…</span>
                    </x-button>
                </form>
            </x-card>
        @endcan

        @can('delete', $document)
            <x-card title="Supprimer le document" heading-id="delete-title" tone="danger">
                <p class="mt-2 text-sm text-muted">Le fichier et tout ce qui a été tiré de son contenu seront supprimés définitivement.</p>

                <x-confirm-modal id="delete-confirmation" title="Supprimer ce document ?">
                    <x-slot:trigger>
                        <x-button variant="danger" x-on:click="show()" aria-haspopup="dialog" aria-controls="delete-confirmation" class="mt-4 w-full sm:w-auto">
                            <x-icon name="trash" />
                            Supprimer ce document
                        </x-button>
                    </x-slot:trigger>

                    <p class="text-sm text-muted">Voulez-vous vraiment supprimer « {{ $document->title }} » ? Le fichier et son texte seront effacés définitivement.</p>

                    <x-slot:actions>
                        <x-button variant="secondary" x-on:click="cancel()">Annuler</x-button>
                        <x-button variant="danger" wire:click="delete" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="delete">Oui, supprimer définitivement</span>
                            <span wire:loading wire:target="delete">Suppression…</span>
                        </x-button>
                    </x-slot:actions>
                </x-confirm-modal>
            </x-card>
        @endcan
    </div>
</div>
