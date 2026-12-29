<?php

namespace App\Exceptions\Companies;

use App\Exceptions\BusinessRuleViolation;

class NewOwnerMustBeACollaborator extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('companies.team.new_owner_must_be_a_collaborator'));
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
