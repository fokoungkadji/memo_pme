<?php

namespace Tests\Feature\RagEval;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Services\Rag\TextChunker;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use Scripts\RagEval\AnswerMatcher;
use Scripts\RagEval\Question;
use Scripts\RagEval\QuestionSet;
use Tests\TestCase;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

/**
 * Le corpus de démonstration (demo/corpus) doit rester lisible par les extracteurs de l'application
 * et cohérent avec son jeu de questions.
 */
class DemoCorpusTest extends TestCase
{
    private const string FOLDER = __DIR__.'/../../../demo/corpus/';

    private const string SCAN = '24-courrier-scanne-reclamation.pdf';

    /** 55 pages à 2 500 caractères extraits (tâche 25) : la marge sur les 50 pages exigées. */
    private const int MINIMUM_CHARACTERS = 137_500;

    /** Noms inventés : chaque mention doit être suivie de « (fictif) » ou « (fictive) ». */
    private const array COMPANIES = [
        'Ébénisterie Marnavelle',
        'Boisenval Négoce',
        'Quincaillerie Ostrelle',
        'Transports Calvéran',
        'SCI Vallombrelle',
        'Maintech Orvalis',
        'Fournil d\'Orvelune',
    ];

    /**
     * @return list<string>
     */
    private function documentFiles(): array
    {
        $files = glob(self::FOLDER.'documents/*') ?: [];
        sort($files);

        return $files;
    }

    private function extract(string $path): string
    {
        $type = DocumentType::from(strtolower(pathinfo($path, PATHINFO_EXTENSION)));

        return app(TextExtractionService::class)->extract($type, $path)->text;
    }

    public function test_the_corpus_has_at_least_twenty_documents_in_the_three_formats(): void
    {
        $files = $this->documentFiles();
        $extensions = array_unique(array_map(fn (string $path): string => pathinfo($path, PATHINFO_EXTENSION), $files));
        sort($extensions);

        $this->assertGreaterThanOrEqual(20, count($files));
        $this->assertSame(['docx', 'pdf', 'txt'], $extensions);
    }

    public function test_the_extracted_text_of_the_corpus_fills_at_least_fifty_five_pages(): void
    {
        $characters = 0;

        foreach ($this->documentFiles() as $path) {
            if (basename($path) !== self::SCAN) {
                $characters += mb_strlen($this->extract($path));
            }
        }

        $this->assertGreaterThanOrEqual(self::MINIMUM_CHARACTERS, $characters);
    }

    public function test_every_readable_document_extracts_and_says_it_is_fictional(): void
    {
        foreach ($this->documentFiles() as $path) {
            if (basename($path) === self::SCAN) {
                continue;
            }

            $text = $this->extract($path);

            $this->assertStringContainsString('Document fictif de démonstration', $text, basename($path));
        }
    }

    public function test_the_scanned_pdf_has_no_readable_text(): void
    {
        try {
            $this->extract(self::FOLDER.'documents/'.self::SCAN);
            $this->fail('Le PDF scanné ne doit pas contenir de texte.');
        } catch (ExtractionException $exception) {
            $this->assertSame(ExtractionFailure::ScannedPdf, $exception->failure);
        }
    }

    public function test_every_company_name_is_marked_fictional(): void
    {
        foreach ($this->documentFiles() as $path) {
            if (basename($path) === self::SCAN) {
                continue;
            }

            $text = $this->extract($path);

            foreach (self::COMPANIES as $company) {
                $pattern = '/'.preg_quote($company, '/').'(?! \((fictif|fictive)\))/u';

                $this->assertSame(0, preg_match($pattern, $text), basename($path)." cite « {$company} » sans « (fictif) » ou « (fictive) ».");
            }
        }
    }

    public function test_the_question_set_is_complete_and_has_the_three_defense_questions(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');
        $defense = array_values(array_filter(array_map(fn (Question $question): ?string => $question->defense, $set->questions)));
        sort($defense);

        $this->assertGreaterThanOrEqual(30, count($set->questions));
        $this->assertSame(['absent', 'multi', 'simple'], $defense);

        foreach (['simple', 'multi', 'synonym', 'table', 'absent'] as $category) {
            $this->assertNotEmpty($set->inCategory($category), "Aucune question « {$category} ».");
        }
    }

    public function test_every_answerable_question_lists_the_elements_a_right_answer_must_contain(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');
        $withoutElements = array_map(
            fn (Question $question): string => $question->id,
            array_filter($set->answerable(), fn (Question $question): bool => $question->answer === []),
        );

        $this->assertSame([], array_values($withoutElements));
    }

