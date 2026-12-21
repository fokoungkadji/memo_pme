<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_verification_email_is_in_french_and_signed_with_the_app_name(): void
    {
        $user = User::factory()->unverified()->create(['name' => 'Awa Ndiaye']);

        $mail = (new VerifyEmailNotification)->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Validez votre adresse email — Mémo_PME', $mail->subject);
        $this->assertStringContainsString('Bonjour,', $html);
        $this->assertStringNotContainsString('Awa Ndiaye', $html);
        $this->assertStringContainsString('Valider mon adresse email', $html);
        $this->assertStringContainsString('Mémo_PME', $html);
        $this->assertStringContainsString('/verification-email/'.$user->id.'/'.sha1($user->email), $html);
        $this->assertStringContainsString('signature=', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('trouble clicking', $html);
    }

    public function test_the_reset_email_is_in_french_and_carries_the_token_and_the_email(): void
    {
        $user = User::factory()->create(['name' => 'Awa Ndiaye', 'email' => 'awa@example.com']);

        $mail = (new ResetPasswordNotification('le-jeton'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Réinitialisation de votre mot de passe — Mémo_PME', $mail->subject);
        $this->assertStringContainsString('Bonjour,', $html);
        $this->assertStringNotContainsString('Awa Ndiaye', $html);
        $this->assertStringContainsString('Choisir un nouveau mot de passe', $html);
        $this->assertStringContainsString('/reinitialisation-mot-de-passe/le-jeton', $html);
        $this->assertStringContainsString('60 minutes', $html);
        $this->assertStringContainsString('ignorez', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }

    public function test_a_markdown_link_in_the_name_never_reaches_the_email(): void
    {
        $user = User::factory()->unverified()->create(['name' => '[Cliquez ici](https://evil.example)']);

        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();

        $this->assertStringNotContainsString('evil.example', $html);
    }
}
