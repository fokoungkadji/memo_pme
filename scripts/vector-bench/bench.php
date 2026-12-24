<?php

/**
 * Banc d'essai de la recherche vectorielle (tâche 19.3) : compare la recherche exacte filtrée par
 * utilisateur à la recherche par l'index vectoriel (HNSW) de MariaDB, en vitesse ET en rappel.
 *
 * Données entièrement synthétiques (aucun document réel) : des vecteurs normalisés de 768 dimensions,
 * groupés par « document » autour d'un centre, comme les morceaux d'un même texte. Un utilisateur a
 * très peu de morceaux, quelques gros comptes ont la plupart des autres.
 *
 * Le banc crée sa propre table (`bench_vector_chunks`), la supprime à la fin, et refuse toute base dont
 * le nom ne commence pas par « test_ » ou « bench_ ».
 *
 * Exemple (MariaDB 11.8 jetable sur le port 3311) :
 *   BENCH_DB_PORT=3311 BENCH_DB_USER=root BENCH_DB_PASSWORD=bench BENCH_DB_NAME=bench_vectors \
 *     php scripts/vector-bench/bench.php --volumes=1000,10000,50000 --label=mariadb-11.8
 *
 * Chaque volume devient une ligne JSON dans --out (par défaut scripts/vector-bench/results/<label>.jsonl,
 * non versionné) ; report.php en fait un tableau.
 */

declare(strict_types=1);

const TABLE = 'bench_vector_chunks';
const INDEX = 'bench_vector_chunks_embedding';
const DEFAULT_OPTIONS = [
    'volumes' => '1000,10000,50000',
    'dim' => '768',
    'users' => '20',
    'small-user-chunks' => '6',
    'chunks-per-document' => '80',
    'queries' => '30',
    'k' => '4,10',
    'candidates' => '50,200,1000',
    'ef' => '20,100',
    'm' => '6',
    'noise' => '0.9',
    'label' => 'base',
    'seed' => '42',
    'out' => null,
];

main($argv);

/**
 * @param  list<string>  $argv
 */
