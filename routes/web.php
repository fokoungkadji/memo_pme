<?php

use App\Http\Controllers\AdminDownloadInvoiceController;
use App\Http\Controllers\AdminExportAiCostsController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\DownloadDocumentController;
use App\Http\Controllers\DownloadInvoiceController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\StopAnswerController;
use App\Http\Controllers\ThemeController;
use App\Livewire\Admin;
use App\Livewire\Assistant;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Credits;
use App\Livewire\Documents\DocumentIndex;
use App\Livewire\Documents\ShowDocument;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function (): void {
    // Page d'accueil publique : invités et connectés.
    Route::get('/', HomeController::class)->name('home');

    // Pages légales (docs/legal.md) : publiques, sans session requise.
    Route::controller(LegalController::class)->name('legal.')->group(function (): void {
        Route::get('/mentions-legales', 'notice')->name('notice');
        Route::get('/conditions-generales-de-vente', 'terms')->name('terms');
        Route::get('/confidentialite', 'privacy')->name('privacy');
        Route::get('/cookies', 'cookies')->name('cookies');
    });
});

// Choix du thème (clair, sombre, système) : invités et connectés, limiteur nommé `theme`.
// `auth.session` et `active` laissent passer un invité ; pour un compte, ils refusent une
// session déconnectée ailleurs ou un compte désactivé, comme sur les pages connectées.
Route::post('/theme', ThemeController::class)
    ->middleware(['throttle:theme', 'auth.session', 'active'])
    ->name('theme.update');
Route::middleware(['throttle:60,1', 'guest'])->group(function (): void {
    Route::get('/inscription', Register::class)->name('register');
    Route::get('/connexion', Login::class)->name('login');
    Route::get('/mot-de-passe-oublie', ForgotPassword::class)->name('password.request');
    Route::get('/reinitialisation-mot-de-passe/{token}', ResetPassword::class)
        ->middleware('no-referrer')
        ->name('password.reset');
});

// Lien de validation de l'email : ouvert aussi sans session (téléphone, navigation privée).
// Protégé par la signature et l'expiration (`signed`), une limite de débit (par compte ou par IP),
// l'empreinte de l'adresse actuelle et le jeton du dernier email envoyé (VerifyEmailRequest).
Route::get('/verification-email/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['throttle:verification', 'signed'])
    ->name('verification.verify');

// `no-store` : aucune page connectée (ni d'administration) ne réapparaît avec le bouton Retour après la déconnexion.
Route::middleware(['throttle:60,1', 'auth', 'auth.session', 'active', 'no-store'])->group(function (): void {
    Route::get('/verification-email', VerifyEmail::class)->name('verification.notice');
    Route::view('/profil', 'profile')->name('profile');
    Route::post('/deconnexion', LogoutController::class)->name('logout');

    // Pages réservées aux comptes dont l'email est validé (documents, chat, achats : ici aussi).
    Route::middleware('verified')->group(function (): void {
        Route::view('/tableau-de-bord', 'dashboard')->name('dashboard');

        // Identifiant (document, compte) : 18 chiffres au plus, pour rester sous PHP_INT_MAX
        // (au-delà, le paramètre int lèverait une TypeError, donc une erreur 500, au lieu d'un 404).
        $documentId = '[0-9]{1,18}';

        Route::get('/documents', DocumentIndex::class)->name('documents.index');
        Route::get('/documents/{document}', ShowDocument::class)
            ->where('document', $documentId)
            ->name('documents.show');
        Route::get('/documents/{document}/telecharger', DownloadDocumentController::class)
            ->where('document', $documentId)
            ->name('documents.download');

        // Requêtes et achats, paiement simulé.
        Route::get('/credits', Credits\CreditsPage::class)->name('credits.index');
        Route::get('/credits/paiement/{purchase}', Credits\Checkout::class)
            ->where('purchase', $documentId)
            ->name('credits.checkout');
        Route::get('/credits/factures/{purchase}', DownloadInvoiceController::class)
            ->where('purchase', $documentId)
            ->name('credits.invoice');
        Route::get('/credits/factures/{purchase}/xml', [DownloadInvoiceController::class, 'xml'])
            ->where('purchase', $documentId)
            ->name('credits.invoice.xml');

        // Assistant (docs/ai.md § 20) : une conversation neuve, ou une conversation existante (404 si elle
        // n'appartient pas au compte). Le chat ne rend que les conversations de l'utilisateur connecté.
        Route::get('/assistant', Assistant\Chat::class)->name('assistant');
        Route::get('/assistant/{conversation}', Assistant\Chat::class)
            ->where('conversation', $documentId)
            ->name('assistant.conversation');
        // Bouton « Arrêter » (docs/ai.md § 20) : drapeau d'arrêt de la réponse en cours (limiteur nommé).
        Route::post('/assistant/arret', StopAnswerController::class)
            ->middleware('throttle:assistant-stop')
            ->name('assistant.stop');

        // Espace d'administration (docs/security.md § 6) : administrateurs actifs seulement. Livewire
        // rejoue `can:` sur ses requêtes, et chaque composant redemande le Gate (AuthorizesAdmin).
        Route::middleware('can:access-admin')->prefix('administration')->name('admin.')->group(function () use ($documentId): void {
            Route::get('/', Admin\Dashboard::class)->name('index');
            Route::get('/utilisateurs', Admin\UserIndex::class)->name('users.index');
            Route::get('/utilisateurs/{user}', Admin\ShowUser::class)
                ->where('user', $documentId)
                ->name('users.show');
            Route::get('/documents', Admin\DocumentIndex::class)->name('documents.index');
            Route::get('/documents/{document}', Admin\ShowDocument::class)
                ->where('document', $documentId)
                ->name('documents.show');
            Route::get('/achats', Admin\PurchaseIndex::class)->name('purchases.index');
            Route::get('/achats/{purchase}/facture', AdminDownloadInvoiceController::class)
                ->where('purchase', $documentId)
                ->name('purchases.invoice');
            Route::get('/achats/{purchase}/facture/xml', [AdminDownloadInvoiceController::class, 'xml'])
                ->where('purchase', $documentId)
                ->name('purchases.invoice.xml');
            Route::get('/tarifs-ia', Admin\AiPricingIndex::class)->name('ai-pricing.index');
            Route::get('/couts-ia', Admin\AiCostIndex::class)->name('ai-costs.index');
            // Export CSV des coûts IA (docs/security.md § 16) : données personnelles, limite de débit propre et journal.
            Route::get('/couts-ia/export', AdminExportAiCostsController::class)
                ->middleware('throttle:ai-cost-export')
                ->name('ai-costs.export');
            Route::get('/journal', Admin\ActivityLogIndex::class)->name('activity.index');
        });
    });
});
