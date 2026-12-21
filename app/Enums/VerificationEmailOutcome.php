<?php

namespace App\Enums;

/**
 * Issue de l'envoi de l'email de validation qui suit un changement d'email.
 */
enum VerificationEmailOutcome: string
{
    case Sent = 'sent';
    case Throttled = 'throttled';
    case Failed = 'failed';
}
