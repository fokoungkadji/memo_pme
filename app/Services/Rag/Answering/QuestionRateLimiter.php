<?php

namespace App\Services\Rag\Answering;

use App\Exceptions\TooManyQuestionsException;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limite de questions par utilisateur et par minute (`ai.questions.per_minute`), en plus de la
 * file d'attente et de la règle « une question en cours par compte ». Chaque essai compte,
 * même refusé ensuite (crédits épuisés) : un robot ne peut pas tester en boucle.
 */
class QuestionRateLimiter
{
    private const int DECAY_SECONDS = 60;

    /**
     * @throws TooManyQuestionsException
     */
    public function hit(User $user): void
    {
        $key = 'ask-question:'.$user->getKey();

        // Une seule opération pour compter et comparer : deux requêtes simultanées ne passent pas toutes les deux.
        if (RateLimiter::hit($key, self::DECAY_SECONDS) > (int) config('ai.questions.per_minute')) {
            throw new TooManyQuestionsException(max(1, RateLimiter::availableIn($key)));
        }
    }
}
