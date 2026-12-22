<?php

namespace Tests\Feature;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class HealthRouteTest extends TestCase
{
    public function test_the_health_route_answers_a_minimal_json_without_any_page(): void
    {
        $response = $this->get('/up');

        $response->assertOk()
            ->assertExactJson(['status' => 'ok'])
            ->assertHeaderMissing('Set-Cookie');
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_the_health_response_loads_no_external_resource(): void
    {
        $body = (string) $this->get('/up')->getContent();

        $this->assertStringNotContainsString('http', $body);
        $this->assertStringNotContainsString('<', $body);
    }

    public function test_the_health_route_still_runs_the_framework_diagnostics_event(): void
    {
        Event::fake([DiagnosingHealth::class]);

        $this->get('/up')->assertOk();

        Event::assertDispatched(DiagnosingHealth::class);
    }

    public function test_the_health_route_keeps_its_rate_limit(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->get('/up')->assertOk();
        }

        $this->get('/up')->assertTooManyRequests();
    }
}
