<?php

namespace App\Enums;

/**
 * Thème de l'interface choisi par l'utilisateur (colonne users.theme, cookie `theme`).
 * System suit le réglage clair ou sombre de l'ordinateur ou du téléphone.
 */
enum Theme: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Light => 'Clair',
            self::Dark => 'Sombre',
            self::System => 'Système',
        };
    }

    /**
     * Nom de l'icône (App\Enums\Icon) qui représente ce choix.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Light => Icon::Sun->value,
            self::Dark => Icon::Moon->value,
            self::System => Icon::ComputerDesktop->value,
        };
    }

    /**
     * Thème que le serveur peut écrire lui-même dans <html data-theme> : null pour
     * System, que seul le navigateur sait résoudre.
     */
    public function resolvedByServer(): ?string
    {
        return $this === self::System ? null : $this->value;
    }

    /**
     * Attributs de <html> : le choix (lu par resources/js/app.js) et, quand le serveur
     * peut le résoudre, le thème appliqué (lu par resources/css/app.css).
     *
     * @return array<string, string>
     */
    public function htmlAttributes(): array
    {
        return array_filter([
            'data-theme-preference' => $this->value,
            'data-theme' => $this->resolvedByServer(),
        ], fn (?string $value): bool => $value !== null);
    }
}
