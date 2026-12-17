<?php

namespace App\Exceptions\Payments;

use App\Exceptions\BusinessRuleViolation;

class ReceivingAccountInUse extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('payments.receiving_accounts.in_use'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'receiving_account';
    }
}
