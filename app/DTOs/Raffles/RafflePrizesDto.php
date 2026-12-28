<?php

namespace App\DTOs\Raffles;

use App\Enums\Raffles\BonusReveal;
use Spatie\LaravelData\Data;

class RafflePrizesDto extends Data
{
    /**
     * Create the DTO of the extra prizes of a raffle.
     *
     * @param \App\Enums\Raffles\BonusReveal $bonusReveal when the bonus numbers are shown to the public
     * @param array<int, array{number: int, name: string}> $bonusNumbers
     * @param array<int, string> $rankingPrizes the name of the prize of each place, from the first on
     *
     * @return void
     */
    public function __construct(
        public readonly BonusReveal $bonusReveal,
        public readonly array $bonusNumbers = [],
        public readonly array $rankingPrizes = [],
    ) {
    }
}
