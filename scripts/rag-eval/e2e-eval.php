<?php

/**
 * Évaluation de bout en bout du RAG (tâche 20.6) : chaque question de demo/corpus/questions.json passe par
 * la VRAIE chaîne AskQuestion (recherche hybride, RagPromptBuilder, file, modèle d'Ollama, citations,
 * « je ne trouve pas », enregistrement), plusieurs fois. Les essais sont posés par PASSES (passe 1 = toutes
 * les questions, puis passe 2…) : l'écart entre passes mesure la variabilité du modèle.
 *
 * Seules les observations brutes sont enregistrées (réponse, issue, sources, citations, temps) ; le
 * jugement est refait par e2e-report.php à partir de questions.json (TrialClassifier).
 *
 * Mode « retrieval » : une seule passe, recherche seule (QuestionEmbedder + ChunkRetriever, les vraies
 * classes) : rang du premier bon passage et rappel dans les extraits envoyés. Sert à trier les réglages
 * de la recherche en quelques minutes avant une évaluation complète.
 *
 * Exemples (Ollama local, mêmes modèles que la VM) :
 *   LLM_PROVIDER=ollama LLM_API_URL=http://localhost:11434 LLM_MODEL=llama3.2 \
 *   EMBED_PROVIDER=ollama EMBED_API_URL=http://localhost:11434 EMBED_MODEL=nomic-embed-text \
 *   php scripts/rag-eval/e2e-eval.php --label=reference --runs=5
 *   php scripts/rag-eval/e2e-eval.php --mode=retrieval --label=r-candidats20 --set=ai.rag.hybrid.candidates=20 --keep
 *   php scripts/rag-eval/e2e-eval.php --label=rejeu-s01 --questions=S01,M01 --runs=10 --keep
 *
 * --set=clé=valeur[,clé=valeur] change un réglage ai.rag.* pour cette mesure (jamais le .env). Les réglages
 * du découpage (chunk_*) imposent une nouvelle indexation : --keep est refusé s'ils diffèrent de la base.
 * --questions : all (défaut), tuning (sans les questions gardées à part), holdout, ou une liste d'ids.
 * --corpus=DOSSIER (documents/, sources/, questions.json) : un autre corpus que demo/corpus (tâche 25.3).
 * Sortie : results/e2e-<label>.json, écrit après chaque essai (une mesure coupée garde ses essais).
 */

declare(strict_types=1);

use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\RagPromptBuilder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Scripts\RagEval\CorpusLoader;
use Scripts\RagEval\EndToEndRunner;
use Scripts\RagEval\Question;
use Scripts\RagEval\QuestionSet;
use Scripts\RagEval\RetrievalProbe;

require __DIR__.'/autoload.php';

const EMAIL = 'e2e-eval@example.test';
const PROBED_TOP_KS = [4, 5];
const TIMING_REPEATS = 5;
const INDEX_SETTINGS = ['ai.rag.chunk_characters', 'ai.rag.chunk_max_characters', 'ai.rag.chunk_overlap_characters', 'ai.embeddings.model'];

$options = ['label' => 'e2e', 'db' => 'test_rag_eval', 'questions' => 'all', 'runs' => '5', 'keep' => false, 'mode' => 'answers', 'set' => '', 'corpus' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--keep') {
        $options['keep'] = true;
    } elseif (preg_match('/^--(label|db|questions|runs|mode|set|corpus)=(.*)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    } else {
        fwrite(STDERR, "Option inconnue : {$argument}\n");
        exit(1);
    }
}

if (! preg_match('/^(test|bench)_/', $options['db']) || ! preg_match('/^[\w.-]+$/', $options['label'])) {
    fwrite(STDERR, "Refus : la base doit commencer par test_ ou bench_, et le libellé être fait de lettres, chiffres, . _ -.\n");
    exit(1);
}

putenv('DB_DATABASE='.$options['db']);
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $options['db'];

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connectedDatabase = (string) config('database.connections.'.config('database.default').'.database');

if (! preg_match('/^(test|bench)_/', $connectedDatabase)) {
    fwrite(STDERR, "Refus : Laravel se connecte à la base « {$connectedDatabase} » (php artisan config:clear ? DB_URL ?).\n");
    exit(1);
}

config(['queue.default' => 'sync', 'ai.questions.per_minute' => 1000]);
$overrides = applyOverrides($options['set']);

