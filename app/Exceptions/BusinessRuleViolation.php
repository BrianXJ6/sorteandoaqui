<?php

namespace App\Exceptions;

use RuntimeException;

abstract class BusinessRuleViolation extends RuntimeException
{
    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    abstract public function field(): string;
}
