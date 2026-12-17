<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class RaffleFieldsLocked extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param string $field
     *
     * @return void
     */
    public function __construct(private readonly string $field)
    {
        parent::__construct(__('raffles.fields_locked'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return $this->field;
    }
}
