<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class PurchaseAlreadyPaid extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('tickets.purchase_already_paid'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'purchase';
    }
}
