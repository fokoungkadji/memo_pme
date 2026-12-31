<?php

namespace App\Enums;

/** Auteur d'un message d'une conversation : la personne ou l'assistant. */
enum MessageRole: string
{
    case User = 'user';
    case Assistant = 'assistant';
}
