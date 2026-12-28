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
     * The activation fee of each band of potential revenue, in cents: the upper limit of the band, in cents of
     * potential revenue, and the fee. Anything above the last limit pays the last fee.
     *
     * @var array<int, array{0: int, 1: int}>
     */
    public const ACTIVATION_FEE_BANDS = [
        [500_000, 10_000],
        [1_000_000, 25_000],
        [5_000_000, 50_000],
        [7_000_000, 75_000],
        [10_000_000, 99_700],
    ];

    public const ACTIVATION_FEE_ABOVE_LAST_BAND_CENTS = 149_700;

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
     * Get the activation fee, in cents, of a raffle with the given potential revenue, by the single table of bands.
     * A revenue exactly on the limit of a band pays the fee of that band. The Free tier does not call it, because
     * it pays no fee; a cheap raffle with more than 10 numbers is a Basic one and pays the first band.
     *
     * @param int $revenueCents
     *
     * @return int
     */
    public static function activationFeeCents(int $revenueCents): int
    {
        foreach (self::ACTIVATION_FEE_BANDS as [$limitCents, $feeCents]) {
            if ($revenueCents <= $limitCents) {
                return $feeCents;
            }
        }

        return self::ACTIVATION_FEE_ABOVE_LAST_BAND_CENTS;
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
