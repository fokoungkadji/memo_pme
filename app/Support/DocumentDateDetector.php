<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Date d'un document, trouvée au début de son texte extrait (docs/ai.md § 16) : en-tête
 * « Valmorin, le 9 mars 2026 », « Version 2.0 du 15 septembre 2025 », « Date : 16/02/2026 »…
 *
 * Seuls les SCAN_CHARACTERS premiers caractères sont lus : la date d'un courrier, d'une note ou
 * d'un devis est en tête, alors que le corps cite d'autres dates (échéances, rappels). Une date
 * annoncée par une étiquette (« le », « du », « Date : ») l'emporte sur une date nue ; une date
 * d'application ou d'échéance (« à partir du », « jusqu'au »…) n'est jamais retenue. Une date
 * impossible, antérieure à MIN_YEAR ou plus d'un an après aujourd'hui est ignorée.
 */
class DocumentDateDetector
{
    public const int SCAN_CHARACTERS = 800;

    public const int MIN_YEAR = 1990;

    /**
     * Texte lu avant une date pour savoir comment elle est annoncée.
     */
    private const int CONTEXT_CHARACTERS = 40;

    private const array MONTHS = [
        'janvier' => 1, 'fevrier' => 2, 'février' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'aout' => 8, 'août' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11,
        'decembre' => 12, 'décembre' => 12,
    ];

    /**
     * Espaces ordinaires, insécables et fines insécables.
     */
    private const string SPACE = '[\s\x{00A0}\x{202F}]';

    /**
     * Une date de début ou de fin d'application, jamais celle du document.
     */
    private const string EXCLUDED_BEFORE = '/(?:\b(?:à|a)'.self::SPACE.'+partir'.self::SPACE.'+du|\bjusqu[\'’]?'.self::SPACE.'*au|\bà'.self::SPACE.'+compter'.self::SPACE.'+du'
        .'|\bau'.self::SPACE.'+plus'.self::SPACE.'+tard(?:'.self::SPACE.'+le)?|\b(?:avant|après|dès)'.self::SPACE.'+le|\bd[\'’]ici'.self::SPACE.'+(?:le|au))'.self::SPACE.'*$/iu';

    /**
     * Une date annoncée comme celle du document.
     */
    private const string LABEL_BEFORE = '/(?:\bdate'.self::SPACE.'*:|\ble|\bdu)'.self::SPACE.'*$/iu';

    public function detect(string $text, ?CarbonInterface $today = null): ?CarbonImmutable
    {
        $head = mb_substr($text, 0, self::SCAN_CHARACTERS);
        $latest = CarbonImmutable::instance($today ?? CarbonImmutable::now())->startOfDay()->addYear();
        $firstUnlabelled = null;

        if (preg_match_all($this->pattern(), $head, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return null;
        }

        foreach ($matches as $match) {
            $before = $this->textBefore($head, $match[0][1]);
            $date = $this->toDate($match, $latest);

            if ($date === null || preg_match(self::EXCLUDED_BEFORE, $before) === 1) {
                continue;
            }

            if (preg_match(self::LABEL_BEFORE, $before) === 1) {
                return $date;
            }

            $firstUnlabelled ??= $date;
        }

        return $firstUnlabelled;
    }

    private function pattern(): string
    {
        $months = implode('|', array_keys(self::MONTHS));

        return '/(?<![\d.\/-])(?:'
            .'(?<day>1er|\d{1,2})'.self::SPACE.'+(?<monthName>'.$months.')'.self::SPACE.'+(?<year>\d{4})'
            .'|(?<numDay>\d{1,2})[\/.](?<numMonth>\d{1,2})[\/.](?<numYear>\d{4})'
            .'|(?<isoYear>\d{4})-(?<isoMonth>\d{2})-(?<isoDay>\d{2})'
            .')(?![\d])/iu';
    }

    /**
     * Le texte de la même ligne juste avant la date (positions en octets, rendues par preg_match_all).
     */
    private function textBefore(string $head, int $byteOffset): string
    {
        $before = substr($head, max(0, $byteOffset - 4 * self::CONTEXT_CHARACTERS), min($byteOffset, 4 * self::CONTEXT_CHARACTERS));
        $before = mb_substr(mb_scrub($before), -self::CONTEXT_CHARACTERS);
        $lineStart = mb_strrpos($before, "\n");

        return $lineStart === false ? $before : mb_substr($before, $lineStart + 1);
    }

    /**
     * @param  array<int|string, array{string, int}>  $match
     */
    private function toDate(array $match, CarbonImmutable $latest): ?CarbonImmutable
    {
        [$year, $month, $day] = match (true) {
            ($match['monthName'][0] ?? '') !== '' => [
                (int) $match['year'][0],
                self::MONTHS[mb_strtolower($match['monthName'][0])] ?? 0,
                strcasecmp($match['day'][0], '1er') === 0 ? 1 : (int) $match['day'][0],
            ],
            ($match['numDay'][0] ?? '') !== '' => [(int) $match['numYear'][0], (int) $match['numMonth'][0], (int) $match['numDay'][0]],
            default => [(int) ($match['isoYear'][0] ?? 0), (int) ($match['isoMonth'][0] ?? 0), (int) ($match['isoDay'][0] ?? 0)],
        };

        if ($year < self::MIN_YEAR || ! checkdate($month, $day, $year)) {
            return null;
        }

        $date = CarbonImmutable::create($year, $month, $day);

        return $date === null || $date->greaterThan($latest) ? null : $date;
    }
}
