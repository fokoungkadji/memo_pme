<form wire:submit="save" class="mt-4 space-y-5" novalidate
      x-data="uploadProgress"
      x-on:livewire-upload-start="start()"
      x-on:livewire-upload-finish="finish()"
      x-on:livewire-upload-error="finish()"
      x-on:livewire-upload-cancel="finish()"
      x-on:livewire-upload-progress="update($event)">
    <x-field for="document_file" label="Fichier" error="file" :help="'TXT, PDF ou DOCX, '.$maxSizeMegabytes.' Mo au maximum.'">
        <input id="document_file" type="file" wire:model="file"
               accept=".txt,.pdf,.docx,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
               aria-describedby="document_file-help @error('file') document_file-error @enderror"
               @error('file') aria-invalid="true" @enderror
               class="mt-1 block w-full rounded-md text-xs text-ink-soft sm:text-sm file:mr-2 file:rounded-md file:border-0 file:bg-accent-soft file:px-2.5 file:py-2 file:text-xs file:font-medium sm:file:mr-3 sm:file:px-3 sm:file:text-sm file:text-accent hover:file:bg-hover">

        <div x-show="uploading" x-cloak class="mt-2" role="status">
            <progress max="100" x-bind:value="progress" class="h-2 w-full overflow-hidden rounded-full accent-accent" aria-label="Envoi du fichier"></progress>
            <p class="mt-1 text-xs text-muted">Envoi du fichier… <span x-text="progress"></span> %</p>
        </div>
    </x-field>

    <x-field for="document_title" label="Titre" error="title">
        <x-input type="text" wire:model="title" required maxlength="255" />
    </x-field>

    <x-field for="document_description" label="Description" error="description" optional>
        <x-input as="textarea" wire:model="description" rows="3" maxlength="{{ config('documents.description_max_length') }}" />
    </x-field>

    @if ($saved)
        <x-alert type="success">{{ __('documents.uploaded') }}</x-alert>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" wire:target="file,save" x-bind:disabled="uploading" class="w-full sm:w-auto">
        <x-icon name="arrow-up-tray" />
        <span wire:loading.remove wire:target="save">Ajouter le document</span>
        <span wire:loading wire:target="save">Ajout…</span>
    </x-button>
</form>
