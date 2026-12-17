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
}
