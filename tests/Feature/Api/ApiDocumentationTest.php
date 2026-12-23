<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le guide (docs/api.md) et la spécification (docs/openapi.yaml) disent la même chose,
 * et ce qu'ils disent des en-têtes de limite est vrai.
 */
class ApiDocumentationTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    public function test_every_error_code_of_the_spec_is_in_the_guide(): void
    {
        preg_match('/^\s+enum: \[(unauthenticated[^\]]*)\]/m', $this->spec(), $match);
        $this->assertNotEmpty($match, 'Liste des codes d’erreur introuvable dans openapi.yaml.');

        foreach (array_map(trim(...), explode(',', $match[1])) as $code) {
            $this->assertStringContainsString('| `'.$code.'` |', $this->guide(), "Code absent de docs/api.md : {$code}");
        }
    }

    public function test_both_documents_say_the_upload_limit_is_counted_before_validation(): void
    {
        $this->assertStringContainsString('avant la validation', $this->guide());
        $this->assertMatchesRegularExpression('/UploadLimit:\s+description: [^\n]*avant la validation/', $this->spec());
        $this->assertMatchesRegularExpression("/'429': \{ \\\$ref: '#\/components\/responses\/UploadLimit' \}/", $this->spec());
        $this->assertStringContainsString('code: upload_limit', $this->spec());
    }

    public function test_the_guide_says_which_responses_carry_the_rate_limit_headers(): void
    {
        $this->assertStringNotContainsString('Les réponses portent `X-RateLimit-Limit`', $this->guide());
        $this->assertStringContainsString('401 (jeton refusé)', $this->guide());
        $this->assertStringContainsString('404 d\'adresse inconnue et 405', $this->guide());
    }

    public function test_the_rate_limit_headers_are_on_an_authenticated_answer_but_not_on_a_refused_token(): void
    {
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertHeader('X-RateLimit-Limit');
        $this->withToken($token)->getJson('/api/v1/documents/999999')->assertNotFound()->assertHeader('X-RateLimit-Limit');
        $this->withToken($token)->putJson('/api/v1/me')->assertStatus(405)->assertHeaderMissing('X-RateLimit-Limit');
        $this->app['auth']->forgetGuards();
        $this->withToken('1|memo_faux')->getJson('/api/v1/me')->assertUnauthorized()->assertHeaderMissing('X-RateLimit-Limit');
    }

    private function guide(): string
    {
        return (string) file_get_contents(base_path('docs/api.md'));
    }

    private function spec(): string
    {
        return (string) file_get_contents(base_path('docs/openapi.yaml'));
    }
}
