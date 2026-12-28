<?php

namespace Tests\Unit\Enums\Raffles;

use App\Enums\Raffles\RaffleTier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RaffleTierTest extends TestCase
{
    /**
     * @return array<string, array{int, int, RaffleTier}>
     */
    public static function classifications(): array
    {
        return [
            'exactly on both limits of the Free tier' => [10, 10_000, RaffleTier::Free],
            'few numbers and a low value' => [5, 500, RaffleTier::Free],
            'one cent above the Free value limit' => [10, 10_001, RaffleTier::Basic],
            'cheap but with 11 numbers' => [11, 100, RaffleTier::Basic],
            '200 quotas of R$ 2, which is only R$ 400' => [200, 200, RaffleTier::Basic],
            'thousands of very cheap quotas' => [5_000, 5, RaffleTier::Basic],
            'exactly on the Basic value limit' => [1_000, 1_000, RaffleTier::Basic],
            'one cent above the Basic value limit' => [1_000, 1_001, RaffleTier::Advanced],
            'a big raffle' => [100_000, 500, RaffleTier::Advanced],
        ];
    }

    #[DataProvider('classifications')]
    public function testClassifiesByThePotentialRevenueAndTheQuantityOfNumbers(
        int $totalNumbers,
        int $numberPriceCents,
        RaffleTier $expected,
    ): void {
        $this->assertSame($expected, RaffleTier::classify($totalNumbers, $numberPriceCents));
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function fees(): array
    {
        return [
            'the smallest paid raffle' => [1, 10_000],
            'a cheap raffle with more than 10 numbers' => [40_000, 10_000],
            'exactly on the first limit, R$ 5.000' => [500_000, 10_000],
            'one cent above the first limit' => [500_001, 25_000],
            'exactly on the second limit, R$ 10.000' => [1_000_000, 25_000],
            'one cent above the second limit' => [1_000_001, 50_000],
            'exactly on the third limit, R$ 50.000' => [5_000_000, 50_000],
            'one cent above the third limit' => [5_000_001, 75_000],
            'exactly on the fourth limit, R$ 70.000' => [7_000_000, 75_000],
            'one cent above the fourth limit' => [7_000_001, 99_700],
            'exactly on the fifth limit, R$ 100.000' => [10_000_000, 99_700],
            'one cent above the last limit' => [10_000_001, 149_700],
            'a huge raffle' => [900_000_000, 149_700],
        ];
    }

    #[DataProvider('fees')]
    public function testChargesTheFeeOfTheBandOfThePotentialRevenue(int $revenueCents, int $expectedFeeCents): void
    {
        $this->assertSame($expectedFeeCents, RaffleTier::activationFeeCents($revenueCents));
    }
}
