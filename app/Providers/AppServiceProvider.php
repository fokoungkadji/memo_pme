<?php

namespace App\Providers;

use App\Ai\AiProviderFactory;
use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Queue\GenerationQueue;
use App\Ai\VectorColumnDimension;
use App\Contracts\PaymentGateway;
use App\Http\Controllers\AdminExportAiCostsController;
use App\Http\Controllers\StopAnswerController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Services\Payment\SimulatedGateway;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\Answering\StreamingAnswerGenerator;
use App\Support\EnsureSafeProductionConfig;
use App\Support\NumberFormat;
use App\Support\ThemePreference;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

/**
 * Liaisons des contrats (paiement, IA, chaîne de réponse), limites de débit nommées, Gate
 * `access-admin` et middlewares rejoués par Livewire.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Requêtes Livewire (actions des composants) par minute et par utilisateur
     * (ou par IP pour un visiteur). Les actions sensibles ont en plus leur propre limite.
     */
    private const int LIVEWIRE_REQUESTS_PER_MINUTE = 120;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn (): PaymentGateway => $this->paymentGateway((string) config('billing.gateway')));

        // IA : fournisseurs choisis par LLM_PROVIDER et EMBED_PROVIDER (App\Ai\AiProviderFactory).
        // Liaison scoped : une instance par requête ou par job ; la colonne VECTOR n'est lue qu'une fois par processus.
        $this->app->singleton(VectorColumnDimension::class);
        $this->app->scoped(TextGenerator::class, fn (Application $app): TextGenerator => $app->make(AiProviderFactory::class)->textGenerator());
        $this->app->scoped(EmbeddingGenerator::class, fn (Application $app): EmbeddingGenerator => $app->make(AiProviderFactory::class)->embeddingGenerator());

        // Chaîne de réponse (App\Services\Rag\Answering\AskQuestion) : un contrat par étape
        // (recherche, demande envoyée au modèle, génération), docs/ai.md § 14.
        $this->app->bind(GenerationQueue::class, fn (): GenerationQueue => GenerationQueue::fromConfig());
        $this->app->bind(ChunkRetriever::class, HybridChunkRetriever::class);
        $this->app->bind(PromptBuilder::class, RagPromptBuilder::class);
        $this->app->bind(AnswerGenerator::class, StreamingAnswerGenerator::class);
    }

    /**
     * Passerelle choisie par `BILLING_GATEWAY`. Une passerelle réelle (Stripe en mode test)
     * s'ajoute ici : une ligne dans le `match`, sans toucher au reste du code.
     */
    private function paymentGateway(string $name): PaymentGateway
    {
        return match ($name) {
            'simulated' => $this->app->make(SimulatedGateway::class),
            default => throw new InvalidArgumentException("Passerelle de paiement inconnue : « {$name} » (BILLING_GATEWAY)."),
        };
    }

    /**
     * Bootstrap any application services.
     *
     * Livewire ne rejoue sur ses requêtes que les middlewares déclarés comme
     * persistants. Sans eux, un compte désactivé ou une session déconnectée
     * (changement de mot de passe) ou un email à revalider garderait l'accès à ses composants.
     */
    public function boot(): void
    {
        // Requêtes web seulement : Artisan doit pouvoir tourner avant que le .env soit
        // complet (composer install lance package:discover, APP_ENV vaut alors production).
        if (! $this->app->runningInConsole()) {
            app(EnsureSafeProductionConfig::class)();
        }

        // Limiteur nommé : un `throttle:6,1` sans nom partagerait son compteur avec celui du groupe de routes.
        RateLimiter::for('verification', fn (Request $request): Limit => Limit::perMinute(6)
            ->by('verification|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('theme', fn (Request $request): Limit => Limit::perMinute(ThemePreference::UPDATES_PER_MINUTE)
            ->by('theme|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Espace d'administration : réservé aux administrateurs dont le compte est actif.
        Gate::define('access-admin', fn (User $user): bool => $user->isActiveAdmin());

        RateLimiter::for('assistant-stop', fn (Request $request): Limit => Limit::perMinute(StopAnswerController::REQUESTS_PER_MINUTE)
            ->by('assistant-stop|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Export CSV des coûts IA (docs/security.md § 16) : un fichier de données personnelles, six fois par minute au plus et par administrateur.
        RateLimiter::for('ai-cost-export', fn (Request $request): Limit => Limit::perMinute(AdminExportAiCostsController::REQUESTS_PER_MINUTE)
            ->by('ai-cost-export|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        $this->limitLivewireRequests();
        $this->limitTemporaryUploads();
        $this->limitApiRequests();
        $this->formatValidationLimits();

        Livewire::addPersistentMiddleware([
            Authenticate::class,
            EnsureAccountIsActive::class,
            EnsureEmailIsVerified::class,
            AuthenticateSession::class,
        ]);
    }

    /**
     * Limites des messages de validation écrites à la française : « 2 000 caractères ».
     * Un remplaçant déclaré pour une règle prend la place de celui de Laravel : il remplit
     * donc lui-même `:min`, `:max` ou `:size`. Une limite décimale (« 10.5 ») reste telle quelle.
     */
    private function formatValidationLimits(): void
    {
        $placeholdersByRule = ['min' => ['min'], 'max' => ['max'], 'size' => ['size'], 'between' => ['min', 'max']];

        foreach ($placeholdersByRule as $rule => $placeholders) {
            Validator::replacer($rule, function (string $message, string $attribute, string $rule, array $parameters) use ($placeholders): string {
                $replacements = [];

                foreach ($placeholders as $index => $placeholder) {
                    $limit = (string) ($parameters[$index] ?? '');
                    $replacements[':'.$placeholder] = preg_match('/^-?\d+$/', $limit) === 1 ? NumberFormat::integer((int) $limit) : $limit;
                }

                return strtr($message, $replacements);
            });
        }
    }

    /**
     * La route de mise à jour de Livewire est déclarée par le paquet, hors du groupe
     * `throttle:60,1` de routes/web.php : on la redéclare avec une limite. Livewire
     * lui garde le groupe `web` (session, CSRF).
     */
    private function limitLivewireRequests(): void
    {
        RateLimiter::for('livewire', fn (Request $request): Limit => Limit::perMinute(self::LIVEWIRE_REQUESTS_PER_MINUTE)
            ->by('livewire|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Livewire::setUpdateRoute(fn (array $handle, string $path) => Route::post($path, $handle)
            ->middleware(['web', 'throttle:livewire']));
    }

    /**
     * API REST (routes/api.php) : limite par jeton, une fois authentifié ; deux jetons
     * d'un même compte ont chacun la leur (config/api.php). La limite par IP, avant
     * l'authentification, est le middleware LimitApiRequestsByIp.
     */
    private function limitApiRequests(): void
    {
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof PersonalAccessToken ? 'token|'.$token->getKey() : 'ip|'.$request->ip();

            return Limit::perMinute((int) config('api.requests_per_minute'))->by('api|'.$key);
        });
    }

    /**
     * Envoi temporaire de Livewire (avant la validation du formulaire) : même taille
     * maximale que les documents (config/documents.php) au lieu des 12 Mo par défaut.
     *
     * Le fichier est écrit sur le disque avant tout contrôle du contenu : un limiteur
     * nommé, par utilisateur, remplace le `throttle:60,1` de Livewire (sans nom, il
     * partagerait son compteur avec celui des pages), et la connexion est exigée.
     */
    private function limitTemporaryUploads(): void
    {
        RateLimiter::for('document-uploads', fn (Request $request): Limit => Limit::perMinute((int) config('documents.temporary_uploads_per_minute'))
            ->by('document-uploads|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        config([
            'livewire.temporary_file_upload.rules' => [
                'required',
                'file',
                'max:'.(int) config('documents.max_size_kb'),
            ],
            // Livewire n'y met que `web` : une adresse signée obtenue avant une déconnexion resterait utilisable.
            'livewire.temporary_file_upload.middleware' => ['throttle:document-uploads', 'auth'],
        ]);
    }
}
