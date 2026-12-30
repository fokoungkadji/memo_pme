@props(['progress'])

{{--
    Les trois étapes d'un document, d'un coup d'œil : Lecture du texte, Préparation de la recherche, Prêt pour l'assistant.
    Chaque étape a une icône ET un libellé d'état (Terminée, En cours, En attente, À venir, Échec, Non effectuée) : la
    couleur n'est jamais le seul signal. L'étape en cours ou en attente porte aria-current="step".
--}}
@php
    use App\Enums\DocumentStage;
    use App\Enums\StepState;

    $labels = ['extraction', 'indexing', 'ready'];
    $isWorking = $progress->stage === DocumentStage::Extracting || $progress->stage === DocumentStage::Indexing;
@endphp

<ol aria-label="{{ __('documents.progress.steps_label') }}" {{ $attributes->class(['grid grid-cols-1 gap-3 sm:grid-cols-3']) }}>
    @foreach ($progress->stage->steps($progress->isUsableByAssistant) as $position => $state)
        @php
            $isActive = $state === StepState::Current || $state === StepState::Waiting;
        @endphp
        <li @if ($isActive) aria-current="step" @endif
            @class(['flex min-w-0 items-start gap-3 rounded-lg border bg-surface p-3', 'border-line' => ! $isActive, 'border-accent' => $isActive])>
            @switch($state)
                @case(StepState::Done)
                    <x-icon name="check-circle" size="size-6" class="text-success" />
                    @break
                @case(StepState::Failed)
                    <x-icon name="x-circle" size="size-6" class="text-danger" />
                    @break
                @case(StepState::Waiting)
                    <x-icon name="clock" size="size-6" class="text-accent" />
                    @break
                @case(StepState::Current)
                    <x-icon :name="$isWorking ? 'arrow-path' : 'clock'" size="size-6" @class(['text-accent', 'motion-safe:animate-spin' => $isWorking]) />
                    @break
                @default
                    <span aria-hidden="true" class="flex size-6 shrink-0 items-center justify-center rounded-full border border-line-strong text-xs font-medium text-muted">{{ $position + 1 }}</span>
            @endswitch

            <div class="min-w-0">
                <p class="break-words text-sm font-medium text-ink">{{ __('documents.progress.steps.'.$labels[$position]) }}</p>
                <p @class([
                    'mt-0.5 text-xs',
                    'text-success' => $state === StepState::Done,
                    'text-accent' => $isActive,
                    'text-muted' => $state === StepState::Upcoming || $state === StepState::Skipped,
                    'font-medium text-danger' => $state === StepState::Failed,
                ])>{{ $state->label() }}</p>
            </div>
        </li>
    @endforeach
</ol>
