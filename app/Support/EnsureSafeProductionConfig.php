<?php

namespace App\Support;

use RuntimeException;

/**
 * Refuse de démarrer en production avec une configuration dangereuse.
 *
 * Le mailer `log` écrit les liens de validation et de réinitialisation (valides)
 * dans storage/logs ; `array` n'envoie rien. Les deux ne servent qu'en
 * développement et en test. Le disque des documents doit rester privé.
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
            throw new RuntimeException("MAIL_MAILER={$mailer} est interdit en production : configurer un vrai serveur SMTP dans le .env.");
        }

        $this->ensurePrivateDocumentsDisk();
    }

    /**
     * Les documents ne sortent que par la route de téléchargement protégée par la
     * DocumentPolicy : leur disque ne doit être ni public, ni servi par HTTP, ni
     * placé sous public/ ou storage/app/public.
     */
    private function ensurePrivateDocumentsDisk(): void
    {
        $diskName = (string) config('documents.disk');
        $disk = config("filesystems.disks.{$diskName}");

        if (! is_array($disk)) {
            throw new RuntimeException("DOCUMENT_DISK={$diskName} : ce disque n'existe pas dans config/filesystems.php.");
        }

        $root = (string) ($disk['root'] ?? '');
        $isUnderPublicFolder = $root !== ''
            && (str_starts_with($root, public_path()) || str_starts_with($root, storage_path('app/public')));

        if (($disk['visibility'] ?? null) === 'public' || ! empty($disk['serve']) || isset($disk['url']) || $isUnderPublicFolder) {
            throw new RuntimeException("DOCUMENT_DISK={$diskName} est interdit en production : les documents doivent rester sur un disque privé, non servi par HTTP.");
        }
    }
}
