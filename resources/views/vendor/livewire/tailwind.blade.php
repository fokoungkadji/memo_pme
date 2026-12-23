{{--
    Pagination Livewire, publiée puis adaptée à l'application : textes en français
    (lang/fr/pagination.php), couleurs du thème clair, aucun `{!! !!}` et aucune
    expression Alpine complexe (Alpine CSP) : le retour en haut de la liste passe par
    le composant `paginationLinks` de resources/js/app.js.
--}}
@php
    $pageName = $paginator->getPageName();
    $buttonClass = 'inline-flex min-h-11 min-w-11 lg:min-h-10 lg:min-w-10 items-center justify-center rounded-md border border-line-strong bg-surface px-3 py-2 text-sm font-medium text-ink hover:bg-hover';
    $disabledClass = 'inline-flex min-h-11 min-w-11 lg:min-h-10 lg:min-w-10 cursor-default items-center justify-center rounded-md border border-line bg-surface-muted px-3 py-2 text-sm font-medium text-muted opacity-70';
    $currentClass = 'inline-flex min-h-11 min-w-11 lg:min-h-10 lg:min-w-10 cursor-default items-center justify-center rounded-md border border-accent bg-accent px-3 py-2 text-sm font-semibold text-on-accent';
@endphp

<div>
    @if ($paginator->hasPages())
        <nav aria-label="{{ __('pagination.navigation') }}" x-data="paginationLinks" class="mt-4">
            {{-- Petits écrans : précédent, position, suivant. --}}
            <div class="flex items-center justify-between gap-3 sm:hidden">
                @if ($paginator->onFirstPage())
                    <span class="{{ $disabledClass }}" aria-disabled="true">{{ __('pagination.previous') }}</span>
                @else
                    <button type="button" wire:click="previousPage('{{ $pageName }}')" x-on:click="scrollUp" wire:loading.attr="disabled" class="{{ $buttonClass }}">
                        {{ __('pagination.previous') }}
                    </button>
                @endif

                <p class="text-sm text-muted">
                    {{ __('pagination.position', ['page' => $paginator->currentPage(), 'last' => $paginator->lastPage()]) }}
                </p>

                @if ($paginator->hasMorePages())
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" x-on:click="scrollUp" wire:loading.attr="disabled" class="{{ $buttonClass }}">
                        {{ __('pagination.next') }}
                    </button>
                @else
                    <span class="{{ $disabledClass }}" aria-disabled="true">{{ __('pagination.next') }}</span>
                @endif
            </div>

            {{-- Écrans moyens et grands : résumé et numéros de page. --}}
            <div class="hidden sm:flex sm:items-center sm:justify-between sm:gap-4">
                <p class="text-sm text-muted">
                    {{ __('pagination.summary', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem(), 'total' => \App\Support\NumberFormat::integer($paginator->total())]) }}
                </p>

                <ul class="flex flex-wrap items-center gap-1">
                    <li>
                        @if ($paginator->onFirstPage())
                            <span class="{{ $disabledClass }}" aria-disabled="true" aria-label="{{ __('pagination.previous_page') }}">
                                <span aria-hidden="true">‹</span>
                            </span>
                        @else
                            <button type="button" wire:click="previousPage('{{ $pageName }}')" x-on:click="scrollUp" class="{{ $buttonClass }}" aria-label="{{ __('pagination.previous_page') }}">
                                <span aria-hidden="true">‹</span>
                            </button>
                        @endif
                    </li>

                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <li><span class="px-2 text-sm text-muted" aria-hidden="true">{{ $element }}</span></li>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                <li wire:key="paginator-{{ $pageName }}-page{{ $page }}">
                                    @if ($page == $paginator->currentPage())
                                        <span class="{{ $currentClass }}" aria-current="page" aria-label="{{ __('pagination.current_page', ['page' => $page]) }}">{{ $page }}</span>
                                    @else
                                        <button type="button" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" x-on:click="scrollUp" class="{{ $buttonClass }}" aria-label="{{ __('pagination.go_to_page', ['page' => $page]) }}">
                                            {{ $page }}
                                        </button>
                                    @endif
                                </li>
                            @endforeach
                        @endif
                    @endforeach

                    <li>
                        @if ($paginator->hasMorePages())
                            <button type="button" wire:click="nextPage('{{ $pageName }}')" x-on:click="scrollUp" class="{{ $buttonClass }}" aria-label="{{ __('pagination.next_page') }}">
                                <span aria-hidden="true">›</span>
                            </button>
                        @else
                            <span class="{{ $disabledClass }}" aria-disabled="true" aria-label="{{ __('pagination.next_page') }}">
                                <span aria-hidden="true">›</span>
                            </span>
                        @endif
                    </li>
                </ul>
            </div>
        </nav>
    @endif
</div>
