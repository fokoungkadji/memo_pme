<?php

namespace App\Livewire\Profile;

use App\Enums\ApiAbility;
use App\Enums\ApiTokenLifetime;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Livewire\Concerns\DismissesSuccessMessage;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Section « Accès API » du profil : créer un jeton personnel (nom, droits, durée),
 * le voir une seule fois, lister ses jetons et en révoquer un.
 *
 * La création demande le mot de passe actuel : un jeton donne accès aux documents
 * sans session, une session laissée ouverte ne doit pas suffire pour en créer un.
 * Aucun identifiant de compte ne vient du navigateur : tout part de `Auth::user()`.
 */
class ApiTokens extends Component
{
    use ConfirmsCurrentPassword;
    use DismissesSuccessMessage;
    use LimitsAttempts;

    private const CREATION_DECAY_SECONDS = 60;

    public string $tokenName = '';

    /** @var list<string> */
    public array $abilities = [ApiAbility::DocumentsRead->value];

    public string $lifetime = ApiTokenLifetime::ThirtyDays->value;

    public string $current_password = '';

    /**
     * Jeton en clair, affiché une seule fois juste après sa création ; effacé à l'action
     * suivante (fermeture, autre formulaire du profil, révocation).
     */
    #[Locked]
    public ?string $plainTextToken = null;

    /** Nom du jeton tout juste révoqué (message de confirmation), effacé à l'action suivante. */
    #[Locked]
    public ?string $revokedTokenName = null;

    public function create(ApiTokenService $tokens): void
    {
        $this->beginAction();
        $user = $this->currentUser();
        abort_unless($user->hasVerifiedEmail(), 403);

        $limits = [[
            'key' => 'api-token-creation|'.$user->id,
            'max' => (int) config('api.token_creations_per_minute'),
            'decay' => self::CREATION_DECAY_SECONDS,
        ]];

        try {
            $this->throwIfTooManyAttempts($limits, 'tokenName');
            $this->tokenName = trim($this->tokenName);
            $validated = $this->validate($this->rules());
            $this->ensureTokenLimitNotReached($tokens, $user);
            $isConfirmed = $this->currentPasswordIsConfirmed('current_password', $validated['current_password'], 'api-token-creation');
        } catch (ValidationException $exception) {
            $this->reset('current_password');

            throw $exception;
        }

        $this->reset('current_password');

        if (! $isConfirmed) {
            return;
        }

        $this->hitLimits($limits);
        $newToken = $tokens->create(
            $user,
            $validated['tokenName'],
            array_map(fn (string $ability): ApiAbility => ApiAbility::from($ability), $validated['abilities']),
            ApiTokenLifetime::from($validated['lifetime']),
        );

        $this->reset('tokenName', 'abilities', 'lifetime');
        $this->plainTextToken = $newToken->plainTextToken;
    }

    public function revoke(int $tokenId, ApiTokenService $tokens): void
    {
        $this->beginAction();

        try {
            $this->revokedTokenName = $tokens->revoke($this->currentUser(), $tokenId);
        } catch (ModelNotFoundException) {
            abort(404);
        }
    }

    public function dismissToken(): void
    {
        $this->plainTextToken = null;
    }

    public function render(ApiTokenService $tokens): View
    {
        $user = $this->currentUser();

        return view('livewire.profile.api-tokens', [
            'tokens' => $tokens->tokensOf($user),
            'abilityOptions' => ApiAbility::cases(),
            'lifetimeOptions' => ApiTokenLifetime::cases(),
            'maxTokens' => $tokens->maxTokens(),
            'canCreate' => $user->hasVerifiedEmail(),
            'displayTimezone' => (string) config('app.display_timezone'),
        ]);
    }

    protected function clearFeedback(): void
    {
        $this->saved = false;
        $this->plainTextToken = null;
        $this->revokedTokenName = null;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'tokenName' => ['required', 'string', 'max:'.(int) config('api.token_name_max_length')],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['required', 'string', 'distinct', Rule::in(ApiAbility::values())],
            'lifetime' => ['required', 'string', Rule::enum(ApiTokenLifetime::class)],
            'current_password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @throws ValidationException
     */
    private function ensureTokenLimitNotReached(ApiTokenService $tokens, User $user): void
    {
        if ($tokens->hasReachedLimit($user)) {
            throw ValidationException::withMessages([
                'tokenName' => __('profile.api_tokens.limit_reached', ['max' => $tokens->maxTokens()]),
            ]);
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
