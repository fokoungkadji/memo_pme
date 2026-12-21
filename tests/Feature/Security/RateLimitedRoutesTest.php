<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RateLimitedRoutesTest extends TestCase
{
    public function test_every_route_of_the_application_is_rate_limited(): void
    {
        $unlimited = collect(Route::getRoutes()->getRoutes())
            ->reject(fn (RoutingRoute $route): bool => $this->isFrameworkAssetRoute($route))
            ->reject(fn (RoutingRoute $route): bool => collect($route->gatherMiddleware())
                ->contains(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle')))
            ->map(fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([], $unlimited, 'Routes sans limite de débit : '.implode(', ', $unlimited));
    }

    public function test_the_health_route_still_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    /**
     * Fichiers statiques servis par Livewire et Laravel (scripts, cartes de sources,
     * fichiers du disque local) : aucun traitement métier derrière.
     */
    private function isFrameworkAssetRoute(RoutingRoute $route): bool
    {
        $isLivewireAsset = str_starts_with($route->uri(), 'livewire') && ! in_array('POST', $route->methods(), true);

        return $isLivewireAsset || str_starts_with($route->uri(), 'storage/');
    }
}
