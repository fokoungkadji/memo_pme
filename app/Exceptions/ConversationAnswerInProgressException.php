<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Une réponse est en cours pour le compte (signe de vie récent) : la conversation ne peut pas être
 * supprimée tout de suite, la réponse serait écrite dans une conversation disparue.
 */
class ConversationAnswerInProgressException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('assistant.history.delete_in_progress'));
    }
}
