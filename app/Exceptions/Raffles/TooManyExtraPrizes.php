<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class TooManyExtraPrizes extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.too_many_extra_prizes'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'bonus';
    }
}
