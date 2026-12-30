@php
    use App\Enums\MessageStatus;
    use App\Enums\NoSourcesReason;

    $isBlocked = $blockingReason !== null;
    $blockedCopy = $isBlocked ? __('assistant.chat.blocked.'.$blockingReason->value) : null;
    $isPreparing = $blockingReason === NoSourcesReason::DocumentsPreparing;
@endphp

{{--
    Page du chat (tâche 21.1). Un seul contrôleur Alpine (`chatPage`, resources/js/app.js) pour le défilement,
    la saisie (Entrée, Maj+Entrée, hauteur, compteur) et le verrou d'envoi. Le serveur reste l'autorité :
    validation, limites et droits sont ceux de `AskQuestion`. Les textes passent par des attributs data-*.
--}}
<div x-data="chatPage"
     data-max-characters="{{ $maxCharacters }}"
     data-has-messages="{{ $messages->isNotEmpty() ? 'true' : 'false' }}"
     data-near-limit-message="{{ __('assistant.chat.near_limit') }}"
     data-over-limit-message="{{ __('assistant.chat.over_limit') }}"
     data-stop-url="{{ route('assistant.stop') }}"
     data-csrf="{{ csrf_token() }}"
     data-older-one="{{ __('assistant.history.older_loaded_one') }}"
     data-older-many="{{ __('assistant.history.older_loaded_many') }}"
     x-on:keydown.escape="onEscape($event)"
     x-on:click="interceptLeave($event)"
     x-on:resize.window="closeConversationsOnDesktop()"
     x-on:conversation-opened.window="openConversation($event)"
     x-on:scroll.window.passive="updateFollowing()"
     @if ($isPreparing) wire:poll.5s @endif
     class="flex min-h-[calc(100dvh-8rem)] flex-col lg:min-h-[calc(100dvh-9rem)]">
    <x-page-header :title="__('assistant.chat.assistant')" :description="__('assistant.chat.description')">
        {{-- Mobile : la liste est un tiroir, ouvert par ce bouton ; sur grand écran elle est à gauche du fil. --}}
        <x-slot:actions>
            <div class="flex flex-wrap gap-3 lg:hidden">
                <x-button variant="secondary" size="sm" aria-controls="conversation-list"
                          aria-expanded="false" x-bind:aria-expanded="conversationsOpen" data-conversations-button
                          x-on:click="openConversations()">
                    <x-icon name="bars-3" size="size-4" />
                    {{ __('assistant.history.open_list') }}
                </x-button>
                <x-button variant="secondary" size="sm" :href="route('assistant')" data-leave-link>
                    <x-icon name="plus-circle" size="size-4" />
                    {{ __('assistant.chat.new_conversation') }}
                </x-button>
            </div>
        </x-slot:actions>
    </x-page-header>

    <div class="mt-6 flex flex-1 flex-col lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:gap-8">
        <livewire:assistant.conversation-list :current-id="$conversationId" />

        <div class="flex min-w-0 flex-1 flex-col">
            <a href="#question"
               class="link fixed top-3 left-3 z-[60] inline-flex min-h-11 -translate-y-[200%] items-center rounded-md border border-line bg-surface px-4 py-2 text-sm font-medium text-accent shadow-md focus:translate-y-0 motion-safe:transition-[translate]" x-on:click="focusInput($event)">{{ __('assistant.chat.skip_to_input') }}</a>
            <section class="flex w-full max-w-3xl flex-1 flex-col" aria-labelledby="conversation-title">
                <h2 id="conversation-title" class="sr-only">{{ __('assistant.chat.conversation') }}</h2>

                {{-- États vides : aucun document, documents en préparation ou en échec, première question. --}}
                @if ($messages->isEmpty())
                    @if ($isBlocked)
                        <div class="my-auto py-10">
                            <x-empty-state :icon="$isPreparing ? 'clock' : 'document-text'" :title="$blockedCopy['title']">
                                {{ $blockingReason->message() }}
                                <x-slot:actions>
                                    <x-button :href="route('documents.index')" variant="{{ $isPreparing || $blockingReason === NoSourcesReason::DocumentsUnusable ? 'secondary' : 'primary' }}">
                                        {{ $blockedCopy['action'] }}
                                    </x-button>
                                </x-slot:actions>
                            </x-empty-state>
                        </div>
                    @else
                        <div class="my-auto py-10" x-show="!sending">
                            <x-empty-state icon="chat-bubble-left-right" :title="__('assistant.chat.first_question.title')" :bordered="false">
                                {{ __('assistant.chat.first_question.text') }}
                            </x-empty-state>

                            <ul class="mx-auto mt-2 grid max-w-xl grid-cols-1 gap-2" aria-label="{{ __('assistant.chat.first_question.examples_label') }}">
                                @foreach ($examples as $example)
                                    <li wire:key="example-{{ $loop->index }}">
                                        <button type="button" data-question="{{ $example }}" x-on:click="useExample($event)"
                                                class="min-h-11 w-full rounded-card border border-line-strong bg-surface px-4 py-2.5 text-left text-sm text-ink transition-colors hover:bg-hover lg:min-h-10">
                                            {{ $example }}
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endif

                {{--
                    Le fil. Ce n'est PAS une région `aria-live` : les sources (extraits entiers) sont dans les messages et
                    ne doivent jamais être lues d'office. La réponse et « N sources citées » sont annoncées par la région
                    `announce` (plus bas) ; un message d'un fil rechargé se lit en le parcourant.
                --}}
                <ol x-ref="log" aria-label="{{ __('assistant.chat.conversation') }}"
                    class="flex flex-col gap-6 py-6">
                    @if ($hasOlderMessages)
                        <li wire:key="older-messages" class="text-center">
                        @if ($canLoadOlder)
                            <x-button variant="secondary" size="sm" data-load-older x-on:click="loadOlder()" x-bind:aria-disabled="olderLoading || sending">
                                <x-icon name="arrow-up" size="size-4" />
                                {{ __('assistant.history.older') }}
                            </x-button>
                        @else
                            <span class="text-xs text-muted">{{ __('assistant.history.older_capped', ['count' => $shownCount]) }}</span>
                        @endif
                    </li>
                    @endif

                    @foreach ($messages as $message)
                        @if ($message->role === \App\Enums\MessageRole::User)
                            <li wire:key="message-{{ $message->id }}" data-message-item="{{ $message->id }}" tabindex="-1" data-role="user" class="flex flex-col items-end gap-1 focus:outline-none">
                                <span class="text-xs font-medium text-muted">{{ __('assistant.chat.you') }}</span>
                                <div class="max-w-[85%] rounded-card rounded-br-sm bg-accent px-4 py-3 text-base leading-relaxed whitespace-pre-line text-on-accent wrap-anywhere">{{ $message->content }}</div>
                            </li>
                        @else
                            <li wire:key="message-{{ $message->id }}" data-message-item="{{ $message->id }}" tabindex="-1" data-role="assistant" class="flex flex-col items-start gap-1 focus:outline-none">
                                <span class="text-xs font-medium text-muted">{{ __('assistant.chat.assistant') }}</span>
                                <div class="w-full min-w-0 space-y-3 rounded-card rounded-bl-sm border border-line bg-surface-muted px-4 py-3 text-base leading-relaxed text-ink sm:w-auto sm:max-w-[85%]">
                                    @if (filled($message->content))
                                        <x-answer-text :segments="$answerSegments[$message->id]" :message-id="$message->id" />
                                    @endif

                                    @if ($message->status === MessageStatus::Failed)
                                        <x-alert type="error" role="note">{{ $message->error_message ?? __('assistant.errors.unexpected') }}</x-alert>
                                    @elseif ($message->status === MessageStatus::Interrupted)
                                        <x-alert type="warning" role="note">{{ __('assistant.chat.interrupted') }} {{ $message->error_message }}</x-alert>
                                    @elseif ($message->status === MessageStatus::Stopped)
                                        <p class="text-sm text-muted">{{ __('assistant.chat.stopped') }}</p>
                                    @endif

                                    @if ($message->requestWasRefunded())
                                        <p class="text-sm text-muted">{{ $message->refundNotice() }}</p>
                                    @endif

                                    @isset($sources[$message->id])
                                        <x-message-sources :set="$sources[$message->id]" :message-id="$message->id" />
                                    @endisset

                                    @if ($message->id === $retryableMessageId)
                                        <x-button variant="secondary" size="sm" x-on:click="retry($event)" x-bind:disabled="sending" data-message-id="{{ $message->id }}">
                                            <x-icon name="arrow-path" size="size-4" />
                                            {{ __('assistant.chat.retry') }}
                                        </x-button>
                                    @endif
                                </div>
                            </li>
                        @endif
                    @endforeach

                    {{-- Pendant l'envoi : la question tout de suite, puis l'attente de la réponse (remplacées par le vrai fil). --}}
                </ol>

                {{--
                    Réponse en direct (tâche 21.2), HORS du fil : le texte arrive mot par mot
                    (`wire:stream`) et ne doit pas être lu un mot à la fois par les lecteurs d'écran. Ils reçoivent
                    « Réponse en cours » puis chaque changement d'étape par la région `announce` ; la réponse
                    entière est annoncée une fois, quand le fil la reçoit à la fin.
                    `progress` (étapes, remplacé à chaque envoi) et `answer` (texte, ajouté) sont remplis par le
                    serveur ; `data-placeholder` s'affiche tant que `progress` est vide (voir app.css).
                --}}
                <ol x-ref="live" aria-live="off" x-show="sending" x-cloak class="flex flex-col gap-6 pb-6">
                    <li x-show="pendingQuestion !== ''" class="flex flex-col items-end gap-1">
                        <span class="text-xs font-medium text-muted">{{ __('assistant.chat.you') }}</span>
                        <div class="max-w-[85%] rounded-card rounded-br-sm bg-accent px-4 py-3 text-base leading-relaxed whitespace-pre-line text-on-accent wrap-anywhere" x-text="pendingQuestion"></div>
                    </li>
                    <li class="flex flex-col items-start gap-1">
                        <span class="text-xs font-medium text-muted">{{ __('assistant.chat.assistant') }}</span>
                        <div class="max-w-[85%] min-w-0 space-y-3 rounded-card rounded-bl-sm border border-line bg-surface-muted px-4 py-3 text-base leading-relaxed text-ink">
                            <div wire:stream.replace="progress" x-ref="progress" data-live-progress data-placeholder="{{ __('assistant.chat.thinking') }}" aria-hidden="true"></div>
                            <p wire:stream="answer" x-ref="answer" class="whitespace-pre-line empty:hidden wrap-anywhere"></p>
                        </div>
                    </li>
                </ol>
                <div wire:stream.replace="announce" role="status" class="sr-only"></div>
        <p role="status" class="sr-only" x-text="olderStatus"></p>
            </section>

            {{-- Zone de saisie : collée au bas de la fenêtre pendant que le fil défile. --}}
            <div class="sticky bottom-0 z-10 -mx-4 mt-auto bg-canvas px-4 pt-3 pb-4 sm:-mx-6 sm:px-6 lg:mx-0 lg:bg-surface lg:px-0">
                <div class="w-full max-w-3xl">
                    @if ($isBlocked && $messages->isNotEmpty())
                        <x-alert type="info" class="mb-3">
                            {{ $blockingReason->message() }}
                            <a href="{{ route('documents.index') }}" class="link">{{ $blockedCopy['action'] }}</a>
                        </x-alert>
                    @endif

                    <div class="mb-2 flex justify-center">
                        <button type="button" x-show="!following" x-cloak x-on:click="jumpToLatest()"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-line-strong bg-surface px-4 py-1.5 text-sm font-medium text-ink shadow-md transition-colors hover:bg-hover lg:min-h-9">
                            <x-icon name="arrow-down" size="size-4" />
                            {{ __('assistant.chat.jump_to_latest') }}
                        </button>
                    </div>

                    @if ($isBlocked)
                        <div class="flex items-end gap-2">
                            <label for="question" class="sr-only">{{ __('assistant.chat.question_label') }}</label>
                            <textarea id="question" rows="1" disabled placeholder="{{ __('assistant.chat.blocked.placeholder') }}"
                                      aria-describedby="question-hint" class="form-control min-w-0 flex-1 resize-none"></textarea>
                            <x-button type="button" disabled>
                                <x-icon name="paper-airplane" size="size-4" />
                                <span class="sr-only sm:not-sr-only">{{ __('assistant.chat.send') }}</span>
                            </x-button>
                        </div>
                        <p id="question-hint" class="mt-2 text-xs text-muted">{{ __('assistant.chat.blocked.composer') }}</p>
                    @else
                        <form x-on:submit.prevent="submit()" novalidate>
                            <label for="question" class="sr-only">{{ __('assistant.chat.question_label') }}</label>

                            <div class="flex items-end gap-2">
                                <div class="chat-input min-w-0 flex-1" data-replicated-value="{{ $question }}" x-bind:data-replicated-value="mirror">
                                    <textarea id="question" name="question" rows="1" wire:model="question" x-ref="input" x-bind:readonly="sending"
                                              x-on:input="onInput()" x-on:keydown.enter="onEnter($event)"
                                              placeholder="{{ __('assistant.chat.placeholder') }}" autocomplete="off"
                                              aria-describedby="question-hint @error('question') question-error @enderror"
                                              @error('question') aria-invalid="true" x-bind:aria-invalid="invalidState" @enderror
                                              class="form-control resize-none"></textarea>
                                </div>

                                {{-- Pendant la réponse, « Arrêter » prend la place de « Envoyer » (même emplacement, clavier : Tab puis Entrée, ou Échap). --}}
                                <x-button type="submit" x-show="!sending" x-bind:disabled="blocked">
                                    <x-icon name="paper-airplane" size="size-4" />
                                    <span class="sr-only sm:not-sr-only">{{ __('assistant.chat.send') }}</span>
                                </x-button>
                                <x-button variant="secondary" x-show="sending" x-cloak x-on:click="stop()" x-bind:disabled="stopping">
                                    <x-icon name="x-mark" size="size-4" />
                                    <span class="sr-only sm:not-sr-only">
                                        <span x-show="!stopping">{{ __('assistant.chat.stop') }}</span>
                                        <span x-show="stopping" x-cloak>{{ __('assistant.chat.stopping') }}</span>
                                    </span>
                                </x-button>
                            </div>

                            <div class="mt-2 flex items-start justify-between gap-3 text-xs text-muted">
                                <p id="question-hint" class="chat-hint hidden sm:block pointer-coarse:block">
                                    <span x-show="!sending"><span class="pointer-coarse:hidden">{{ __('assistant.chat.hint') }}</span><span class="hidden pointer-coarse:inline">{{ __('assistant.chat.hint_touch') }}</span></span>
                                    <span x-show="sending" x-cloak class="pointer-coarse:hidden">{{ __('assistant.chat.stop_hint') }}</span>
                                </p>
                                <p x-show="showCounter" x-cloak class="ml-auto tabular-nums">
                                    <span x-show="!overLimit" x-text="counterText"></span>
                                    <span x-show="overLimit" class="font-medium text-danger" x-text="counterText"></span>
                                </p>
                                <p class="sr-only" role="status" x-text="limitStatus"></p>
                            </div>

                            @error('question')
                                <p id="question-error" role="alert" x-show="errorVisible" class="mt-2 flex items-start gap-1.5 text-sm text-danger">
                                    <x-icon name="exclamation-circle" size="size-4 mt-0.5" />
                                    <span>{{ $message }}@if ($needsCredits) <a href="{{ route('credits.index') }}" class="link">{{ __('assistant.chat.buy_requests') }}</a>@endif</span>
                                </p>
                            @enderror
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Pendant une réponse, quitter la conversation demande confirmation (tâche 21.4). --}}
    <x-confirm-modal id="leave-conversation-dialog" :title="__('assistant.history.leave_title')" controller="leaveDialog"
                     x-on:leave-requested.window="show()">
        <x-slot:trigger></x-slot:trigger>

        <p class="text-sm text-muted">{{ __('assistant.history.leave_text') }}</p>

        <x-slot:actions>
            <x-button variant="secondary" x-on:click="cancel()">{{ __('assistant.history.leave_cancel') }}</x-button>
            <x-button x-on:click="leave()" x-bind:disabled="leaving">{{ __('assistant.history.leave_confirm') }}</x-button>
        </x-slot:actions>
    </x-confirm-modal>
</div>
