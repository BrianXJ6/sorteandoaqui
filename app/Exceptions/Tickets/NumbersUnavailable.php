<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class NumbersUnavailable extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param string $numbers
     * @param int $count
     *
     * @return void
     */
    public function __construct(string $numbers, int $count = 1)
    {
        parent::__construct(trans_choice('tickets.numbers_unavailable', $count, ['numbers' => $numbers]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'numbers';
    }
}
