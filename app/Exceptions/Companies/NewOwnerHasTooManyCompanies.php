<?php

namespace App\Exceptions\Companies;

use App\Exceptions\BusinessRuleViolation;
use App\Models\Company;

class NewOwnerHasTooManyCompanies extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('companies.team.new_owner_has_too_many_companies', ['max' => Company::MAX_OWNED_PER_PERSON]));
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
