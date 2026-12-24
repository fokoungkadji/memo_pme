<?php

/**
 * Met en forme les résultats de bench.php en tableaux Markdown (tâche 19.6).
 *
 * Exemples :
 *   php scripts/rag-eval/report.php axes                 # comparaison des réglages
 *   php scripts/rag-eval/report.php full --marginals     # moyennes par valeur de chaque réglage
 *   php scripts/rag-eval/report.php axes --config=base --failures --thresholds
 */

declare(strict_types=1);

$label = $argv[1] ?? 'axes';
$flags = array_slice($argv, 2);
$path = __DIR__.'/results/'.$label.'.json';

if (! is_file($path)) {
    fwrite(STDERR, "Résultats introuvables : {$path}\n");
    exit(1);
}

$data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$configName = 'base';

foreach ($flags as $flag) {
    if (str_starts_with($flag, '--config=')) {
        $configName = substr($flag, 9);
    }
}

$percent = fn (?float $value): string => $value === null ? '–' : number_format(100 * $value, 1, ',', '').' %';

echo "## Réglages ({$label}, modèle {$data['model']}, rappel@{$data['k']})\n\n";
echo "| Réglage | Morceaux | Taille moy. | Rappel@4 vectoriel | Couverture@4 | MRR | Rappel@4 mots-clés | Rappel@4 hybride | MRR hybride |\n|---|---|---|---|---|---|---|---|---|\n";

foreach ($data['configs'] as $name => $result) {
    $vector = $result['metrics']['vector'];
    $hybrid = $result['metrics']['hybrid'];
    echo "| {$name} | {$result['chunks']} | {$result['average_chunk_characters']} | {$percent($vector['recall'])} | {$percent($vector['coverage'])} | ".number_format($vector['mrr'], 3, ',', '')
        ." | {$percent($result['metrics']['bm25']['recall'])} | {$percent($hybrid['recall'])} | ".number_format($hybrid['mrr'], 3, ',', '')." |\n";
}

if (in_array('--marginals', $flags, true)) {
    echo "\n## Moyennes par valeur de chaque réglage (grille complète)\n\n| Réglage | Valeur | Rappel@4 vectoriel | MRR | Rappel@4 hybride |\n|---|---|---|---|---|\n";

    foreach (['chunk' => 'Taille', 'overlap' => 'Chevauchement', 'context' => 'Section et en-tête', 'prefix' => 'Préfixes nomic'] as $key => $title) {
        $groups = [];

        foreach ($data['configs'] as $result) {
            $value = is_bool($result['config'][$key]) ? ($result['config'][$key] ? 'oui' : 'non') : (string) $result['config'][$key];
            $groups[$value][] = $result['metrics'];
        }

        ksort($groups);

        foreach ($groups as $value => $metrics) {
            $mean = fn (string $mode, string $field): float => array_sum(array_map(fn (array $m): float => $m[$mode][$field], $metrics)) / count($metrics);
            echo "| {$title} | {$value} | {$percent($mean('vector', 'recall'))} | ".number_format($mean('vector', 'mrr'), 3, ',', '')." | {$percent($mean('hybrid', 'recall'))} |\n";
        }
    }
}

$result = $data['configs'][$configName] ?? null;

if ($result === null) {
    exit(0);
}

echo "\n## Par catégorie de question (réglage {$configName})\n\n| Catégorie | Questions | Vectoriel | MRR | Mots-clés | Hybride |\n|---|---|---|---|---|---|\n";

foreach ($result['metrics']['vector']['by_category'] as $category => $row) {
    $bm25 = $result['metrics']['bm25']['by_category'][$category];
    $hybrid = $result['metrics']['hybrid']['by_category'][$category];
    echo "| {$category} | {$row['n']} | {$percent($row['recall'])} | ".number_format($row['mrr'], 3, ',', '')." | {$percent($bm25['recall'])} | {$percent($hybrid['recall'])} |\n";
}

if (in_array('--thresholds', $flags, true)) {
    $metrics = $result['metrics']['vector'];
    $threshold = $metrics['threshold'];
    sort($metrics['absent_best']);
    sort($metrics['answerable_best']);
    $fmt = fn (array $values): string => implode(' ', array_map(fn (float $value): string => number_format($value, 3, ',', ''), $values));

    echo "\n## Distance du meilleur résultat (réglage {$configName})\n\n";
    echo '- Questions sans réponse ('.count($metrics['absent_best'])."), triées : {$fmt($metrics['absent_best'])}\n";
    echo '- Questions avec réponse ('.count($metrics['answerable_best'])."), triées : {$fmt($metrics['answerable_best'])}\n";
    echo '- Meilleur seuil : '.($threshold['threshold'] === null ? '–' : number_format($threshold['threshold'], 3, ',', ''))
        .", acceptées à tort évitées {$percent($threshold['refused'])}, bonnes questions gardées {$percent($threshold['accepted'])}, ".($threshold['separable'] ? 'séparation parfaite' : 'séparation imparfaite')."\n";
}

if (in_array('--failures', $flags, true)) {
    echo "\n## Questions dont le bon passage n'est pas dans les 4 premiers (vectoriel, réglage {$configName})\n\n";

    foreach ($result['questions'] as $id => $row) {
        $vector = $row['vector'];

        if (! isset($vector['summary']) || $vector['summary']['hit']) {
            continue;
        }

        $cut = $vector['cut'] === [] ? '' : ' **passage coupé par le découpage**';
        echo "- **{$id}** rangs des passages attendus : ".json_encode($vector['ranks']).$cut.' ; mots-clés : '.json_encode($row['bm25']['ranks'])."\n";

        foreach ($vector['top'] as $hit) {
            echo "    - {$hit['distance']} {$hit['document']} : {$hit['preview']}\n";
        }
    }
}
