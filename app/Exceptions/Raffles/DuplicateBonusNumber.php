<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class DuplicateBonusNumber extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.duplicate_bonus_number'));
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
