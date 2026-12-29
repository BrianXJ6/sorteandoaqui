<?php

namespace App\Exceptions\Companies;

use App\Exceptions\BusinessRuleViolation;

class OnlyTheOwnerCanTransfer extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('companies.team.only_the_owner_can_transfer'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'member';
    }
}
