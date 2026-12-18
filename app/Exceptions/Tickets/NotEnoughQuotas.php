<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class NotEnoughQuotas extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param int $available
     *
     * @return void
     */
    public function __construct(int $available)
    {
        parent::__construct(trans_choice('tickets.not_enough_quotas', $available, ['available' => $available]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'quantity';
    }
}
