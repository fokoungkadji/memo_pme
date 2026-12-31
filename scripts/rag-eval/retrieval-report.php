<?php

/**
 * Tableaux Markdown d'un balayage de la recherche (tâche 25.3b) : nombre de candidats × nombre
 * d'extraits, à partir des mesures « retrieval » de e2e-eval.php et de prompt-cost.php. La mesure au
 * plus petit nombre de candidats, à 4 extraits, est la référence. Les questions gardées à part sont montrées à part et ne
 * comptent ni dans « réglage » ni dans les gains et pertes.
 *
 *   php scripts/rag-eval/retrieval-report.php b253-c10 b253-c20 b253-c30 --previous=<ancien questions.json> --costs=b253
 */

declare(strict_types=1);

use Scripts\RagEval\QuestionGroups;
use Scripts\RagEval\QuestionSet;
use Scripts\RagEval\RetrievalMetrics;

require __DIR__.'/autoload.php';

/** Tokens du début du prompt réutilisés par Ollama, relevés dans son journal sur la VM (tâche 20.8). */
const VM_REUSED_TOKENS = 407;
const VM_TOKENS_PER_SECOND = [20, 16];
const DEPTHS = [4, 5];
const WATCHED = ['S01', 'M01', 'I01', 'M07', 'Y05', 'T03', 'M05', 'T09', 'S02', 'Y03'];

$labels = [];
$options = ['previous' => '', 'costs' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(previous|costs)=(.+)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    } else {
        $labels[] = $argument;
    }
}

if ($labels === [] || $options['previous'] === '') {
    fwrite(STDERR, "Usage : php scripts/rag-eval/retrieval-report.php <libellé>... --previous=<ancien questions.json> [--costs=<libellé>]\n");
    exit(1);
}

$read = fn (string $path): array => json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$measures = [];

foreach ($labels as $label) {
    $data = $read(__DIR__.'/results/e2e-'.basename($label).'.json');
    $candidates = (int) $data['settings']['hybrid']['candidates'];

    if (isset($measures[$candidates])) {
        fwrite(STDERR, "Refus : deux mesures à {$candidates} candidats ({$label}).\n");
        exit(1);
    }

    $measures[$candidates] = ['rows' => array_column($data['rows'], null, 'id'), 'data' => $data];
}

ksort($measures);
$reference = reset($measures);
$deepest = end($measures);

foreach (['corpus_sha256', 'index_sha256'] as $hash) {
    if (count(array_unique(array_map(fn (array $measure): string => $measure['data']['conditions'][$hash], $measures))) !== 1) {
        fwrite(STDERR, "Refus : les mesures n'ont pas le même {$hash}.\n");
        exit(1);
    }
}

$set = QuestionSet::load(dirname(__DIR__, 2).'/demo/corpus/questions.json');
$candidateDepths = array_keys($measures);

foreach ($measures as $candidates => $measure) {
    $missing = array_diff(array_map(fn ($question): string => $question->id, $set->questions), array_keys($measure['rows']));

    if ($missing !== []) {
        fwrite(STDERR, "Refus : la mesure à {$candidates} candidats est incomplète (".implode(', ', $missing).").\n");
        exit(1);
    }
}
$previousIds = array_map(fn ($question): string => $question->id, QuestionSet::load($options['previous'])->questions);
$answerable = array_map(fn ($question): string => $question->id, $set->answerable());
$groups = array_map(fn (array $ids): array => array_values(array_intersect($ids, $answerable)), QuestionGroups::split($set, $previousIds));
$heldOut = [...$groups[QuestionGroups::HELD_OUT_PREVIOUS], ...$groups[QuestionGroups::HELD_OUT_ADDED]];
$tuning = array_values(array_diff($answerable, $heldOut));
$shown = [
    'Anciennes' => $groups[QuestionGroups::PREVIOUS],
    'Nouvelles' => $groups[QuestionGroups::ADDED],
    'Réglage (toutes, sans les gardées à part)' => $tuning,
    'Gardées à part' => $heldOut,
];

