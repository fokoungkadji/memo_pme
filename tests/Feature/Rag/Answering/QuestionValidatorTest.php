<?php

namespace Tests\Feature\Rag\Answering;

use App\Services\Rag\Answering\QuestionValidator;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuestionValidatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.questions.max_characters' => 100]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function emptyQuestions(): array
    {
        return [
            'vide' => [''],
            'espaces' => ['     '],
            'tabulations et sauts de ligne' => ["\t\n\n \r\n"],
            'espaces insécables' => ["\u{00A0}\u{202F}"],
            'caractères invisibles' => ["\u{200B}\u{FEFF}\u{00AD}"],
            'caractères de contrôle' => ["\u{0007}\u{0000}"],
        ];
    }

    #[DataProvider('emptyQuestions')]
    public function test_an_empty_question_is_refused_with_a_french_message(string $question): void
    {
        $this->assertRefused($question, __('assistant.question.empty'));
    }

    public function test_a_question_longer_than_the_limit_is_refused(): void
    {
        $this->assertRefused(str_repeat('é', 101), __('assistant.question.too_long', ['max' => '100']));
    }

    public function test_a_question_of_exactly_the_limit_is_accepted(): void
    {
        $this->assertSame(str_repeat('é', 100), app(QuestionValidator::class)->validate(str_repeat('é', 100)));
    }

    public function test_the_length_is_counted_after_cleaning(): void
    {
        $question = '   '.str_repeat('a', 100).str_repeat("\u{200B}", 50).'   ';

        $this->assertSame(str_repeat('a', 100), app(QuestionValidator::class)->validate($question));
    }

    public function test_a_huge_input_is_refused_before_cleaning(): void
    {
        $this->assertRefused(str_repeat(' ', 5_000_000).'a', __('assistant.question.too_long', ['max' => '100']));
    }

    public function test_the_limit_comes_from_the_configuration_and_is_formatted(): void
    {
        config(['ai.questions.max_characters' => 2000]);

        $this->assertRefused(str_repeat('a', 2001), __('assistant.question.too_long', ['max' => "2\u{202F}000"]));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cleanedQuestions(): array
    {
        return [
            'espaces autour' => ['   Quel est le plafond ?  ', 'Quel est le plafond ?'],
            'espaces répétés' => ['Quel   est  le plafond ?', 'Quel est le plafond ?'],
            'espace insécable gardée comme espace' => ["Quel est le plafond\u{00A0}?", 'Quel est le plafond ?'],
            'caractère invisible dans un mot' => ["Quel est le plaf\u{200B}ond ?", 'Quel est le plafond ?'],
            'paragraphes gardés' => ["Première ligne\n\n\n\nSeconde ligne", "Première ligne\n\nSeconde ligne"],
            'fins de ligne Windows' => ["Ligne une\r\nLigne deux", "Ligne une\nLigne deux"],
            'accents et ponctuation intacts' => ['Où est l’accord « télétravail » ?', 'Où est l’accord « télétravail » ?'],
            'octet invalide remplacé' => ["Plafond \xC3 repas", 'Plafond ? repas'],
        ];
    }

    #[DataProvider('cleanedQuestions')]
    public function test_the_question_is_cleaned_without_changing_its_meaning(string $question, string $expected): void
    {
        $this->assertSame($expected, app(QuestionValidator::class)->validate($question));
    }

    private function assertRefused(string $question, string $message): void
    {
        try {
            app(QuestionValidator::class)->validate($question);
            $this->fail('La question aurait dû être refusée.');
        } catch (ValidationException $exception) {
            $this->assertSame([QuestionValidator::FIELD => [$message]], $exception->errors());
        }
    }
}
