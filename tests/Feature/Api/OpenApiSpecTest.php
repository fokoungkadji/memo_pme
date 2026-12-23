<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Keeps docs/openapi.yaml in step with routes/api.php: every API route must be
 * documented, and the spec must not describe a route that does not exist.
 *
 * The spec is read as text (no YAML dependency): under `paths:`, a path is a key
 * indented by two spaces and its operations are keys indented by four spaces.
 */
class OpenApiSpecTest extends TestCase
{
    private const SPEC_PATH = 'docs/openapi.yaml';

    private const HTTP_METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function test_every_api_route_is_documented_in_the_openapi_spec(): void
    {
        $documented = $this->documentedOperations();

        foreach ($this->apiOperations() as $operation) {
            $this->assertContains($operation, $documented, "Route absente de docs/openapi.yaml : {$operation}");
        }
    }

    public function test_the_openapi_spec_documents_no_route_that_does_not_exist(): void
    {
        $routes = $this->apiOperations();

        foreach ($this->documentedOperations() as $operation) {
            $this->assertContains($operation, $routes, "docs/openapi.yaml décrit une route inexistante : {$operation}");
        }
    }

    public function test_the_spec_targets_the_versioned_api_prefix(): void
    {
        $spec = $this->spec();

        $this->assertStringStartsWith('openapi: 3.1.', $spec);
        $this->assertStringContainsString('url: https://bezout.fokoung-kadji.13h37.io/api/v1', $spec);
    }

    /**
     * @return list<string> Operations such as "GET /documents/{document}", relative to /api/v1.
     */
    private function apiOperations(): array
    {
        $operations = [];

        /** @var Route $route */
        foreach (RouteFacade::getRoutes() as $route) {
            if (! Str::startsWith($route->uri(), 'api/v1/')) {
                continue;
            }

            $path = '/'.Str::after($route->uri(), 'api/v1/');

            foreach ($route->methods() as $method) {
                if (in_array(strtolower($method), self::HTTP_METHODS, true)) {
                    $operations[] = $method.' '.$path;
                }
            }
        }

        sort($operations);

        return array_values(array_unique($operations));
    }

    /**
     * @return list<string>
     */
    private function documentedOperations(): array
    {
        $operations = [];
        $inPaths = false;
        $currentPath = null;

        foreach (preg_split('/\R/', $this->spec()) ?: [] as $line) {
            if (preg_match('/^\S/', $line) === 1) {
                $inPaths = $line === 'paths:';
                $currentPath = null;

                continue;
            }

            if (! $inPaths) {
                continue;
            }

            if (preg_match('#^  (/\S*):\s*$#', $line, $matches) === 1) {
                $currentPath = $matches[1];

                continue;
            }

            if ($currentPath !== null && preg_match('/^    ([a-z]+):\s*$/', $line, $matches) === 1
                && in_array($matches[1], self::HTTP_METHODS, true)) {
                $operations[] = strtoupper($matches[1]).' '.$currentPath;
            }
        }

        sort($operations);

        $this->assertNotEmpty($operations, 'Aucune opération lue dans docs/openapi.yaml.');

        return $operations;
    }

    private function spec(): string
    {
        $contents = file_get_contents(base_path(self::SPEC_PATH));

        $this->assertIsString($contents);

        return $contents;
    }
}
