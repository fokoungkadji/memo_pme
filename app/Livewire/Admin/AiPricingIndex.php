<?php

namespace App\Livewire\Admin;

use App\Enums\ActivityAction;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Services\ActivityLogger;
use App\Services\AiPriceList;
use App\Support\MicroEuros;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Grille tarifaire de l'IA (docs/ai.md § 26) : les prix en vigueur, leur historique, et le formulaire qui
 * ajoute une ligne. Une ligne ne se modifie jamais (`AiPricing` l'interdit) : changer un prix en
 * ajoute une, avec une date d'effet qui n'est jamais dans le passé, pour que la grille ne dise pas
 * qu'un prix s'appliquait déjà quand des coûts ont été calculés avec l'ancien.
 *
 * Aucune question ni réponse n'est lue ici : seulement des noms de modèles et des montants.
 */
#[Layout('components.layouts.app')]
#[Title('Tarifs de l’IA')]
class AiPricingIndex extends Component
{
    use AuthorizesAdmin;
    use StaysWithinLastPage;
    use WithPagination;

    public const PER_PAGE = 20;

    public const MODEL_MAX_LENGTH = 255;

    /** Prix maximal accepté : 1 000 € le million de tokens, en micro-euros. */
    public const MAX_PRICE_MICROS = 1_000_000_000;

    /** Écart toléré entre l'heure préremplie du formulaire et celle de l'envoi, en minutes. */
    public const PAST_TOLERANCE_MINUTES = 5;

    /** Question type de l'aperçu : tokens lus et tokens écrits (mesures : docs/ai.md § 22). */
    public const SAMPLE_INPUT_TOKENS = 1150;

    public const SAMPLE_OUTPUT_TOKENS = 45;

    private const DATE_FORMAT = 'Y-m-d\TH:i';

    private const MODEL_PATTERN = '/^[a-z0-9][a-z0-9._:\/-]*$/';

    private const SUGGESTIONS_LIMIT = 50;

    public string $model = '';

    public string $inputPrice = '';

    public string $outputPrice = '';

    public string $effectiveFrom = '';

    /** Message affiché sous le formulaire après un chargement ou un enregistrement. */
    #[Locked]
    public string $notice = '';

    /** Change à chaque message : l'encadré est recréé et reprend le focus. */
    #[Locked]
    public int $noticeCount = 0;

    public function mount(): void
    {
        $this->effectiveFrom = $this->nowForForm();
    }

    /**
     * Un modèle déjà dans la grille, tapé dans un formulaire dont les prix sont vides : ses prix en
     * vigueur sont proposés. Ce qui a été tapé n'est jamais écrasé.
     */
    public function updatedModel(): void
    {
        if ($this->inputPrice !== '' || $this->outputPrice !== '') {
            return;
        }

        $price = app(AiPriceList::class)->priceFor($this->model, now());

        if ($price !== null) {
            $this->fillPrices($price);
        }
    }

    /**
     * « Modifier » une ligne en vigueur : son modèle et ses prix dans le formulaire, à date d'effet « maintenant ».
     */
    public function edit(int $pricingId): void
    {
        $pricing = AiPricing::query()->findOrFail($pricingId);

        $this->resetValidation();
        $this->model = $pricing->model;
        $this->fillPrices($pricing);
        $this->effectiveFrom = $this->nowForForm();
        $this->say(__('admin.ai_pricing.loaded', ['model' => $pricing->model]));
    }

    /**
     * Bouton de l'alerte « modèle sans prix » : le modèle configuré dans le formulaire, prix vides.
     */
    public function defineMissingPrice(): void
    {
        $model = $this->configuredModel();

        if ($model === null) {
            return;
        }

        $this->resetValidation();
        $this->model = $model;
        $this->inputPrice = '';
        $this->outputPrice = '';
        $this->effectiveFrom = $this->nowForForm();
        $this->say(__('admin.ai_pricing.missing_loaded', ['model' => $model]));
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $this->limitAdminAction();
        $this->notice = '';
        $this->model = AiPricing::normalizeModel($this->model);

        $this->validate($this->rules(), $this->messages(), $this->attributes());

        $input = (int) MicroEuros::parse($this->inputPrice);
        $output = (int) MicroEuros::parse($this->outputPrice);
        $effective = $this->effectiveInstant();

        $inForce = app(AiPriceList::class)->priceFor($this->model, $effective);

        if ($inForce !== null && $inForce->input_price_micros === $input && $inForce->output_price_micros === $output) {
            $this->addError('inputPrice', __('admin.ai_pricing.errors.unchanged'));

            return;
        }

        $pricing = new AiPricing;
        $pricing->forceFill([
            'model' => $this->model,
            'input_price_micros' => $input,
            'output_price_micros' => $output,
            'currency' => 'EUR',
            'effective_from' => $effective,
        ])->save();

        $activityLogger->record(ActivityAction::AdminAiPriceAdded, $this->admin(), $pricing);

        $this->say(__('admin.ai_pricing.saved', [
            'model' => $pricing->model,
            'input' => MicroEuros::format($input),
            'output' => MicroEuros::format($output),
            'date' => $effective->timezone((string) config('app.display_timezone'))->format('d/m/Y à H:i'),
        ]));
        $this->reset(['model', 'inputPrice', 'outputPrice']);
        $this->effectiveFrom = $this->nowForForm();
        $this->resetPage();
    }

    public function render(): View
    {
        $now = now();
        $current = $this->currentPrices();
        $history = AiPricing::query()->orderByDesc('effective_from')->orderByDesc('id')->paginate(self::PER_PAGE);
        $history = $this->withinLastPage($history, fn () => AiPricing::query()->orderByDesc('effective_from')->orderByDesc('id')->paginate(self::PER_PAGE));

        return view('livewire.admin.ai-pricing-index', [
            'current' => $current,
            'currentIds' => $current->pluck('id')->all(),
            'history' => $history,
            'now' => $now,
            'missingPriceModel' => $this->modelWithoutPrice(),
            'suggestions' => $this->modelSuggestions(),
            'previewCost' => $this->previewCost(),
            'sampleInputTokens' => self::SAMPLE_INPUT_TOKENS,
            'sampleOutputTokens' => self::SAMPLE_OUTPUT_TOKENS,
            'embeddingModel' => $this->embeddingModel(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'model' => ['required', 'string', 'max:'.self::MODEL_MAX_LENGTH, 'regex:'.self::MODEL_PATTERN, $this->refuseEmbeddingModel(...)],
            'inputPrice' => ['required', $this->checkPrice(...)],
            'outputPrice' => ['required', $this->checkPrice(...)],
            'effectiveFrom' => ['nullable', $this->checkEffectiveDate(...)],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'model.required' => __('admin.ai_pricing.errors.model_required'),
            'model.max' => __('admin.ai_pricing.errors.model_max'),
            'model.regex' => __('admin.ai_pricing.errors.model_format'),
            'inputPrice.required' => __('admin.ai_pricing.errors.price_required'),
            'outputPrice.required' => __('admin.ai_pricing.errors.price_required'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'model' => __('validation.attributes.model'),
            'inputPrice' => __('validation.attributes.inputPrice'),
            'outputPrice' => __('validation.attributes.outputPrice'),
            'effectiveFrom' => __('validation.attributes.effectiveFrom'),
        ];
    }

    /**
     * Les embeddings ne sont pas comptés (docs/ai.md § 26) : un prix pour leur modèle ne servirait jamais.
     *
     * @param  Closure(string): mixed  $fail
     */
    private function refuseEmbeddingModel(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $value === $this->embeddingModel()) {
            $fail(__('admin.ai_pricing.errors.embedding_model'));
        }
    }

    /**
     * @param  Closure(string): mixed  $fail
     */
    private function checkPrice(string $attribute, mixed $value, Closure $fail): void
    {
        $micros = is_string($value) ? MicroEuros::parse($value) : null;
        $name = __('validation.attributes.'.$attribute);

        if ($micros === null) {
            $fail(__('admin.ai_pricing.errors.price_format', ['attribute' => $name]));
        } elseif ($micros === 0) {
            $fail(__('admin.ai_pricing.errors.price_zero', ['attribute' => $name]));
        } elseif ($micros > self::MAX_PRICE_MICROS) {
            $fail(__('admin.ai_pricing.errors.price_max', ['attribute' => $name]));
        }
    }

    /**
     * Date d'effet : vide (tout de suite), maintenant ou dans l'année qui vient ; jamais dans le passé.
     *
     * @param  Closure(string): mixed  $fail
     */
    private function checkEffectiveDate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $date = $this->parseFormDate($value);

        if ($date === null) {
            $fail(__('admin.ai_pricing.errors.date_invalid'));
        } elseif ($date < now()->subMinutes(self::PAST_TOLERANCE_MINUTES)) {
            $fail(__('admin.ai_pricing.errors.date_past'));
        } elseif ($date > now()->addYear()) {
            $fail(__('admin.ai_pricing.errors.date_far'));
        }
    }

    /**
     * La date d'effet enregistrée : celle du formulaire, sans jamais être antérieure à l'instant de l'envoi
     * (un champ prérempli depuis quelques minutes devient « maintenant »).
     */
    private function effectiveInstant(): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $date = trim($this->effectiveFrom) === '' ? null : $this->parseFormDate($this->effectiveFrom);

        return $date === null || $date < $now ? $now : $date;
    }

    /**
     * Saisie « 2027-01-15T10:00 » (heure d'affichage) en instant, ou null si elle n'existe pas
     * (« 31 février », heure sautée par le passage à l'heure d'été).
     */
    private function parseFormDate(string $value): ?CarbonImmutable
    {
        $timezone = (string) config('app.display_timezone');

        try {
            $date = CarbonImmutable::createFromFormat('!'.self::DATE_FORMAT, trim($value), $timezone);
        } catch (InvalidFormatException) {
            return null;
        }

        if ($date->format(self::DATE_FORMAT) !== trim($value)) {
            return null;
        }

        // Le fuseau de l'application : la base range l'heure telle que l'objet l'écrit.
        return $date->setTimezone((string) config('app.timezone'));
    }

    private function nowForForm(): string
    {
        return now()->timezone((string) config('app.display_timezone'))->format(self::DATE_FORMAT);
    }

    private function fillPrices(AiPricing $pricing): void
    {
        $this->inputPrice = MicroEuros::input($pricing->input_price_micros);
        $this->outputPrice = MicroEuros::input($pricing->output_price_micros);
    }

    private function say(string $message): void
    {
        $this->notice = $message;
        $this->noticeCount++;
    }

    /**
     * Pour chaque modèle, la ligne en vigueur maintenant : la plus récente dont la date d'effet est passée
     * (à date égale, la dernière ajoutée). Une seule requête.
     *
     * @return Collection<int, AiPricing>
     */
    private function currentPrices(): Collection
    {
        $now = now();

        return AiPricing::query()
            ->where('effective_from', '<=', $now)
            ->whereNotExists(function (QueryBuilder $newer) use ($now): void {
                $newer->select(DB::raw(1))
                    ->from('ai_pricing as newer')
                    ->whereColumn('newer.model', 'ai_pricing.model')
                    ->where('newer.effective_from', '<=', $now)
                    ->where(function (QueryBuilder $later): void {
                        $later->whereColumn('newer.effective_from', '>', 'ai_pricing.effective_from')
                            ->orWhere(function (QueryBuilder $sameDate): void {
                                $sameDate->whereColumn('newer.effective_from', 'ai_pricing.effective_from')
                                    ->whereColumn('newer.id', '>', 'ai_pricing.id');
                            });
                    });
            })
            ->orderBy('model')
            ->get();
    }

    /**
     * Le modèle de génération configuré, s'il n'a aucun prix en vigueur (même contrôle que `ai:check`).
     */
    private function modelWithoutPrice(): ?string
    {
        $model = $this->configuredModel();

        return $model !== null && app(AiPriceList::class)->priceFor($model, now()) === null ? $model : null;
    }

    private function configuredModel(): ?string
    {
        $model = config('ai.llm.model');

        return is_string($model) && trim($model) !== '' ? AiPricing::normalizeModel($model) : null;
    }

    private function embeddingModel(): ?string
    {
        $model = config('ai.embeddings.model');

        return is_string($model) && trim($model) !== '' ? AiPricing::normalizeModel($model) : null;
    }

    /**
     * Noms proposés dans le champ « Modèle » : le modèle configuré, ceux de la grille, ceux des requêtes
     * déjà enregistrées. La saisie reste libre.
     *
     * @return list<string>
     */
    private function modelSuggestions(): array
    {
        $names = array_filter([
            $this->configuredModel(),
            ...AiPricing::query()->distinct()->orderBy('model')->pluck('model')->all(),
            ...AiRequest::query()->select('model')->distinct()->limit(self::SUGGESTIONS_LIMIT)->pluck('model')->all(),
        ], is_string(...));

        $names = array_map(AiPricing::normalizeModel(...), $names);

        return array_values(array_unique(array_diff($names, [$this->embeddingModel()])));
    }

    /**
     * Coût d'une question type avec les prix saisis, en micro-euros (null tant qu'ils ne sont pas valides).
     */
    private function previewCost(): ?int
    {
        $input = MicroEuros::parse($this->inputPrice);
        $output = MicroEuros::parse($this->outputPrice);

        foreach ([$input, $output] as $price) {
            if ($price === null || $price === 0 || $price > self::MAX_PRICE_MICROS) {
                return null;
            }
        }

        $sample = new AiPricing;
        $sample->input_price_micros = (int) $input;
        $sample->output_price_micros = (int) $output;

        return $sample->costMicros(self::SAMPLE_INPUT_TOKENS, self::SAMPLE_OUTPUT_TOKENS);
    }
}
