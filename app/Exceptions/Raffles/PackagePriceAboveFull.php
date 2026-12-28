<?php

namespace App\Exceptions\Raffles;

use App\Exceptions\BusinessRuleViolation;

class PackagePriceAboveFull extends BusinessRuleViolation
{
    /**
     * Create the exception.
     *
     * @param array<string, string|int> $replace
     *
     * @return void
     */
    public function __construct(array $replace = [])
    {
        parent::__construct(__('raffles.package_price_above_full', $replace));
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
