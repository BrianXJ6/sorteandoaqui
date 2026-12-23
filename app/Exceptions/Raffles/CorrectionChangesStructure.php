<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class CorrectionChangesStructure extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.correction_changes_structure'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'total_numbers';
    }
}
