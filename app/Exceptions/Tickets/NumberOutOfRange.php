<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class NumberOutOfRange extends BusinessRuleViolation
{
    /**
     * Create the exception. By default it is shown on the numbers that a buyer chooses, and the caller says which
     * input it belongs to when the number comes from somewhere else, such as the winning number.
     *
     * @param string $number
     * @param string $first
     * @param string $last
     * @param string $field
     *
     * @return void
     */
    public function __construct(string $number, string $first, string $last, private readonly string $field = 'numbers')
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
        return $this->field;
    }
}
