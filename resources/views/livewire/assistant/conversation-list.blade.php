{{--
    Liste des conversations (tâche 21.4). Panneau à gauche du fil sur grand écran (lg), tiroir sur mobile.
    L'état du tiroir (`conversationsOpen`) est celui du contrôleur `chatPage` qui l'entoure : le bouton
    « Conversations » de l'en-tête et ce panneau le partagent. Alpine : `conversationList` (annonces, « Afficher
    plus »), `conversationRow` (renommage sur place par ligne), `conversationDeleteDialog` (une seule fenêtre).
    Aucun titre n'est écrit dans un attribut JavaScript : les titres sont du texte échappé par `{{ }}`, relu
    par le navigateur dans le DOM.
--}}
<div x-data="conversationList" data-keeps-escape
     data-renamed="{{ __('assistant.history.renamed') }}" data-deleted="{{ __('assistant.history.deleted') }}" data-more="{{ __('assistant.history.more_loaded') }}">
    {{-- Fond du tiroir (mobile) --}}
    <div x-show="conversationsOpen" x-cloak x-on:click="closeConversations()" class="fixed inset-0 z-30 bg-backdrop lg:hidden"></div>

    <nav id="conversation-list" aria-label="{{ __('assistant.history.list_label') }}"
         data-open="false" x-bind:data-open="conversationsOpenState"
         x-trap.noscroll.noautofocus.noreturn="conversationsOpen"
         x-on:keydown.escape="closeConversations()"
         class="invisible fixed inset-y-0 left-0 z-40 flex w-80 max-w-[85vw] -translate-x-full flex-col bg-surface p-4 shadow-xl motion-safe:transition-[translate,visibility] data-[open=true]:visible data-[open=true]:translate-x-0 lg:visible lg:sticky lg:top-6 lg:z-auto lg:max-h-[calc(100dvh-3rem)] lg:w-auto lg:max-w-none lg:translate-x-0 lg:rounded-card lg:border lg:border-line lg:bg-surface-muted lg:p-3 lg:shadow-none">

        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 id="conversation-list-title" tabindex="-1" x-ref="heading" class="text-sm font-semibold text-ink focus:outline-none">{{ __('assistant.history.title') }}</h2>

            <button type="button" x-ref="closeButton" x-on:click="closeConversations()"
                    aria-label="{{ __('assistant.history.close_list') }}"
                    class="grid size-11 shrink-0 place-items-center rounded-md text-muted transition-colors hover:bg-hover hover:text-ink lg:hidden">
                <x-icon name="x-mark" />
            </button>
        </div>

        <x-button :href="route('assistant')" x-ref="newLink" data-leave-link
                  :aria-current="$currentId === null ? 'page' : null" class="w-full">
            <x-icon name="plus-circle" size="size-4" />
            {{ __('assistant.history.new') }}
        </x-button>

        @if ($conversations->isEmpty())
            <div class="mt-4">
                <x-empty-state icon="chat-bubble-left-right" :title="__('assistant.history.empty_title')" :bordered="false" class="px-2 py-6">
                    {{ __('assistant.history.empty_text') }}
                </x-empty-state>
            </div>
        @else
            <ul class="-mx-1 mt-3 min-h-0 flex-1 space-y-0.5 overflow-y-auto px-1 py-1">
                @foreach ($conversations as $conversation)
                    @php
                        $isCurrent = $conversation->id === $currentId;
                        $hasTitle = filled($conversation->title);
                        $title = $hasTitle ? $conversation->title : __('assistant.history.untitled');
                    @endphp

                    <li wire:key="conversation-{{ $conversation->id }}" data-conversation-row data-id="{{ $conversation->id }}"
                        x-data="conversationRow" class="group relative">
                        <div x-show="!editing" class="relative">
                            <a x-ref="link" href="{{ route('assistant.conversation', $conversation) }}" data-leave-link
                               data-current="{{ $isCurrent ? 'true' : 'false' }}" @if ($isCurrent) aria-current="page" @endif
                               class="flex min-h-11 min-w-0 flex-col justify-center rounded-md py-1.5 pr-24 pl-3 transition-colors hover:bg-hover data-[current=true]:bg-accent-soft lg:min-h-10 lg:pr-3">
                                <span x-ref="title" @if (! $hasTitle) data-untitled="true" @endif class="truncate text-sm font-medium text-ink">{{ $title }}</span>
                                <span class="truncate text-xs text-muted">
                                    @if ($isCurrent)<span class="sr-only">{{ __('assistant.history.current') }}</span>@endif
                                    <span class="sr-only">{{ __('assistant.history.last_activity') }}</span>
                                    <time datetime="{{ $conversation->updated_at->toIso8601String() }}"
                                          title="{{ $conversation->updated_at->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}">{{ \App\Support\RelativeTime::label($conversation->updated_at) }}</time>
                                </span>
                            </a>

                            <div class="absolute top-1/2 right-1 flex -translate-y-1/2 items-center gap-0.5 lg:rounded-md lg:bg-hover lg:opacity-0 lg:transition-opacity lg:group-focus-within:opacity-100 lg:group-hover:opacity-100">
                                <button type="button" x-ref="renameButton" x-on:click="startRename()"
                                        aria-label="{{ __('assistant.history.rename') }} : {{ $title }}"
                                        class="grid size-11 place-items-center rounded-md text-muted transition-colors hover:bg-hover hover:text-ink lg:size-9">
                                    <x-icon name="pencil-square" size="size-4" />
                                </button>
                                <button type="button" x-ref="deleteButton" x-on:click="askDelete()"
                                        aria-label="{{ __('assistant.history.delete') }} : {{ $title }}"
                                        class="grid size-11 place-items-center rounded-md text-muted transition-colors hover:bg-hover hover:text-danger lg:size-9">
                                    <x-icon name="trash" size="size-4" />
                                </button>
                            </div>
                        </div>

                        <form x-show="editing" x-cloak x-on:submit.prevent="save()" class="space-y-2 rounded-md bg-surface p-2">
                            <label for="rename-{{ $conversation->id }}" class="sr-only">{{ __('assistant.history.rename_label') }}</label>
                            <input id="rename-{{ $conversation->id }}" type="text" x-ref="input" x-model="draft" maxlength="{{ $titleMaxCharacters }}"
                                   autocomplete="off" x-on:keydown.escape.stop="cancel()"
                                   x-bind:readonly="busy" x-bind:aria-invalid="invalidState"
                                   aria-describedby="rename-hint-{{ $conversation->id }}"
                                   class="form-control">
                            <p id="rename-hint-{{ $conversation->id }}" class="text-xs text-muted">{{ __('assistant.history.rename_hint') }}</p>
                            <p x-show="error !== ''" x-cloak x-text="error" role="alert" class="text-sm text-danger"></p>
                            <div class="flex gap-2">
                                <x-button type="submit" size="sm" x-bind:disabled="busy">{{ __('assistant.history.rename_save') }}</x-button>
                                <x-button variant="secondary" size="sm" x-on:click="cancel()">{{ __('assistant.history.delete_cancel') }}</x-button>
                            </div>
                        </form>
                    </li>
                @endforeach
            </ul>

            @if ($hasMore)
                <x-button variant="secondary" size="sm" class="mt-3 w-full" x-on:click="showMore()" x-bind:disabled="loadingMore"
                          wire:key="conversation-show-more">
                    {{ __('assistant.history.show_more') }}
                </x-button>
            @endif
        @endif
    </nav>

    {{-- Hors du panneau : un `position: fixed` dans un parent transformé serait rattaché à ce parent. --}}
    <x-confirm-modal id="delete-conversation-dialog" :title="__('assistant.history.delete_title')"
                     controller="conversationDeleteDialog"
                     x-on:conversation-delete-requested.window="request($event)">
        <x-slot:trigger></x-slot:trigger>

        <p class="text-sm font-medium break-words text-ink" x-text="conversationTitle"></p>
        <p class="mt-1 text-sm text-muted">{{ __('assistant.history.delete_text') }}</p>
        <p x-show="error !== ''" x-cloak x-text="error" role="alert" class="mt-3 text-sm text-danger"></p>

        <x-slot:actions>
            <x-button variant="secondary" x-on:click="cancel()" x-ref="cancelButton">{{ __('assistant.history.delete_cancel') }}</x-button>
            <x-button variant="danger" x-on:click="confirm()" x-bind:disabled="busy">{{ __('assistant.history.delete_confirm') }}</x-button>
        </x-slot:actions>
    </x-confirm-modal>

    <p class="sr-only" role="status" x-text="announcement"></p>
</div>
