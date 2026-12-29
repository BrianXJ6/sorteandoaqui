<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class PhotosClosed extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct(__('raffles.photos_closed'));
    }

    /**
     * Get the name of the input that the violation is shown on.
     *
     * @return string
     */
    public function field(): string
    {
        return 'photo';
    }
}
