<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Extractions oubliées (file vidée, worker mort) : demande `schedule:run` chaque minute (cron).
Schedule::command('documents:extract-pending')->everyTenMinutes()->withoutOverlapping();

// Factures manquantes (file arrêtée, PDF ou email en échec) ; idempotent, sans doublon.
Schedule::command('billing:generate-missing-invoices')->everyTenMinutes()->withoutOverlapping();

// Renouvellement simulé des abonnements (quota mensuel remis à zéro) ; idempotent.
Schedule::command('billing:renew-subscriptions')->hourly()->withoutOverlapping();

// Jetons d'API expirés depuis plus de 7 jours : retirés de la base (et de la page Profil).
Schedule::command('sanctum:prune-expired', ['--hours' => 168])->daily();
