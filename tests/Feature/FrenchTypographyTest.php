<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Typographie française : une espace insécable (U+00A0, ou fine insécable U+202F) avant « ? ! : ; »
 * et avant « % », sinon le signe peut se retrouver seul en début de ligne. Vérifié dans le texte
 * que lit l'utilisateur : pages, emails et PDF (resources/views), traductions (lang), JavaScript
 * (resources/js) et chaînes du code PHP (app).
 *
 * Seul le texte est contrôlé, pas le code : dans une vue, le texte hors Blade et les chaînes des
 * expressions PHP ou JavaScript ; dans un fichier PHP ou JS, les chaînes seulement (ni les
 * commentaires, ni les opérateurs « a ? b : c »). Une chaîne SQL ou technique qui contient
 * « = ? » est ignorée (paramètre lié).
 */
class FrenchTypographyTest extends TestCase
{
    /** Espace ordinaire (ou tabulation) avant ? ! : ; suivie d'une fin de mot. */
    private const string PUNCTUATION = '/\S[ \t][?!:;](?=$|[\s<"\'’)»}\]&.,]|\x{00A0})/u';

    /** Nombre suivi de % sans espace, ou avec une espace ordinaire. */
    private const string PERCENT = '/(\p{N}|[>}])[ \t]%(?![\p{L}{(])|\p{N}%(?![\p{L}{(])/u';

    /** Chaîne de code qui commence par le signe, collé au texte précédent par concaténation : `' %'`, `' : '`. */
    private const string LEADING = '/^[ \t]([?!:;]|%(?![\p{L}{(]))(?=$|[\s"\'’)»}\]&.,]|\x{00A0})/u';

    /** Paramètre lié d'une requête SQL (`= ?`, `, ?)`) ou option d'une signature Artisan (`{email : …}`). */
    /** Ce qui remplace un affichage {{ }} dans le texte d'une vue : un mot, comme la valeur affichée. */
    private const string ECHO_PLACEHOLDER = '0';

    private const string NOT_TEXT = '/[=,(]\s*\?|\{-{0,2}[\w-]+\??\*?\s:\s/u';

    public function test_french_punctuation_holds_to_its_word_with_a_non_breaking_space(): void
    {
        $offenders = [];

        foreach ($this->files('resources/views', '.blade.php') as $file) {
            [$lines, $strings] = $this->bladeText($file->getContents());
            $offenders = [...$offenders, ...$this->check($file, $lines, codeStrings: false), ...$this->check($file, $strings)];
        }

        foreach ([...$this->files('lang', '.php'), ...$this->files('app', '.php')] as $file) {
            $offenders = [...$offenders, ...$this->check($file, $this->phpStrings($file->getContents()))];
        }

        foreach ($this->files('lang', '.json') as $file) {
            /** @var array<string, string> $translations */
            $translations = json_decode($file->getContents(), true, flags: JSON_THROW_ON_ERROR);
            $offenders = [...$offenders, ...$this->check($file, array_values($translations))];
        }

        foreach ($this->files('resources/js', '.js') as $file) {
            $offenders = [...$offenders, ...$this->check($file, $this->jsStrings($file->getContents()))];
        }

        $this->assertSame([], $offenders, "Espace ordinaire avant ? ! : ; ou % (mettre U+00A0) :\n".implode("\n", $offenders));
    }

    /**
     * Les extracteurs voient bien le texte et ignorent bien le code : sans quoi le test
     * ci-dessus passerait sans rien vérifier.
     */
    public function test_the_extractors_find_text_and_skip_code(): void
    {
        $blade = <<<'BLADE'
            {{-- Commentaire : ignoré --}}
            <p class="lg:mt-2" x-text="open ? 'a' : 'b'" title="Thème : clair">Pas encore de compte ?</p>
            {{ $count > 0 ? 'Total : '.$count : '' }}
            @if ($a ? true : false) Fini ! @endif
            <span>12 %</span>
            <li>{{ $type }} : {{ $total }}</li>
            BLADE;

        $text = implode("\n", array_merge(...$this->bladeText($blade)));

        $this->assertMatchesRegularExpression(self::PUNCTUATION, 'Pas encore de compte ?');
        $this->assertStringContainsString('Thème : clair', $text);
        $this->assertStringContainsString('compte ?', $text);
        $this->assertStringContainsString('Total : ', $text);
        $this->assertStringContainsString('Fini !', $text);
        $this->assertStringContainsString('12 %', $text);
        $this->assertMatchesRegularExpression(self::PUNCTUATION, $text, 'Le texte entre deux affichages {{ }} est vérifié.');
        $this->assertStringContainsString('0 : 0', $text);
        $this->assertStringNotContainsString('Commentaire', $text);
        $this->assertStringNotContainsString("'a' : 'b'", $text);
        $this->assertDoesNotMatchRegularExpression(self::PUNCTUATION, "Thème\u{00A0}: clair\u{00A0}; compte\u{202F}?");

        $php = $this->phpStrings('<?php // Note : ignoré'."\n".'$a = $b ? "x" : \'Erreur : texte\'; DB::select("a = ?");');

        $this->assertSame(['x', 'Erreur : texte', 'a = ?'], $php);
        $this->assertMatchesRegularExpression(self::NOT_TEXT, 'a = ?');

        $js = $this->jsStrings("// Note : ignoré\nconst a = b ? 'x' : `\${n} %`; const r = /a ?b/u; const s = 'Copié !';");

        $this->assertSame(['x', '${} %', 'Copié !'], $js);
        $this->assertSame(['a=${}'], $this->jsStrings('const c = `a=${b ? 1 : 0}`;'));
        $this->assertMatchesRegularExpression(self::LEADING, ' %');
        $this->assertMatchesRegularExpression(self::NOT_TEXT, 'memo:make-admin {email : Adresse}');
        $this->assertMatchesRegularExpression(self::NOT_TEXT, 'SUBSTRING(text, 1, ?)');
        $this->assertMatchesRegularExpression(self::PERCENT, '} %');
        $this->assertMatchesRegularExpression(self::PERCENT, '20%');
        $this->assertDoesNotMatchRegularExpression(self::PERCENT, "20\u{00A0}% et %s");
    }

