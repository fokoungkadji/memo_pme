<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Préchauffage d'Ollama (tâche 18.1) : après chaque démarrage d'Ollama, un service charge le modèle du
 * chat et celui des embeddings, pour que la première question ne paie pas le chargement. Le vrai
 * chargement n'est vérifié que sur le serveur (docs/deploy.md) ; ici, la syntaxe et les refus.
 */
class OllamaWarmupFilesTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../.github/deploy/memo-ollama-warmup.sh';

    private const UNIT = __DIR__.'/../../.github/deploy/memo-ollama-warmup.service';

    private string $envFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->envFile = sys_get_temp_dir().'/memo-warmup-test-'.bin2hex(random_bytes(4)).'.env';
    }

    protected function tearDown(): void
    {
        if (is_file($this->envFile)) {
            unlink($this->envFile);
        }

        parent::tearDown();
    }

    /**
     * Ollama est injoignable (port 1) : un test qui l'atteindrait échouerait au lieu de charger un modèle.
     *
     * @return array{int, string}
     */
    private function runScript(string $env): array
    {
        file_put_contents($this->envFile, $env);
        $command = sprintf(
            'MEMO_ENV_FILE=%s OLLAMA_URL=http://127.0.0.1:1 OLLAMA_WAIT_SECONDS=1 sh %s 2>&1',
            escapeshellarg($this->envFile),
            escapeshellarg(self::SCRIPT),
        );
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    public function test_the_warmup_script_has_valid_shell_syntax(): void
    {
        exec('sh -n '.escapeshellarg(self::SCRIPT).' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function test_the_warmup_script_is_executable(): void
    {
        $this->assertTrue(is_executable(self::SCRIPT));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidModelNames(): array
    {
        return [
            'guillemet' => ['llama3.2","keep_alive":0,"x":"'],
            'commande' => ['$(touch /tmp/pwned)'],
            'espace' => ['llama 3.2'],
        ];
    }

    #[DataProvider('invalidModelNames')]
    public function test_an_invalid_model_name_is_refused_before_calling_ollama(string $model): void
    {
        [$status, $output] = $this->runScript("LLM_PROVIDER=ollama\nLLM_MODEL={$model}\nEMBED_PROVIDER=ollama\nEMBED_MODEL=nomic-embed-text\n");

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('nom de modèle invalide', $output);
        $this->assertStringNotContainsString('Ollama ne répond pas', $output);
    }

    public function test_nothing_is_warmed_up_when_no_model_is_served_by_ollama(): void
    {
        [$status, $output] = $this->runScript("LLM_PROVIDER=openai\nLLM_MODEL=mistral-small-latest\nEMBED_PROVIDER=openai\nEMBED_MODEL=mistral-embed\n");

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('rien à préchauffer', $output);
    }

    public function test_an_unreachable_ollama_makes_the_warmup_fail_visibly(): void
    {
        [$status, $output] = $this->runScript("LLM_PROVIDER=ollama\nLLM_MODEL=llama3.2\nEMBED_PROVIDER=ollama\nEMBED_MODEL=nomic-embed-text\n");

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('Ollama ne répond pas', $output);
    }

    public function test_the_unit_runs_once_after_each_start_of_ollama(): void
    {
        $unit = (string) file_get_contents(self::UNIT);

        $this->assertStringContainsString('After=ollama.service', $unit);
        $this->assertStringContainsString('PartOf=ollama.service', $unit);
        $this->assertStringContainsString('Type=oneshot', $unit);
        $this->assertStringContainsString('ExecStart=/usr/local/bin/memo-ollama-warmup', $unit);
        $this->assertStringContainsString('WantedBy=ollama.service', $unit);
        $this->assertStringNotContainsString('RemainAfterExit=yes', $unit, 'resté actif, il ne se relancerait pas au redémarrage suivant');
    }
}
