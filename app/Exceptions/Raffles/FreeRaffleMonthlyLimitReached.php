<?php

namespace App\Exceptions\Raffles;

use App\Enums\Raffles\RaffleTier;
use App\Exceptions\BusinessRuleViolation;

class FreeRaffleMonthlyLimitReached extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.free_raffle_monthly_limit_reached', ['limit' => RaffleTier::FREE_MAX_PER_MONTH]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'raffle';
    }
}
