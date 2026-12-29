<?php

namespace App\Enums;

/**
 * Actions écrites dans le journal d'activité (`activity_logs.action`).
 *
 * Les cas liés à l'IA sont prêts pour les tâches à venir : elles appelleront `ActivityLogger::record()`.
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
    // Jetons personnels de l'API REST (page Profil, tâche 17). Jamais le jeton lui-même.
    case ApiTokenCreated = 'api_token.created';
    case ApiTokenRevoked = 'api_token.revoked';
    case DocumentUpload = 'document.upload';
    case DocumentDelete = 'document.delete';
    case DocumentExtractionRetried = 'document.extraction_retried';
    case DocumentIndexingRetried = 'document.indexing_retried';
    case AiRequest = 'ai.request';
    // Conversation de l'assistant supprimée : l'identifiant seulement (`subject_id`), jamais le titre ni le contenu.
    case ConversationDeleted = 'conversation.deleted';
    case PurchaseCompleted = 'purchase.completed';
    case PurchaseFailed = 'purchase.failed';
    case SubscriptionStarted = 'subscription.started';
    case SubscriptionCancelled = 'subscription.cancelled';
    case SubscriptionRenewed = 'subscription.renewed';

    // Actions de l'espace d'administration : l'auteur est l'administrateur, la cible
    // (compte ou document) va dans `subject_type` et `subject_id`.
    case AdminUserDeactivated = 'admin.user_deactivated';
    case AdminUserReactivated = 'admin.user_reactivated';
    case AdminUserDeleted = 'admin.user_deleted';
    case AdminDocumentViewed = 'admin.document_viewed';
    case AdminDocumentDeleted = 'admin.document_deleted';
    case AdminDocumentReindexed = 'admin.document_reindexed';
    case AdminInvoiceDownloaded = 'admin.invoice_downloaded';
    // Prix de l'IA ajouté à la grille (tâche 22.2) : l'identifiant de la ligne seulement, jamais le modèle ni les montants.
    case AdminAiPriceAdded = 'admin.ai_price_added';
    // Export CSV des coûts IA (tâche 22.4) : seulement l'administrateur et l'heure, ni filtres ni nombre de lignes.
    case AdminAiCostsExported = 'admin.ai_costs_exported';
    case InvoiceEmailAbandoned = 'invoice.email_abandoned';
    // Rôle admin donné par la commande `memo:make-admin` (console : pas d'auteur ni d'IP).
    case AdminUserPromoted = 'admin.user_promoted';

    /**
     * Libellé français (journal de l'espace d'administration). La clé est le nom du cas :
     * la valeur contient des points, que le traducteur lirait comme des sous-clés.
     */
    public function label(): string
    {
        return __('admin.actions.'.$this->name);
    }
}
