<?php

namespace App\DTOs\Raffles;

use Spatie\LaravelData\Data;

class RaffleResultDto extends Data
{
    /**
     * Create the DTO with what the organizer declares: the number that was drawn and, if they want, how the draw
     * was done.
     *
     * @param int $winningNumber
     * @param string|null $drawNote
     *
     * @return void
     */
    public function __construct(
        public readonly int $winningNumber,
        public readonly ?string $drawNote = null,
    ) {
    }
}