foreach (['simple', 'multi', 'synonym', 'table'] as $category) {
    $shown["Catégorie {$category} (réglage)"] = array_values(array_intersect($tuning, array_map(fn ($question): string => $question->id, $set->inCategory($category))));
}

$sent = fn (array $measure, int $depth, array $ids): array => array_combine($ids, array_map(fn (string $id): array => $measure['rows'][$id]['selections'][$depth]['ranks'], $ids));
$full = fn (array $measure, string $field, array $ids): array => array_combine($ids, array_map(fn (string $id): array => $measure['rows'][$id][$field], $ids));
$list = fn (array $measure, string $name, array $ids): array => array_combine($ids, array_map(fn (string $id): array => $measure['rows'][$id]['lists'][$name], $ids));
$configs = [];

foreach ($measures as $candidates => $measure) {
    foreach (DEPTHS as $depth) {
        $configs["{$candidates} cand. / {$depth} extr."] = [$measure, $depth, $candidates];
    }
}

$percent = fn (int $part, int $of): string => sprintf('%d/%d (%s %%)', $part, $of, number_format(100 * $part / max(1, $of), 1, ',', ''));
$decimal = fn (float $value, int $digits = 1): string => number_format($value, $digits, ',', ' ');
$table = function (array $head, array $rows): void {
    echo '| '.implode(' | ', $head).' |'.PHP_EOL.'|'.str_repeat('---|', count($head)).PHP_EOL;

    foreach ($rows as $row) {
        echo '| '.implode(' | ', $row).' |'.PHP_EOL;
    }

    echo PHP_EOL;
};

echo '### A. Synthèse (questions de réglage, '.count($tuning).")\n\n";
$rows = [];

foreach ($configs as $name => [$measure, $depth]) {
    $ranks = $sent($measure, $depth, $tuning);
    $recall = RetrievalMetrics::recall($ranks, $depth);
    $old = RetrievalMetrics::recall($sent($measure, $depth, $shown['Anciennes']), $depth);
    $changes = RetrievalMetrics::compare($sent($reference, DEPTHS[0], $tuning), DEPTHS[0], $ranks, $depth);
    $rows[] = [
        $name,
        $percent($old['hits'], $old['questions']),
        $percent($recall['hits'], $recall['questions']),
        $percent($recall['complete'], $recall['questions']),
        $decimal(RetrievalMetrics::meanReciprocalRank($full($measure, 'fused_ranks', $tuning)), 3),
        count($changes['improved']).' / '.count($changes['unchanged']).' / '.count($changes['degraded']),
    ];
}

$table(['Réglage', 'Rappel anciennes', 'Rappel réglage', 'Tous les passages', 'MRR (fusion)', 'Améliorées / inchangées / dégradées'], $rows);

echo "Questions qui changent par rapport à 10 candidats / 4 extraits :\n\n";

foreach ($configs as $name => [$measure, $depth]) {
    $changes = RetrievalMetrics::compare($sent($reference, DEPTHS[0], $answerable), DEPTHS[0], $sent($measure, $depth, $answerable), $depth);
    $mark = fn (array $ids): string => $ids === [] ? 'aucune' : implode(', ', array_map(fn (string $id): string => in_array($id, $heldOut, true) ? "{$id} (à part)" : $id, $ids));
    echo "- {$name} : gagnées ".$mark($changes['improved']).' ; perdues '.$mark($changes['degraded']).PHP_EOL;
}

echo "\n### B. Rappel des extraits envoyés par groupe (au moins un bon passage ; entre parenthèses : tous)\n\n";
$rows = [];

foreach ($shown as $group => $ids) {
    $row = ["{$group} (".count($ids).')'];

    foreach ($configs as [$measure, $depth]) {
        $recall = RetrievalMetrics::recall($sent($measure, $depth, $ids), $depth);
        $row[] = "{$recall['hits']} ({$recall['complete']})";
    }

    $rows[] = $row;
}

$table(['Groupe', ...array_keys($configs)], $rows);

echo "### C. Rappel des candidats avant sélection (questions de réglage, au moins un bon passage / tous)\n\n";

