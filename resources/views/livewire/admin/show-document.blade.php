<div>
    @php
        $timezone = config('app.display_timezone');
    @endphp

    <a href="{{ route('admin.documents.index') }}" class="link inline-flex min-h-11 items-center gap-1.5 rounded-md text-sm lg:min-h-0">
        <x-icon name="arrow-left" size="size-4" />
        Tous les documents
    </a>

    <x-page-header :title="$document->title" class="mt-3" />

    <x-admin-nav current="documents" class="mt-6" />

    <div class="mt-6 max-w-2xl space-y-6">
        @error('action')
            <x-alert type="error">{{ $message }}</x-alert>
        @enderror

        <x-card title="Informations" heading-id="admin-document-details-title">
            <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                <dt class="font-medium text-muted">Propriétaire</dt>
                <dd class="sm:col-span-2">
                    @if ($document->user !== null)
                        <a href="{{ route('admin.users.show', $document->user) }}" class="link break-words">{{ $document->user->name }}</a>
                        <x-email-address :address="$document->user->email" class="block text-xs text-muted" />
                    @endif
                </dd>

                <dt class="font-medium text-muted">Nom d’origine</dt>
                <dd class="break-words sm:col-span-2">{{ $document->original_name }}</dd>

                <dt class="font-medium text-muted">Format</dt>
                <dd class="sm:col-span-2">{{ __('documents.types.'.$document->type->value) }}</dd>

                <dt class="font-medium text-muted">Taille</dt>
                <dd class="tabular-nums sm:col-span-2">{{ $document->size_bytes !== null ? \App\Support\ByteSize::format($document->size_bytes) : 'Inconnue' }}</dd>

                <dt class="font-medium text-muted">Ajouté le</dt>
                <dd class="tabular-nums sm:col-span-2">
                    <time datetime="{{ $document->created_at?->toIso8601String() }}">{{ $document->created_at?->timezone($timezone)->format('d/m/Y à H:i') }}</time>
                </dd>

                @if ($document->description !== null)
                    <dt class="font-medium text-muted">Description</dt>
                    <dd class="whitespace-pre-line break-words sm:col-span-2">{{ $document->description }}</dd>
                @endif
            </dl>
        </x-card>

        <x-card aria-labelledby="admin-document-text-title">
            <div class="flex items-start justify-between gap-3">
                <h2 id="admin-document-text-title" class="text-lg font-semibold text-ink">Texte du document</h2>
                <x-extraction-status :status="$document->extraction_status" />
            </div>

            @if ($document->extraction_status === \App\Enums\ExtractionStatus::Failed)
                <x-alert type="error" class="mt-3">{{ ($document->extraction_failure ?? \App\Enums\ExtractionFailure::Unknown)->message() }}</x-alert>
            @elseif ($preview !== null)
                <p class="mt-3 text-sm tabular-nums text-muted">
                    {{ number_format($document->word_count ?? 0, 0, ',', "\u{00A0}") }} {{ ($document->word_count ?? 0) > 1 ? 'mots' : 'mot' }}
                </p>
                <h3 class="mt-4 text-sm font-medium text-ink-soft">Aperçu des premières lignes</h3>
                <div class="mt-2 max-h-80 overflow-y-auto whitespace-pre-line break-words rounded-md border border-line bg-surface-muted p-3 text-sm text-ink">{{ $preview['text'] }}@if ($preview['isTruncated'])<span class="text-muted"> …</span>@endif</div>
            @else
                <p class="mt-3 text-sm text-muted">{{ __('documents.extraction.in_progress') }}</p>
            @endif
        </x-card>

        @can('delete', $document)
            <x-card title="Supprimer le document" heading-id="admin-document-delete-title" tone="danger">
                <p class="mt-2 text-sm text-muted">Le fichier et tout ce qui a été tiré de son contenu seront supprimés définitivement. La suppression est inscrite au journal.</p>

                <x-confirm-modal id="admin-document-delete-confirmation" title="Supprimer ce document ?">
                    <x-slot:trigger>
                        <x-button variant="danger" x-on:click="show()" aria-haspopup="dialog" aria-controls="admin-document-delete-confirmation" class="mt-4 w-full sm:w-auto">
                            <x-icon name="trash" />
                            Supprimer ce document
                        </x-button>
                    </x-slot:trigger>

                    <p class="text-sm text-muted">Voulez-vous vraiment supprimer « {{ $document->title }} »@if ($document->user !== null), qui appartient à {{ $document->user->name }}@endif ? Cette action est définitive.</p>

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
