<?php

/**
 * Banc d'essai du modèle de génération (tâche 18.1) : envoie un vrai prompt RAG en français à Ollama,
 * en streaming, et mesure ce que vit l'utilisateur. À lancer sur la machine d'Ollama (il lit /proc pour
 * la mémoire et le swap). Aucune clé : seule l'adresse d'Ollama est réglable (--url ou OLLAMA_URL).
 *
 * Exemple :
 *   php scripts/llm-bench/bench.php --model=llama3.2:1b --cold --repeat=2 --label=base
 *   php scripts/llm-bench/bench.php --model=qwen2.5:3b --extracts=3 --length=short --num-thread=3
 *
 * Chaque réponse devient une ligne JSON dans --out (par défaut scripts/llm-bench/results/AAAA-MM-JJ.jsonl,
 * non versionné) ; report.php en fait un tableau.
 */

declare(strict_types=1);

const SYSTEM_PROMPT = <<<'TXT'
Tu es l'assistant documentaire d'une PME. Réponds uniquement à partir des extraits fournis, jamais à partir de tes connaissances générales.
Cite la source de chaque information avec le numéro de l'extrait entre crochets, par exemple [2].
Si les extraits ne contiennent pas la réponse, réponds exactement : « Je ne trouve pas cette information dans vos documents. » et n'invente rien.
Réponds en français correct, de façon brève et précise, en cinq phrases au maximum.
TXT;

const DEFAULT_OPTIONS = [
    'model' => null,
    'scenarios' => 'simple,multi,absente',
    'extracts' => '5',
    'length' => 'long',
    'repeat' => '1',
    'num-thread' => null,
    'num-ctx' => null,
    'num-predict' => '320',
    'keep-alive' => '5m',
    'label' => 'base',
    'url' => null,
    'out' => null,
];

main($argv);

/**
 * @param  list<string>  $argv
 */
function main(array $argv): void
{
    $options = readOptions();
    $corpus = require __DIR__.'/corpus.php';
    $scenarios = require __DIR__.'/scenarios.php';
    $outFile = $options['out'] ?? __DIR__.'/results/'.date('Y-m-d').'.jsonl';

    if (! is_dir(dirname($outFile))) {
        mkdir(dirname($outFile), 0775, true);
    }

    if (isset($options['cold'])) {
        unloadModel($options);
    }

    foreach (explode(',', $options['scenarios']) as $scenarioKey) {
        if (! isset($scenarios[$scenarioKey])) {
            fail("Scénario inconnu : {$scenarioKey}");
        }

        for ($run = 1; $run <= (int) $options['repeat']; $run++) {
            $messages = buildMessages($scenarios[$scenarioKey], $corpus, (int) $options['extracts'], $options['length']);
            $result = runChat($options, $messages);
            $record = [
                'at' => date(DATE_ATOM),
                'label' => $options['label'],
                'model' => $options['model'],
                'scenario' => $scenarioKey,
                'run' => $run,
                'cold' => isset($options['cold']) && $run === 1 && $scenarioKey === explode(',', $options['scenarios'])[0],
                'extracts' => (int) $options['extracts'],
                'length' => $options['length'],
                'num_thread' => $options['num-thread'] === null ? null : (int) $options['num-thread'],
                'num_ctx' => $options['num-ctx'] === null ? null : (int) $options['num-ctx'],
                'keep_alive' => $options['keep-alive'],
                'prompt_chars' => mb_strlen($messages[0]['content'].$messages[1]['content']),
            ] + $result;

            file_put_contents($outFile, json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND);
            printRecord($record);
        }
    }
}

/**
 * @return array<string, string|false|null>
 */
function readOptions(): array
{
    $longOptions = array_map(fn (string $name): string => $name.':', array_keys(DEFAULT_OPTIONS));
    $longOptions[] = 'cold';
    $options = getopt('', $longOptions) + DEFAULT_OPTIONS;
    $options['url'] ??= getenv('OLLAMA_URL') ?: 'http://127.0.0.1:11434';

    if ($options['model'] === null) {
        fail('Indiquez le modèle : --model=llama3.2:1b');
    }

    if (! in_array($options['length'], ['long', 'short'], true) || (int) $options['extracts'] < 1 || (int) $options['extracts'] > 5) {
        fail('--length vaut long ou short ; --extracts va de 1 à 5.');
    }

    return $options;
}

