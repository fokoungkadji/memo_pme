<?php

/**
 * Temps de la recherche hybride (tâche 20.2) selon le volume : les vraies classes (VectorSearch,
 * KeywordSearch, HybridChunkRetriever) sur les vraies tables, remplies de morceaux synthétiques.
 *
 * Texte des morceaux : mots tirés du corpus fictif (demo/corpus), dans leur fréquence naturelle, pour que
 * l'index FULLTEXT ait des fréquences de mots réalistes ; vecteurs aléatoires normalisés (le temps de la
 * recherche exacte ne dépend pas de leur contenu). Un gros compte possède 80 % des morceaux, 20 autres
 * comptes se partagent le reste, dont un petit compte de 100 morceaux : on mesure les deux, car l'index
 * FULLTEXT est commun à tous les comptes (les morceaux des autres sont lus puis écartés par le filtre).
 * Questions : celles de demo/corpus/questions.json.
 *
 * La base est vidée (migrate:fresh) : seules les bases test_* et bench_* sont acceptées.
 *
 * Exemple (MariaDB 11.8 jetable sur le port 3311) :
 *   EMBED_DIM=768 DB_PORT=3311 DB_USERNAME=root DB_PASSWORD=bench \
 *     php scripts/rag-eval/hybrid-timing.php --db=test_rag_eval --volumes=1000,10000,50000 --label=mariadb-11.8
 *
 * --candidates=10,20,30 mesure chaque nombre de candidats avant fusion sur les mêmes tables (tâche 25.3b).
 *
 * Sortie : scripts/rag-eval/results/hybrid-timing-<label>.json (non versionné).
 */

declare(strict_types=1);

use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\KeywordSearch;
use App\Services\Rag\VectorSearch;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Scripts\RagEval\QuestionSet;

require __DIR__.'/autoload.php';

const WORDS_PER_CHUNK = 70;
const CHUNKS_PER_DOCUMENT = 80;
const SMALL_ACCOUNT_CHUNKS = 100;
const OTHER_ACCOUNTS = 20;
const INSERT_BATCH = 200;

$options = ['db' => 'test_rag_eval', 'volumes' => '1000,10000,50000', 'label' => 'base', 'candidates' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(db|volumes|label|candidates)=(.+)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    }
}

if (! preg_match('/^(test|bench)_/', $options['db'])) {
    fwrite(STDERR, "Refus : la base « {$options['db']} » doit commencer par test_ ou bench_.\n");
    exit(1);
}

putenv('DB_DATABASE='.$options['db']);
$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $options['db'];

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Garde-fou sur la base RÉELLEMENT utilisée (une configuration en cache ou DB_URL peut ignorer --db).
$connectedDatabase = (string) config('database.connections.'.config('database.default').'.database');

if (! preg_match('/^(test|bench)_/', $connectedDatabase)) {
    fwrite(STDERR, "Refus : Laravel se connecte à la base « {$connectedDatabase} ».\n");
    exit(1);
}

mt_srand(42);
$root = dirname(__DIR__, 2);
$vocabulary = corpusWords($root.'/demo/corpus');
$questions = array_map(fn ($question): string => $question->text, QuestionSet::load($root.'/demo/corpus/questions.json')->questions);
$dimensions = (int) config('ai.embeddings.dim');
$version = (string) DB::selectOne('SELECT VERSION() AS v')->v;
$candidateCounts = $options['candidates'] === ''
    ? [(int) config('ai.rag.hybrid.candidates')]
    : array_map('intval', explode(',', $options['candidates']));
$results = ['label' => $options['label'], 'mariadb' => $version, 'volumes' => []];

echo "MariaDB {$version}, ".count($vocabulary).' mots tirés du corpus, '.count($questions).' questions'.PHP_EOL;

foreach (array_map('intval', explode(',', $options['volumes'])) as $volume) {
    Artisan::call('migrate:fresh', ['--force' => true]);
    $started = microtime(true);
    $accounts = fillTables($volume, $vocabulary, $dimensions);
    $insertSeconds = microtime(true) - $started;
    foreach ($candidateCounts as $candidates) {
        config(['ai.rag.hybrid.candidates' => $candidates]);
        $row = ['volume' => $volume, 'candidates' => $candidates, 'insert_seconds' => round($insertSeconds, 1), 'accounts' => []];

        foreach ($accounts as $name => $user) {
            $row['accounts'][$name] = timeSearches($user, $questions, $dimensions);
        }

        $results['volumes'][] = $row;
        printf("%6d morceaux, %d candidats (insertion %.0f s)\n", $volume, $candidates, $insertSeconds);

        foreach ($row['accounts'] as $name => $timings) {
            printf(
                "  %-12s %6d morceaux  sens %6.1f ms (p95 %6.1f)  mots-clés %6.1f ms (p95 %6.1f)  hybride %6.1f ms (p95 %6.1f)\n",
                $name,
                $timings['chunks'],
                $timings['vector']['median'],
                $timings['vector']['p95'],
                $timings['keywords']['median'],
                $timings['keywords']['p95'],
                $timings['hybrid']['median'],
                $timings['hybrid']['p95'],
            );
        }
    }
}

