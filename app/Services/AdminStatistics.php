<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Rag\IndexingStatistics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Statistiques globales du tableau de bord d'administration. Chaque chiffre vient
 * d'une requête d'agrégat (COUNT, SUM) : aucun modèle n'est chargé.
 */
class AdminStatistics
{
    private const SHORT_WINDOW_DAYS = 7;

    private const LONG_WINDOW_DAYS = 30;

    /**
     * @return array{total: int, active: int, inactive: int, unverified: int}
     */
    public function users(): array
    {
        $row = User::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive')
            ->selectRaw('SUM(CASE WHEN email_verified_at IS NULL THEN 1 ELSE 0 END) AS unverified')
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'inactive' => (int) ($row->inactive ?? 0),
            'unverified' => (int) ($row->unverified ?? 0),
        ];
    }

    /**
     * Achats (paiement simulé) : le chiffre d'affaires est la somme des achats payés, en
     * centimes ; un achat en attente, échoué ou remboursé n'y entre pas.
     *
     * @return array{paid: int, revenueCents: int, failed: int, pending: int, activeSubscriptions: int}
     */
    public function purchases(): array
    {
        $row = Purchase::query()->toBase()
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS paid', [PaymentStatus::Paid->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN amount_cents ELSE 0 END), 0) AS revenue_cents', [PaymentStatus::Paid->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed', [PaymentStatus::Failed->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending', [PaymentStatus::Pending->value])
            ->first();

        return [
            'paid' => (int) ($row->paid ?? 0),
            'revenueCents' => (int) ($row->revenue_cents ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            // Résilié mais encore dans sa période payée : toujours utilisable, donc compté.
            'activeSubscriptions' => Subscription::query()->usable()->count(),
        ];
    }

    /**
     * @return array{total: int, byType: array<string, int>, bytes: int, withoutSize: int, failed: int, waitingTooLong: int, stalled: int}
     */
    public function documents(): array
    {
        $row = Document::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(size_bytes), 0) AS bytes')
            ->selectRaw('SUM(CASE WHEN size_bytes IS NULL THEN 1 ELSE 0 END) AS without_size')
            ->selectRaw('SUM(CASE WHEN extraction_status = ? THEN 1 ELSE 0 END) AS failed', [ExtractionStatus::Failed->value])
            ->first();

        /** @var array<string, int|string> $countsByType */
        $countsByType = Document::query()->toBase()
            ->selectRaw('type, COUNT(*) AS total')
            ->groupBy('type')
            ->pluck('total', 'type')
            ->all();

        $byType = [];
        foreach (DocumentType::cases() as $type) {
            $byType[$type->value] = (int) ($countsByType[$type->value] ?? 0);
        }

        return [
            'total' => (int) ($row->total ?? 0),
            'byType' => $byType,
            'bytes' => (int) ($row->bytes ?? 0),
            'withoutSize' => (int) ($row->without_size ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'waitingTooLong' => app(IndexingStatistics::class)->waitingTooLong(),
            'stalled' => app(IndexingStatistics::class)->stalled(),
        ];
    }

    /**
     * Inscriptions et dépôts des 7 et 30 derniers jours.
     *
     * @return array{registrations: array{last7Days: int, last30Days: int}, uploads: array{last7Days: int, last30Days: int}}
     */
    public function recentActivity(): array
    {
        return [
            'registrations' => $this->countCreatedSince(User::query()),
            'uploads' => $this->countCreatedSince(Document::query()),
        ];
    }

    /**
     * Tentatives de connexion échouées et verrouillages des dernières 24 heures et des 7 derniers jours.
     *
     * @return array{failedLogins: array{last24Hours: int, last7Days: int}, lockouts: array{last24Hours: int, last7Days: int}}
     */
    public function security(): array
    {
        return [
            'failedLogins' => $this->countActionSince(ActivityAction::LoginFailed),
            'lockouts' => $this->countActionSince(ActivityAction::LoginLocked),
        ];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return array{last7Days: int, last30Days: int}
     */
    private function countCreatedSince(Builder $query): array
    {
        $row = $query->toBase()
            ->selectRaw('COUNT(*) AS long_window')
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS short_window', [$this->daysAgo(self::SHORT_WINDOW_DAYS)])
            ->where('created_at', '>=', $this->daysAgo(self::LONG_WINDOW_DAYS))
            ->first();

        return [
            'last7Days' => (int) ($row->short_window ?? 0),
            'last30Days' => (int) ($row->long_window ?? 0),
        ];
    }

    /**
     * @return array{last24Hours: int, last7Days: int}
     */
    private function countActionSince(ActivityAction $action): array
    {
        $row = ActivityLog::query()->toBase()
            ->selectRaw('COUNT(*) AS long_window')
            ->selectRaw('SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS short_window', [now()->subDay()])
            ->where('action', $action->value)
            ->where('created_at', '>=', $this->daysAgo(self::SHORT_WINDOW_DAYS))
            ->first();

        return [
            'last24Hours' => (int) ($row->short_window ?? 0),
            'last7Days' => (int) ($row->long_window ?? 0),
        ];
    }

    private function daysAgo(int $days): Carbon
    {
        return now()->subDays($days);
    }
}
