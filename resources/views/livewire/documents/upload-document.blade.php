<form wire:submit="save" class="mt-4 space-y-5" novalidate
      x-data="uploadProgress"
      x-on:submit="watchSubmit"
      x-on:livewire-upload-start="start()"
      x-on:livewire-upload-finish="finish()"
      x-on:livewire-upload-error="finish()"
      x-on:livewire-upload-cancel="finish()"
      x-on:livewire-upload-progress="update($event)">
    <x-field for="document_file" label="Fichier" error="file" :help="'PDF, DOCX ou TXT, '.$maxSizeMegabytes.' Mo au maximum. Les PDF scannés ne sont pas lus.'">
        <x-file-input wire:model="file"
                      accept=".txt,.pdf,.docx,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" />

        <div x-show="uploading" x-cloak class="mt-2" role="status">
            <progress max="100" x-bind:value="progress" class="h-2 w-full overflow-hidden rounded-full accent-accent" aria-label="Envoi du fichier"></progress>
            <p class="mt-1 text-xs text-muted">Envoi du fichier… <span x-text="progress"></span> %</p>
        </div>
    </x-field>

    <x-field for="document_title" label="Titre" error="title">
        <x-input type="text" wire:model="title" required maxlength="255" />
    </x-field>

    <x-field for="document_description" label="Description" error="description" optional>
        <x-input as="textarea" wire:model="description" rows="3" maxlength="{{ config('documents.description_max_length') }}" />
    </x-field>

    @if ($saved)
        <x-focus-notice><x-alert type="success">{{ __('documents.uploaded') }}</x-alert></x-focus-notice>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" wire:target="file,save" x-bind:disabled="uploading" class="w-full sm:w-auto">
        <x-icon name="arrow-up-tray" />
        <span wire:loading.remove wire:target="save">Ajouter le document</span>
        <span wire:loading wire:target="save">Ajout…</span>
    </x-button>
</form>
