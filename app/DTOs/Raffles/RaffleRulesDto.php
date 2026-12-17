<?php

namespace App\DTOs\Raffles;

use Illuminate\Support\Carbon;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;

class RaffleRulesDto extends Data
{
    /**
     * Create the DTO.
     *
     * @param int $reservationExpiryHours
     * @param int $maxSimultaneousReservations
     * @param \Illuminate\Support\Carbon|null $expectedDrawDate
     *
     * @return void
     */
    public function __construct(
        public readonly int $reservationExpiryHours,
        public readonly int $maxSimultaneousReservations,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]
        public readonly ?Carbon $expectedDrawDate = null,
    ) {
    }
}