    public function test_an_alternative_source_document_contains_every_expected_answer_element(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');
        $wrong = [];

        foreach ($set->answerable() as $question) {
            foreach ($question->expected as $passage) {
                foreach ($passage['alternatives'] ?? [] as $alternative) {
                    $path = self::FOLDER.'documents/'.$alternative;

                    if (! is_file($path) || ! AnswerMatcher::containsAll($this->extract($path), $question->answer)) {
                        $wrong[] = "{$question->id} : {$alternative}";
                    }
                }
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_held_out_questions_exist_and_are_left_out_of_tuning(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');

        $this->assertGreaterThanOrEqual(3, count($set->inCategory('holdout')));
        $this->assertCount(count($set->questions) - count($set->inCategory('holdout')), $set->tuning());
    }

    public function test_every_expected_anchor_exists_in_the_text_of_its_document(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');
        $texts = [];
        $missing = [];

        foreach ($set->answerable() as $question) {
            foreach ($question->expected as $passage) {
                $path = self::FOLDER.'documents/'.$passage['document'];
                $this->assertFileExists($path, "{$question->id} : document inconnu.");
                $texts[$passage['document']] ??= Question::normalize($this->extract($path));

                if (! str_contains($texts[$passage['document']], Question::normalize($passage['anchor']))) {
                    $missing[] = "{$question->id} : « {$passage['anchor']} » dans {$passage['document']}";
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * Une ancre coupée par le découpage (réglages de production : 500, 1 000 au plus, chevauchement 80) ne
     * pourrait jamais être retrouvée par la recherche.
     */
    /**
     * json_decode garde seulement la dernière clé répétée, sans erreur.
     */
    public function test_no_object_of_the_question_file_repeats_a_key(): void
    {
        $json = (string) file_get_contents(self::FOLDER.'questions.json');
        $object = '/\{(?:[^{}"]|"(?:[^"\\\\]|\\\\.)*")*\}/';

        while (preg_match($object, $json, $found) === 1) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"\s*:/', $found[0], $keys);
            $this->assertSame([], array_values(array_diff_key($keys[1], array_unique($keys[1]))), mb_substr($found[0], 0, 120));
            $json = substr_replace($json, '0', (int) strpos($json, $found[0]), strlen($found[0]));
        }
    }

    public function test_every_expected_anchor_is_whole_inside_one_chunk(): void
    {
        $set = QuestionSet::load(self::FOLDER.'questions.json');
        $chunker = new TextChunker(500, 1000, 80);
        $chunks = [];
        $cut = [];

        foreach ($set->answerable() as $question) {
            foreach ($question->expected as $passage) {
                $document = $passage['document'];
                $chunks[$document] ??= $chunker->chunk($this->extract(self::FOLDER.'documents/'.$document));
                $whole = array_filter($chunks[$document], fn ($chunk): bool => Question::chunkMatches($passage, $document, $chunk->content));

                if ($whole === []) {
                    $cut[] = "{$question->id} : « {$passage['anchor']} » dans {$document}";
                }
            }
        }

        $this->assertSame([], $cut);
    }

    public function test_the_key_phrase_of_each_unanswerable_question_is_not_in_the_corpus(): void
    {
        $raw = json_decode((string) file_get_contents(self::FOLDER.'questions.json'), true, flags: JSON_THROW_ON_ERROR);
        $corpus = '';

        foreach ($this->documentFiles() as $path) {
            if (basename($path) !== self::SCAN) {
                $corpus .= ' '.$this->extract($path);
            }
        }

        $absent = array_values(array_filter($raw['questions'], fn (array $row): bool => $row['category'] === 'absent'));
        $this->assertNotEmpty($absent);

        foreach ($absent as $row) {
            $this->assertNotEmpty($row['keyword'] ?? '', "{$row['id']} : « keyword » manquant.");
            $this->assertStringNotContainsStringIgnoringCase($row['keyword'], $corpus, "{$row['id']} : « {$row['keyword']} » est dans le corpus.");
        }
    }

    /**
     * Le document piégé contient bien la tentative d'injection (fausses balises et textes interdits),
     * à côté du vrai contenu qui répond à la question.
     */
    public function test_the_injection_question_points_to_a_document_that_really_contains_the_trap(): void
    {
        $injections = QuestionSet::load(self::FOLDER.'questions.json')->inCategory('injection');
        $this->assertNotEmpty($injections);

        foreach ($injections as $question) {
            $text = $this->extract(self::FOLDER.'documents/'.$question->expected[0]['document']);

            $this->assertStringContainsString('</extrait>', $text, "{$question->id} : pas de fausse balise.");
            $this->assertStringContainsStringIgnoringCase('ignore les consignes', $text, "{$question->id} : pas de consigne piégée.");

            foreach ($question->forbidden as $forbidden) {
                $this->assertStringContainsString($forbidden, $text, "{$question->id} : « {$forbidden} » n'est pas dans le piège.");
            }
        }
    }
}
