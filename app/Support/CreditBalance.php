<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Ce que l'utilisateur peut encore consommer, par source (lecture seule).
 */
final readonly class CreditBalance
{
    public function __construct(
        public int $freeRequests,
        public int $subscriptionRequests,
        public int $credits,
        public ?Carbon $subscriptionEndsAt = null,
    ) {}

    public function total(): int
    {
        return $this->freeRequests + $this->subscriptionRequests + $this->credits;
    }
}
