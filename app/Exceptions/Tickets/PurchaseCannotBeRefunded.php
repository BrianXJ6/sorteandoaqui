<?php

namespace App\Exceptions\Tickets;

use App\Exceptions\BusinessRuleViolation;

class PurchaseCannotBeRefunded extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('tickets.purchase_cannot_be_refunded'));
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