@mkdir(__DIR__.'/results', 0775, true);
file_put_contents(__DIR__.'/results/hybrid-timing-'.$options['label'].'.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo 'Résultats : scripts/rag-eval/results/hybrid-timing-'.$options['label'].'.json'.PHP_EOL;

/**
 * Les mots (3 lettres ou plus) des sources du corpus, répétés autant de fois qu'ils apparaissent.
 *
 * @return list<string>
 */
function corpusWords(string $folder): array
{
    $text = '';

    foreach ([...glob($folder.'/sources/*.md') ?: [], ...glob($folder.'/documents/*.txt') ?: []] as $file) {
        $text .= ' '.file_get_contents($file);
    }

    preg_match_all('/\p{L}{3,}/u', $text, $words);

    return $words[0];
}

/**
 * Remplit documents et document_chunks : 80 % pour le gros compte, le reste pour les autres comptes,
 * dont le petit compte.
 *
 * @param  list<string>  $vocabulary
 * @return array{gros: User, petit: User}
 */
function fillTables(int $volume, array $vocabulary, int $dimensions): array
{
    $big = User::factory()->create();
    $small = User::factory()->create();
    $plan = [[$big, (int) round($volume * 0.8)], [$small, min(SMALL_ACCOUNT_CHUNKS, $volume)]];
    $rest = max(0, $volume - $plan[0][1] - $plan[1][1]);

    for ($account = 0; $account < OTHER_ACCOUNTS; $account++) {
        $plan[] = [User::factory()->create(), intdiv($rest, OTHER_ACCOUNTS) + ($account < $rest % OTHER_ACCOUNTS ? 1 : 0)];
    }

    $model = (string) config('ai.embeddings.model');
    $rows = [];

    foreach ($plan as [$user, $chunks]) {
        for ($position = 0; $position < $chunks; $position++) {
            if ($position % CHUNKS_PER_DOCUMENT === 0) {
                $document = Document::factory()->for($user)->indexed()->create();
            }

            $content = implode(' ', array_map(fn (): string => $vocabulary[mt_rand(0, count($vocabulary) - 1)], range(1, WORDS_PER_CHUNK)));
            $rows[] = [$document->id, $user->id, $position, $content, mb_strlen($content), $model, json_encode(randomUnitVector($dimensions))];

            if (count($rows) === INSERT_BATCH) {
                insertChunks($rows);
                $rows = [];
            }
        }
    }

    if ($rows !== []) {
        insertChunks($rows);
    }

    return ['gros' => $big, 'petit' => $small];
}

/**
 * @param  list<list<mixed>>  $rows
 */
function insertChunks(array $rows): void
{
    DB::insert(
        'INSERT INTO document_chunks (document_id, user_id, position, content, start_offset, end_offset, embedding_model, embedding, created_at, updated_at) VALUES '
        .implode(',', array_fill(0, count($rows), '(?, ?, ?, ?, 0, ?, ?, VEC_FromText(?), NOW(), NOW())')),
        array_merge(...$rows),
    );
}

/**
 * Temps de chaque recherche (en ms) sur toutes les questions, après un premier appel d'échauffement.
 *
 * @param  list<string>  $questions
 * @return array<string, mixed>
 */
function timeSearches(User $user, array $questions, int $dimensions): array
{
    $vectorSearch = app(VectorSearch::class);
    $keywordSearch = app(KeywordSearch::class);
    $retriever = app(HybridChunkRetriever::class);
    $reservation = CreditReservation::factory()->for($user)->create();
    $candidates = (int) config('ai.rag.hybrid.candidates');
    $times = ['vector' => [], 'keywords' => [], 'hybrid' => []];
    $retriever->retrieve((new AnswerContext($user, $questions[0], $reservation))->withQueryVector(randomUnitVector($dimensions)));

    foreach ($questions as $question) {
        $vector = randomUnitVector($dimensions);
        $times['vector'][] = elapsed(fn () => $vectorSearch->search($user, $vector, $candidates));
        $times['keywords'][] = elapsed(fn () => $keywordSearch->search($user, $question, $vector, $candidates));
        $times['hybrid'][] = elapsed(fn () => $retriever->retrieve((new AnswerContext($user, $question, $reservation))->withQueryVector($vector)));
    }

    return ['chunks' => DB::table('document_chunks')->where('user_id', $user->id)->count()] + array_map('summary', $times);
}

function elapsed(Closure $call): float
{
    $started = hrtime(true);
    $call();

    return (hrtime(true) - $started) / 1e6;
}

/**
 * @param  list<float>  $times
 * @return array{median: float, p95: float, max: float}
 */
function summary(array $times): array
{
    sort($times);

    return [
        'median' => round($times[intdiv(count($times), 2)], 1),
        'p95' => round($times[(int) floor(0.95 * (count($times) - 1))], 1),
        'max' => round(end($times), 1),
    ];
}

/**
 * @return list<float>
 */
function randomUnitVector(int $dimensions): array
{
    $vector = array_map(fn (): float => mt_rand() / mt_getrandmax() - 0.5, range(1, $dimensions));
    $norm = sqrt(array_sum(array_map(fn (float $value): float => $value * $value, $vector)));

    return array_map(fn (float $value): float => $value / $norm, $vector);
}
