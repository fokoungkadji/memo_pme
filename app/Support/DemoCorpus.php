<?php

namespace App\Support;

/**
 * Corpus de démonstration fictif (`demo/corpus`, inclus dans les releases) : ses fichiers et
 * leurs titres. Le titre est envoyé au modèle avec les extraits : le banc d'évaluation et la
 * commande d'import utilisent la même règle, pour que les mesures restent valables.
 */
final class DemoCorpus
{
    public static function path(): string
    {
        return base_path('demo/corpus');
    }

    /**
     * @return list<string> chemins complets des documents, dans l'ordre de leurs numéros
     */
    public static function files(): array
    {
        return glob(self::path().'/documents/*') ?: [];
    }

    /**
     * @return list<string>
     */
    public static function fileNames(): array
    {
        return array_map(basename(...), self::files());
    }

    /**
     * Titre qu'aurait saisi un utilisateur : celui de la source Markdown, sinon la première
     * ligne du texte, sinon le nom du fichier.
     *
     * @param  string  $corpus  dossier du corpus
     * @param  string|null  $text  texte extrait, null si le fichier n'en a pas
     */
    public static function titleOf(string $corpus, string $path, ?string $text): string
    {
        $source = $corpus.'/sources/'.pathinfo($path, PATHINFO_FILENAME).'.md';

        if (is_file($source) && preg_match('/^title:\s*(.+)$/m', (string) file_get_contents($source), $found) === 1) {
            return trim($found[1]);
        }

        return mb_substr(trim(strtok((string) $text, "\n") ?: basename($path)), 0, 120);
    }
}
