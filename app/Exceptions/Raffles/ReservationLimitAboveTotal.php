<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class ReservationLimitAboveTotal extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.reservation_limit_above_total'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'max_simultaneous_reservations';
    }
}