$root = dirname(__DIR__, 2);
@mkdir(__DIR__.'/results', 0775, true);
$corpus = $options['corpus'] === '' ? $root.'/demo/corpus' : rtrim($options['corpus'], '/');
$set = QuestionSet::load($corpus.'/questions.json');
$questions = selectQuestions($set, $options['questions']);
$indexSettings = array_combine(INDEX_SETTINGS, array_map(fn (string $key): mixed => config($key), INDEX_SETTINGS));
$indexSettings['corpus'] = realpath($corpus);
$markerPath = __DIR__.'/results/.index-'.$options['db'].'.json';

$user = null;

if ($options['keep']) {
    $marker = is_file($markerPath) ? json_decode((string) file_get_contents($markerPath), true) : null;

    if ($marker !== $indexSettings) {
        fwrite(STDERR, "Refus de --keep : la base a été indexée avec d'autres réglages (".json_encode($marker)."). Relancer sans --keep.\n");
        exit(1);
    }

    $user = User::query()->where('email', EMAIL)->first();
}

if ($user === null) {
    @unlink($markerPath);
    $started = microtime(true);
    $user = CorpusLoader::load($corpus, EMAIL, fn (string $line) => print $line.PHP_EOL);
    file_put_contents($markerPath, json_encode($indexSettings));
    printf("Indexation : %.1f s, %d morceaux.\n", microtime(true) - $started, DB::table('document_chunks')->count());
}

$output = __DIR__.'/results/e2e-'.$options['label'].'.json';
$meta = [
    'label' => $options['label'],
    'corpus' => $corpus,
    'mode' => $options['mode'],
    'generated' => date('c'),
    'model' => config('ai.llm.model'),
    'embedding_model' => config('ai.embeddings.model'),
    'settings' => settingsSnapshot(),
    'overrides' => $overrides,
    'instructions' => RagPromptBuilder::INSTRUCTIONS,
    'chunks' => DB::table('document_chunks')->count(),
    'conditions' => conditions($corpus),
];

