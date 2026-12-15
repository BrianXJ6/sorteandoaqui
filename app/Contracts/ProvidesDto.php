<?php

namespace App\Contracts;

use Spatie\LaravelData\Data;

interface ProvidesDto
{
    /**
     * Build the DTO that the action receives from the validated input.
     *
     * @return \Spatie\LaravelData\Data
     */
    public function getDto(): Data;
}
