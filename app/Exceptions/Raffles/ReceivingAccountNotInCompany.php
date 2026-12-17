<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class ReceivingAccountNotInCompany extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.receiving_account_not_in_company'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'receiving_account_id';
    }
}
