<?php

namespace App\Livewire\Assistant;

use App\Http\Middleware\SecurityHeaders;
use Livewire\Component;

/**
 * Envoi de la réponse au navigateur pendant qu'elle se construit (`wire:stream`, docs/ai.md § 20).
 *
 * Seul endroit qui appelle `Component::stream()` : Livewire écrit alors la réponse HTTP au fil de
 * l'eau (`echo`, `ob_flush()`, `flush()`), ce que les tests ne veulent pas voir sur la sortie standard.
 * Ils lient donc un faux (`Tests\Fixtures\RecordingLiveOutput`) qui garde ce qui aurait été envoyé.
 *
 * Le navigateur insère le contenu avec `innerHTML` : tout texte venu du modèle ou d'un document doit
 * être échappé (`e()`) AVANT d'arriver ici.
 */
class LiveOutput
{
    private bool $headersPrepared = false;

    /**
     * Remplace le contenu de l'élément `wire:stream[.replace]="$target"`.
     */
    public function replace(Component $component, string $target, string $html): void
    {
        $this->prepareHeaders();
        $component->stream(to: $target, content: $html, replace: true);
    }

    /**
     * Ajoute à la fin de l'élément `wire:stream="$target"`.
     */
    public function append(Component $component, string $target, string $html): void
    {
        $this->prepareHeaders();
        $component->stream(to: $target, content: $html);
    }

    /**
     * Livewire envoie les en-têtes de la réponse dès le premier morceau : ceux de `SecurityHeaders` et de
     * `PreventPrivatePageCaching`, posés après l'action, ne s'y ajouteraient jamais. On les pose donc avant
     * (la réponse contient la réponse privée de l'assistant : jamais gardée par un cache ni affichée dans un cadre).
     */
    private function prepareHeaders(): void
    {
        if ($this->headersPrepared || headers_sent()) {
            return;
        }

        $this->headersPrepared = true;

        header('Cache-Control: no-store, no-cache, private, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        header_remove('X-Powered-By');

        if (app()->isProduction()) {
            header('Strict-Transport-Security: max-age='.SecurityHeaders::HSTS_MAX_AGE_SECONDS);
        }
    }
}
