<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Laravel Boost est un outil de développement : il ne doit jamais faire partie
 * d'une installation de production (`composer install --no-dev`).
 */
class DevelopmentOnlyPackagesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        return json_decode(File::get(base_path($path)), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_boost_is_a_development_dependency_only(): void
    {
        $composer = $this->readJson('composer.json');

        $this->assertArrayHasKey('laravel/boost', $composer['require-dev']);
        $this->assertArrayNotHasKey('laravel/boost', $composer['require']);
    }

    public function test_the_lock_file_lists_boost_under_dev_packages_only(): void
    {
        $lock = $this->readJson('composer.lock');

        $this->assertContains('laravel/boost', array_column($lock['packages-dev'], 'name'));
        $this->assertNotContains('laravel/boost', array_column($lock['packages'], 'name'));
    }

    public function test_no_composer_script_runs_boost(): void
    {
        $scripts = json_encode($this->readJson('composer.json')['scripts'], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsStringIgnoringCase('boost', $scripts);
    }

    public function test_application_code_never_references_boost(): void
    {
        foreach (['app', 'bootstrap', 'config', 'routes', 'resources', 'database'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if (! str_ends_with($file->getFilename(), '.php') || str_contains($file->getPathname(), 'bootstrap/cache')) {
                    continue;
                }

                $this->assertDoesNotMatchRegularExpression(
                    '/Laravel\\\\Boost|boost:/i',
                    File::get($file->getPathname()),
                    "{$file->getPathname()} mentionne Boost : il n'existe pas en production.",
                );
            }
        }
    }
}
