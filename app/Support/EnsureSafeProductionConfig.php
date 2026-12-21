<?php

namespace App\Support;

use RuntimeException;

/**
 * Refuse de démarrer en production avec une configuration dangereuse.
 *
 * Le mailer `log` écrit les liens de validation et de réinitialisation (valides)
 * dans storage/logs ; `array` n'envoie rien. Les deux ne servent qu'en
 * développement et en test.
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
    }
}
