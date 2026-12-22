<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class WinningNumberNotPaid extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param string $number
     *
     * @return void
     */
    public function __construct(string $number)
    {
        parent::__construct(__('raffles.winning_number_not_paid', ['number' => $number]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'winning_number';
    }
}
