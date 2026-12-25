<?php

namespace Tests\Fixtures;

use App\Livewire\Assistant\LiveOutput;
use Livewire\Component;

/**
 * Faux `LiveOutput` : garde ce que la réponse en direct aurait envoyé au navigateur, dans l'ordre,
 * sans rien écrire sur la sortie standard (le vrai `wire:stream` fait `echo` puis `flush()`).
 * Lié par défaut à chaque test (`Tests\TestCase`).
 */
class RecordingLiveOutput extends LiveOutput
{
    /** @var list<array{mode: string, target: string, html: string}> */
    public array $sent = [];

    public function replace(Component $component, string $target, string $html): void
    {
        $this->sent[] = ['mode' => 'replace', 'target' => $target, 'html' => $html];
    }

    public function append(Component $component, string $target, string $html): void
    {
        $this->sent[] = ['mode' => 'append', 'target' => $target, 'html' => $html];
    }

    /**
     * Tout ce qui a été ajouté à la cible, mis bout à bout.
     */
    public function appended(string $target): string
    {
        return implode('', array_column(array_filter($this->sent, fn (array $item): bool => $item['mode'] === 'append' && $item['target'] === $target), 'html'));
    }

    /**
     * Le dernier remplacement de la cible, ou null.
     */
    public function lastReplacement(string $target): ?string
    {
        $items = array_filter($this->sent, fn (array $item): bool => $item['mode'] === 'replace' && $item['target'] === $target);

        return $items === [] ? null : end($items)['html'];
    }

    /**
     * Les étapes montrées dans l'indicateur, dans l'ordre (sans répétition de deux envois identiques de suite).
     *
     * @return list<int>
     */
    public function steps(): array
    {
        $steps = [];

        foreach ($this->sent as $item) {
            if ($item['target'] === 'progress' && preg_match('/data-step="(\d)"/', $item['html'], $found) === 1) {
                $steps[] = (int) $found[1];
            }
        }

        $distinct = [];

        foreach ($steps as $step) {
            if ($distinct === [] || end($distinct) !== $step) {
                $distinct[] = $step;
            }
        }

        return $distinct;
    }
}
