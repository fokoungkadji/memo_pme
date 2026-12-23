<?php

/**
 * Résume les mesures de bench.php en tableau Markdown, puis liste les réponses (pour la notation à la
 * main). Les réponses à froid (premier appel après déchargement) sont comptées à part.
 *
 * Exemple : php scripts/llm-bench/report.php scripts/llm-bench/results/*.jsonl > rapport.md
 */

declare(strict_types=1);

$records = [];

foreach (array_slice($argv, 1) as $file) {
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $records[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }
}

if ($records === []) {
    fwrite(STDERR, "Usage : php report.php fichier.jsonl [...]\n");
    exit(1);
}

$groups = [];

foreach ($records as $record) {
    $key = implode(' | ', [
        $record['label'], $record['model'], $record['extracts'].' '.$record['length'],
        'threads '.($record['num_thread'] ?? 'auto'), 'ctx '.($record['num_ctx'] ?? 'auto'),
    ]);
    $groups[$key][] = $record;
}

echo "| Essai | Modèle | Extraits | Threads | Ctx | À froid (s) | 1er mot (s) | Total (s) | Prompt (tokens) | Lecture (tok/s) | Génération (tok/s) | Tokens générés | Modèle (Mo) | RAM dispo min (Mo) | Swap (pages) |\n";
echo "|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|\n";

foreach ($groups as $group) {
    $warm = array_values(array_filter($group, fn (array $record): bool => ! $record['cold']));
    $cold = array_values(array_filter($group, fn (array $record): bool => $record['cold']));
    $first = $group[0];

    printf(
        "| %s | %s | %d %s | %s | %s | %s | %s | %s | %s | %s | %s | %s | %s | %s | %s |\n",
        $first['label'], $first['model'], $first['extracts'], $first['length'] === 'long' ? 'longs' : 'courts',
        $first['num_thread'] ?? 'auto', $first['num_ctx'] ?? 'auto',
        $cold === [] ? '-' : $cold[0]['total_s'].' (chargement '.$cold[0]['load_s'].')',
        median(array_column($warm, 'ttft_s')), median(array_column($warm, 'total_s')),
        median(array_column($group, 'prompt_tokens')), median(array_column($warm, 'prompt_tps')),
        median(array_column($group, 'eval_tps')), median(array_column($group, 'eval_tokens')),
        max(array_column($group, 'model_size_mb') ?: [0]), min(array_column($group, 'min_available_mb')),
        array_sum(array_column($group, 'swap_in_pages')) + array_sum(array_column($group, 'swap_out_pages')),
    );
}

echo "\nMédianes, hors réponse à froid pour le premier mot, le total et la lecture du prompt.\n\n## Réponses\n";

foreach ($groups as $key => $group) {
    echo "\n### {$key}\n";

    foreach ($group as $record) {
        printf("\n**%s n°%d** (%s s) :\n\n> %s\n", $record['scenario'], $record['run'], $record['total_s'], str_replace("\n", "\n> ", $record['answer']));
    }
}

/**
 * @param  list<int|float|null>  $values
 */
function median(array $values): string
{
    $values = array_values(array_filter($values, fn ($value): bool => $value !== null));

    if ($values === []) {
        return '-';
    }

    sort($values);
    $middle = intdiv(count($values), 2);
    $median = count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;

    return (string) round($median, 1);
}
