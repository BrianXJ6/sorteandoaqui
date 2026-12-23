<?php

namespace App\DTOs\Raffles;

use Spatie\LaravelData\Data;

class RaffleCorrectionDto extends Data
{
    /**
     * Create the DTO with the values that the support wants the locked fields to have and why.
     *
     * @param string $prizeName
     * @param int $totalNumbers
     * @param int $numberPriceCents
     * @param string $reason
     *
     * @return void
     */
    public function __construct(
        public readonly string $prizeName,
        public readonly int $totalNumbers,
        public readonly int $numberPriceCents,
        public readonly string $reason,
    ) {
    }
}
