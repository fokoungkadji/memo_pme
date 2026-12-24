<?php

use App\Models\ActivityLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Extractions oubliées (file vidée, worker mort) : demande `schedule:run` chaque minute (cron).
Schedule::command('documents:extract-pending')->everyTenMinutes()->withoutOverlapping();

// Indexations bloquées « en cours » (worker mort) : passées en échec ; brouillons orphelins effacés.
Schedule::command('documents:recover-indexing')->everyTenMinutes()->withoutOverlapping();

// Requêtes réservées par des questions abandonnées (processus tué) : rendues ; jamais deux fois.
Schedule::command('ai:release-stale-reservations')->everyTenMinutes()->withoutOverlapping();

// Factures manquantes (file arrêtée, PDF ou email en échec) ; idempotent, sans doublon.
Schedule::command('billing:generate-missing-invoices')->everyTenMinutes()->withoutOverlapping();

// Renouvellement simulé des abonnements (quota mensuel remis à zéro) ; idempotent.
Schedule::command('billing:renew-subscriptions')->hourly()->withoutOverlapping();

// Jetons d'API expirés depuis plus de 7 jours : retirés de la base (et de la page Profil).
Schedule::command('sanctum:prune-expired', ['--hours' => 168])->daily();

// Journal d'activité : les lignes de plus de 12 mois sont supprimées (vie privée, docs/security.md § 10).
Schedule::command('model:prune', ['--model' => [ActivityLog::class]])->dailyAt('03:00');
