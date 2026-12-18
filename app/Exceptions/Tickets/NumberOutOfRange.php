<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class NumberOutOfRange extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param string $number
     * @param string $first
     * @param string $last
     *
     * @return void
     */
    public function __construct(string $number, string $first, string $last)
    {
        parent::__construct(__('tickets.number_out_of_range', ['number' => $number, 'first' => $first, 'last' => $last]));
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
