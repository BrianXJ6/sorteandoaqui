<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class PackagesNeedRandomQuotas extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.packages_need_random_quotas'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'packages';
    }
}
