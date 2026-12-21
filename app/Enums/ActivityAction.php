<?php

namespace App\Enums;

/**
 * Actions écrites dans le journal d'activité (`activity_logs.action`).
 *
 * Les cas liés aux documents, à l'IA et aux crédits sont prêts pour les
 * tâches à venir : elles appelleront `ActivityLogger::record()`.
 */
enum ActivityAction: string
{
    case Login = 'login';
    case Logout = 'logout';
    case Register = 'register';
    case LoginFailed = 'login.failed';
    case LoginLocked = 'login.locked';
    case LoginInactive = 'login.inactive';
    case EmailVerified = 'email.verified';
    case PasswordResetRequested = 'password.reset_requested';
    case PasswordReset = 'password.reset';
    case ProfileUpdated = 'profile.updated';
    case EmailChanged = 'email.changed';
    case PasswordChanged = 'password.changed';
    case AccountDeleted = 'account.deleted';
    case DocumentUpload = 'document.upload';
    case DocumentDelete = 'document.delete';
    case AiRequest = 'ai.request';
    case CreditPurchase = 'credit.purchase';
}
