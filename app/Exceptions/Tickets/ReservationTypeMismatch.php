<?php

namespace App\Exceptions\Tickets;

use App\Enums\Raffles\RaffleModality;
use App\Exceptions\BusinessRuleViolation;

class ReservationTypeMismatch extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param \App\Enums\Raffles\RaffleModality $modality
     *
     * @return void
     */
    public function __construct(RaffleModality $modality)
    {
        parent::__construct($modality === RaffleModality::FixedNumbers ? __('tickets.reserve_by_numbers') : __('tickets.reserve_by_quantity'));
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
