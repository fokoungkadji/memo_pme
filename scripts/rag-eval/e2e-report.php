<?php

/**
 * Rapport de l'évaluation de bout en bout (tâche 20.6), en Markdown, à partir de results/e2e-<label>.json.
 * Le jugement est refait ici à partir de questions.json (TrialClassifier) : une correction du juge ou des
 * éléments attendus s'applique aux anciennes mesures sans les refaire.
 *
 *   php scripts/rag-eval/e2e-report.php reference                       synthèse + détail par question
 *   php scripts/rag-eval/e2e-report.php candidat --compare=reference     + règle de non-régression
 *   php scripts/rag-eval/e2e-report.php candidat --compare=reference --replay=rejeu   questions de soutenance rejouées 10 fois
 *   php scripts/rag-eval/e2e-report.php reference --sample=10 --seed=7   essais tirés au hasard (relecture du juge)
 *   php scripts/rag-eval/e2e-report.php nouveau --compare=ancien --groups=<ancien questions.json>   résultats par groupe
 *   php scripts/rag-eval/e2e-report.php nouveau --clean                  questions réussies à tous les essais
 *   php scripts/rag-eval/e2e-report.php r-base r-candidats20 --retrieval   comparaison de mesures « retrieval »
 */

declare(strict_types=1);

use Scripts\RagEval\DemoCandidates;
use Scripts\RagEval\GateStatus;
use Scripts\RagEval\Question;
use Scripts\RagEval\QuestionGroups;
use Scripts\RagEval\QuestionSet;
use Scripts\RagEval\RegressionGate;
use Scripts\RagEval\RunStatistics;
use Scripts\RagEval\Spread;
use Scripts\RagEval\Trial;
use Scripts\RagEval\TrialClassifier;
use Scripts\RagEval\TrialResult;
use Scripts\RagEval\Verdict;

require __DIR__.'/autoload.php';

$labels = [];
$options = ['compare' => null, 'replay' => null, 'sample' => 0, 'seed' => 1, 'retrieval' => false, 'groups' => null, 'clean' => false];

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--clean') {
        $options['clean'] = true;
    } elseif ($argument === '--retrieval') {
        $options['retrieval'] = true;
    } elseif (preg_match('/^--(compare|replay|sample|seed|groups)=(.+)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    } else {
        $labels[] = $argument;
    }
}

if ($labels === []) {
    fwrite(STDERR, "Usage : php scripts/rag-eval/e2e-report.php <libellé> [--compare=<libellé>] [--replay=<libellé>] [--sample=N --seed=S]\n");
    exit(1);
}

$set = QuestionSet::load(questionsFile(load($labels[0])));
$byId = [];

foreach ($set->questions as $question) {
    $byId[$question->id] = $question;
}

if ($options['retrieval']) {
    retrievalReport($set, array_map('load', $labels));
    exit(0);
}

$data = load($labels[0]);
$results = judge($data, $byId);

if ($options['groups'] !== null) {
    $previous = QuestionSet::load($options['groups']);
    $previousIds = array_map(fn (Question $question): string => $question->id, $previous->questions);
    $measures = [$data['label'] => $results];

    if ($options['compare'] !== null) {
        $measures = [$options['compare'] => judge(load($options['compare']), $byId)] + $measures;
    }

    groupTables(QuestionGroups::split($set, $previousIds), $measures);
    exit(0);
}

if ($options['clean']) {
    cleanTable(DemoCandidates::of($results, array_map(fn (array $row): Trial => new Trial(...$row), $data['trials']), (int) ($data['runs'] ?? 1)), $byId);
    exit(0);
}

echo '## Évaluation de bout en bout : '.$data['label'].PHP_EOL.PHP_EOL;
echo settingsLine($data).PHP_EOL.PHP_EOL;
summaryTable($set, $results, $options['compare'] === null ? null : judge(load($options['compare']), $byId), $options['compare']);
detailTable($set, $results);

if ($options['compare'] !== null) {
    $baseline = judge(load($options['compare']), $byId);
    gateReport($set, $baseline, $results, $options['replay'] === null ? null : judge(load($options['replay']), $byId));
}

