<?php

namespace App\Exceptions\Companies;

use App\Exceptions\BusinessRuleViolation;
use App\Models\Company;

class TooManyCompanies extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('companies.create.too_many', ['max' => Company::MAX_OWNED_PER_PERSON]));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'name';
    }
}
