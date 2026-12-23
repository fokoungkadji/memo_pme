<?php

namespace App\Ai\Data;

use App\Enums\ChatRole;
use InvalidArgumentException;

/**
 * Un message envoyé au modèle de génération.
 */
final readonly class ChatMessage
{
    public function __construct(
        public ChatRole $role,
        public string $content,
    ) {
        if (trim($content) === '') {
            throw new InvalidArgumentException('Un message envoyé au modèle ne peut pas être vide.');
        }
    }

    public static function system(string $content): self
    {
        return new self(ChatRole::System, $content);
    }

    public static function user(string $content): self
    {
        return new self(ChatRole::User, $content);
    }
}
