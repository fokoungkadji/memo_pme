<?php

namespace Tests\Feature\Assistant;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\Rag\Answering\MessageSourceReader;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Les sources sous les réponses du chat (tâche 21.3) : lues dans la base (`message_sources` et
 * `document_chunks`), citations cliquables, cas particuliers, droits et nombre de requêtes.
 */
class ChatSourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_cited_sources_are_listed_in_the_order_of_their_number_with_the_passage_read_from_the_chunk(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create(['title' => 'Note de frais', 'user_date' => '2026-03-01']);
        $first = $this->chunk($document, 'Premier passage : le plafond des repas est de 28 euros.');
        $second = $this->chunk($document, 'Second passage : les billets de train se remboursent.');

        $answer = $this->answer($user, 'Le plafond est de 28 euros [1] et le train aussi [2].');
        // Insérées dans le désordre : l'ordre affiché est celui des numéros.
        $this->source($answer, $second, 2, 'Note de frais');
        $this->source($answer, $first, 1, 'Note de frais');

        $html = $this->page($user, $answer);

        $this->assertSame(['1', '2'], $this->numbers($html));
        $this->assertStringContainsString('Premier passage : le plafond des repas est de 28 euros.', $html);
        $this->assertStringContainsString('Second passage', $html);
        $this->assertStringContainsString('1er mars 2026', $html);
        $this->assertStringContainsString('href="'.route('documents.show', $document).'"', $html);
        $this->assertStringContainsString('Sources', $html);
    }

    public function test_cited_sources_are_numbered_from_one_in_the_text_and_in_the_list(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Le plafond est de 28 euros [2], le train aussi [4].');

        foreach ([1 => false, 2 => true, 3 => false, 4 => true] as $number => $cited) {
            $this->source($answer, $this->chunk($document, 'Passage '.$number), $number, cited: $cited);
        }

        $html = $this->page($user, $answer);

        $this->assertSame(['1', '2'], $this->numbers($html));
        $this->assertStringContainsString('euros [1], le train aussi [2].', strip_tags($html));
        $links = $this->xpath($html)->query('//p//a[starts-with(@href, "#source-")]');
        // L’ancre garde le numéro enregistré ; seul le numéro affiché change.
        $this->assertSame('#source-'.$answer->id.'-2', $links->item(0)->getAttribute('href'));
        $this->assertSame(__('assistant.sources.go_to', ['number' => 1]), $links->item(0)->getAttribute('aria-label'));
    }

    public function test_each_citation_format_in_the_answer_becomes_a_link_to_its_source(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'A [1], B [1][2], C [1, 3], D [1-3], E [9].');

        foreach ([1, 2, 3] as $number) {
            $this->source($answer, $this->chunk($document, 'Passage '.$number), $number);
        }

        $html = $this->page($user, $answer);

        $links = $this->xpath($html)->query('//p//a[starts-with(@href, "#source-")]');
        $targets = [];

        foreach ($links as $link) {
            $targets[] = $link->getAttribute('href');
        }

        $prefix = '#source-'.$answer->id.'-';
        $this->assertSame(
            array_map(fn (int $number): string => $prefix.$number, [1, 1, 2, 1, 3, 1, 3]),
            $targets,
        );
        // Chaque lien vise un élément qui existe, et la citation inventée reste du texte.
        foreach (array_unique($targets) as $target) {
            $this->assertSame(1, $this->xpath($html)->query('//li[@id="'.ltrim($target, '#').'"]')->length);
        }
        $this->assertStringContainsString('E [9].', strip_tags($html));
    }

    public function test_a_citation_naming_a_source_that_is_not_listed_stays_plain_text(): void
    {
        $user = $this->user();
        $answer = $this->answer($user, 'Réponse sans source en base [1].');

        $html = $this->page($user, $answer);

        $this->assertSame(0, $this->xpath($html)->query('//a[starts-with(@href, "#source-")]')->length);
        $this->assertStringContainsString('Réponse sans source en base [1].', strip_tags($html));
    }

    public function test_html_in_the_answer_the_passage_and_the_title_is_escaped(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $chunk = $this->chunk($document, 'Passage <script>alert("extrait")</script> <img src=x onerror=alert(2)>');
        $answer = $this->answer($user, 'Réponse <script>alert("texte")</script> <b>gras</b> [1].');
        $this->source($answer, $chunk, 1, '<img src=x onerror=alert(3)> Titre');

        $html = $this->page($user, $answer);

        foreach (['<script>alert("extrait")', '<script>alert("texte")', '<img src=x onerror=alert(2)>', '<img src=x onerror=alert(3)>', '<b>gras</b>'] as $raw) {
            $this->assertStringNotContainsString($raw, $html);
        }
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;texte&quot;)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;extrait&quot;)', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(3)&gt; Titre', $html);
    }

    public function test_a_long_passage_is_shortened_with_the_whole_text_available_to_unfold(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $long = str_repeat('Le plafond des repas est fixé par la procédure. ', 12).'FIN-DU-PASSAGE';
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, $long), 1);

        $html = $this->page($user, $answer);

        $this->assertStringContainsString('Lire le passage entier', $html);
        $this->assertStringContainsString('aria-controls="source-'.$answer->id.'-1-passage"', $html);
        $this->assertStringContainsString('FIN-DU-PASSAGE', $html);
        $this->assertSame(1, substr_count($html, 'FIN-DU-PASSAGE'), 'Le début raccourci ne contient pas la fin du passage.');
    }

    public function test_a_short_passage_has_no_unfold_button(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, 'Court.'), 1);

        $this->assertSame(0, $this->xpath($this->page($user, $answer))->query('//li[starts-with(@id, "source-")]//button')->length);
    }

    public function test_an_answer_that_cites_nothing_shows_the_consulted_excerpts_folded(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create(['title' => 'Règlement']);
        $answer = $this->answer($user, 'Une réponse sans aucune citation.');
        $this->source($answer, $this->chunk($document, 'Extrait envoyé au modèle.'), 1, 'Règlement', cited: false);

        $html = $this->page($user, $answer);

        $this->assertSame(1, $this->xpath($html)->query('//details[@data-sources="consulted"][not(@open)]')->length);
        $this->assertStringContainsString('Extraits consultés (non cités par l’assistant)', $html);
        $this->assertStringContainsString('Extrait envoyé au modèle.', $html);
        $this->assertSame(0, $this->xpath($html)->query('//section[@data-sources="cited"]')->length);
    }

    public function test_the_consulted_block_is_not_shown_when_something_is_cited(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, 'Cité.'), 1);
        $this->source($answer, $this->chunk($document, 'Envoyé mais pas cité.'), 2, cited: false);

        $html = $this->page($user, $answer);

        $this->assertSame(0, $this->xpath($html)->query('//details[@data-sources="consulted"]')->length);
        $this->assertStringNotContainsString('Envoyé mais pas cité.', $html);
    }

    public function test_a_not_found_answer_shows_only_its_message_without_any_sources_block(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Je ne trouve pas cette information dans vos documents.', MessageStatus::NotFound);
        // Même si des lignes existaient, rien ne s'affiche.
        $this->source($answer, $this->chunk($document, 'Passage qui ne doit pas sortir.'), 1, cited: false);

        $html = $this->page($user, $answer);

        $this->assertStringContainsString('Je ne trouve pas cette information dans vos documents.', $html);
        $this->assertSame(0, $this->xpath($html)->query('//*[@data-sources]')->length);
        $this->assertStringNotContainsString('Passage qui ne doit pas sortir.', $html);
    }

    public function test_a_failed_answer_shows_no_sources(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, '', MessageStatus::Failed);
        $this->source($answer, $this->chunk($document, 'Passage.'), 1);

        $this->assertSame(0, $this->xpath($this->page($user, $answer))->query('//*[@data-sources]')->length);
    }

    public function test_a_stopped_or_interrupted_answer_shows_the_sources_cited_in_its_partial_text(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();

        foreach ([MessageStatus::Stopped, MessageStatus::Interrupted] as $status) {
            $answer = $this->answer($user, 'Début de la réponse [1], et', $status);
            $this->source($answer, $this->chunk($document, 'Passage cité '.$status->value), 1);
            $this->source($answer, $this->chunk($document, 'Passage non cité '.$status->value), 2, cited: false);

            $html = $this->page($user, $answer);

            $this->assertStringContainsString('Passage cité '.$status->value, $html);
            $this->assertStringNotContainsString('Passage non cité', $html);
            $this->assertSame(0, $this->xpath($html)->query('//details[@data-sources="consulted"]')->length);
        }
    }

    public function test_a_stopped_answer_that_cites_nothing_shows_no_sources(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Début sans citation', MessageStatus::Stopped);
        $this->source($answer, $this->chunk($document, 'Passage.'), 1, cited: false);

        $this->assertSame(0, $this->xpath($this->page($user, $answer))->query('//*[@data-sources]')->length);
    }

    public function test_a_deleted_document_keeps_its_title_and_number_without_passage_or_link(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create(['title' => 'Ancienne procédure']);
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, 'Texte du passage supprimé.'), 1, 'Ancienne procédure');

        $document->delete();

        $html = $this->page($user, $answer);

        $this->assertStringContainsString('Ancienne procédure', $html);
        $this->assertStringContainsString('Document supprimé', $html);
        $this->assertStringNotContainsString('Texte du passage supprimé.', $html);
        $this->assertSame(0, $this->xpath($html)->query('//section[@data-sources="cited"]//a')->length);
        $this->assertSame(['1'], $this->numbers($html));
        // Le numéro de la citation reste un lien vers sa ligne.
        $this->assertSame(1, $this->xpath($html)->query('//p//a[@href="#source-'.$answer->id.'-1"]')->length);
    }

    public function test_a_passage_that_changed_after_reindexing_says_so_and_keeps_the_link_to_the_document(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create(['title' => 'Procédure']);
        $chunk = $this->chunk($document, 'Ancien texte du passage.');
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $chunk, 1, 'Procédure');

        $chunk->delete();

        $html = $this->page($user, $answer);

        $this->assertStringContainsString('Ce passage a changé depuis la réponse', $html);
        $this->assertStringNotContainsString('Ancien texte du passage.', $html);
        $this->assertStringContainsString('href="'.route('documents.show', $document).'"', $html);
    }

    public function test_the_text_of_a_chunk_that_belongs_to_another_account_is_never_shown(): void
    {
        $user = $this->user();
        $other = $this->user();
        $foreign = Document::factory()->for($other)->indexed()->create(['title' => 'Document de l’autre']);
        $foreignChunk = $this->chunk($foreign, 'SECRET-DE-L-AUTRE-COMPTE');

        // Une ligne mal écrite qui viserait le morceau d'un autre compte.
        $answer = $this->answer($user, 'Réponse [1].');
        $this->source($answer, $foreignChunk, 1, 'Titre gardé');

        $html = $this->page($user, $answer);

        $this->assertStringNotContainsString('SECRET-DE-L-AUTRE-COMPTE', $html);
        $this->assertStringNotContainsString(route('documents.show', $foreign), $html);
        $this->assertStringContainsString('Titre gardé', $html);
    }

    public function test_another_account_and_an_administrator_cannot_open_the_conversation_or_its_sources(): void
    {
        $owner = $this->user();
        $document = Document::factory()->for($owner)->indexed()->create();
        $answer = $this->answer($owner, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, 'PASSAGE-PRIVE'), 1);

        $admin = User::factory()->admin()->create();

        foreach ([$this->user(), $admin] as $visitor) {
            $this->actingAs($visitor)->get(route('assistant.conversation', $answer->conversation_id))->assertNotFound();
        }
    }

    public function test_a_citation_link_has_an_accessible_name_that_says_where_it_leads(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Réponse [2].');
        $this->source($answer, $this->chunk($document, 'Passage.'), 2);

        $html = $this->page($user, $answer);

        $this->assertSame(1, $this->xpath($html)->query('//a[@href="#source-'.$answer->id.'-2"][@aria-label="Aller à la source 1"]')->length);
    }

    public function test_the_reader_only_returns_sources_of_the_messages_of_the_account_it_is_asked_for(): void
    {
        $owner = $this->user();
        $document = Document::factory()->for($owner)->indexed()->create();
        $answer = $this->answer($owner, 'Réponse [1].');
        $this->source($answer, $this->chunk($document, 'Passage privé.'), 1);

        $reader = app(MessageSourceReader::class);
        $messages = new Collection([$answer]);

        $this->assertArrayHasKey($answer->id, $reader->forMessages($owner, $messages));
        $this->assertSame([], $reader->forMessages($this->user(), $messages));
    }

    public function test_the_sources_are_read_with_a_bounded_number_of_queries(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $few = $this->answer($user, 'Réponse [1].');
        $this->source($few, $this->chunk($document, 'Un.'), 1);

        $queriesWithOne = $this->sourceQueries($user, $few);

        $many = $this->answer($user, 'Réponse [1][2][3][4].', conversation: $few->conversation);

        foreach ([1, 2, 3, 4] as $number) {
            $this->source($many, $this->chunk($document, 'Passage '.$number), $number);
        }

        foreach (range(1, 5) as $index) {
            $more = $this->answer($user, 'Encore [1][2].', conversation: $few->conversation);
            $this->source($more, $this->chunk($document, 'Autre '.$index), 1);
            $this->source($more, $this->chunk($document, 'Autre bis '.$index), 2);
        }

        $this->assertSame($queriesWithOne, $this->sourceQueries($user, $few), 'Une requête par table, quel que soit le nombre de sources.');
        // `documents` : une lecture de `DocumentReadiness` (page) et une du lecteur de sources.
        $this->assertSame(['message_sources' => 1, 'document_chunks' => 1, 'documents' => 2], $queriesWithOne);
    }

    public function test_the_sources_are_identical_after_reloading_the_page(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $answer = $this->answer($user, 'Réponse [1][2].');
        $this->source($answer, $this->chunk($document, 'Passage un.'), 1);
        $this->source($answer, $this->chunk($document, 'Passage deux.'), 2);

        $extract = fn (string $html): string => $this->xpath($html)->query('//section[@data-sources="cited"]')->item(0)?->C14N() ?? '';

        $first = $extract($this->page($user, $answer));
        $second = $extract($this->page($user, $answer));

        $this->assertNotSame('', $first);
        $this->assertSame($first, $second);
    }

    public function test_the_sources_are_never_inside_an_active_live_region(): void
    {
        $user = $this->user();
        $document = Document::factory()->for($user)->indexed()->create();
        $cited = $this->answer($user, 'Réponse [1].');
        $this->source($cited, $this->chunk($document, 'Passage cité.'), 1);
        $consulted = $this->answer($user, 'Sans citation.', conversation: $cited->conversation);
        $this->source($consulted, $this->chunk($document, 'Passage consulté.'), 1, cited: false);

        $html = $this->page($user, $cited);
        $xpath = $this->xpath($html);

        $this->assertGreaterThan(0, $xpath->query('//*[@data-sources]')->length);
        $live = '@aria-live="polite" or @aria-live="assertive" or @role="log" or @role="status" or @role="alert" or @role="marquee" or @role="timer"';
        $this->assertSame(0, $xpath->query('//*[@data-sources]/ancestor-or-self::*['.$live.']')->length);
        $this->assertSame(0, $xpath->query('//*[@data-sources]//*['.$live.']')->length, 'Aucune région vivante dans les sources non plus.');
        // Le fil lui-même n'annonce plus rien : l'annonce passe par la région `announce`.
        $this->assertSame(0, $xpath->query('//ol[@aria-label="Conversation"]/ancestor-or-self::*['.$live.']')->length);
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function answer(User $user, string $text, MessageStatus $status = MessageStatus::Completed, ?Conversation $conversation = null): Message
    {
        $conversation ??= Conversation::factory()->for($user)->create();

        Message::factory()->for($conversation)->create(['role' => MessageRole::User, 'content' => 'Question ?']);

        $message = Message::factory()->assistant()->for($conversation)->create(['content' => $text]);
        $message->forceFill(['status' => $status])->save();

        return $message;
    }

    private function chunk(Document $document, string $content): DocumentChunk
    {
        static $position = 0;

        return DocumentChunk::factory()->for($document)->create(['position' => ++$position, 'content' => $content, 'end_offset' => mb_strlen($content)]);
    }

    private function source(Message $message, DocumentChunk $chunk, int $number, ?string $title = null, bool $cited = true): MessageSource
    {
        $source = MessageSource::factory()->forChunk($chunk)->make([
            'citation_number' => $number,
            'cited' => $cited,
            'document_title' => $title ?? 'Document '.$number,
        ]);
        $message->sources()->save($source);

        return $source;
    }

    private function page(User $user, Message $answer): string
    {
        return $this->actingAs($user)->get(route('assistant.conversation', $answer->conversation_id))->assertOk()->getContent();
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * Numéros des pastilles de la première liste de sources.
     *
     * @return list<string>
     */
    private function numbers(string $html): array
    {
        $numbers = [];

        foreach ($this->xpath($html)->query('(//section[@data-sources="cited"])[1]//li//span[@aria-hidden="true"]') as $node) {
            $numbers[] = trim($node->textContent);
        }

        return $numbers;
    }

    /**
     * Requêtes de lecture des sources pendant l'ouverture de la page, par table.
     *
     * @return array<string, int>
     */
    private function sourceQueries(User $user, Message $answer): array
    {
        $this->actingAs($user);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('assistant.conversation', $answer->conversation_id))->assertOk();
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $counts = [];

        foreach (['message_sources', 'document_chunks', 'documents'] as $table) {
            $counts[$table] = count(array_filter($log, fn (array $query): bool => preg_match('/^select .* from `'.$table.'`/i', $query['query']) === 1));
        }

        return $counts;
    }
}
