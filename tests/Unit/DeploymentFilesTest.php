<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Garde les fichiers de déploiement cohérents : le script installé sur le serveur et le workflow
 * GitHub Actions qui l'appelle. Le vrai déploiement n'est testé qu'en production (docs/deploy.md).
 */
class DeploymentFilesTest extends TestCase
{
    private const SCRIPT = __DIR__.'/../../.github/deploy/memo-deploy.sh';

    private const WORKFLOW = __DIR__.'/../../.github/workflows/deploy.yml';

    private string $appRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->appRoot = sys_get_temp_dir().'/memo-deploy-test-'.bin2hex(random_bytes(4));
        mkdir($this->appRoot.'/releases', 0777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->appRoot));

        parent::tearDown();
    }

    /**
     * Lance le script avec une racine factice : aucune action ne touche au vrai serveur.
     *
     * @return array{int, string}
     */
    private function runScript(string $arguments): array
    {
        $command = sprintf(
            'MEMO_APP_ROOT=%s bash %s %s 2>&1',
            escapeshellarg($this->appRoot),
            escapeshellarg(self::SCRIPT),
            $arguments,
        );
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    private function makeRelease(string $name): string
    {
        $path = $this->appRoot.'/releases/'.$name;
        mkdir($path);
        touch($path.'/artisan');

        return $path;
    }

    public function test_the_deploy_script_has_valid_shell_syntax(): void
    {
        exec('bash -n '.escapeshellarg(self::SCRIPT).' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
    }

    public function test_the_deploy_script_is_executable(): void
    {
        $this->assertTrue(is_executable(self::SCRIPT));
    }

    public function test_the_script_lists_releases_and_marks_the_active_one(): void
    {
        $this->makeRelease('20261201000000-aaaaaaa');
        $active = $this->makeRelease('20261202000000-bbbbbbb');
        mkdir($this->appRoot.'/releases/pas-une-version');
        symlink($active, $this->appRoot.'/current');

        [$status, $output] = $this->runScript('releases');

        $this->assertSame(0, $status, $output);
        $this->assertStringContainsString('  20261201000000-aaaaaaa', $output);
        $this->assertStringContainsString('* 20261202000000-bbbbbbb (active)', $output);
        $this->assertStringNotContainsString('pas-une-version', $output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCommits(): array
    {
        return [
            'vide' => [''],
            'trop court' => ['abc123'],
            'majuscules' => [str_repeat('A', 40)],
            'injection' => ['$(touch /tmp/pwned)aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'],
        ];
    }

    #[DataProvider('invalidCommits')]
    public function test_deploy_refuses_an_invalid_commit_id(string $commit): void
    {
        [$status, $output] = $this->runScript('deploy '.escapeshellarg($commit));

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('identifiant de commit invalide', $output);
        $this->assertSame([], glob($this->appRoot.'/releases/*'));
    }

    public function test_the_script_refuses_an_unknown_action(): void
    {
        [$status, $output] = $this->runScript('rm-rf');

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('action inconnue', $output);
    }

    public function test_rollback_without_a_previous_release_fails_cleanly(): void
    {
        $only = $this->makeRelease('20261201000000-aaaaaaa');
        symlink($only, $this->appRoot.'/current');

        [$status, $output] = $this->runScript('rollback');

        $this->assertNotSame(0, $status);
        $this->assertStringContainsString('aucune version précédente', $output);
        $this->assertSame($only, readlink($this->appRoot.'/current'));
    }

    public function test_the_script_keeps_five_releases_and_checks_the_site_after_switching(): void
    {
        $script = (string) file_get_contents(self::SCRIPT);

        $this->assertStringContainsString('KEEP_RELEASES=5', $script);
        $this->assertStringContainsString('composer install --no-dev --optimize-autoloader', $script);
        $this->assertStringContainsString('migrate --force', $script);
        $this->assertStringContainsString('/up', $script);
        $this->assertStringContainsString('switch_to "$previous"', $script, 'retour automatique si /up échoue');
    }

    public function test_a_deployment_drains_the_question_queue_before_reloading_php_fpm(): void
    {
        $script = (string) file_get_contents(self::SCRIPT);

        $drain = strpos($script, 'ai:drain --wait=');
        $reload = strpos($script, 'systemctl reload php8.4-fpm');
        $release = strpos($script, 'ai:drain --release');

        $this->assertNotFalse($drain);
        $this->assertNotFalse($reload);
        $this->assertNotFalse($release);
        $this->assertTrue($drain < $reload && $reload < $release, 'vidage, rechargement, puis réouverture de la file');
        $this->assertStringContainsString("switch_to \"\$release\"\n    PENDING_RELEASE=\"\"\n    refresh_runtime drain", $script, 'seul un déploiement normal attend les réponses en cours');
        $this->assertSame(1, substr_count($script, 'refresh_runtime drain'), 'un retour arrière recharge tout de suite');
        $this->assertStringContainsString('trap on_exit EXIT', $script);
        $this->assertMatchesRegularExpression('/on_exit\(\) \{[^}]*reopen_queue/s', $script, 'la file rouvre même si le script s’arrête pendant le vidage');
        $this->assertMatchesRegularExpression('/reload php8\.4-fpm \|\| reload_status=\$\?\n.*\n\s*reopen_queue\n\s*\[ "\$reload_status" -eq 0 \] \|\| fail/', $script, 'la file rouvre même si le rechargement échoue');
    }

    public function test_the_workflow_deploys_only_after_a_successful_ci_run_on_main(): void
    {
        $workflow = (string) file_get_contents(self::WORKFLOW);

        $this->assertStringContainsString('workflow_run:', $workflow);
        $this->assertStringContainsString('workflows: [CI]', $workflow);
        $this->assertStringContainsString('branches: [main]', $workflow);
        $this->assertStringContainsString("github.event.workflow_run.conclusion == 'success'", $workflow);
        $this->assertStringContainsString("github.event.workflow_run.event == 'push'", $workflow);
        $this->assertStringContainsString('cancel-in-progress: false', $workflow);
        $this->assertStringContainsString('curl -fsS', $workflow);
        $this->assertStringContainsString('/up', $workflow);
    }

    public function test_the_workflow_builds_the_front_end_on_github_not_on_the_server(): void
    {
        $workflow = (string) file_get_contents(self::WORKFLOW);

        $this->assertStringContainsString('npm run build', $workflow);
        $this->assertStringContainsString("--exclude='./node_modules'", $workflow);
        $this->assertStringContainsString("--exclude='./.env*'", $workflow);
    }

    public function test_the_workflow_reads_every_credential_from_github_secrets(): void
    {
        $workflow = (string) file_get_contents(self::WORKFLOW);

        foreach (['DEPLOY_HOST', 'DEPLOY_USER', 'DEPLOY_SSH_KEY', 'DEPLOY_KNOWN_HOSTS'] as $secret) {
            $this->assertStringContainsString('${{ secrets.'.$secret.' }}', $workflow);
        }

        $this->assertStringNotContainsString('PRIVATE KEY', $workflow);
        $this->assertStringNotContainsString('root@', $workflow);
        $this->assertStringContainsString('StrictHostKeyChecking=yes', $workflow);
    }
}
