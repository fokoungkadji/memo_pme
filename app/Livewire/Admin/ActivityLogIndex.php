<?php

namespace App\Livewire\Admin;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Journal d'activité : liste paginée, la plus récente d'abord, avec filtres (action,
 * utilisateur, période, début d'adresse IP). Les dates sont stockées en UTC ; la
 * période saisie et les heures affichées sont dans le fuseau d'affichage (Europe/Paris).
 * Une valeur de filtre invalide est ignorée, et la page le dit (`filterWarnings`), comme
 * une période dont le début est après la fin.
 */
#[Layout('components.layouts.app')]
#[Title('Journal d’activité')]
class ActivityLogIndex extends Component
{
    use AuthorizesAdmin;
    use KeepsTextQueryParameters;
    use StaysWithinLastPage;
    use WithPagination;

    public const PER_PAGE = 30;

    private const TEXT_MAX_LENGTH = 255;

    private const IP_PATTERN = '/^[0-9a-fA-F.:]{1,45}$/';

    private const DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    private const ID_MAX_DIGITS = 18;

    #[Url(except: '')]
    public string $action = '';

    #[Url(as: 'utilisateur', except: '')]
    public string $user = '';

    #[Url(as: 'du', except: '')]
    public string $from = '';

    #[Url(as: 'au', except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $ip = '';

    /**
     * Identifiant d'un compte (lien « Tout le journal de ce compte » de la fiche) : filtre
     * exact, contrairement à l'email qui cherche une partie de l'adresse.
     */
    #[Url(as: 'compte', except: '')]
    public string $account = '';

    public function mount(): void
    {
        $this->keepTextQueryParameters(['user' => 'utilisateur', 'ip' => 'ip']);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['action', 'user', 'from', 'to', 'ip', 'account'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('action', 'user', 'from', 'to', 'ip', 'account');
        $this->resetPage();
    }

    public function clearAccount(): void
    {
        $this->reset('account');
        $this->resetPage();
    }

    public function render(): View
    {
        $logs = $this->filteredLogs()->paginate(self::PER_PAGE);

        $logs = $this->withinLastPage($logs, fn () => $this->filteredLogs()->paginate(self::PER_PAGE));

        return view('livewire.admin.activity-log-index', [
            'logs' => $logs,
            'subjects' => $this->subjectsOf($logs),
            'actions' => ActivityAction::cases(),
            'accountFilter' => $this->accountId() === null ? null : User::query()->select(['id', 'name'])->find($this->accountId()),
            'accountId' => $this->accountId(),
            'filterWarnings' => $this->filterWarnings(),
            'isFiltering' => $this->action !== '' || $this->user !== '' || $this->from !== '' || $this->to !== '' || $this->ip !== '' || $this->accountId() !== null,
        ]);
    }

    /**
     * Filtres que la liste n'a pas pu appliquer : valeur invalide (venue d'une adresse
     * modifiée à la main), ou période impossible (début après la fin).
     *
     * @return list<string>
     */
    private function filterWarnings(): array
    {
        $warnings = [];
        $ip = trim($this->ip);
        $from = $this->localDay($this->from);
        $to = $this->localDay($this->to);

        if ($ip !== '' && preg_match(self::IP_PATTERN, $ip) !== 1) {
            $warnings[] = __('admin.filters.invalid_ip');
        }

        if ($this->from !== '' && $from === null) {
            $warnings[] = __('admin.filters.invalid_from');
        }

        if ($this->to !== '' && $to === null) {
            $warnings[] = __('admin.filters.invalid_to');
        }

        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            $warnings[] = __('admin.filters.inverted_dates', ['from' => $from->format('d/m/Y'), 'to' => $to->format('d/m/Y')]);
        }

        return $warnings;
    }

    private function accountId(): ?int
    {
        $account = trim($this->account);

        return preg_match('/^[1-9][0-9]{0,'.(self::ID_MAX_DIGITS - 1).'}$/', $account) === 1 ? (int) $account : null;
    }

    /**
     * @return Builder<ActivityLog>
     */
    private function filteredLogs(): Builder
    {
        $user = mb_substr(trim($this->user), 0, self::TEXT_MAX_LENGTH);
        $ip = trim($this->ip);

        return ActivityLog::query()
            ->with('user:id,name,email')
            ->when(ActivityAction::tryFrom($this->action), fn (Builder $query, ActivityAction $action) => $query->where('action', $action->value))
            ->when($user !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $owner) => $owner->where('email', 'like', LikePattern::contains($user))))
            ->when($this->accountId(), fn (Builder $query, int $accountId) => $query->where('user_id', $accountId))
            ->when(preg_match(self::IP_PATTERN, $ip) === 1, fn (Builder $query) => $query->where('ip_address', 'like', LikePattern::startsWith($ip)))
            ->when($this->localDay($this->from), fn (Builder $query, Carbon $from) => $query->where('created_at', '>=', $from->utc()))
            // Lendemain à minuit dans le fuseau d'affichage : une journée de changement d'heure dure 23 ou 25 h.
            ->when($this->localDay($this->to), fn (Builder $query, Carbon $to) => $query->where('created_at', '<', $to->addDay()->utc()))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * Minuit du jour saisi (AAAA-MM-JJ) dans le fuseau d'affichage (pas encore converti
     * en UTC) ; null si la date est vide ou invalide.
     */
    private function localDay(string $date): ?Carbon
    {
        if (preg_match(self::DATE_PATTERN, $date) !== 1) {
            return null;
        }

        try {
            $day = Carbon::createFromFormat('!Y-m-d', $date, config('app.display_timezone'));
        } catch (Throwable) {
            return null;
        }

        // createFromFormat accepte « 2026-13-45 » en débordant sur les mois suivants : on le refuse.
        if ($day === null || $day->format('Y-m-d') !== $date) {
            return null;
        }

        return $day;
    }

    /**
     * Cibles des actions de la page (comptes, documents, factures), chargées en trois requêtes.
     * Une cible supprimée depuis n'est pas dans le résultat.
     *
     * @param  LengthAwarePaginator<int, ActivityLog>  $logs
     * @return array{user: array<int, User>, document: array<int, Document>, invoice: array<int, Invoice>}
     */
    private function subjectsOf(LengthAwarePaginator $logs): array
    {
        $idsByType = ['user' => [], 'document' => [], 'invoice' => []];

        foreach ($logs->items() as $log) {
            // Une conversation supprimée ou une ligne de la grille n'a rien à charger : la vue n'affiche que son numéro.
            if ($log->subject_type !== null && ! in_array($log->subject_type, [ActivitySubject::Conversation, ActivitySubject::AiPricing], true) && $log->subject_id !== null) {
                $idsByType[$log->subject_type->value][] = $log->subject_id;
            }
        }

        return [
            ActivitySubject::User->value => User::query()->select(['id', 'name'])->whereKey(array_unique($idsByType['user']))->get()->keyBy('id')->all(),
            ActivitySubject::Invoice->value => Invoice::query()->select(['id', 'number'])->whereKey(array_unique($idsByType['invoice']))->get()->keyBy('id')->all(),
            ActivitySubject::Document->value => Document::query()->select(['id', 'title'])->whereKey(array_unique($idsByType['document']))->get()->keyBy('id')->all(),
        ];
    }
}
