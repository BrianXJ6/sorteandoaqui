<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class MinimumProfileIncomplete extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.minimum_profile_incomplete'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'receiving_account_id';
    }
}
