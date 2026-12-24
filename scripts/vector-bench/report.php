<?php

/**
 * Tableaux Markdown à partir des résultats de bench.php (scripts/vector-bench/results/*.jsonl).
 *
 * Exemple :
 *   php scripts/vector-bench/report.php > /tmp/tableaux.md
 *   php scripts/vector-bench/report.php scripts/vector-bench/results/mariadb-11.8-m6.jsonl
 */

declare(strict_types=1);

$files = array_slice($argv, 1) ?: glob(__DIR__.'/results/*.jsonl');

foreach ($files as $file) {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        printVolume(json_decode($line, true, flags: JSON_THROW_ON_ERROR));
    }
}

/**
 * @param  array<string, mixed>  $run
 */
function printVolume(array $run): void
{
    $counts = $run['chunks_per_user'];
    sort($counts);

    printf("### %s : %s morceaux (MariaDB %s)\n\n", $run['label'], number_format($run['volume'], 0, ',', ' '), $run['version']);
    printf("%d comptes (de %d à %d morceaux). Insertion sans index : %.1f s ; création de l'index : %.1f s ; une écriture avec index : %.2f ms par morceau.\n\n",
        $run['users'], $counts[0], end($counts), $run['insert_seconds'], $run['index_seconds'], $run['indexed_insert_ms_per_row']);

    foreach (array_unique(array_column($run['measures'], 'k')) as $k) {
        $groups = array_values(array_unique(array_column($run['measures'], 'group')));
        echo "k = {$k} : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible\n\n";
        echo '| Stratégie | '.implode(' | ', $groups)." |\n";
        echo '|---|'.str_repeat('---|', count($groups))."\n";

        $rows = [];
        foreach ($run['measures'] as $measure) {
            if ($measure['k'] !== $k) {
                continue;
            }
            $rows[$measure['strategy']][$measure['group']] = sprintf('%s / %s ms, %s%s', fmt($measure['p50_ms']), fmt($measure['p95_ms']),
                fmt($measure['recall'] * 100, 0).' %', $measure['short_results'] > 0 ? ', **'.$measure['short_results'].' courtes**' : '');
        }

        foreach ($rows as $strategy => $cells) {
            echo "| {$strategy} | ".implode(' | ', array_map(fn (string $group): string => $cells[$group] ?? '', $groups))." |\n";
        }
        echo "\n";
    }

    echo "Plans réels (ANALYZE), question du petit compte puis du plus gros :\n\n";
    echo "| Cas | Index utilisé | Lignes lues (r_rows) |\n|---|---|---|\n";
    foreach ($run['explain'] as $case => $plan) {
        $keys = implode(' puis ', array_map(fn (array $row): string => ($row['key'] ?? '') === '' ? 'aucun (tri)' : $row['key'], array_reverse($plan)));
        $rowsRead = implode(' puis ', array_map(fn (array $row): string => (string) $row['r_rows'], array_reverse($plan)));
        echo "| {$case} | {$keys} | {$rowsRead} |\n";
    }
    echo "\n";
}

function fmt(float|int $value, int $decimals = 1): string
{
    return number_format((float) $value, $decimals, ',', ' ');
}
