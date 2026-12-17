<?php

namespace Tests\Unit\Enums\Raffles;

use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RaffleModalityTest extends TestCase
{
    /**
     * @return array<string, array{int, RaffleTier, array<int, RaffleModality>}>
     */
    public static function allowedModalities(): array
    {
        $both = [RaffleModality::FixedNumbers, RaffleModality::RandomQuotas];

        return [
            'Free tier is always fixed numbers' => [10, RaffleTier::Free, [RaffleModality::FixedNumbers]],
            'Basic up to the grid limit can be either' => [100, RaffleTier::Basic, $both],
            'Basic above the grid limit is random quotas only' => [101, RaffleTier::Basic, [RaffleModality::RandomQuotas]],
            'Advanced up to the grid limit can be either' => [100, RaffleTier::Advanced, $both],
            'Advanced above the grid limit is random quotas only' => [101, RaffleTier::Advanced, [RaffleModality::RandomQuotas]],
            'Basic with few numbers can be either' => [11, RaffleTier::Basic, $both],
        ];
    }

    /**
     * @param array<int, RaffleModality> $expected
     */
    #[DataProvider('allowedModalities')]
    public function testListsTheModalitiesAllowedForTheQuantityAndTheTier(
        int $totalNumbers,
        RaffleTier $tier,
        array $expected,
    ): void {
        $this->assertSame($expected, RaffleModality::allowedFor($totalNumbers, $tier));
    }
}