foreach ($measures as $candidates => $measure) {
    foreach (['vector', 'keywords', 'synonyms'] as $name) {
        foreach ($tuning as $id) {
            foreach ($measure['rows'][$id]['lists'][$name] as $passage => $rank) {
                $deep = $deepest['rows'][$id]['lists'][$name][$passage];

                if ($rank !== ($deep !== null && $deep <= $candidates ? $deep : null)) {
                    fwrite(STDERR, "Attention : la liste {$name} de {$id} à {$candidates} candidats n'est pas le début de la plus profonde.\n");
                }
            }
        }
    }
}

$rows = [];
$cell = function (array $ranks, int $depth): string {
    $recall = RetrievalMetrics::recall($ranks, $depth);

    return "{$recall['hits']} / {$recall['complete']}";
};

foreach (['vector' => 'Sens seul', 'keywords' => 'Mots-clés seuls', 'synonyms' => 'Synonymes seuls'] as $name => $title) {
    $rows[] = [$title, ...array_map(fn (int $depth): string => $cell($list($deepest, $name, $tuning), $depth), $candidateDepths)];
}

$union = array_combine($tuning, array_map(fn (string $id): array => RetrievalMetrics::bestRanks(array_values($deepest['rows'][$id]['lists'])), $tuning));
$rows[] = ['Réunion des trois listes', ...array_map(fn (int $depth): string => $cell($union, $depth), $candidateDepths)];

foreach ($measures as $candidates => $measure) {
    $rows[] = ["Fusion RRF, {$candidates} candidats", ...array_map(fn (int $depth): string => $cell($full($measure, 'fused_ranks', $tuning), $depth), $candidateDepths)];
}

$table(['Liste (sur '.count($tuning).')', ...array_map(fn (int $depth): string => "profondeur {$depth}", $candidateDepths)], $rows);

echo "### D. Questions critiques (rang de chaque passage attendu ; « – » = absent)\n\n";
$format = fn (array $ranks): string => implode(', ', array_map(fn (?int $rank): string => $rank === null ? '–' : (string) $rank, $ranks));
$rows = [];

foreach (WATCHED as $id) {
    $row = [$id];

    foreach (['vector', 'keywords', 'synonyms'] as $name) {
        $row[] = $format($deepest['rows'][$id]['lists'][$name]) ?: '–';
    }

    foreach ($measures as $measure) {
        $row[] = $format($measure['rows'][$id]['fused_ranks']);
    }

    foreach ($configs as [$measure, $depth]) {
        $row[] = RetrievalMetrics::recall([$id => $measure['rows'][$id]['selections'][$depth]['ranks']], $depth)['complete'] === 1
            ? 'oui'
            : (RetrievalMetrics::recall([$id => $measure['rows'][$id]['selections'][$depth]['ranks']], $depth)['hits'] === 1 ? 'en partie' : 'non');
    }

    $rows[] = $row;
}

$table(['Question', 'Sens', 'Mots-clés', 'Synonymes', ...array_map(fn (int $n): string => "Fusion {$n}", array_keys($measures)), ...array_keys($configs)], $rows);

echo "Questions sans réponse et illisible (aucun passage attendu à classer) : extraits envoyés différents de la référence.\n\n";
$silent = [...array_map(fn ($question): string => $question->id, $set->inCategory('absent')), 'U01'];

foreach ($configs as $name => [$measure, $depth]) {
    $changed = array_filter($silent, fn (string $id): bool => $measure['rows'][$id]['selections'][$depth]['documents'] !== $reference['rows'][$id]['selections'][DEPTHS[0]]['documents']);
    echo "- {$name} : ".($changed === [] ? 'aucune' : count($changed).' sur '.count($silent).' ('.implode(', ', $changed).')').PHP_EOL;
}

$costs = $options['costs'] === '' ? null : $read(__DIR__.'/results/prompt-cost-'.basename($options['costs']).'.json');
$ids = array_keys($reference['rows']);
$spread = fn (array $values, int $digits = 1): string => $decimal(RetrievalMetrics::percentile($values, 50), $digits).' / '.$decimal(RetrievalMetrics::percentile($values, 95), $digits);
$key = fn (array $selection): string => sha1((string) json_encode($selection['messages']));

