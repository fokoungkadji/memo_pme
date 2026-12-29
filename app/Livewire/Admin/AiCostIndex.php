<?php

namespace App\Livewire\Admin;

use App\Enums\AnswerOutcome;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\User;
use App\Services\AiCostFilters;
use App\Services\AiCostReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Coûts de l'IA (tâche 22.3) : liste paginée des requêtes, totaux de la période filtrée et regroupements
 * par jour, par compte et par modèle. Aucune question ni réponse : des nombres et l'identité du compte.
 *
 * La période se saisit en jours du fuseau d'affichage (Europe/Paris), les 30 derniers jours par défaut,
 * un an au plus. Une valeur de filtre invalide est ignorée, et la page le dit (`warnings`). Le coût est
 * celui de la génération seulement (les embeddings ne sont pas comptés).
 */
#[Layout('components.layouts.app')]
#[Title('Coûts de l’IA')]
class AiCostIndex extends Component
{
    use AuthorizesAdmin;
    use KeepsTextQueryParameters;
    use StaysWithinLastPage;
    use WithPagination;

    public const int PER_PAGE = 20;

    public const int DEFAULT_DAYS = 30;

    public const int MAX_DAYS = 366;

    private const int TEXT_MAX_LENGTH = 255;

    private const int ID_MAX_DIGITS = 18;

    private const string DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    #[Url(as: 'du', except: '')]
    public string $from = '';

    #[Url(as: 'au', except: '')]
    public string $to = '';

    #[Url(as: 'utilisateur', except: '')]
    public string $user = '';

    /** Identifiant exact d'un compte (lien depuis une fiche) ; l'email, lui, cherche une partie de l'adresse. */
    #[Url(as: 'compte', except: '')]
    public string $account = '';

    #[Url(as: 'modele', except: '')]
    public string $model = '';

    #[Url(as: 'statut', except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->keepTextQueryParameters(['user' => 'utilisateur', 'model' => 'modele']);

        if ($this->from === '' && $this->to === '') {
            $this->applyDefaultPeriod();
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to', 'user', 'account', 'model', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('user', 'account', 'model', 'status');
        $this->applyDefaultPeriod();
        $this->resetPage();
    }

    public function clearAccount(): void
    {
        $this->reset('account');
        $this->resetPage();
    }

    public function render(AiCostReport $report): View
    {
        [$filters, $warnings] = $this->filters();

        $requests = $report->requests($filters, self::PER_PAGE);
        $requests = $this->withinLastPage($requests, fn () => $report->requests($filters, self::PER_PAGE));
        $totals = $report->totals($filters);
        $accountId = $this->accountId();

        return view('livewire.admin.ai-cost-index', [
            'requests' => $requests,
            'totals' => $totals,
            'days' => array_filter($report->byDay($filters), fn ($day) => $day->requests > 0),
            'users' => $report->byUser($filters, $totals),
            'models' => $report->byModel($filters),
            'modelChoices' => $report->models($filters),
            'outcomes' => AnswerOutcome::cases(),
            'warnings' => $warnings,
            'accountId' => $accountId,
            'accountFilter' => $accountId === null ? null : User::query()->select(['id', 'name'])->find($accountId),
            'periodFrom' => $filters->from->setTimezone($this->displayTimezone())->format('d/m/Y'),
            'periodTo' => $filters->to->subSecond()->setTimezone($this->displayTimezone())->format('d/m/Y'),
            'isNarrowed' => $filters->isNarrowed(),
        ]);
    }

    /**
     * Les critères appliqués, et les avertissements pour ceux qui ne l'ont pas pu.
     *
     * @return array{AiCostFilters, list<string>}
     */
    private function filters(): array
    {
        $warnings = [];
        $today = CarbonImmutable::now($this->displayTimezone())->startOfDay();
        $fromDay = $this->localDay($this->from);
        $toDay = $this->localDay($this->to);

        if ($this->from !== '' && $fromDay === null) {
            $warnings[] = __('admin.filters.invalid_from');
        }

        if ($this->to !== '' && $toDay === null) {
            $warnings[] = __('admin.filters.invalid_to');
        }

        $end = $toDay ?? $today;
        $start = $fromDay ?? $end->subDays(self::DEFAULT_DAYS - 1);

        if ($start->greaterThan($end)) {
            $warnings[] = __('admin.ai_costs.warnings.inverted_period', ['from' => $start->format('d/m/Y'), 'to' => $end->format('d/m/Y')]);
        } elseif ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
            $warnings[] = __('admin.ai_costs.warnings.period_capped', ['from' => $start->format('d/m/Y'), 'to' => $end->format('d/m/Y')]);
        }

        $status = AnswerOutcome::tryFrom($this->status);

        if ($this->status !== '' && $status === null) {
            $warnings[] = __('admin.ai_costs.warnings.invalid_status');
        }

        if (trim($this->account) !== '' && $this->accountId() === null) {
            $warnings[] = __('admin.ai_costs.warnings.invalid_account');
        }

        $user = mb_substr(trim($this->user), 0, self::TEXT_MAX_LENGTH);
        $model = mb_substr(trim($this->model), 0, self::TEXT_MAX_LENGTH);

        $filters = new AiCostFilters(
            // Début à minuit dans le fuseau d'affichage ; fin = minuit du lendemain (une journée de changement d'heure dure 23 ou 25 h).
            from: $start->utc(),
            to: $end->addDay()->startOfDay()->utc(),
            userId: $this->accountId(),
            userSearch: $user === '' ? null : $user,
            model: $model === '' ? null : $model,
            status: $status,
        );

        return [$filters, $warnings];
    }

    private function applyDefaultPeriod(): void
    {
        $today = CarbonImmutable::now($this->displayTimezone())->startOfDay();

        $this->from = $today->subDays(self::DEFAULT_DAYS - 1)->format('Y-m-d');
        $this->to = $today->format('Y-m-d');
    }

    private function accountId(): ?int
    {
        $account = trim($this->account);

        return preg_match('/^[1-9][0-9]{0,'.(self::ID_MAX_DIGITS - 1).'}$/', $account) === 1 ? (int) $account : null;
    }

    private function displayTimezone(): string
    {
        return (string) config('app.display_timezone');
    }

    /**
     * Minuit du jour saisi (AAAA-MM-JJ) dans le fuseau d'affichage ; null si la date est vide ou invalide.
     */
    private function localDay(string $date): ?CarbonImmutable
    {
        if (preg_match(self::DATE_PATTERN, $date) !== 1) {
            return null;
        }

        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->displayTimezone());
        } catch (Throwable) {
            return null;
        }

        // createFromFormat accepte « 2026-13-45 » en débordant sur les mois suivants : on le refuse.
        if ($day === null || $day->format('Y-m-d') !== $date) {
            return null;
        }

        return $day;
    }
}
