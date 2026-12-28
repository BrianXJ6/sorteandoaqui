<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class ActivationFeeNotRequired extends BusinessRuleViolation
{
    /**
     * Create the exception, for a raffle of the Free tier, which is published directly and pays no fee.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.activation_fee_not_required'));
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
