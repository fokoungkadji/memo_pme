<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\OfferCatalog;
use App\Support\ByteSize;
use App\Support\NumberFormat;
use Illuminate\Contracts\View\View;

/**
 * Pages légales publiques (tâche 14.2). Les durées, prix et noms viennent de la
 * configuration et du code : la page ne peut pas diverger de ce que fait l'application.
 */
class LegalController extends Controller
{
    public function notice(): View
    {
        return view('legal.notice');
    }

    public function terms(OfferCatalog $catalog): View
    {
        $periodMonths = (int) config('billing.subscription.period_months');

        return view('legal.terms', [
            'packs' => $catalog->packs(),
            'subscription' => $catalog->subscription(),
            'subscriptionPeriod' => $catalog->subscriptionPeriodLabel(),
            'renewalPeriod' => $periodMonths === 1 ? 'chaque mois' : $catalog->subscriptionPeriodLabel(),
            'freeRequestsLabel' => $catalog->freeRequestsLabel(),
            // Points de base : 2000 → « 20 », 550 → « 5,5 ».
            'vatPercent' => str_replace('.', ',', (string) ((int) config('billing.vat_rate_bp') / 100)),
        ]);
    }

    public function privacy(): View
    {
        return view('legal.privacy', [
            'journalMonths' => ActivityLog::RETENTION_MONTHS,
            'sessionDuration' => $this->sessionDuration(),
            'rememberDays' => intdiv((int) config('auth.guards.web.remember'), 60 * 24),
            'applicationLogDays' => $this->applicationLogDays(),
            'webServerLogDays' => (int) config('legal.web_server_log_days'),
            'resetLinkMinutes' => (int) config('auth.passwords.users.expire'),
            'maxUploadSize' => ByteSize::format((int) config('documents.max_size_kb') * 1024),
        ]);
    }

    public function cookies(): View
    {
        return view('legal.cookies', [
            'sessionCookie' => (string) config('session.cookie'),
            'sessionDuration' => $this->sessionDuration(),
            'rememberDays' => intdiv((int) config('auth.guards.web.remember'), 60 * 24),
        ]);
    }

    private function sessionDuration(): string
    {
        $minutes = (int) config('session.lifetime');

        return $minutes >= 60 && $minutes % 60 === 0
            ? NumberFormat::integer(intdiv($minutes, 60))."\u{00A0}".($minutes > 60 ? 'heures' : 'heure')
            : NumberFormat::integer($minutes)."\u{00A0}".($minutes > 1 ? 'minutes' : 'minute');
    }

    /**
     * Jours de conservation des journaux de l'application, ou null s'ils ne sont pas tournés.
     */
    private function applicationLogDays(): ?int
    {
        $channel = (string) config('logging.default');
        $channels = $channel === 'stack' ? (array) config('logging.channels.stack.channels') : [$channel];
        $days = (int) config('logging.channels.daily.max_files');

        return $channels === ['daily'] && $days > 0 ? $days : null;
    }
}