if ($options['mode'] === 'retrieval') {
    $rows = retrieval($user, $questions);
    file_put_contents($output, json_encode($meta + ['rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo PHP_EOL."Résultats : {$output}".PHP_EOL;
    exit(0);
}

// Une mesure interrompue (Ctrl+C, arrêt du processus) laisse une réservation en cours :
// sur ce compte de banc, elle bloquerait la première question pendant sa fenêtre de signe de vie.
CreditReservation::query()->whereBelongsTo($user)->where('status', 'reserved')->delete();

$runs = max(1, (int) $options['runs']);
$meta['runs'] = $runs;
$trials = [];
$runner = app(EndToEndRunner::class);
$failuresInARow = 0;

for ($run = 1; $run <= $runs; $run++) {
    foreach ($questions as $question) {
        $user->forceFill(['free_requests_left' => 1000])->save();
        $trial = $runner->run($user->refresh(), $question, $run);
        $trials[] = (array) $trial;
        printf("[passe %d/%d] %-4s %-17s %6s ms  %s\n", $run, $runs, $question->id, $trial->outcome ?? $trial->error, $trial->totalMs, mb_substr(str_replace("\n", ' ', $trial->answer), 0, 90));
        file_put_contents($output, json_encode($meta + ['trials' => $trials], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $failuresInARow = $trial->error === null ? 0 : $failuresInARow + 1;

        if ($failuresInARow >= 3) {
            fwrite(STDERR, "Arrêt : trois essais de suite en échec ({$trial->error}).\n");
            exit(1);
        }
    }
}

echo PHP_EOL."Résultats : {$output}".PHP_EOL."Rapport : php scripts/rag-eval/e2e-report.php {$options['label']}".PHP_EOL;

/**
 * @return array<string, string>
 */
function applyOverrides(string $raw): array
{
    $overrides = [];

    foreach (array_filter(explode(',', $raw)) as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');

        if (! str_starts_with($key, 'ai.rag.') || config($key) === null && ! str_starts_with($key, 'ai.rag.synonyms')) {
            fwrite(STDERR, "Réglage refusé (seulement ai.rag.* existants) : {$key}\n");
            exit(1);
        }

        $current = config($key);
        $typed = match (true) {
            is_bool($current) || in_array($value, ['true', 'false'], true) => $value === 'true',
            is_int($current) => (int) $value,
            is_float($current) => (float) $value,
            default => $value,
        };
        config([$key => $typed]);
        $overrides[$key] = $value;
    }

    return $overrides;
}

/**
 * @return array<string, mixed>
 */
function settingsSnapshot(): array
{
    return [
        'top_k' => config('ai.rag.top_k'),
        'chunk_characters' => config('ai.rag.chunk_characters'),
        'chunk_overlap_characters' => config('ai.rag.chunk_overlap_characters'),
        'hybrid' => config('ai.rag.hybrid'),
        'synonyms' => config('ai.rag.synonyms'),
        'context_tokens' => config('ai.llm.context_tokens'),
        'max_tokens' => config('ai.llm.max_tokens'),
        'temperature' => config('ai.llm.temperature'),
    ];
}

/**
 * @return list<Question>
 */
function selectQuestions(QuestionSet $set, string $wanted): array
{
    if ($wanted === 'all') {
        return $set->questions;
    }

    if ($wanted === 'tuning') {
        return $set->tuning();
    }

    if ($wanted === 'holdout') {
        return $set->inCategory('holdout');
    }

    $ids = array_map('trim', explode(',', $wanted));
    $found = array_values(array_filter($set->questions, fn (Question $question): bool => in_array($question->id, $ids, true)));

    if (count($found) !== count($ids)) {
        fwrite(STDERR, "Question inconnue dans : {$wanted}\n");
        exit(1);
    }

    return $found;
}

/**
 * Recherche seule (RetrievalProbe, les vraies classes) : listes séparées, fusion, extraits envoyés à
 * PROBED_TOP_KS et temps. `ranks`, `sent_*` et `ms` suivent le nombre d'extraits configuré.
 *
 * @param  list<Question>  $questions
 * @return list<array<string, mixed>>
 */
function retrieval(User $user, array $questions): array
{
    $probe = app(RetrievalProbe::class);
    $topK = (int) config('ai.rag.top_k');
    $topKs = array_values(array_unique([...PROBED_TOP_KS, $topK]));
    $rows = [];

    foreach ($questions as $question) {
        $row = $probe->probe($user, $question, $topKs, TIMING_REPEATS);
        $sent = $row['selections'][$topK];
        $rows[] = $row + [
            'sent_characters' => $sent['characters'],
            'sent_documents' => $sent['documents'],
            'ms' => (int) round($row['embed_ms'] + $sent['search_ms']),
        ];
        printf("%-4s %-10s rangs %-12s %4d car. envoyés  %.1f ms\n", $question->id, $question->category, implode(',', array_map(fn (?int $rank): string => $rank === null ? '–' : (string) $rank, $row['ranks'])), $sent['characters'], $sent['search_ms']);
    }

    return $rows;
}

/**
 * Conditions de la mesure : versions, commit et empreintes du corpus et de l'index (mêmes empreintes =
 * mêmes documents, mêmes morceaux et mêmes vecteurs).
 *
 * @return array<string, mixed>
 */
function conditions(string $corpus): array
{
    $files = [...glob($corpus.'/documents/*') ?: [], $corpus.'/questions.json'];
    sort($files);
    $index = hash_init('sha256');

    foreach (DB::table('document_chunks')->join('documents', 'documents.id', '=', 'document_chunks.document_id')
        ->orderBy('documents.original_name')->orderBy('document_chunks.position')
        ->selectRaw('documents.original_name, document_chunks.content, VEC_ToText(document_chunks.embedding) AS embedding_text')->cursor() as $chunk) {
        hash_update($index, $chunk->original_name."\0".$chunk->content."\0".$chunk->embedding_text."\0");
    }

    return [
        'php' => PHP_VERSION,
        'mariadb' => (string) DB::selectOne('SELECT VERSION() AS v')->v,
        'ollama' => ollamaVersion(),
        'commit' => trim((string) shell_exec('git -C '.escapeshellarg(dirname(__DIR__, 2)).' describe --always --dirty')),
        'corpus_sha256' => hash('sha256', implode('', array_map(fn (string $file): string => basename($file).hash_file('sha256', $file), $files))),
        'index_sha256' => hash_final($index),
        'documents' => Document::query()->count(),
    ];
}

/**
 * Simple information sur la mesure : un Ollama injoignable ne l'arrête pas.
 */
function ollamaVersion(): ?string
{
    try {
        return Http::timeout(5)->get(rtrim((string) config('ai.embeddings.url'), '/').'/api/version')->json('version');
    } catch (Throwable) {
        return null;
    }
}
