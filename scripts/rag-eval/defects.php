<?php

/**
 * Relevé des défauts d'une réponse (tâche 20.7), à partir d'une mesure de e2e-eval.php.
 *
 *   php scripts/rag-eval/defects.php <label> [--all-last]
 *
 * Deux listes, avec leur fréquence :
 *  1. les dernières phrases des vraies réponses (issue « answered ») qui ressemblent à un refus ;
 *     --all-last montre TOUTES les dernières phrases, pour relire ce que le motif de relevé rate ;
 *  2. les morceaux de structure du prompt recopiés (extrait, n=, document=, date=, ‹ …).
 *
 * Le motif de relevé n'est qu'un filtre de lecture : la liste des formules retirées par l'application
 * est une liste fermée, écrite à la main d'après ce relevé.
 */

declare(strict_types=1);

$label = $argv[1] ?? null;
$showAllLast = in_array('--all-last', $argv, true);

if ($label === null || preg_match('/^[\w.-]+$/', $label) !== 1) {
    fwrite(STDERR, "Usage : php scripts/rag-eval/defects.php <label> [--all-last]\n");
    exit(1);
}

$path = __DIR__.'/results/e2e-'.$label.'.json';
$data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

if (! is_array($data) || ! isset($data['trials'])) {
    fwrite(STDERR, "Mesure introuvable ou illisible : {$path}\n");
    exit(1);
}

require __DIR__.'/autoload.php';

use Scripts\RagEval\DefectScanner;

$trials = $data['trials'];
$answered = 0;
$lastSentences = [];
$refusals = [];
$leaks = [];

foreach ($trials as $trial) {
    $text = trim((string) $trial['answer']);

    if (($trial['outcome'] ?? null) !== 'answered' || $text === '') {
        continue;
    }

    $answered++;
    $where = $trial['questionId'].'#'.$trial['run'];
    $defects = DefectScanner::inspect($text);

    if ($defects['last'] !== null) {
        $lastSentences[$defects['last']] = ($lastSentences[$defects['last']] ?? 0) + 1;
    }

    if ($defects['refusal'] !== null) {
        $refusals[$defects['refusal']][] = $where;
    }

    foreach ($defects['leaks'] as $fragment) {
        $leaks[$fragment][] = $where;
    }
}

echo "Mesure « {$label} » : ".count($trials)." essais, {$answered} réponses (issue answered).\n\n";

echo "== 1. Dernière phrase ressemblant à un refus (réponse de plusieurs phrases) ==\n";
uasort($refusals, fn (array $a, array $b): int => count($b) <=> count($a));
foreach ($refusals as $sentence => $where) {
    printf("%3d x  %s\n       (%s)\n", count($where), $sentence, implode(', ', array_slice($where, 0, 6)));
}
if ($refusals === []) {
    echo "  aucune\n";
}

echo "\n== 2. Morceaux du prompt recopiés ==\n";
uasort($leaks, fn (array $a, array $b): int => count($b) <=> count($a));
foreach ($leaks as $fragment => $where) {
    printf("%3d x  %s   (%s)\n", count($where), $fragment, implode(', ', array_slice($where, 0, 6)));
}
if ($leaks === []) {
    echo "  aucun\n";
}

if ($showAllLast) {
    echo "\n== Toutes les dernières phrases (réponses de plusieurs phrases) ==\n";
    arsort($lastSentences);
    foreach ($lastSentences as $sentence => $count) {
        printf("%3d x  %s\n", $count, $sentence);
    }
}