function main(array $argv): void
{
    $options = parseOptions($argv);
    $pdo = connect();
    $out = $options['out'] ?? __DIR__.'/results/'.$options['label'].'.jsonl';
    @mkdir(dirname($out), 0775, true);
    $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    fwrite(STDERR, "MariaDB {$version}\n");

    checkFunctions($pdo);

    foreach (intList($options['volumes']) as $volume) {
        mt_srand((int) $options['seed'] + $volume);
        $result = runVolume($pdo, $volume, $options);
        $result['label'] = $options['label'];
        $result['version'] = $version;
        file_put_contents($out, json_encode($result, JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND);
        fwrite(STDERR, "volume {$volume} : écrit dans {$out}\n");
    }

    $pdo->exec('DROP TABLE IF EXISTS '.TABLE);
}

/**
 * Vérifie les fonctions VECTOR sur des vecteurs connus avant toute mesure.
 */
function checkFunctions(PDO $pdo): void
{
    $row = $pdo->query(
        "SELECT VEC_DISTANCE_COSINE(VEC_FromText('[1,0]'), VEC_FromText('[0,1]')) AS orthogonal,"
        ." VEC_DISTANCE_COSINE(VEC_FromText('[1,1]'), VEC_FromText('[2,2]')) AS same_direction,"
        ." VEC_DISTANCE_EUCLIDEAN(VEC_FromText('[0,0]'), VEC_FromText('[3,4]')) AS euclidean,"
        ." VEC_ToText(VEC_FromText('[0.5,-1]')) AS round_trip"
    )->fetch(PDO::FETCH_ASSOC);

    $ok = abs($row['orthogonal'] - 1) < 1e-6 && abs((float) $row['same_direction']) < 1e-6
        && abs($row['euclidean'] - 5) < 1e-6 && $row['round_trip'] === '[0.5,-1]';

    fwrite(STDERR, 'fonctions VECTOR : '.($ok ? 'OK' : 'INATTENDU '.json_encode($row))."\n");

    if (! $ok) {
        exit(1);
    }
}

/**
 * @param  array<string, string|null>  $options
 * @return array<string, mixed>
 */
function runVolume(PDO $pdo, int $volume, array $options): array
{
    $dim = (int) $options['dim'];
    [$owners, $centers] = buildCorpusPlan($volume, $options);

    $pdo->exec('DROP TABLE IF EXISTS '.TABLE);
    $pdo->exec('CREATE TABLE '.TABLE." (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id BIGINT UNSIGNED NOT NULL,
        document_id BIGINT UNSIGNED NOT NULL,
        embedding VECTOR({$dim}) NOT NULL,
        KEY bench_vector_chunks_user_id (user_id)
    ) ENGINE=InnoDB");

    // Tout le corpus sauf 200 morceaux, puis l'index, puis les 200 derniers : mesure le coût d'une écriture indexée.
    $extra = array_slice($owners, -200);
    $start = microtime(true);
    $vectors = insertCorpus($pdo, array_slice($owners, 0, count($owners) - count($extra)), $centers, (float) $options['noise'], $dim);
    $insertSeconds = microtime(true) - $start;

    $start = microtime(true);
    $pdo->exec('ALTER TABLE '.TABLE.' ADD VECTOR INDEX '.INDEX.' (embedding) M='.(int) $options['m'].' DISTANCE=cosine');
    $indexSeconds = microtime(true) - $start;

    $start = microtime(true);
    $vectors = array_merge($vectors, insertCorpus($pdo, $extra, $centers, (float) $options['noise'], $dim));
    $indexedInsertMs = (microtime(true) - $start) * 1000 / count($extra);

    $counts = [];
    foreach ($pdo->query('SELECT user_id, COUNT(*) FROM '.TABLE.' GROUP BY user_id')->fetchAll(PDO::FETCH_NUM) as [$user, $count]) {
        $counts[(int) $user] = (int) $count;
    }

    $queries = buildQueries($vectors, $owners, $counts, (int) $options['queries'], (float) $options['noise'], $dim);
    $strategies = strategies($options);
    $measures = [];

    foreach (intList($options['k']) as $k) {
        foreach ($queries as $group => $list) {
            $truths = ['user' => [], 'global' => []];

            foreach ($list as $query) {
                $truths['user'][] = array_column(runStrategy($pdo, 'exact', $query, $k, 0, 0)['rows'], 'id');
                $truths['global'][] = array_column(runStrategy($pdo, 'global-exact', $query, $k, 0, 0)['rows'], 'id');
            }

            foreach ($strategies as $name => [$type, $candidates, $ef]) {
                $truth = $type === 'global' ? $truths['global'] : $truths['user'];
                $measures[] = measure($pdo, $name, $type, $group, $list, $truth, $k, $candidates, $ef, $counts);
            }
        }
    }

    return [
        'volume' => $volume,
        'users' => count($counts),
        'chunks_per_user' => $counts,
        'insert_seconds' => round($insertSeconds, 2),
        'index_seconds' => round($indexSeconds, 2),
        'indexed_insert_ms_per_row' => round($indexedInsertMs, 2),
        'explain' => explainAll($pdo, $queries, $strategies),
        'measures' => $measures,
    ];
}

/**
 * Plan du corpus : pour chaque morceau, son utilisateur et son document. L'utilisateur 1 n'a que
 * quelques morceaux ; les autres se partagent le reste selon une loi de Zipf (quelques gros comptes).
 *
 * @param  array<string, string|null>  $options
 * @return array{0: list<array{0: int, 1: int}>, 1: array<int, list<float>>}
 */
function buildCorpusPlan(int $volume, array $options): array
{
    $users = (int) $options['users'];
    $small = min((int) $options['small-user-chunks'], $volume);
    $perDocument = (int) $options['chunks-per-document'];
    $dim = (int) $options['dim'];

    $weights = [];
    for ($user = 2; $user <= $users; $user++) {
        $weights[$user] = 1 / ($user - 1);
    }
    $total = array_sum($weights);

    $owners = [];
    $centers = [];
    $documentId = 0;
    $add = function (int $user, int $chunks) use (&$owners, &$centers, &$documentId, $perDocument, $dim): void {
        for ($i = 0; $i < $chunks; $i++) {
            if ($i % $perDocument === 0) {
                $documentId++;
                $centers[$documentId] = randomUnitVector($dim);
            }
            $owners[] = [$user, $documentId];
        }
    };

    $add(1, $small);
    $remaining = $volume - $small;
    foreach ($weights as $user => $weight) {
        $add($user, $user === $users ? $volume - count($owners) : (int) round($remaining * $weight / $total));
    }

    return [array_slice($owners, 0, $volume), $centers];
}

/**
 * Insère les morceaux (vecteur = centre du document + bruit, normalisé) par VEC_FromText(?), comme l'application.
 *
 * @param  list<array{0: int, 1: int}>  $owners
 * @param  array<int, list<float>>  $centers
 * @return list<list<float>>
 */
function insertCorpus(PDO $pdo, array $owners, array $centers, float $noise, int $dim): array
{
    $vectors = [];

    foreach (array_chunk($owners, 500) as $batch) {
        $placeholders = implode(',', array_fill(0, count($batch), '(?, ?, VEC_FromText(?))'));
        $values = [];

        foreach ($batch as [$user, $document]) {
            $vector = perturb($centers[$document], $noise, $dim);
            $vectors[] = $vector;
            array_push($values, $user, $document, vectorJson($vector));
        }

        executeBound($pdo->prepare('INSERT INTO '.TABLE." (user_id, document_id, embedding) VALUES {$placeholders}"), $values);
    }

    return $vectors;
}

/**
 * Quatre groupes de questions :
 * - « propre » : un compte tiré au hasard, question proche d'un de ses morceaux (cas normal) ;
 * - « gros » : le plus gros compte, question proche d'un de ses morceaux ;
 * - « petit » : le compte de quelques morceaux pose une question proche des documents du plus GROS compte
 *   (cas le plus dur pour l'index : ses voisins globaux appartiennent tous à quelqu'un d'autre) ;
 * - « moyen-étranger » : un compte moyen, question proche des documents du plus gros compte.
 *
 * @param  list<list<float>>  $vectors
 * @param  list<array{0: int, 1: int}>  $owners
 * @param  array<int, int>  $counts
 * @return array<string, list<array{user: int, vector: string}>>
 */
function buildQueries(array $vectors, array $owners, array $counts, int $perGroup, float $noise, int $dim): array
{
    $byUser = [];
    foreach ($owners as $index => [$user]) {
        $byUser[$user][] = $index;
    }

    arsort($counts);
    $biggest = array_key_first($counts);
    $medium = array_keys($counts)[intdiv(count($counts), 2)];
    $groups = ['propre' => [], 'gros' => [], 'petit' => [], 'moyen-étranger' => []];

    for ($i = 0; $i < $perGroup; $i++) {
        $user = array_rand($byUser);
        $own = $byUser[$user][array_rand($byUser[$user])];
        $groups['propre'][] = ['user' => $user, 'vector' => vectorJson(perturb($vectors[$own], $noise / 2, $dim))];

        $foreign = $byUser[$biggest][array_rand($byUser[$biggest])];
        $groups['gros'][] = ['user' => $biggest, 'vector' => vectorJson(perturb($vectors[$foreign], $noise / 2, $dim))];
        $groups['petit'][] = ['user' => 1, 'vector' => vectorJson(perturb($vectors[$foreign], $noise / 2, $dim))];
        $groups['moyen-étranger'][] = ['user' => $medium, 'vector' => vectorJson(perturb($vectors[$foreign], $noise / 2, $dim))];
    }

    return $groups;
}

/**
 * @param  array<string, string|null>  $options
 * @return array<string, array{0: string, 1: int, 2: int}>
 */
function strategies(array $options): array
{
    $list = ['A exacte filtrée (IGNORE INDEX)' => ['exact', 0, 0]];

    foreach (intList($options['ef']) as $ef) {
        $list["B optimiseur + WHERE user_id, ef={$ef}"] = ['optimizer', 0, $ef];
    }

    foreach (intList($options['candidates']) as $candidates) {
        $list["C index ({$candidates} candidats) puis filtre"] = ['candidates', $candidates, 0];
    }

    // Sans filtre (tous les comptes mélangés, donc JAMAIS pour l'application) : qualité de l'index seul.
    $list['D index seul, sans filtre (référence)'] = ['global', 0, 0];

    return $list;
}

/**
 * @param  array{user: int, vector: string}  $query
 * @return array{rows: list<array<string, mixed>>, ms: float}
 */
function runStrategy(PDO $pdo, string $type, array $query, int $k, int $candidates, int $ef): array
{
    [$sql, $bindings] = strategySql($type, $query, $k, $candidates);

    if ($ef > 0) {
        $pdo->exec('SET SESSION mhnsw_ef_search = '.$ef);
    }

    $statement = $pdo->prepare($sql);
    $start = hrtime(true);
    setQueryVector($pdo, $query['vector']);
    executeBound($statement, $bindings);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
    $ms = (hrtime(true) - $start) / 1e6;

    if ($ef > 0) {
        $pdo->exec('SET SESSION mhnsw_ef_search = DEFAULT');
    }

    return ['rows' => $rows, 'ms' => $ms];
}

/**
 * @param  array{user: int, vector: string}  $query
 * @return array{0: string, 1: list<int|string>}
 */
function strategySql(string $type, array $query, int $k, int $candidates): array
{
    return match ($type) {
        'exact' => [
            'SELECT id, VEC_DISTANCE_COSINE(embedding, @bench_query) AS d FROM '.TABLE.' IGNORE INDEX ('.INDEX.') '
            .'WHERE user_id = ? ORDER BY d LIMIT '.$k,
            [$query['user']],
        ],
        'optimizer' => [
            'SELECT id, VEC_DISTANCE_COSINE(embedding, @bench_query) AS d FROM '.TABLE.' WHERE user_id = ? ORDER BY d LIMIT '.$k,
            [$query['user']],
        ],
        'global' => [
            'SELECT id, VEC_DISTANCE_COSINE(embedding, @bench_query) AS d FROM '.TABLE.' ORDER BY d LIMIT '.$k,
            [],
        ],
        'global-exact' => [
            'SELECT id, VEC_DISTANCE_COSINE(embedding, @bench_query) AS d FROM '.TABLE.' IGNORE INDEX ('.INDEX.') ORDER BY d LIMIT '.$k,
            [],
        ],
        'candidates' => [
            'SELECT id, d FROM (SELECT id, user_id, VEC_DISTANCE_COSINE(embedding, @bench_query) AS d FROM '.TABLE
            .' ORDER BY d LIMIT '.$candidates.') AS nearest WHERE user_id = ? ORDER BY d LIMIT '.$k,
            [$query['user']],
        ],
    };
}

/**
 * @param  list<array{user: int, vector: string}>  $queries
 * @param  list<list<mixed>>  $truths
 * @param  array<int, int>  $counts
 * @return array<string, mixed>
 */
function measure(PDO $pdo, string $name, string $type, string $group, array $queries, array $truths, int $k, int $candidates, int $ef, array $counts): array
{
    runStrategy($pdo, $type, $queries[0], $k, $candidates, $ef);
    $times = [];
    $recall = 0.0;
    $short = 0;

    foreach ($queries as $index => $query) {
        $result = runStrategy($pdo, $type, $query, $k, $candidates, $ef);
        $times[] = $result['ms'];
        $found = array_column($result['rows'], 'id');
        $truth = $truths[$index];
        $recall += $truth === [] ? 1 : count(array_intersect($found, $truth)) / count($truth);

        if (count($found) < ($type === 'global' ? $k : min($k, $counts[$query['user']]))) {
            $short++;
        }
    }

    sort($times);
    $n = count($times);

    return [
        'strategy' => $name,
        'group' => $group,
        'k' => $k,
        'queries' => $n,
        'p50_ms' => round($times[intdiv($n, 2)], 2),
        'p95_ms' => round($times[min($n - 1, (int) ceil($n * 0.95) - 1)], 2),
        'recall' => round($recall / $n, 3),
        'short_results' => $short,
    ];
}

/**
 * Plan de chaque stratégie pour une question du petit compte et du plus gros, par ANALYZE : la requête
 * est exécutée et `r_rows` dit ce qui a été lu. EXPLAIN seul ne suffit pas : l'optimiseur peut changer
 * d'index à l'exécution pour un ORDER BY … LIMIT.
 *
 * @param  array<string, list<array{user: int, vector: string}>>  $queries
 * @param  array<string, array{0: string, 1: int, 2: int}>  $strategies
 * @return array<string, list<array<string, mixed>>>
 */
function explainAll(PDO $pdo, array $queries, array $strategies): array
{
    $plans = [];
    $seen = [];

    foreach (['petit', 'gros'] as $group) {
        foreach ($strategies as $name => [$type, $candidates]) {
            $key = $group.$type.$candidates;
            if (isset($seen[$key]) || $type === 'global') {
                continue;
            }
            $seen[$key] = true;
            [$sql, $bindings] = strategySql($type, $queries[$group][0], 4, $candidates);
            setQueryVector($pdo, $queries[$group][0]['vector']);
            $statement = $pdo->prepare('ANALYZE '.$sql);
            executeBound($statement, $bindings);
            $plans[$group.' : '.$name] = array_map(
                fn (array $row): array => array_intersect_key($row, array_flip(['id', 'select_type', 'table', 'type', 'key', 'rows', 'r_rows', 'filtered', 'r_filtered', 'Extra'])),
                $statement->fetchAll(PDO::FETCH_ASSOC),
            );
        }
    }

    return $plans;
}

/**
 * Lie les valeurs (entiers en INT, vecteurs en texte JSON lu par VEC_FromText) puis exécute.
 *
 * @param  list<int|string>  $values
 */
function executeBound(PDOStatement $statement, array $values): void
{
    foreach ($values as $index => $value) {
        $statement->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $statement->execute();
}

/**
 * La question est lue UNE fois dans une variable de session : écrite VEC_FromText(?) dans la
 * distance, MariaDB la relirait pour chaque ligne (20 fois plus lent, voir RAPPORT.md).
 */
function setQueryVector(PDO $pdo, string $vectorJson): void
{
    $pdo->prepare('SET @bench_query = VEC_FromText(?)')->execute([$vectorJson]);
}

/**
 * @param  list<float>  $vector
 */
function vectorJson(array $vector): string
{
    return json_encode($vector, JSON_THROW_ON_ERROR);
}

/**
 * @return list<float>
 */
function randomUnitVector(int $dim): array
{
    $vector = [];
    for ($i = 0; $i < $dim; $i++) {
        $vector[] = gaussian();
    }

    return normalize($vector);
}

/**
 * @param  list<float>  $vector
 * @return list<float>
 */
function perturb(array $vector, float $noise, int $dim): array
{
    $scale = $noise / sqrt($dim);
    foreach ($vector as $i => $value) {
        $vector[$i] = $value + gaussian() * $scale;
    }

    return normalize($vector);
}

/**
 * @param  list<float>  $vector
 * @return list<float>
 */
function normalize(array $vector): array
{
    $norm = sqrt(array_sum(array_map(fn (float $v): float => $v * $v, $vector)));

    return array_map(fn (float $v): float => $v / $norm, $vector);
}

function gaussian(): float
{
    $u = (mt_rand() + 1) / (mt_getrandmax() + 2);
    $v = mt_rand() / mt_getrandmax();

    return sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
}

function connect(): PDO
{
    $name = (string) (getenv('BENCH_DB_NAME') ?: 'test_vector_bench');

    if (! preg_match('/^(test_|bench_)/', $name)) {
        fwrite(STDERR, "Base refusée : « {$name} ». Le banc ne travaille que dans une base test_* ou bench_*.\n");
        exit(1);
    }

    return new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', getenv('BENCH_DB_HOST') ?: '127.0.0.1', getenv('BENCH_DB_PORT') ?: '3306', $name),
        (string) (getenv('BENCH_DB_USER') ?: 'memo_user'),
        (string) (getenv('BENCH_DB_PASSWORD') ?: ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
    );
}

/**
 * @param  list<string>  $argv
 * @return array<string, string|null>
 */
function parseOptions(array $argv): array
{
    $options = DEFAULT_OPTIONS;

    foreach (array_slice($argv, 1) as $argument) {
        if (! preg_match('/^--([a-z-]+)=(.*)$/', $argument, $match) || ! array_key_exists($match[1], $options)) {
            fwrite(STDERR, "Option inconnue : {$argument}\n");
            exit(1);
        }
        $options[$match[1]] = $match[2];
    }

    return $options;
}

/**
 * @return list<int>
 */
function intList(?string $value): array
{
    return array_map('intval', array_filter(explode(',', (string) $value), 'strlen'));
}
