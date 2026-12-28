<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class ReservationLimitBelowPackage extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param array<string, string|int> $replace
     *
     * @return void
     */
    public function __construct(array $replace = [])
    {
        parent::__construct(__('raffles.reservation_limit_below_package', $replace));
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
