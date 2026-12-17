<?php

namespace App\DTOs\Raffles;

use App\Enums\Raffles\RaffleModality;
use Spatie\LaravelData\Data;

class RaffleNumbersDto extends Data
{
    /**
     * Create the DTO.
     *
     * @param int $totalNumbers
     * @param int $numberPriceCents
     * @param \App\Enums\Raffles\RaffleModality $modality
     *
     * @return void
     */
    public function __construct(
        public readonly int $totalNumbers,
        public readonly int $numberPriceCents,
        public readonly RaffleModality $modality,
    ) {
    }
}
