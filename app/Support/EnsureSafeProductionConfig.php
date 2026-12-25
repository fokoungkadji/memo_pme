<?php

namespace App\Support;

use App\Ai\AiConfiguration;
use RuntimeException;

/**
 * Refuse de démarrer en production avec une configuration dangereuse.
 *
 * Le mailer `log` écrit les liens de validation et de réinitialisation (valides)
 * dans storage/logs ; `array` n'envoie rien. Les deux ne servent qu'en
 * développement et en test. Le disque des documents doit rester privé, et
 * l'IA viser un vrai fournisseur, complètement configuré.
 */
class EnsureSafeProductionConfig
{
    /**
     * Mailers qui n'envoient aucun email.
     *
     * @var list<string>
     */
    private const array DEVELOPMENT_MAILERS = ['log', 'array'];

    public function __invoke(): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $mailer = config('mail.default');

        if (in_array($mailer, self::DEVELOPMENT_MAILERS, true)) {
            throw new RuntimeException("MAIL_MAILER={$mailer} est interdit en production : configurer un vrai serveur SMTP dans le .env.");
        }

        $this->ensureSharedCache((string) config('cache.default'));
        $this->ensurePrivateDisk('DOCUMENT_DISK', (string) config('documents.disk'), 'documents');
        $this->ensurePrivateDisk('billing.invoices.disk', (string) config('billing.invoices.disk'), 'factures');

        // Configuration de l'IA seulement : la colonne VECTOR est comparée à EMBED_DIM au premier usage.
        app(AiConfiguration::class)->assertProductionReady();
    }

    /**
     * Le cache doit être commun à tous les processus PHP-FPM : le drapeau d'arrêt du chat, la file de
     * l'IA, le disjoncteur et les limites de débit en dépendent. `array` (propre à une requête) et
     * `null` (n'enregistre rien) les rendraient muets sans aucune erreur.
     */
    private function ensureSharedCache(string $store): void
    {
        if (in_array($store, ['array', 'null'], true)) {
            throw new RuntimeException("CACHE_STORE={$store} est interdit en production : le cache doit être partagé entre les processus PHP (database, file ou redis).");
        }
    }

    /**
     * Les documents et les factures ne sortent que par une route de téléchargement protégée
     * (DocumentPolicy, PurchasePolicy ou espace administrateur) : leur disque ne doit être ni
     * public, ni servi par HTTP, ni placé sous public/ ou storage/app/public.
     */
    private function ensurePrivateDisk(string $setting, string $diskName, string $files): void
    {
        $disk = config("filesystems.disks.{$diskName}");

        if (! is_array($disk)) {
            throw new RuntimeException("{$setting}={$diskName} : ce disque n'existe pas dans config/filesystems.php.");
        }

        $root = (string) ($disk['root'] ?? '');
        $isUnderPublicFolder = $root !== ''
            && (str_starts_with($root, public_path()) || str_starts_with($root, storage_path('app/public')));

        if (($disk['visibility'] ?? null) === 'public' || ! empty($disk['serve']) || isset($disk['url']) || $isUnderPublicFolder) {
            throw new RuntimeException("{$setting}={$diskName} est interdit en production : les {$files} doivent rester sur un disque privé, non servi par HTTP.");
        }
    }
}
