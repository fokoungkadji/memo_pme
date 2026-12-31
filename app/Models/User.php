<?php

namespace App\Models;

use App\Enums\Theme;
use App\Enums\UserRole;
use App\Exceptions\LastAdminException;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * Compte : rôle, état actif, adresse de facturation. Le dernier administrateur actif est
 * protégé ici, et les jetons de l'API disparaissent avec le compte.
 *
 * @property UserRole $role
 * @property Theme $theme Écrit seulement par ThemePreference::save() (hors #[Fillable]).
 * @property Carbon|null $email_verified_at
 * @property string|null $billing_street Adresse de facturation (hors #[Fillable], écrite par BillingAddressForm).
 * @property string|null $billing_postal_code
 * @property string|null $billing_city
 * @property string|null $billing_country
 * @property string|null $billing_company_name
 * @property string|null $billing_siren
 * @property string|null $billing_vat_number
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /**
     * Longueur maximale d'une adresse email (RFC 5321) : la même pour tous les formulaires.
     */
    public const EMAIL_MAX_LENGTH = 254;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Valeurs par défaut de la base, connues aussi d'un modèle qui vient d'être créé
     * (sans elles, `theme` vaudrait null jusqu'au prochain chargement).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'theme' => 'system',
    ];

    /**
     * Empêche de supprimer, de désactiver ou de rétrograder le dernier administrateur
     * actif. Le verrou protège contre deux opérations simultanées : à appeler dans une
     * transaction.
     */
    protected static function booted(): void
    {
        // Requêtes gratuites d'un nouveau compte : la valeur vient de config/billing.php,
        // sauf si le code qui crée le compte en impose une.
        static::creating(function (User $user): void {
            if (! array_key_exists('free_requests_left', $user->getAttributes())) {
                $user->free_requests_left = (int) config('billing.free_requests');
            }
        });

        static::deleting(function (User $user): void {
            if ($user->role === UserRole::Admin && $user->is_active) {
                $user->ensureAnotherActiveAdminExists();
            }
        });

        static::updating(function (User $user): void {
            $wasActiveAdmin = $user->getOriginal('role') === UserRole::Admin && (bool) $user->getOriginal('is_active');

            if ($wasActiveAdmin && ! $user->isActiveAdmin()) {
                $user->ensureAnotherActiveAdminExists();
            }
        });

        // Un nouveau mot de passe révoque les jetons de l'API, mais pas ici :
        // voir ApiTokenService::revokeAll() (appelé par UpdatePassword et ResetPassword).

        // La table des jetons est polymorphe (aucune clé étrangère) : rien ne les supprime
        // avec le compte, sinon ici.
        static::deleted(function (User $user): void {
            $user->tokens()->delete();
        });
    }

    /**
     * @throws LastAdminException
     */
    private function ensureAnotherActiveAdminExists(): void
    {
        $otherActiveAdmins = static::query()
            ->where('role', UserRole::Admin)
            ->where('is_active', true)
            ->whereKeyNot($this->getKey())
            ->lockForUpdate()
            ->count();

        if ($otherActiveAdmins === 0) {
            throw new LastAdminException;
        }
    }

    /**
     * Administrateur dont le compte est actif : seul profil qui accède à l'espace
     * d'administration (Gate `access-admin`) et aux documents des autres.
     */
    public function isActiveAdmin(): bool
    {
        return $this->role === UserRole::Admin && $this->is_active;
    }

    /**
     * Une adresse de facturation complète est exigée avant un paiement.
     */
    public function hasBillingAddress(): bool
    {
        return filled($this->billing_street) && filled($this->billing_postal_code)
            && filled($this->billing_city) && filled($this->billing_country);
    }

    /**
     * Envoie l'email de validation (texte français de l'application).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    /**
     * Envoie l'email de réinitialisation du mot de passe (texte français de l'application).
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'theme' => Theme::class,
        ];
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<AiRequest, $this>
     */
    public function aiRequests(): HasMany
    {
        return $this->hasMany(AiRequest::class);
    }

    /**
     * @return HasMany<Purchase, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
