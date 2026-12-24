<?php

namespace App\Services\Rag\Answering;

use App\Services\TextExtraction\TextCleaner;
use App\Support\NumberFormat;
use Illuminate\Validation\ValidationException;

/**
 * Nettoie et valide la question posée : caractères invisibles et de contrôle retirés,
 * espaces regroupés, paragraphes gardés (TextCleaner, le même nettoyage que les documents),
 * sans rien changer d'autre. Refuse une question vide ou trop longue (comptée après nettoyage,
 * `ai.questions.max_characters`) par une ValidationException sur le champ `question`.
 */
class QuestionValidator
{
    public const string FIELD = 'question';

    /**
     * Au-delà de 8 octets par caractère autorisé (4 octets UTF-8 au plus, et autant d'espaces
     * en trop), la question est refusée avant le nettoyage : inutile de nettoyer des mégaoctets.
     */
    private const int MAX_RAW_BYTES_PER_CHARACTER = 8;

    public function __construct(private readonly TextCleaner $cleaner) {}

    /**
     * @return string La question nettoyée.
     *
     * @throws ValidationException
     */
    public function validate(string $question): string
    {
        $maxCharacters = (int) config('ai.questions.max_characters');

        if (strlen($question) > $maxCharacters * self::MAX_RAW_BYTES_PER_CHARACTER) {
            throw $this->tooLong($maxCharacters);
        }

        $cleaned = $this->cleaner->clean($question);

        if ($cleaned === '') {
            throw ValidationException::withMessages([self::FIELD => __('assistant.question.empty')]);
        }

        if (mb_strlen($cleaned) > $maxCharacters) {
            throw $this->tooLong($maxCharacters);
        }

        return $cleaned;
    }

    private function tooLong(int $maxCharacters): ValidationException
    {
        return ValidationException::withMessages([
            self::FIELD => __('assistant.question.too_long', ['max' => NumberFormat::integer($maxCharacters)]),
        ]);
    }
}
