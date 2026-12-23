<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class RaffleNotCorrectable extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.raffle_not_correctable'));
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
