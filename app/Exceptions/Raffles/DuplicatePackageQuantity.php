<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class DuplicatePackageQuantity extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.duplicate_package_quantity'));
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
