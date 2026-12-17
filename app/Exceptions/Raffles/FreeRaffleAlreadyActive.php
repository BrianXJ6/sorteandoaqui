<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class FreeRaffleAlreadyActive extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.free_raffle_already_active'));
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
