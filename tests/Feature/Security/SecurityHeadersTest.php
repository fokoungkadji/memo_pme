<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_the_security_headers(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("base-uri 'self'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringNotContainsString('unsafe-eval', $policy);
        $this->assertStringNotContainsString('unsafe-inline', $policy);
    }

    public function test_error_pages_also_send_the_security_headers(): void
    {
        $this->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_livewire_scripts_carry_the_nonce_of_the_policy(): void
    {
        $response = $this->get(route('login'))->assertOk();
        $nonce = $this->nonceFrom($response);
        $policy = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", $policy);
        $this->assertStringContainsString("style-src 'self' 'nonce-{$nonce}'", $policy);
        $response->assertSee('nonce="'.$nonce.'"', false);
    }

    public function test_the_nonce_changes_on_every_request(): void
    {
        $first = $this->nonceFrom($this->get(route('login')));
        $second = $this->nonceFrom($this->get(route('login')));

        $this->assertNotSame($first, $second);
    }

    public function test_hsts_is_sent_in_production_with_a_one_day_max_age(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');

        $this->get(route('login'))->assertHeader('Strict-Transport-Security', 'max-age=86400');
    }

    public function test_hsts_is_not_sent_outside_production(): void
    {
        $this->get(route('login'))->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_the_password_reset_page_keeps_its_no_referrer_policy(): void
    {
        $this->get(route('password.reset', ['token' => 'jeton-de-test', 'email' => 'awa@example.com']))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_the_csp_allows_the_vite_dev_server_only_when_it_runs(): void
    {
        $hotFile = public_path('hot');
        $this->assertFileDoesNotExist($hotFile, 'Arrêter `npm run dev` avant de lancer ce test.');

        try {
            file_put_contents($hotFile, 'http://[::1]:5173');
            $policy = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');
        } finally {
            unlink($hotFile);
        }

        $this->assertStringContainsString('http://[::1]:5173', $policy);
        $this->assertStringContainsString('ws://[::1]:5173', $policy);
        $this->assertStringNotContainsString('5173', (string) $this->get(route('login'))->headers->get('Content-Security-Policy'));
    }

    private function nonceFrom(TestResponse $response): string
    {
        $matched = preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);
        $this->assertSame(1, $matched, 'La CSP ne contient pas de nonce.');

        return $matches[1];
    }
}
