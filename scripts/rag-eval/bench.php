<?php

/**
 * Banc d'évaluation de la recherche (tâche 19.6) : le corpus de démonstration (demo/corpus) est lu par les
 * vrais extracteurs, découpé par le vrai TextChunker, embeddé par le vrai modèle (Ollama, EMBED_*) et
 * interrogé avec les questions de demo/corpus/questions.json.
 *
 * Mesures par réglage : rappel@4 (au moins un bon passage dans les 4 premiers), couverture@4 (part des
 * passages attendus trouvés), MRR (rang du premier bon passage, sur 10 résultats) et, pour les questions
 * sans réponse, la meilleure distance (pour juger d'un seuil « je ne trouve pas »).
 *
 * Les distances sont calculées en PHP (recherche exacte, comme VectorSearch). L'option --verify écrit chaque
 * réglage demandé dans une base locale `test_*`/`bench_*`, vérifie que VectorSearch (la vraie classe, en SQL)
 * rend les mêmes résultats, puis mesure les vraies classes de la recherche hybride (tâche 20.2) :
 * KeywordSearch (index FULLTEXT de la migration) et HybridChunkRetriever (fusion RRF, réglages ai.rag.hybrid).
 *
 * Exemples :
 *   php scripts/rag-eval/bench.php --label=axes
 *   php scripts/rag-eval/bench.php --grid=full --label=full
 *   php scripts/rag-eval/bench.php --grid=base,chunk300 --verify --db=test_rag_eval
 *
 * --corpus=DOSSIER (documents/, questions.json) : un autre corpus que demo/corpus (tâche 25.3).
 * Sortie : scripts/rag-eval/results/<label>.json (non versionné) ; report.php en fait un tableau.
 * Les vecteurs sont mis en cache (results/embeddings-cache.ser) : relancer ne recalcule rien.
 */

declare(strict_types=1);

use App\Ai\Contracts\EmbeddingGenerator;
use App\Enums\DocumentType;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\ChunkEmbeddingText;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\KeywordSearch;
use App\Services\Rag\TextChunker;
use App\Services\Rag\VectorSearch;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Scripts\RagEval\Lexical;
use Scripts\RagEval\Question;
use Scripts\RagEval\QuestionSet;
use Scripts\RagEval\Scoring;

require __DIR__.'/autoload.php';

const TOP_K = 4;
const DEPTH = 10;

$options = ['label' => 'axes', 'grid' => 'axes', 'db' => 'test_rag_eval', 'verify' => false, 'corpus' => ''];

foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--verify') {
        $options['verify'] = true;
    } elseif (preg_match('/^--(label|grid|db|corpus)=(.+)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    }
}

if (! preg_match('/^(test|bench)_/', (string) $options['db'])) {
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
    fwrite(STDERR, "Refus : Laravel se connecte à la base « {$connectedDatabase} » (php artisan config:clear ? DB_URL ?).\n");
    exit(1);
}

$root = dirname(__DIR__, 2);
$resultsDir = __DIR__.'/results';
@mkdir($resultsDir, 0775, true);

$corpus = $options['corpus'] === '' ? $root.'/demo/corpus' : rtrim((string) $options['corpus'], '/');
$set = QuestionSet::load($corpus.'/questions.json');
$texts = loadCorpus($corpus.'/documents');
$cache = new EmbeddingCache($resultsDir.'/embeddings-cache.ser', (string) config('ai.embeddings.model'));
$embedder = app(EmbeddingGenerator::class);
$queryPrefix = (string) config('ai.embeddings.query_prefix');
$documentPrefix = (string) config('ai.embeddings.document_prefix');

echo 'Corpus : '.count($texts['texts']).' documents lisibles, '.array_sum(array_map('mb_strlen', $texts['texts'])).' caractères'.PHP_EOL;

foreach ($texts['failures'] as $name => $reason) {
    echo "  non lisible : {$name} ({$reason})".PHP_EOL;
}

$results = ['generated' => date('c'), 'model' => config('ai.embeddings.model'), 'k' => TOP_K, 'configs' => []];

foreach (configurations((string) $options['grid']) as $name => $config) {
    $started = microtime(true);
    $chunker = new TextChunker($config['chunk'], 2 * $config['chunk'], $config['overlap']);
    $contextBuilder = new ChunkEmbeddingText($config['prefix'] ? $documentPrefix : '');
    $chunks = [];

    foreach ($texts['texts'] as $document => $text) {
        foreach ($chunker->chunk($text) as $chunk) {
            $chunks[] = [
                'document' => $document,
                'content' => $chunk->content,
                'embed' => $config['context']
                    ? $contextBuilder->build($chunk->content, $chunk->section, $chunk->tableHeader)
                    : $contextBuilder->build($chunk->content),
            ];
        }
    }

    $vectors = $cache->vectors($embedder, array_column($chunks, 'embed'));
    $queries = [];

    foreach ($set->questions as $question) {
        $queries[$question->id] = ($config['prefix'] && $queryPrefix !== '' ? $queryPrefix.' ' : '').$question->text;
    }

    $queryVectors = $cache->vectors($embedder, array_values($queries));
    $details = [];
    $contents = array_column($chunks, 'content');

    foreach ($set->questions as $index => $question) {
        $distances = array_map(fn (array $vector): float => Scoring::cosineDistance($queryVectors[$index], $vector), $vectors);
        asort($distances);
        $order = array_keys($distances);
        $lexical = Lexical::bm25($contents, $question->text);
        arsort($lexical);
        $lexicalOrder = array_keys(array_filter($lexical, fn (float $score): bool => $score > 0));

        $details[$question->id] = [
            'vector' => describe($question, $order, $distances, $chunks, $set, $config['chunk']),
            'bm25' => describe($question, $lexicalOrder, $lexical, $chunks, $set, $config['chunk'], lexical: true),
            'hybrid' => describe($question, array_slice(Lexical::reciprocalRankFusion([$order, $lexicalOrder]), 0, DEPTH), $distances, $chunks, $set, $config['chunk']),
        ];
    }

    $results['configs'][$name] = [
        'config' => $config,
        'chunks' => count($chunks),
        'average_chunk_characters' => (int) round(array_sum(array_map('mb_strlen', $contents)) / max(1, count($contents))),
        'metrics' => ['vector' => aggregate($set, $details, 'vector'), 'bm25' => aggregate($set, $details, 'bm25'), 'hybrid' => aggregate($set, $details, 'hybrid')],
        'questions' => $details,
    ];

    $metrics = $results['configs'][$name]['metrics']['vector'];
    printf(
        "%-22s %3d morceaux  rappel@4 %5.1f %%  MRR %.3f  | BM25 %5.1f %%  hybride %5.1f %%  (%.0f s)\n",
        $name,
        count($chunks),
        100 * $metrics['recall'],
        $metrics['mrr'],
        100 * $results['configs'][$name]['metrics']['bm25']['recall'],
        100 * $results['configs'][$name]['metrics']['hybrid']['recall'],
        microtime(true) - $started,
    );

    if ($options['verify']) {
        $results['configs'][$name]['database'] = verifyAgainstDatabase($chunks, $vectors, $set, $queryVectors, $details);
    }
}

$cache->save();
file_put_contents($resultsDir.'/'.$options['label'].'.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'Résultats : scripts/rag-eval/results/'.$options['label'].'.json'.PHP_EOL;

/**
 * @return array{texts: array<string, string>, failures: array<string, string>}
 */
function loadCorpus(string $folder): array
{
    $service = app(TextExtractionService::class);
    $texts = [];
    $failures = [];
    $files = glob($folder.'/*') ?: [];
    sort($files);

    foreach ($files as $path) {
        try {
            $type = DocumentType::from(strtolower(pathinfo($path, PATHINFO_EXTENSION)));
            $texts[basename($path)] = $service->extract($type, $path)->text;
        } catch (ExtractionException $exception) {
            $failures[basename($path)] = $exception->failure->value;
        }
    }

    return ['texts' => $texts, 'failures' => $failures];
}

/**
 * Les réglages à comparer. `axes` : le réglage de référence puis un seul changement à la fois ;
 * `full` : toutes les combinaisons ; sinon une liste de noms séparés par des virgules.
 *
 * @return array<string, array{chunk: int, overlap: int, context: bool, prefix: bool}>
 */
function configurations(string $grid): array
{
    $all = [];

    foreach ([500, 300, 800] as $chunk) {
        foreach ([80, 0, 150] as $overlap) {
            foreach ([true, false] as $context) {
                foreach ([true, false] as $prefix) {
                    $name = "c{$chunk}-o{$overlap}-".($context ? 'ctx' : 'noctx').'-'.($prefix ? 'pre' : 'nopre');
                    $all[$name] = ['chunk' => $chunk, 'overlap' => $overlap, 'context' => $context, 'prefix' => $prefix];
                }
            }
        }
    }

    $base = $all['c500-o80-ctx-pre'];
    $axes = [
        'base' => $base,
        'chunk300' => [...$base, 'chunk' => 300],
        'chunk800' => [...$base, 'chunk' => 800],
        'overlap0' => [...$base, 'overlap' => 0],
        'overlap150' => [...$base, 'overlap' => 150],
        'no-context' => [...$base, 'context' => false],
        'no-prefix' => [...$base, 'prefix' => false],
        'no-context-no-prefix' => [...$base, 'context' => false, 'prefix' => false],
    ];

    if ($grid === 'full') {
        return $all;
    }

    if ($grid === 'axes') {
        return $axes;
    }

    return array_filter($axes + $all, fn (string $name): bool => in_array($name, explode(',', $grid), true), ARRAY_FILTER_USE_KEY);
}

/**
 * @param  list<int>  $order  Indices de morceaux du meilleur au moins bon.
 * @param  array<int, float>  $scores  Distance (ou score BM25) de chaque morceau.
 * @param  list<array{document: string, content: string, embed: string}>  $chunks
 * @return array<string, mixed>
 */
function describe(Question $question, array $order, array $scores, array $chunks, QuestionSet $set, int $target, bool $lexical = false): array
{
    $top = [];

    foreach (array_slice($order, 0, DEPTH) as $index) {
        $top[] = ['document' => $chunks[$index]['document'], 'content' => $chunks[$index]['content'], 'distance' => (float) ($lexical ? -$scores[$index] : $scores[$index])];
    }

    $row = ['best' => $top[0]['distance'] ?? 0.0, 'top' => array_map(fn (array $hit): array => ['document' => $hit['document'], 'preview' => mb_substr($hit['content'], 0, 90), 'distance' => round($hit['distance'], 4)], array_slice($top, 0, TOP_K))];

    if (! $question->isAnswerable()) {
        return $row;
    }

    $ranks = Scoring::ranks($question->expected, $top);
    $row += ['ranks' => $ranks, 'summary' => Scoring::summarize($ranks, TOP_K), 'cut' => anchorsCutByChunking($question, $chunks)];

    return $row;
}

/**
 * Passages attendus dont l'ancre n'est entière dans AUCUN morceau (le découpage l'a coupée).
 *
 * @param  list<array{document: string, content: string, embed: string}>  $chunks
 * @return list<string>
 */
function anchorsCutByChunking(Question $question, array $chunks): array
{
    $cut = [];

    foreach ($question->expected as $passage) {
        $kept = false;

        foreach ($chunks as $chunk) {
            if (Question::chunkMatches($passage, $chunk['document'], $chunk['content'])) {
                $kept = true;
                break;
            }
        }

        if (! $kept) {
            $cut[] = $passage['anchor'];
        }
    }

    return $cut;
}

/**
 * @param  array<string, array<string, array<string, mixed>>>  $details
 * @return array<string, mixed>
 */
function aggregate(QuestionSet $set, array $details, string $mode): array
{
    $answerable = $set->answerable();
    $hits = 0;
    $complete = 0;
    $coverage = 0.0;
    $reciprocal = 0.0;
    $byCategory = [];
    $multi = ['n' => 0, 'complete' => 0];

    foreach ($answerable as $question) {
        $summary = $details[$question->id][$mode]['summary'];
        $hits += (int) $summary['hit'];
        $complete += (int) $summary['complete'];
        $coverage += $summary['coverage'];
        $reciprocal += $summary['reciprocalRank'];
        $byCategory[$question->category]['n'] = ($byCategory[$question->category]['n'] ?? 0) + 1;
        $byCategory[$question->category]['hits'] = ($byCategory[$question->category]['hits'] ?? 0) + (int) $summary['hit'];
        $byCategory[$question->category]['mrr'] = ($byCategory[$question->category]['mrr'] ?? 0.0) + $summary['reciprocalRank'];

        if (count($question->expected) > 1) {
            $multi['n']++;
            $multi['complete'] += (int) $summary['complete'];
        }
    }

    $count = max(1, count($answerable));
    $answerableBest = array_map(fn (Question $question): float => (float) $details[$question->id][$mode]['best'], $answerable);
    $absentBest = array_map(fn (Question $question): float => (float) $details[$question->id][$mode]['best'], $set->inCategory('absent'));

    foreach ($byCategory as &$category) {
        $category = ['n' => $category['n'], 'recall' => $category['hits'] / $category['n'], 'mrr' => $category['mrr'] / $category['n']];
    }

    unset($category);

    return [
        'answerable' => count($answerable),
        'recall' => $hits / $count,
        'coverage' => $coverage / $count,
        'complete' => $complete / $count,
        'multi_complete' => $multi['n'] === 0 ? null : $multi['complete'] / $multi['n'],
        'mrr' => $reciprocal / $count,
        'by_category' => $byCategory,
        'absent_best' => $absentBest,
        'answerable_best' => $answerableBest,
        'threshold' => $mode !== 'vector' ? null : Scoring::bestThreshold($answerableBest, $absentBest),
    ];
}

/**
 * Écrit le réglage de référence dans la base locale et compare VectorSearch (SQL) au calcul PHP.
 *
 * @param  list<array{document: string, content: string, embed: string}>  $chunks
 * @param  list<list<float>>  $vectors
 * @param  list<list<float>>  $queryVectors
 * @param  array<string, array<string, array<string, mixed>>>  $details
 * @return array<string, mixed>
 */
function verifyAgainstDatabase(array $chunks, array $vectors, QuestionSet $set, array $queryVectors, array $details): array
{
    Artisan::call('migrate:fresh', ['--force' => true]);
    $user = User::factory()->create();
    $documents = [];
    $positions = [];

    foreach ($chunks as $index => $chunk) {
        $documents[$chunk['document']] ??= Document::factory()->for($user)->indexed()->create(['title' => $chunk['document']]);
        $position = $positions[$chunk['document']] = ($positions[$chunk['document']] ?? -1) + 1;

        DB::insert(
            'INSERT INTO document_chunks (document_id, user_id, position, content, start_offset, end_offset, embedding_model, embedding, created_at, updated_at) VALUES (?, ?, ?, ?, 0, ?, ?, VEC_FromText(?), NOW(), NOW())',
            [$documents[$chunk['document']]->id, $user->id, $position, $chunk['content'], mb_strlen($chunk['content']), config('ai.embeddings.model'), json_encode($vectors[$index])],
        );
    }

    $search = app(VectorSearch::class);
    $same = 0;
    $total = 0;

    foreach ($set->questions as $index => $question) {
        $sql = $search->search($user, $queryVectors[$index], TOP_K);
        $php = $details[$question->id]['vector']['top'];
        $total++;
        $same += (int) (array_map(fn ($match): string => $match->documentTitle, $sql) === array_column($php, 'document'));
    }

    echo "  Vérification SQL (VectorSearch) : {$same}/{$total} questions avec les mêmes 4 documents dans le même ordre".PHP_EOL;

    return measureRealHybrid($user, $set, $queryVectors);
}

/**
 * Les vraies classes de la recherche hybride (tâche 20.2) sur la base de banc : VectorSearch seule,
 * KeywordSearch seule et HybridChunkRetriever (top_k porté à DEPTH pour calculer le MRR sur 10 résultats ;
 * l'ordre de la fusion ne dépend pas de la coupe, les 4 premiers sont ceux que verrait le modèle).
 * Affiche le rang de chaque question des catégories « synonym » et des questions de soutenance, puis les
 * questions ratées (aucun bon passage dans les 4 premiers) avec leur rang dans chaque recherche.
 *
 * @param  list<list<float>>  $queryVectors
 * @return array<string, mixed>
 */
function measureRealHybrid(User $user, QuestionSet $set, array $queryVectors): array
{
    config(['ai.rag.top_k' => DEPTH]);
    $vectorSearch = app(VectorSearch::class);
    $keywordSearch = app(KeywordSearch::class);
    $retriever = app(HybridChunkRetriever::class);
    $reservation = CreditReservation::factory()->for($user)->create();
    $modes = ['vector' => [], 'keywords' => [], 'hybrid' => []];
    $timings = [];

    foreach ($set->answerable() as $question) {
        $index = (int) array_search($question, $set->questions, true);
        $started = hrtime(true);
        $lists = [
            'vector' => $vectorSearch->search($user, $queryVectors[$index], DEPTH),
            'keywords' => $keywordSearch->search($user, $question->text, $queryVectors[$index], DEPTH),
        ];
        $hybridStarted = hrtime(true);
        $lists['hybrid'] = $retriever->retrieve((new AnswerContext($user, $question->text, $reservation))->withQueryVector($queryVectors[$index]));
        $timings[] = (hrtime(true) - $hybridStarted) / 1e6;

        foreach ($lists as $mode => $matches) {
            $rows = array_map(fn (ChunkMatch $match): array => ['document' => $match->documentTitle, 'content' => $match->content, 'distance' => $match->distance], $matches);
            $modes[$mode][$question->id] = Scoring::summarize(Scoring::ranks($question->expected, $rows), TOP_K);
        }
    }

    $metrics = [];

    foreach ($modes as $mode => $summaries) {
        $n = max(1, count($summaries));
        $metrics[$mode] = [
            'recall' => count(array_filter($summaries, fn (array $summary): bool => $summary['hit'])) / $n,
            'mrr' => array_sum(array_column($summaries, 'reciprocalRank')) / $n,
            'questions' => count($summaries),
        ];
        printf("  Vraies classes %-9s : rappel@4 %5.1f %%  MRR %.3f  (%d questions)\n", $mode, 100 * $metrics[$mode]['recall'], $metrics[$mode]['mrr'], $metrics[$mode]['questions']);
    }

    sort($timings);
    printf("  Temps de HybridChunkRetriever : médiane %.1f ms, max %.1f ms\n", $timings[intdiv(count($timings), 2)], end($timings));
    $rank = fn (string $mode, string $id): string => (string) ($modes[$mode][$id]['firstRank'] ?? '–');
    $watched = array_filter($set->answerable(), fn (Question $question): bool => $question->defense !== null || $question->category === 'synonym');

    echo '  Questions suivies (rang du premier bon passage : sens / mots-clés / hybride) :'.PHP_EOL;

    foreach ($watched as $question) {
        printf("    %s %-8s %2s / %2s / %2s  %s\n", $question->id, $question->category, $rank('vector', $question->id), $rank('keywords', $question->id), $rank('hybrid', $question->id), $question->text);
    }

    echo '  Ratées par l’hybride (hors des 4 premiers) :'.PHP_EOL;

    foreach ($set->answerable() as $question) {
        if (! $modes['hybrid'][$question->id]['hit']) {
            printf("    %s %-8s %2s / %2s / %2s  %s\n", $question->id, $question->category, $rank('vector', $question->id), $rank('keywords', $question->id), $rank('hybrid', $question->id), $question->text);
        }
    }

    return ['metrics' => $metrics, 'ranks' => array_map(fn (array $summaries): array => array_map(fn (array $summary): ?int => $summary['firstRank'], $summaries), $modes)];
}

/**
 * Cache des vecteurs (clé = modèle + texte) : le même texte n'est jamais embeddé deux fois.
 */
final class EmbeddingCache
{
    /** @var array<string, string> */
    private array $store = [];

    private bool $dirty = false;

    public function __construct(private readonly string $path, private readonly string $model)
    {
        if (is_file($path)) {
            $this->store = unserialize((string) file_get_contents($path), ['allowed_classes' => false]) ?: [];
        }
    }

    /**
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    public function vectors(EmbeddingGenerator $embedder, array $texts): array
    {
        $missing = [];

        foreach ($texts as $text) {
            if (! isset($this->store[$this->key($text)])) {
                $missing[$this->key($text)] = $text;
            }
        }

        if ($missing !== []) {
            $result = $embedder->embedMany(array_values($missing));

            foreach (array_keys($missing) as $position => $key) {
                $this->store[$key] = pack('g*', ...$result->vectors[$position]);
            }

            $this->dirty = true;
        }

        return array_map(fn (string $text): array => array_values(unpack('g*', $this->store[$this->key($text)]) ?: []), $texts);
    }

    public function save(): void
    {
        if ($this->dirty) {
            file_put_contents($this->path, serialize($this->store));
        }
    }

    private function key(string $text): string
    {
        return sha1($this->model."\0".$text);
    }
}
