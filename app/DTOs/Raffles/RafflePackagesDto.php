<?php

namespace App\DTOs\Raffles;

use Spatie\LaravelData\Data;

class RafflePackagesDto extends Data
{
    /**
     * Create the DTO of the packages of quotas of a raffle.
     *
     * @param array<int, array{quantity: int, total_cents: int|null}> $packages the quantity of each package and its total value, which
     *                                                                          is null for a package that is only a shortcut
     *
     * @return void
     */
    public function __construct(public readonly array $packages = [])
    {
    }
}
