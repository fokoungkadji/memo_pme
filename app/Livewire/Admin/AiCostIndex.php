<?php

namespace App\Livewire\Admin;

use App\Enums\AnswerOutcome;
use App\Enums\CostChartMetric;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\User;
use App\Services\AiCostExporter;
use App\Services\AiCostFilterReader;
use App\Services\AiCostReport;
use App\Support\AiCostChart;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Coûts de l'IA (docs/ai.md § 27) : liste paginée des requêtes, totaux de la période filtrée et regroupements
 * par jour, par compte et par modèle, avec le graphique par jour et le lien d'export CSV. Aucune question
 * ni réponse : des nombres et l'identité du compte.
 *
 * Les critères sont lus par `AiCostFilterReader`, comme pour l'export : période en jours du fuseau
 * d'affichage, valeur invalide ignorée et signalée (`warnings`). Le coût est celui de la génération
 * seulement (les embeddings ne sont pas comptés).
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

    /** Mesure du graphique : « cout » (par défaut) ou « requetes ». Une autre valeur retombe sur le coût. */
    #[Url(as: 'mesure', except: 'cout')]
    public string $metric = 'cout';

    /** Message du refus d'un export trop gros (posé par le contrôleur dans la session, lu une fois). */
    #[Locked]
    public string $exportRefusal = '';

    public function mount(): void
    {
        $this->keepTextQueryParameters(['user' => 'utilisateur', 'model' => 'modele']);

        if ($this->from === '' && $this->to === '') {
            $this->applyDefaultPeriod();
        }

        $refusal = session()->pull(AiCostExporter::REFUSAL_FLASH_KEY);
        $this->exportRefusal = is_string($refusal) ? $refusal : '';
    }

    public function chooseMetric(string $metric): void
    {
        $this->metric = CostChartMetric::fromQuery($metric)->value;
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

    public function render(AiCostReport $report, AiCostFilterReader $reader, AiCostExporter $exporter): View
    {
        ['filters' => $filters, 'warnings' => $warnings, 'accountId' => $accountId] = $reader->read(
            $this->from, $this->to, $this->user, $this->account, $this->model, $this->status,
        );

        $requests = $report->requests($filters, self::PER_PAGE);
        $requests = $this->withinLastPage($requests, fn () => $report->requests($filters, self::PER_PAGE));
        $totals = $report->totals($filters);
        $allDays = $report->byDay($filters);
        $metric = CostChartMetric::fromQuery($this->metric);

        return view('livewire.admin.ai-cost-index', [
            'requests' => $requests,
            'totals' => $totals,
            'days' => array_filter($allDays, fn ($day) => $day->requests > 0),
            'chart' => AiCostChart::build($allDays, $metric),
            'chartMetric' => $metric,
            'exportUrl' => route('admin.ai-costs.export', $this->exportQuery()),
            'exportMaxRows' => $exporter->maxRows,
            'exportTooLarge' => $exporter->isTooLarge($totals->requests),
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
     * Les critères posés, sous leurs noms d'adresse, pour le lien d'export : les valeurs telles que la page
     * les tient (la page et l'export les lisent avec la même classe), sans les champs vides.
     *
     * @return array<string, string>
     */
    private function exportQuery(): array
    {
        return array_filter([
            'du' => $this->from,
            'au' => $this->to,
            'utilisateur' => $this->user,
            'compte' => $this->account,
            'modele' => $this->model,
            'statut' => $this->status,
        ], fn (string $value): bool => $value !== '');
    }

    private function applyDefaultPeriod(): void
    {
        $today = CarbonImmutable::now($this->displayTimezone())->startOfDay();

        $this->from = $today->subDays(AiCostFilterReader::DEFAULT_DAYS - 1)->format('Y-m-d');
        $this->to = $today->format('Y-m-d');
    }

    private function displayTimezone(): string
    {
        return (string) config('app.display_timezone');
    }
}
