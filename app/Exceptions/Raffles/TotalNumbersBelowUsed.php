<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class TotalNumbersBelowUsed extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param int $minimum
     *
     * @return void
     */
    public function __construct(int $minimum)
    {
        parent::__construct(__('raffles.total_numbers_below_used', ['minimum' => $minimum]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'total_numbers';
    }
}
