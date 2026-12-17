<?php

namespace App\Enums\Raffles;

enum RaffleModality: string
{
    case FixedNumbers = 'fixed_numbers';
    case RandomQuotas = 'random_quotas';

    /**
     * Largest quantity of numbers that a buyer can still choose on a grid. Above it the raffle has
     * to be of random quotas, because a grid with more numbers is bad to use and heavy to render.
     */
    public const FIXED_NUMBERS_MAX = 100;

    /**
     * Get the name of the modality shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('raffles.modalities.'.$this->value);
    }

    /**
     * Get the modalities a raffle can have, given its quantity of numbers and its tier. The Free
     * tier is always of fixed numbers, and above the grid limit only random quotas are allowed.
     *
     * @param int $totalNumbers
     * @param \App\Enums\Raffles\RaffleTier $tier
     *
     * @return array<int, self>
     */
    public static function allowedFor(int $totalNumbers, RaffleTier $tier): array
    {
        if ($tier === RaffleTier::Free) {
            return [self::FixedNumbers];
        }

        return $totalNumbers > self::FIXED_NUMBERS_MAX
            ? [self::RandomQuotas]
            : [self::FixedNumbers, self::RandomQuotas];
    }
}
