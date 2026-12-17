<?php

namespace App\Enums\Raffles;

enum RaffleTier: string
{
    case Free = 'free';
    case Basic = 'basic';
    case Advanced = 'advanced';

    /**
     * Largest potential revenue of a Free raffle: R$ 1.000, in cents.
     */
    public const FREE_MAX_REVENUE_CENTS = 100_000;

    /**
     * Largest quantity of numbers of a Free raffle.
     */
    public const FREE_MAX_NUMBERS = 10;

    /**
     * How many Free raffles a company can have published at the same time.
     */
    public const FREE_MAX_ACTIVE = 1;

    /**
     * How many Free raffles a company can publish in a calendar month.
     */
    public const FREE_MAX_PER_MONTH = 3;

    /**
     * Largest potential revenue of a Basic raffle: R$ 10.000, in cents.
     */
    public const BASIC_MAX_REVENUE_CENTS = 1_000_000;

    /**
     * Get the name of the tier shown to people.
     *
     * @return string
     */
    public function label(): string
    {
        return __('raffles.tiers.'.$this->value);
    }

    /**
     * Classify a raffle by its potential revenue, which is the price of a number times the quantity
     * of numbers. The Free tier needs both limits, the value and the quantity, so a cheap raffle with
     * more than 10 numbers is already a Basic one. The limits belong to the tier, so a revenue exactly
     * on a limit stays in the lower tier.
     *
     * @param int $totalNumbers
     * @param int $numberPriceCents
     *
     * @return self
     */
    public static function classify(int $totalNumbers, int $numberPriceCents): self
    {
        $revenueCents = $totalNumbers * $numberPriceCents;

        if ($revenueCents <= self::FREE_MAX_REVENUE_CENTS && $totalNumbers <= self::FREE_MAX_NUMBERS) {
            return self::Free;
        }

        return $revenueCents <= self::BASIC_MAX_REVENUE_CENTS ? self::Basic : self::Advanced;
    }
}