/**
 * Le numéro de demande placé avant les extraits empêche Ollama de réutiliser tout le prompt d'une
 * répétition à l'autre : seule la consigne système, commune à toutes les questions, reste en cache,
 * comme dans l'application.
 *
 * @param  array{question: string, extracts: list<string>}  $scenario
 * @param  array<string, array{document: string, section: string, core: string, context: string}>  $corpus
 * @return list<array{role: string, content: string}>
 */
function buildMessages(array $scenario, array $corpus, int $extractCount, string $length): array
{
    $blocks = [];

    foreach (array_slice($scenario['extracts'], 0, $extractCount) as $index => $extractKey) {
        $extract = $corpus[$extractKey];
        $text = $length === 'long' ? $extract['core'].' '.$extract['context'] : $extract['core'];
        $blocks[] = sprintf("[%d] %s — %s\n%s", $index + 1, $extract['document'], $extract['section'], $text);
    }

    $user = 'Demande n° '.bin2hex(random_bytes(4))."\n\nExtraits :\n\n".implode("\n\n", $blocks)."\n\nQuestion : ".$scenario['question'];

    return [
        ['role' => 'system', 'content' => SYSTEM_PROMPT],
        ['role' => 'user', 'content' => $user],
    ];
}

/**
 * @param  array<string, string|false|null>  $options
 * @param  list<array{role: string, content: string}>  $messages
 * @return array<string, mixed>
 */
function runChat(array $options, array $messages): array
{
    $modelOptions = ['temperature' => 0.2, 'seed' => 42, 'num_predict' => (int) $options['num-predict']];

    foreach (['num-thread' => 'num_thread', 'num-ctx' => 'num_ctx'] as $cliName => $ollamaName) {
        if ($options[$cliName] !== null) {
            $modelOptions[$ollamaName] = (int) $options[$cliName];
        }
    }

    $payload = ['model' => $options['model'], 'messages' => $messages, 'stream' => true, 'keep_alive' => $options['keep-alive'], 'options' => $modelOptions];
    $state = ['buffer' => '', 'answer' => '', 'first_token_at' => null, 'final' => null, 'min_available_mb' => PHP_INT_MAX];
    $swapBefore = swapPages();
    $startedAt = hrtime(true);

    $curl = curl_init(rtrim((string) $options['url'], '/').'/api/chat');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 900,
        CURLOPT_NOPROGRESS => false,
        CURLOPT_XFERINFOFUNCTION => function () use (&$state): int {
            $state['min_available_mb'] = min($state['min_available_mb'], memAvailableMb());

            return 0;
        },
        CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$state, $startedAt): int {
            $state['buffer'] .= $chunk;

            while (($newline = strpos($state['buffer'], "\n")) !== false) {
                $line = substr($state['buffer'], 0, $newline);
                $state['buffer'] = substr($state['buffer'], $newline + 1);
                readStreamLine($line, $state, $startedAt);
            }

            return strlen($chunk);
        },
    ]);

    if (curl_exec($curl) === false) {
        fail('Ollama ne répond pas : '.curl_error($curl));
    }

    $wallSeconds = (hrtime(true) - $startedAt) / 1e9;
    $final = $state['final'] ?? fail('Réponse incomplète d’Ollama : '.$state['buffer']);
    $swapAfter = swapPages();

    return [
        'ttft_s' => $state['first_token_at'] === null ? null : round($state['first_token_at'], 2),
        'total_s' => round($wallSeconds, 2),
        'load_s' => round(($final['load_duration'] ?? 0) / 1e9, 2),
        'prompt_tokens' => $final['prompt_eval_count'] ?? 0,
        'prompt_s' => round(($final['prompt_eval_duration'] ?? 0) / 1e9, 2),
        'prompt_tps' => rate($final['prompt_eval_count'] ?? 0, $final['prompt_eval_duration'] ?? 0),
        'eval_tokens' => $final['eval_count'] ?? 0,
        'eval_tps' => rate($final['eval_count'] ?? 0, $final['eval_duration'] ?? 0),
        'done_reason' => $final['done_reason'] ?? null,
        'model_size_mb' => loadedModelSizeMb((string) $options['url'], (string) $options['model']),
        'runner_rss_mb' => runnerRssMb(),
        'min_available_mb' => $state['min_available_mb'] === PHP_INT_MAX ? memAvailableMb() : $state['min_available_mb'],
        'swap_in_pages' => $swapAfter['in'] - $swapBefore['in'],
        'swap_out_pages' => $swapAfter['out'] - $swapBefore['out'],
        'answer' => trim($state['answer']),
    ];
}

