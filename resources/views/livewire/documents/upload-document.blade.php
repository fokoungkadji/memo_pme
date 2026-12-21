<form wire:submit="save" class="mt-4 space-y-5" novalidate
      x-data="uploadProgress"
      x-on:livewire-upload-start="start()"
      x-on:livewire-upload-finish="finish()"
      x-on:livewire-upload-error="finish()"
      x-on:livewire-upload-cancel="finish()"
      x-on:livewire-upload-progress="update($event)">
    <div>
        <label for="document_file" class="block text-sm font-medium">Fichier</label>
        <input id="document_file" type="file" wire:model="file"
               accept=".txt,.pdf,.docx,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
               aria-describedby="document_file-help @error('file') document_file-error @enderror"
               @error('file') aria-invalid="true" @enderror
               class="mt-1 block w-full text-sm text-slate-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-indigo-700 hover:file:bg-indigo-100">
        <p id="document_file-help" class="mt-1 text-xs text-slate-500">TXT, PDF ou DOCX, {{ $maxSizeMegabytes }} Mo au maximum.</p>

        <div x-show="uploading" x-cloak class="mt-2" role="status">
            <progress max="100" x-bind:value="progress" class="h-2 w-full overflow-hidden rounded-full" aria-label="Envoi du fichier"></progress>
            <p class="mt-1 text-xs text-slate-600">Envoi du fichier… <span x-text="progress"></span> %</p>
        </div>

        @error('file')
            <p id="document_file-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="document_title" class="block text-sm font-medium">Titre</label>
        <input id="document_title" type="text" wire:model="title" required maxlength="255"
               @error('title') aria-invalid="true" aria-describedby="document_title-error" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        @error('title')
            <p id="document_title-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="document_description" class="block text-sm font-medium">Description <span class="font-normal text-slate-500">(facultative)</span></label>
        <textarea id="document_description" wire:model="description" rows="3" maxlength="{{ config('documents.description_max_length') }}"
                  @error('description') aria-invalid="true" aria-describedby="document_description-error" @enderror
                  class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30"></textarea>
        @error('description')
            <p id="document_description-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    @if ($saved)
        <p role="status" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ __('documents.uploaded') }}</p>
    @endif

    <button type="submit" wire:loading.attr="disabled" wire:target="file,save" x-bind:disabled="uploading"
            class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
        <span wire:loading.remove wire:target="save">Ajouter le document</span>
        <span wire:loading wire:target="save">Ajout…</span>
    </button>
</form>
