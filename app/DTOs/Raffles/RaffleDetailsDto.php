<?php

namespace App\DTOs\Raffles;

use Spatie\LaravelData\Data;

class RaffleDetailsDto extends Data
{
    /**
     * Create the DTO.
     *
     * @param string $prizeName
     * @param string|null $description
     *
     * @return void
     */
    public function __construct(
        public readonly string $prizeName,
        public readonly ?string $description = null,
    ) {
    }
}