/**
 * @param  array{buffer: string, answer: string, first_token_at: float|null, final: array<string, mixed>|null, min_available_mb: int}  $state
 */
function readStreamLine(string $line, array &$state, int $startedAt): void
{
    if (trim($line) === '') {
        return;
    }

    $data = json_decode($line, true);

    if (! is_array($data)) {
        fail('Ligne illisible dans la réponse d’Ollama : '.$line);
    }

    if (isset($data['error'])) {
        fail('Erreur d’Ollama : '.$data['error']);
    }

    $content = $data['message']['content'] ?? '';

    if ($content !== '' && $state['first_token_at'] === null && trim($content) !== '') {
        $state['first_token_at'] = (hrtime(true) - $startedAt) / 1e9;
    }

    $state['answer'] .= $content;

    if (($data['done'] ?? false) === true) {
        $state['final'] = $data;
    }
}

/**
 * @param  array<string, string|false|null>  $options
 */
function unloadModel(array $options): void
{
    $curl = curl_init(rtrim((string) $options['url'], '/').'/api/generate');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['model' => $options['model'], 'keep_alive' => 0]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
    ]);
    curl_exec($curl);
    sleep(2);
}

function loadedModelSizeMb(string $url, string $model): ?int
{
    $json = @file_get_contents(rtrim($url, '/').'/api/ps');
    $models = $json === false ? [] : (json_decode($json, true)['models'] ?? []);

    $names = str_contains($model, ':') ? [$model] : [$model, $model.':latest'];

    foreach ($models as $loaded) {
        if (in_array($loaded['name'] ?? '', $names, true)) {
            return (int) round($loaded['size'] / 1048576);
        }
    }

    return null;
}

/**
 * Mémoire résidente du processus qui porte le modèle : « llama-server » depuis Ollama 0.40, « ollama
 * runner » avant (somme s'il y en a plusieurs).
 */
function runnerRssMb(): ?int
{
    $total = 0;

    foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $cmdlineFile) {
        $cmdline = (string) @file_get_contents($cmdlineFile);

        if (str_contains($cmdline, 'llama-server') || (str_contains($cmdline, 'ollama') && str_contains($cmdline, 'runner'))) {
            $status = (string) @file_get_contents(dirname($cmdlineFile).'/status');

            if (preg_match('/^VmRSS:\s+(\d+) kB/m', $status, $match) === 1) {
                $total += (int) $match[1];
            }
        }
    }

    return $total === 0 ? null : (int) round($total / 1024);
}

function memAvailableMb(): int
{
    preg_match('/^MemAvailable:\s+(\d+) kB/m', (string) @file_get_contents('/proc/meminfo'), $match);

    return (int) round(((int) ($match[1] ?? 0)) / 1024);
}

/**
 * @return array{in: int, out: int}
 */
function swapPages(): array
{
    $vmstat = (string) @file_get_contents('/proc/vmstat');
    preg_match('/^pswpin (\d+)/m', $vmstat, $in);
    preg_match('/^pswpout (\d+)/m', $vmstat, $out);

    return ['in' => (int) ($in[1] ?? 0), 'out' => (int) ($out[1] ?? 0)];
}

function rate(int $tokens, int $nanoseconds): ?float
{
    return $nanoseconds > 0 ? round($tokens / ($nanoseconds / 1e9), 1) : null;
}

/**
 * @param  array<string, mixed>  $record
 */
function printRecord(array $record): void
{
    printf(
        "\n== %s | %s | %s n°%d%s | %d extraits %s\n   premier mot %s s | total %s s | chargement %s s | prompt %d tokens à %s tok/s | génération %d tokens à %s tok/s\n   modèle %s Mo | runner %s Mo | RAM dispo min %d Mo | swap in/out %d/%d pages\n%s\n",
        $record['label'], $record['model'], $record['scenario'], $record['run'], $record['cold'] ? ' (à froid)' : '',
        $record['extracts'], $record['length'],
        $record['ttft_s'] ?? '-', $record['total_s'], $record['load_s'], $record['prompt_tokens'], $record['prompt_tps'] ?? '-',
        $record['eval_tokens'], $record['eval_tps'] ?? '-',
        $record['model_size_mb'] ?? '-', $record['runner_rss_mb'] ?? '-', $record['min_available_mb'],
        $record['swap_in_pages'], $record['swap_out_pages'],
        $record['answer'],
    );
}

function fail(string $message): never
{
    fwrite(STDERR, $message."\n");

    exit(1);
}
