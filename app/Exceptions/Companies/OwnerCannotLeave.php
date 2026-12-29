<?php

namespace App\Exceptions\Companies;

use App\Exceptions\BusinessRuleViolation;

class OwnerCannotLeave extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('companies.team.owner_cannot_leave'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'company';
    }
}
