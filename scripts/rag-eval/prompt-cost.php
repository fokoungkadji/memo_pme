<?php

/**
 * Coût des prompts d'un balayage de la recherche (tâche 25.3b) : chaque prompt DISTINCT des mesures
 * « retrieval » (results/e2e-<label>.json) est lu par Ollama avec une réponse d'un seul token, et on
 * relève prompt_eval_count et prompt_eval_duration.
 *
 * Deux cas, rendus indépendants de l'ordre des essais par une ligne « Mesure NNNNNN. » unique :
 *  - warm : la ligne est placée juste APRÈS la consigne fixe (RagPromptBuilder::cacheablePrefix()) :
 *    Ollama réutilise la consigne et relit tout le reste (cas normal en production) ;
 *  - cold : la ligne est placée au tout DÉBUT : rien n'est réutilisé (modèle qui vient de se charger,
 *    ou autre prompt passé entre-temps). Mesuré sur un prompt sur `--cold-every` de la référence.
 *
 * Exemple : php scripts/rag-eval/prompt-cost.php b253-c10 b253-c20 b253-c30 --label=b253
 * Sortie : results/prompt-cost-<label>.json, clé = sha1 des messages (sans la ligne ajoutée).
 */

declare(strict_types=1);

use App\Services\Rag\Answering\RagPromptBuilder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;

require __DIR__.'/autoload.php';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$labels = [];
$options = ['label' => 'prompts', 'cold-every' => '4'];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(label|cold-every)=([\w.-]+)$/', $argument, $found) === 1) {
        $options[$found[1]] = $found[2];
    } else {
        $labels[] = $argument;
    }
}

if ($labels === []) {
    fwrite(STDERR, "Usage : php scripts/rag-eval/prompt-cost.php <libellé de mesure retrieval>... [--label=X] [--cold-every=4]\n");
    exit(1);
}

$prompts = [];
$coldKeys = [];

foreach ($labels as $number => $label) {
    $measure = json_decode((string) file_get_contents(__DIR__.'/results/e2e-'.basename($label).'.json'), true, flags: JSON_THROW_ON_ERROR);

    foreach ($measure['rows'] as $position => $row) {
        foreach ($row['selections'] as $selection) {
            $key = sha1((string) json_encode($selection['messages']));
            $prompts[$key] = $selection['messages'];

            if ($number === 0 && $position % max(1, (int) $options['cold-every']) === 0) {
                $coldKeys[$key] = true;
            }
        }
    }
}

$url = rtrim((string) config('ai.llm.url'), '/');
$model = (string) config('ai.llm.model');
$settings = ['temperature' => (float) config('ai.llm.temperature'), 'num_predict' => 1, 'num_ctx' => (int) config('ai.llm.context_tokens')];

/**
 * @param  list<array{role: string, content: string}>  $messages
 * @return array{tokens: int, ms: float}
 */
$read = function (array $messages) use ($url, $model, $settings): array {
    $response = Http::timeout(600)->post($url.'/api/chat', ['model' => $model, 'messages' => $messages, 'stream' => false, 'options' => $settings])->throw();

    return ['tokens' => (int) $response->json('prompt_eval_count'), 'ms' => round(((int) $response->json('prompt_eval_duration')) / 1e6, 1)];
};

/**
 * @param  list<array{role: string, content: string}>  $messages
 * @return list<array{role: string, content: string}>
 */
$marked = function (array $messages, int $number, bool $atStart): array {
    $line = sprintf("Mesure %06d.\n", $number);
    $system = $messages[0]['content'];
    $at = $atStart ? 0 : strlen(RagPromptBuilder::cacheablePrefix());
    $messages[0]['content'] = substr($system, 0, $at).$line.substr($system, $at);

    return $messages;
};

// Modèle chargé et consigne fixe en mémoire avant la première mesure ; au passage, le surcoût en
// tokens de la ligne ajoutée.
$first = reset($prompts);
$plain = $read($first);
$run = random_int(100000, 800000);
$markerTokens = $read($marked($first, $run++, false))['tokens'] - $plain['tokens'];
$output = __DIR__.'/results/prompt-cost-'.$options['label'].'.json';
$results = ['generated' => date('c'), 'model' => $model, 'settings' => $settings, 'marker_tokens' => $markerTokens, 'prompts' => []];
$done = 0;

printf("%d prompts distincts, dont %d aussi sans réutilisation ; ligne ajoutée : %d tokens.\n", count($prompts), count($coldKeys), $markerTokens);

foreach ($prompts as $key => $messages) {
    $row = ['warm' => $read($marked($messages, $run++, false))];

    if (isset($coldKeys[$key])) {
        $row['cold'] = $read($marked($messages, $run++, true));
    }

    $results['prompts'][$key] = $row;
    file_put_contents($output, json_encode($results, JSON_PRETTY_PRINT));
    printf("[%d/%d] %d tokens, %.0f ms%s\n", ++$done, count($prompts), $row['warm']['tokens'], $row['warm']['ms'], isset($row['cold']) ? sprintf(' (sans réutilisation : %.0f ms)', $row['cold']['ms']) : '');
}

echo "Résultats : {$output}".PHP_EOL;