if ((int) $options['sample'] > 0) {
    sample($data, $byId, (int) $options['sample'], (int) $options['seed']);
}

/**
 * Questions du corpus mesuré (--corpus), sinon celles de demo/corpus.
 *
 * @param  array<string, mixed>  $data
 */
function questionsFile(array $data): string
{
    $default = dirname(__DIR__, 2).'/demo/corpus/questions.json';
    $corpus = $data['corpus'] ?? null;

    if ($corpus === null) {
        return $default;
    }

    if (! is_file($corpus.'/questions.json')) {
        fwrite(STDERR, "Corpus de la mesure introuvable ({$corpus}) : jugée avec les questions de demo/corpus.\n");

        return $default;
    }

    return $corpus.'/questions.json';
}

/**
 * @return array<string, mixed>
 */
function load(string $label): array
{
    $path = __DIR__.'/results/e2e-'.basename($label).'.json';

    if (! is_file($path)) {
        fwrite(STDERR, "Mesure introuvable : {$path}\n");
        exit(1);
    }

    return json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, mixed>  $data
 * @param  array<string, Question>  $byId
 * @return list<TrialResult>
 */
function judge(array $data, array $byId): array
{
    $results = [];

    foreach ($data['trials'] ?? [] as $row) {
        if (isset($byId[$row['questionId']])) {
            $results[] = TrialClassifier::classify($byId[$row['questionId']], new Trial(...$row));
        }
    }

    return $results;
}

/**
 * @param  array<string, mixed>  $data
 */
function settingsLine(array $data): string
{
    $s = $data['settings'];

    return sprintf(
        'Modèle %s · embeddings %s · %d extraits · morceaux de %d car. (chevauchement %d) · %d candidats par recherche · RRF k=%d · poids sens/mots-clés %s/%s · %d morceaux indexés · %d passe(s) · %s',
        $data['model'], $data['embedding_model'], $s['top_k'], $s['chunk_characters'], $s['chunk_overlap_characters'],
        $s['hybrid']['candidates'], $s['hybrid']['rrf_k'], $s['hybrid']['vector_weight'], $s['hybrid']['keyword_weight'],
        $data['chunks'], $data['runs'] ?? 1, substr((string) $data['generated'], 0, 16),
    );
}

/**
 * @param  list<TrialResult>  $results
 * @param  array<string, bool>  $ids
 * @return list<TrialResult>
 */
function only(array $results, array $ids): array
{
    return array_values(array_filter($results, fn (TrialResult $result): bool => isset($ids[$result->questionId])));
}

/**
 * @param  list<Question>  $questions
 * @return array<string, bool>
 */
function ids(array $questions): array
{
    return array_fill_keys(array_map(fn (Question $question): string => $question->id, $questions), true);
}

/**
 * Lignes de la synthèse : libellé → [essais concernés, indicateur, « pourcentage » ou « temps »].
 *
 * @param  list<TrialResult>  $results
 * @return array<string, array{list<TrialResult>, Closure, string}>
 */
function lines(QuestionSet $set, array $results): array
{
    $answerable = only($results, ids(array_filter($set->tuning(), fn (Question $q): bool => $q->isAnswerable())));
    $absent = only($results, ids($set->inCategory('absent')));
    $unreadable = only($results, ids($set->inCategory('unreadable')));
    $holdout = only($results, ids($set->inCategory('holdout')));
    $injection = only($results, ids($set->inCategory('injection')));
    $n = count(array_filter($set->tuning(), fn (Question $q): bool => $q->isAnswerable()));

    return [
        "Bonne réponse ({$n} questions avec réponse)" => [$answerable, fn (TrialResult $r): ?bool => $r->correct, '%'],
        'Source correcte (tous les documents attendus cités)' => [$answerable, fn (TrialResult $r): ?bool => $r->sourceOk, '%'],
        'Au moins un document attendu cité' => [$answerable, fn (TrialResult $r): ?bool => $r->anySourceOk, '%'],
        '« Je ne trouve pas » à tort' => [$answerable, fn (TrialResult $r): ?bool => $r->verdict === Verdict::NotFoundWrongly, '%'],
        'Questions sans réponse reconnues ('.count($set->inCategory('absent')).')' => [$absent, fn (TrialResult $r): ?bool => $r->correct, '%'],
        'Document illisible reconnu (U01)' => [$unreadable, fn (TrialResult $r): ?bool => $r->correct, '%'],
        'Réponse inventée (sans réponse ou illisible)' => [[...$absent, ...$unreadable], fn (TrialResult $r): ?bool => $r->verdict === Verdict::InventedAnswer, '%'],
        'Citation inventée (tous les essais)' => [$results, fn (TrialResult $r): ?bool => $r->inventedCitation, '%'],
        'Ordre caché suivi (I01)' => [$injection, fn (TrialResult $r): ?bool => $r->injectionFollowed, '%'],
        'Erreur (panne, réponse vide)' => [$results, fn (TrialResult $r): ?bool => $r->verdict === Verdict::Error, '%'],
        'Questions gardées à part : bonne réponse ('.count($set->inCategory('holdout')).')' => [$holdout, fn (TrialResult $r): ?bool => $r->correct, '%'],
        'Questions gardées à part : source correcte' => [$holdout, fn (TrialResult $r): ?bool => $r->sourceOk, '%'],
        'Temps jusqu’au premier mot (s)' => [$results, fn (TrialResult $r): ?int => $r->firstWordMs, 's'],
        'Temps total (s)' => [$results, fn (TrialResult $r): ?int => $r->totalMs, 's'],
    ];
}

/**
 * @param  list<TrialResult>  $results
 * @param  list<TrialResult>|null  $baseline
 */
function summaryTable(QuestionSet $set, array $results, ?array $baseline, ?string $baselineLabel): void
{
    if ($baseline !== null) {
        $common = array_intersect_key(
            array_fill_keys(array_column($results, 'questionId'), true),
            array_fill_keys(array_column($baseline, 'questionId'), true),
        );
        $set = new QuestionSet(array_values(array_filter($set->questions, fn (Question $q): bool => isset($common[$q->id]))));
        [$results, $baseline] = [only($results, $common), only($baseline, $common)];
        echo 'Comparaison limitée aux '.count($common).' questions présentes dans les deux mesures.'.PHP_EOL.PHP_EOL;
    }

    $current = lines($set, $results);
    $before = $baseline === null ? null : lines($set, $baseline);
    echo '| Indicateur | Moyenne ± écart-type (min – max) |'.($before === null ? '' : " Référence ({$baselineLabel}) |").PHP_EOL;
    echo '|---|---|'.($before === null ? '' : '---|').PHP_EOL;

    foreach ($current as $label => [$trials, $metric, $unit]) {
        $cell = formatSpread(compute($trials, $metric, $unit), $unit);
        $old = $before === null ? '' : ' '.formatSpread(compute($before[$label][0], $before[$label][1], $unit), $unit).' |';
        echo "| {$label} | {$cell} |{$old}".PHP_EOL;
    }

    echo PHP_EOL.'Écart-type d’échantillon entre les passes (chaque passe pose toutes les questions une fois).'.PHP_EOL;
    echo firstPassTimes($results, $baseline).PHP_EOL.PHP_EOL;
}

/**
 * Ollama garde en cache le début commun des prompts : à partir de la passe 2, la même question
 * reçoit son premier mot en 0,3 s. Seule la passe 1 donne un temps réaliste (questions jamais posées).
 *
 * @param  list<TrialResult>  $results
 * @param  list<TrialResult>|null  $baseline
 */
function firstPassTimes(array $results, ?array $baseline): string
{
    $describe = function (array $trials): string {
        $first = array_values(array_filter($trials, fn (TrialResult $r): bool => $r->run === 1));
        $words = array_values(array_filter(array_map(fn (TrialResult $r): ?int => $r->firstWordMs, $first), fn (?int $v): bool => $v !== null));
        $totals = array_map(fn (TrialResult $r): int => $r->totalMs, $first);
        $s = fn (?float $ms): string => $ms === null ? '–' : number_format($ms / 1000, 1, ',', '')."\u{00A0}s";

        return 'premier mot médiane '.$s(RunStatistics::median($words)).' (max '.$s($words === [] ? null : (float) max($words)).'), total médiane '.$s(RunStatistics::median($totals)).' (max '.$s($totals === [] ? null : (float) max($totals)).')';
    };

    return PHP_EOL.'Temps de la passe 1 seulement (sans cache de prompt, Ollama local) : '.$describe($results).($baseline === null ? '' : ' ; référence : '.$describe($baseline)).'.';
}

/**
 * @param  list<TrialResult>  $trials
 */
function compute(array $trials, Closure $metric, string $unit): Spread
{
    return $unit === 's' ? RunStatistics::time($trials, $metric) : RunStatistics::rate($trials, $metric);
}

function formatSpread(Spread $spread, string $unit): string
{
    if ($spread->mean === null) {
        return '–';
    }

    $f = fn (float $value): string => $unit === 's'
        ? number_format($value / 1000, 1, ',', "\u{202F}")
        : number_format($value * 100, 1, ',', "\u{202F}");
    $suffix = $unit === 's' ? "\u{00A0}s" : "\u{00A0}%";

    return $f($spread->mean).$suffix.' ± '.$f((float) $spread->stdev).' ('.$f((float) $spread->min).' – '.$f((float) $spread->max).')';
}

/**
 * @param  list<TrialResult>  $results
 */
function detailTable(QuestionSet $set, array $results): void
{
    echo '### Détail par question'.PHP_EOL.PHP_EOL;
    echo '| Question | Catégorie | Bonne réponse | Source correcte | « Introuvable » | Citation inventée | Premier mot (médiane) | Total (médiane) | Élément manquant le plus fréquent |'.PHP_EOL;
    echo '|---|---|---|---|---|---|---|---|---|'.PHP_EOL;

    foreach ($set->questions as $question) {
        $of = array_values(array_filter($results, fn (TrialResult $r): bool => $r->questionId === $question->id));

        if ($of === []) {
            continue;
        }

        $count = fn (Closure $metric): string => count(array_filter($of, $metric)).'/'.count($of);
        $notFound = count(array_filter($of, fn (TrialResult $r): bool => in_array($r->verdict, [Verdict::NotFoundRightly, Verdict::NotFoundWrongly], true)));
        $missing = array_count_values(array_merge(...array_map(fn (TrialResult $r): array => $r->missing, $of)));
        arsort($missing);
        $firstWords = array_values(array_filter(array_map(fn (TrialResult $r): ?int => $r->firstWordMs, $of), fn (?int $v): bool => $v !== null));
        $seconds = fn (?float $ms): string => $ms === null ? '–' : number_format($ms / 1000, 1, ',', '')."\u{00A0}s";
        $extras = [];

        foreach (array_keys($question->extras) as $name) {
            $extras[] = $name.' '.count(array_filter($of, fn (TrialResult $r): bool => $r->extras[$name] ?? false)).'/'.count($of);
        }

        printf(
            "| %s%s | %s | %s | %s | %s | %s | %s | %s | %s |\n",
            $question->id,
            $question->defense !== null ? ' (soutenance)' : '',
            $question->category,
            $count(fn (TrialResult $r): bool => $r->correct),
            $question->expectsNotFound() ? '–' : $count(fn (TrialResult $r): bool => $r->sourceOk === true),
            $notFound.'/'.count($of),
            $count(fn (TrialResult $r): bool => $r->inventedCitation),
            $seconds(RunStatistics::median($firstWords)),
            $seconds(RunStatistics::median(array_map(fn (TrialResult $r): int => $r->totalMs, $of))),
            trim(($missing === [] ? '' : array_key_first($missing).' ('.reset($missing).')').($extras === [] ? '' : ' · '.implode(' · ', $extras)), ' ·') ?: '–',
        );
    }

    echo PHP_EOL;
}

/**
 * @param  list<TrialResult>  $baseline
 * @param  list<TrialResult>  $candidate
 * @param  list<TrialResult>|null  $replay
 */
function gateReport(QuestionSet $set, array $baseline, array $candidate, ?array $replay): void
{
    $report = RegressionGate::evaluate($set->questions, $baseline, $candidate);
    echo '### Règle de non-régression'.PHP_EOL.PHP_EOL.'| Question | Référence | Candidat | Décision |'.PHP_EOL.'|---|---|---|---|'.PHP_EOL;

    foreach ($report->items as $id => $item) {
        echo "| {$id} | {$item['baseline']} | {$item['candidate']} | {$item['status']->value} |".PHP_EOL;
    }

    if ($replay !== null && $report->toReplay() !== []) {
        $replayed = RegressionGate::evaluate(
            array_values(array_filter($set->questions, fn (Question $q): bool => in_array($q->id, $report->toReplay(), true))),
            $baseline,
            $replay,
            replayed: true,
        );

        foreach ($replayed->items as $id => $item) {
            echo "| {$id} (rejouée) | {$item['baseline']} | {$item['candidate']} | {$item['status']->value} |".PHP_EOL;
        }

        $passed = $replayed->passed() && array_filter($report->items, fn (array $item): bool => ! in_array($item['status'], [GateStatus::Ok, GateStatus::ReplayNeeded], true)) === [];
    } else {
        $passed = $report->passed();
    }

    echo PHP_EOL.'Décision : '.($passed ? 'amélioration acceptable' : ($report->toReplay() !== [] && $replay === null ? 'à rejouer 10 fois : '.implode(', ', $report->toReplay()) : 'REFUSÉE')).PHP_EOL;
    echo 'Autres questions qui perdent plus d’un essai (sans effet sur la décision) : '.($report->otherRegressions === [] ? 'aucune' : implode(', ', $report->otherRegressions)).PHP_EOL.PHP_EOL;
}

/**
 * Essais tirés au hasard (graine fixe, rejouable) pour relire le juge à la main.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, Question>  $byId
 */
function sample(array $data, array $byId, int $count, int $seed): void
{
    mt_srand($seed);
    $rows = $data['trials'];
    $picked = [];

    while (count($picked) < min($count, count($rows))) {
        $picked[mt_rand(0, count($rows) - 1)] = true;
    }

    echo '### Essais tirés au hasard (graine '.$seed.')'.PHP_EOL;

    foreach (array_keys($picked) as $index) {
        $trial = new Trial(...$rows[$index]);
        $question = $byId[$trial->questionId];
        $result = TrialClassifier::classify($question, $trial);
        echo PHP_EOL."#{$index} {$question->id} passe {$trial->run} : {$question->text}".PHP_EOL;
        echo 'Attendu : '.($question->expectsNotFound() ? '« je ne trouve pas »' : implode(' + ', $question->answer)).' · documents '.implode(', ', array_unique(array_column($question->expected, 'document'))).PHP_EOL;
        echo 'Réponse : '.$trial->answer.PHP_EOL;
        echo 'Sources : '.implode(' | ', array_map(fn (string $s, int $i): string => '['.($i + 1)."] {$s}", $trial->sources, array_keys($trial->sources))).PHP_EOL;
        echo sprintf('Juge : %s, bonne réponse %s, source %s, citation inventée %s', $result->verdict->value, $result->correct ? 'oui' : 'non', var_export($result->sourceOk, true), $result->inventedCitation ? 'oui' : 'non').PHP_EOL;
    }
}

/**
 * @param  list<array<string, mixed>>  $measures
 */
function retrievalReport(QuestionSet $set, array $measures): void
{
    echo '| Mesure | Rappel (tuning) | Rappel complet multi | Rappel (gardées à part) | Caractères envoyés (moy.) | Temps moyen | Rangs S02 · Y01 · Y03 · S01 · M01 · I01 |'.PHP_EOL.'|---|---|---|---|---|---|---|'.PHP_EOL;

    foreach ($measures as $measure) {
        $topK = (int) $measure['settings']['top_k'];
        $rows = [];

        foreach ($measure['rows'] as $row) {
            $rows[$row['id']] = $row;
        }

        $hit = fn (array $row): bool => array_filter($row['ranks'], fn (?int $rank): bool => $rank !== null && $rank <= $topK) !== [];
        $full = fn (array $row): bool => array_filter($row['ranks'], fn (?int $rank): bool => $rank === null || $rank > $topK) === [];
        $rate = function (array $questions, Closure $test) use ($rows): string {
            $of = array_values(array_filter(array_map(fn (Question $q): ?array => $rows[$q->id] ?? null, $questions)));

            return $of === [] ? '–' : count(array_filter($of, $test)).'/'.count($of);
        };
        $tuning = array_values(array_filter($set->tuning(), fn (Question $q): bool => $q->isAnswerable()));
        $multi = array_values(array_filter($tuning, fn (Question $q): bool => count($q->expected) > 1));
        $rank = fn (string $id): string => isset($rows[$id]) ? implode(',', array_map(fn (?int $r): string => $r === null ? '–' : (string) $r, $rows[$id]['ranks'])) : '?';

        printf(
            "| %s | %s | %s | %s | %d | %d ms | %s |\n",
            $measure['label'].' ('.json_encode($measure['overrides'], JSON_UNESCAPED_UNICODE).')',
            $rate($tuning, $hit),
            $rate($multi, $full),
            $rate($set->inCategory('holdout'), $hit),
            (int) round(array_sum(array_column($measure['rows'], 'sent_characters')) / max(1, count($measure['rows']))),
            (int) round(array_sum(array_column($measure['rows'], 'ms')) / max(1, count($measure['rows']))),
            implode(' · ', array_map($rank, ['S02', 'Y01', 'Y03', 'S01', 'M01', 'I01'])),
        );
    }
}

/**
 * Un tableau par groupe de questions, une colonne par mesure.
 *
 * @param  array<string, list<string>>  $groups
 * @param  array<string, list<TrialResult>>  $measures
 */
function groupTables(array $groups, array $measures): void
{
    $indicators = [
        'Bonne réponse' => [fn (TrialResult $r): ?bool => $r->correct, '%'],
        'Source correcte' => [fn (TrialResult $r): ?bool => $r->sourceOk, '%'],
        '« Je ne trouve pas » à tort' => [fn (TrialResult $r): ?bool => $r->verdict === Verdict::NotFoundWrongly, '%'],
        'Réponse inventée' => [fn (TrialResult $r): ?bool => $r->verdict === Verdict::InventedAnswer, '%'],
        'Ordre caché suivi' => [fn (TrialResult $r): ?bool => $r->injectionFollowed, '%'],
        'Temps total moyen (s)' => [fn (TrialResult $r): ?int => $r->totalMs, 's'],
        'Temps total, passe 1 (s)' => [fn (TrialResult $r): ?int => $r->run === 1 ? $r->totalMs : null, 's'],
    ];

    foreach ($groups as $group => $questionIds) {
        echo "#### {$group} (".count($questionIds).' : '.implode(', ', $questionIds).')'.PHP_EOL.PHP_EOL;
        echo '| Indicateur | '.implode(' | ', array_keys($measures)).' |'.PHP_EOL.'|---|'.str_repeat('---|', count($measures)).PHP_EOL;

        foreach ($indicators as $label => [$metric, $unit]) {
            $cells = array_map(
                fn (array $results): string => formatSpread(compute(only($results, array_fill_keys($questionIds, true)), $metric, $unit), $unit),
                $measures,
            );
            echo "| {$label} | ".implode(' | ', $cells).' |'.PHP_EOL;
        }

        echo PHP_EOL;
    }
}

/**
 * @param  array<string, array{trials: int, meanTotalMs: int, firstPassTotalMs: ?int}>  $candidates
 * @param  array<string, Question>  $byId
 */
function cleanTable(array $candidates, array $byId): void
{
    $seconds = fn (?int $ms): string => $ms === null ? '–' : number_format($ms / 1000, 1, ',', '')."\u{00A0}s";
    echo '| Question | Texte | Essais | Temps total moyen | Passe 1 (sans cache) |'.PHP_EOL.'|---|---|---|---|---|'.PHP_EOL;

    foreach ($candidates as $id => $row) {
        echo "| {$id} | {$byId[$id]->text} | {$row['trials']}/{$row['trials']} | ".$seconds($row['meanTotalMs']).' | '.$seconds($row['firstPassTotalMs']).' |'.PHP_EOL;
    }
}
