<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class RaffleNotReportable extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('reports.not_reportable'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'report';
    }
}
