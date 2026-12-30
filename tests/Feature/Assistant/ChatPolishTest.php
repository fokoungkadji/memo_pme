<?php

namespace Tests\Feature\Assistant;

use App\Livewire\Assistant\Chat;
use App\Models\User;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Support\BalanceSummary;
use App\Support\RelativeTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rag\Answering\Fakes\CallbackAnswerGenerator;
use Tests\TestCase;

/**
 * Finition du chat (tâche 21.5) : solde mis à jour en direct, date « à l'instant », aspect des boutons
 * désactivés, saisie sur écran tactile, cibles tactiles et références Alpine gardées avant les attentes.
 */
class ChatPolishTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    private function source(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_the_balance_lines_follow_the_account(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 9, 'credits_balance' => 0])->save();

        $this->assertSame(['0 requête achetée', '9 requêtes offertes'], BalanceSummary::lines($user->fresh()));
        $this->assertSame(['0 requête achetée', '0 requête offerte'], BalanceSummary::lines(null));
    }

    public function test_the_chat_tells_the_browser_the_new_balance_after_an_answer(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator(['Réponse.']));
        $before = $user->fresh()->free_requests_left;

        Livewire::test(Chat::class)->set('question', 'Une question ?')->call('send', 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6')
            ->assertDispatched('balance-updated', lines: BalanceSummary::lines($user->fresh()));

        $this->assertSame($before - 1, $user->fresh()->free_requests_left);
    }

    public function test_the_layout_marks_the_balance_areas_the_browser_rewrites(): void
    {
        $layout = $this->source('resources/views/components/layouts/app.blade.php');

        $this->assertSame(2, substr_count($layout, 'data-balance-list'));
        $this->assertStringContainsString('data-balance-text', $layout);
        $this->assertStringContainsString("addEventListener('balance-updated'", $this->source('resources/js/app.js'));
        $this->assertStringContainsString('textContent', $this->source('resources/js/app.js'));
    }

    public function test_a_recent_conversation_reads_just_now_not_zero_seconds(): void
    {
        $this->assertSame('à l’instant', RelativeTime::label(now()->subSeconds(5)));
        $this->assertSame('à l’instant', RelativeTime::label(now()));
        $this->assertStringContainsString('minute', RelativeTime::label(now()->subMinutes(3)));
        $this->assertStringNotContainsString('0 seconde', $this->source('resources/views/livewire/assistant/conversation-list.blade.php'));
    }

    public function test_disabled_buttons_stay_readable_instead_of_fading(): void
    {
        $button = $this->source('resources/views/components/button.blade.php');

        $this->assertStringNotContainsString('opacity-60', $button);
        $this->assertStringContainsString('disabled:bg-surface-muted', $button);
        $this->assertStringContainsString('disabled:text-muted', $button);
        $this->assertStringContainsString('aria-disabled:text-muted', $button);
    }

    public function test_enter_makes_a_new_line_on_touch_screens_and_the_hint_says_so(): void
    {
        $js = $this->source('resources/js/app.js');
        $view = $this->source('resources/views/livewire/assistant/chat.blade.php');

        $this->assertStringContainsString("TOUCH_QUERY = '(pointer: coarse)'", $js);
        $this->assertStringContainsString('window.matchMedia(TOUCH_QUERY).matches', $js);
        $this->assertStringContainsString("__('assistant.chat.hint_touch')", $view);
        $this->assertStringContainsString('pointer-coarse:hidden', $view);
        $this->assertStringNotContainsString('Entrée pour envoyer', __('assistant.chat.hint_touch'));
    }

    public function test_the_error_disappears_when_the_text_changes(): void
    {
        $js = $this->source('resources/js/app.js');
        $view = $this->source('resources/views/livewire/assistant/chat.blade.php');

        $this->assertStringContainsString('this.errorDismissed = true;', $js);
        $this->assertStringContainsString('this.errorDismissed = false;', $js);
        $this->assertStringContainsString('x-show="errorVisible"', $view);
        $this->assertStringContainsString('x-bind:aria-invalid="invalidState"', $view);
    }

    public function test_alpine_references_are_kept_before_every_wait(): void
    {
        $js = $this->source('resources/js/app.js');

        // « Afficher plus » : la racine est gardée, puis passée à focusRow.
        $this->assertStringContainsString('const root = this.$root;', $js);
        $this->assertStringContainsString('this.focusRow(root, before,', $js);
        $this->assertStringNotContainsString('this.$root.querySelectorAll(\'[data-conversation-row]\')[index]', $js);
        // Envoi, nouvelle tentative, renommage et copie : plus de `$refs` relu dans le `finally`/après l'attente.
        $this->assertStringContainsString('this.finish(input);', $js);
        $this->assertStringNotContainsString('this.finish();', $js);
        $this->assertStringContainsString('const { link, input } = this.$refs;', $js);
        $this->assertStringContainsString('const field = this.$refs.token;', $js);
    }

    public function test_the_older_messages_button_keeps_the_focus_while_loading(): void
    {
        $view = $this->source('resources/views/livewire/assistant/chat.blade.php');

        $this->assertStringContainsString('data-load-older x-on:click="loadOlder()" x-bind:aria-disabled="olderLoading || sending"', $view);
        $this->assertStringNotContainsString('x-bind:disabled="olderLoading', $view);
    }

    public function test_the_thread_is_aligned_with_the_header_and_sources_use_the_full_width_on_phones(): void
    {
        $view = $this->source('resources/views/livewire/assistant/chat.blade.php');

        $this->assertStringNotContainsString('mx-auto flex w-full max-w-3xl', $view);
        $this->assertStringNotContainsString('<div class="mx-auto w-full max-w-3xl">', $view);
        $this->assertStringContainsString('w-full min-w-0 space-y-3', $view);
        $this->assertStringContainsString('sm:max-w-[85%]', $view);
    }

    public function test_touch_targets_of_citations_and_source_titles_are_enlarged(): void
    {
        $this->assertStringContainsString('class="link -mx-1 px-1 py-3"', $this->source('resources/views/components/answer-text.blade.php'));
        $this->assertStringContainsString('-my-3 inline-block py-3 lg:my-0 lg:py-0', $this->source('resources/views/components/source-item.blade.php'));
    }

    public function test_the_composer_never_takes_more_than_a_third_of_a_short_screen(): void
    {
        $this->assertStringContainsString('max-height: min(12rem, 30dvh);', $this->source('resources/css/app.css'));
        $this->assertStringContainsString('@media (max-height: 32rem)', $this->source('resources/css/app.css'));
        $this->assertStringContainsString('chat-hint', $this->source('resources/views/livewire/assistant/chat.blade.php'));
    }

    public function test_the_drawer_button_does_not_announce_a_dialog_and_a_skip_link_reaches_the_input(): void
    {
        $view = $this->source('resources/views/livewire/assistant/chat.blade.php');

        $this->assertStringNotContainsString('aria-haspopup="dialog"', $view);
        $this->assertStringContainsString("__('assistant.chat.skip_to_input')", $view);
        $this->assertStringContainsString('href="#question"', $view);
        $this->assertSame('Aller à la zone de saisie', __('assistant.chat.skip_to_input'));
    }
}
