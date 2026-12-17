<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class ModalityNotAllowed extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.modality_not_allowed'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'modality';
    }
}