    /**
     * @return list<SplFileInfo>
     */
    private function files(string $directory, string $suffix): array
    {
        return array_values(array_filter(
            File::allFiles(base_path($directory)),
            fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), $suffix),
        ));
    }

    /**
     * Lignes d'une vue ($codeStrings = false) : une ligne indentée n'est pas une chaîne concaténée.
     *
     * @param  list<string>  $texts
     * @return list<string>
     */
    private function check(SplFileInfo $file, array $texts, bool $codeStrings = true): array
    {
        $offenders = [];

        foreach ($texts as $text) {
            if (preg_match(self::NOT_TEXT, $text) === 1) {
                continue;
            }

            if (preg_match(self::PUNCTUATION, $text) === 1 || preg_match(self::PERCENT, $text) === 1
                || ($codeStrings && preg_match(self::LEADING, $text) === 1)) {
                $offenders[] = $file->getRelativePathname().'  '.Str::limit(trim((string) preg_replace('/\s+/', ' ', $text)), 100);
            }
        }

        return $offenders;
    }

    /**
     * Texte d'une vue Blade : le texte hors code, et les chaînes contenues dans le code
     * (expressions {{ }}, directives, attributs Alpine, Livewire ou de composant).
     *
     * @return array{list<string>, list<string>}
     */
    private function bladeText(string $source): array
    {
        $source = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/<!--.*?-->/s', '/<script\b.*?<\/script>/s', '/<style\b.*?<\/style>/s'], '', $source);
        $strings = [];

        $keepStrings = function (array $match) use (&$strings): string {
            $strings = [...$strings, ...$this->phpStrings('<?php '.$match[1].';')];

            return ' ';
        };

        $source = (string) preg_replace_callback('/@php\b(.*?)@endphp/s', $keepStrings, $source);
        // Un affichage {{ }} devient « 0 » : le texte qui l'entoure (« {{ $type }} : {{ $total }} ») reste vérifié.
        $source = (string) preg_replace_callback(
            '/\{!!(.*?)!!\}|\{\{(.*?)\}\}/s',
            fn (array $m): string => trim($keepStrings([0, ($m[1] ?? '').($m[2] ?? '')])).self::ECHO_PLACEHOLDER,
            $source,
        );
        $source = (string) preg_replace_callback('/@\w+\s*(\((?:[^()]|(?1))*\))/', fn (array $m) => $keepStrings([0, $m[1]]), $source);

        // Attributs de code (Alpine, Livewire, props PHP « :prop », classes) : seules leurs chaînes comptent.
        $source = (string) preg_replace_callback(
            '/\s(?:x-[\w:.-]+|wire:[\w.-]+|:[\w-]+|@[\w.-]+|class)\s*=\s*"([^"]*)"/',
            function (array $match) use (&$strings): string {
                $strings = [...$strings, ...$this->jsStrings($match[1])];

                return ' ';
            },
            $source,
        );

        return [explode("\n", $source), $strings];
    }

    /**
     * Chaînes d'un fichier PHP (sans les commentaires ni le code autour).
     *
     * @return list<string>
     */
    private function phpStrings(string $source): array
    {
        $strings = [];

        foreach (token_get_all($source) as $token) {
            if (! is_array($token)) {
                continue;
            }

            if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $strings[] = substr($token[1], 1, -1);
            } elseif ($token[0] === T_ENCAPSED_AND_WHITESPACE) {
                $strings[] = $token[1];
            }
        }

        return $strings;
    }

    /**
     * Chaînes d'un code JavaScript : '…', "…" et `…`, hors commentaires et expressions régulières.
     *
     * @return list<string>
     */
    private function jsStrings(string $source): array
    {
        $source = (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:\'"`\\\\])//[^\n]*#'], '', $source);
        $source = (string) preg_replace('#(?<=[=(,:!&|?{};\s])/(?![/*\s])(?:\\\\.|\[(?:\\\\.|[^\]\n])*\]|[^/\\\\\n\[])+/[a-z]*#', '""', $source);

        preg_match_all('/\'((?:\\\\.|[^\'\\\\\n])*)\'|"((?:\\\\.|[^"\\\\\n])*)"|`((?:\\\\.|[^`\\\\])*)`/s', $source, $matches, PREG_SET_ORDER);

        return array_values(array_filter(array_map(
            fn (array $match): string => isset($match[3]) ? (string) preg_replace('/\$\{[^}]*\}/', '${}', $match[3]) : ($match[2] ?? $match[1]),
            $matches,
        ), fn (string $value): bool => $value !== ''));
    }
}