echo "\n### E. Temps mesurés en local, médiane / p95 sur ".count($ids)." questions\n\n";
$rows = [];

foreach ($configs as $name => [$measure, $depth]) {
    $selections = array_map(fn (string $id): array => $measure['rows'][$id]['selections'][$depth], $ids);
    $row = [
        $name,
        $spread(array_column($selections, 'search_ms')),
        $spread(array_column($selections, 'build_ms'), 2),
        $spread(array_column($selections, 'characters'), 0),
    ];

    if ($costs !== null) {
        $warm = array_map(fn (array $selection): array => $costs['prompts'][$key($selection)]['warm'], $selections);
        $tokens = array_map(fn (array $read): int => $read['tokens'] - $costs['marker_tokens'], $warm);
        $variable = array_map(fn (int $count): int => $count - VM_REUSED_TOKENS, $tokens);
        $row[] = $spread($tokens, 0);
        $row[] = $spread(array_map(fn (array $read): float => $read['ms'] / 1000, $warm));

        foreach (VM_TOKENS_PER_SECOND as $speed) {
            $row[] = $spread(array_map(fn (int $count): float => $count / $speed, $variable));
        }
    }

    $rows[] = $row;
}

$head = ['Réglage', 'Recherche (ms)', 'Construction du prompt (ms)', 'Caractères des extraits'];

if ($costs !== null) {
    array_push($head, 'Tokens du prompt (mesurés)', 'Lecture locale, début réutilisé (s, mesurée)', ...array_map(fn (int $speed): string => "VM à {$speed} tok/s (s, ESTIMÉ)", VM_TOKENS_PER_SECOND));
}

$table($head, $rows);
echo 'Embedding de la question (ms, commun aux réglages) : '.$spread(array_map(fn (string $id): float => $reference['rows'][$id]['embed_ms'], $ids)).'.'.PHP_EOL.PHP_EOL;

if ($costs === null) {
    exit(0);
}

echo "### F. Surcoût du cinquième extrait (même question, 5 moins 4), médiane / p95\n\n";
$rows = [];

foreach ($measures as $candidates => $measure) {
    $delta = fn (Closure $of): array => array_map(fn (string $id): float => $of($costs['prompts'][$key($measure['rows'][$id]['selections'][5])]['warm']) - $of($costs['prompts'][$key($measure['rows'][$id]['selections'][4])]['warm']), $ids);
    $tokens = $delta(fn (array $read): float => (float) $read['tokens']);
    $rows[] = [
        "{$candidates} candidats",
        $spread($tokens, 0),
        $spread($delta(fn (array $read): float => $read['ms'] / 1000)),
        ...array_map(fn (int $speed): string => $spread(array_map(fn (float $count): float => $count / $speed, $tokens)), VM_TOKENS_PER_SECOND),
    ];
}

$table(['Réglage', 'Tokens (mesurés)', 'Lecture locale (s, mesurée)', ...array_map(fn (int $speed): string => "VM à {$speed} tok/s (s, ESTIMÉ)", VM_TOKENS_PER_SECOND)], $rows);

$pairs = array_filter($costs['prompts'], fn (array $row): bool => isset($row['cold']));
echo '### G. Effet de la réutilisation du début du prompt ('.count($pairs)." prompts mesurés des deux façons, médiane / p95)\n\n";
$table(['Mesure locale', 'Secondes'], [
    ['Début réutilisé (consigne fixe en mémoire)', $spread(array_map(fn (array $row): float => $row['warm']['ms'] / 1000, array_values($pairs)))],
    ['Sans réutilisation', $spread(array_map(fn (array $row): float => $row['cold']['ms'] / 1000, array_values($pairs)))],
    ['Gain de la réutilisation', $spread(array_map(fn (array $row): float => ($row['cold']['ms'] - $row['warm']['ms']) / 1000, array_values($pairs)))],
]);
