<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Tests\TestCase;

/**
 * Email de facture : texte, version texte brut et thème (contraste du pied de page).
 * Le thème `memo` sert à tous les emails de l'application.
 */
class InvoiceEmailTest extends TestCase
{
    use RefreshDatabase;

    private const MAIL_BACKGROUND = '#fafafa';

    private const MIN_TEXT_CONTRAST = 4.5;

    public function test_every_email_uses_the_application_theme(): void
    {
        $this->assertSame('memo', config('mail.markdown.theme'));
        $this->assertFileExists(resource_path('views/vendor/mail/html/themes/memo.css'));
    }

    public function test_the_footer_text_and_links_reach_the_aa_contrast_on_the_email_background(): void
    {
        $css = (string) file_get_contents(resource_path('views/vendor/mail/html/themes/memo.css'));

        foreach (['.footer p', '.footer a'] as $selector) {
            $pattern = '/'.preg_quote($selector, '/').'\s*\{[^}]*color:\s*(#[0-9a-f]{6})/i';
            $this->assertMatchesRegularExpression($pattern, $css);
            preg_match($pattern, $css, $match);

            $this->assertGreaterThanOrEqual(self::MIN_TEXT_CONTRAST, $this->contrast($match[1], self::MAIL_BACKGROUND), "Contraste insuffisant : {$selector}");
        }
    }

    public function test_the_rendered_email_carries_the_readable_footer_colour(): void
    {
        $html = (string) (new InvoiceIssuedNotification($this->invoice()))->toMail(User::factory()->make())->render();

        $this->assertStringNotContainsString('#a1a1aa', $html);
    }

    public function test_the_plain_text_version_puts_a_no_break_space_before_the_colon(): void
    {
        $message = (new InvoiceIssuedNotification($this->invoice()))->toMail(User::factory()->make());

        $text = (string) app(Markdown::class)->renderText($message->markdown, $message->data());

        $this->assertStringContainsString("Voir mes achats\u{00A0}: ".route('credits.index'), $text);
        $this->assertStringNotContainsString('achats:', $text);
    }

    private function invoice(): Invoice
    {
        $purchase = Purchase::factory()->for(User::factory())->create(['amount_cents' => 1490]);
        $service = app(InvoiceService::class);
        $invoice = $service->issue($purchase);
        $this->assertNotNull($invoice);
        $service->renderPdf($invoice);

        return $invoice->fresh() ?? $invoice;
    }

    private function contrast(string $first, string $second): float
    {
        $lighter = max($this->luminance($first), $this->luminance($second));
        $darker = min($this->luminance($first), $this->luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    private function luminance(string $hex): float
    {
        $channels = array_map(
            fn (string $pair): float => hexdec($pair) / 255,
            str_split(ltrim($hex, '#'), 2),
        );
        $linear = array_map(
            fn (float $channel): float => $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
