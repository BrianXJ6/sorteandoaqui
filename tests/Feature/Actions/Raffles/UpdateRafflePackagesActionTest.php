<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRafflePackagesAction;
use App\DTOs\Raffles\RafflePackagesDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\DuplicatePackageQuantity;
use App\Exceptions\Raffles\PackageAboveReservationLimit;
use App\Exceptions\Raffles\PackagePriceAboveFull;
use App\Exceptions\Raffles\PackageQuantityOutOfRange;
use App\Exceptions\Raffles\PackagesNeedRandomQuotas;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\TooManyPackages;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateRafflePackagesActionTest extends TestCase
{
    use RefreshDatabase;

    public function testSavesThePackagesOfADraftOfRandomQuotas(): void
    {
        $raffle = $this->quotaDraft();

        $this->update($raffle, [['quantity' => 50, 'total_cents' => 1_200], ['quantity' => 100, 'total_cents' => null]]);

        $this->assertSame([[50, 1_200], [100, null]], $raffle->packages()->orderBy('quantity')->get()->map(fn (RafflePackage $p): array => [$p->quantity, $p->total_cents])->all());
    }

    public function testReplacesTheOldPackagesAndAnEmptyListClearsThem(): void
    {
        $raffle = $this->quotaDraft();
        RafflePackage::factory()->for($raffle)->of(20)->create();

        $this->update($raffle, [['quantity' => 30, 'total_cents' => null]]);
        $this->assertSame([30], $raffle->packages()->pluck('quantity')->all());

        $this->update($raffle, []);
        $this->assertSame(0, $raffle->packages()->count());
    }

    public function testAPromotionMayCostLessOrExactlyTheFullPriceButNeverMore(): void
    {
        $raffle = $this->quotaDraft();

        $this->update($raffle, [['quantity' => 50, 'total_cents' => 1_250]]);
        $this->update($raffle, [['quantity' => 50, 'total_cents' => 1]]);
        $this->assertSame(1, $raffle->packages()->sole()->total_cents);

        $this->assertRefused(PackagePriceAboveFull::class, $raffle, [['quantity' => 50, 'total_cents' => 1_251]]);
        $this->assertSame(1, $raffle->packages()->sole()->total_cents);
    }

    public function testTheQuantityIsFromTwoUpToAllTheQuotas(): void
    {
        $raffle = $this->quotaDraft();

        $this->update($raffle, [['quantity' => 2, 'total_cents' => null], ['quantity' => 200, 'total_cents' => null]]);
        $this->assertSame([2, 200], $raffle->packages()->orderBy('quantity')->pluck('quantity')->all());

        $this->assertRefused(PackageQuantityOutOfRange::class, $raffle, [['quantity' => 1, 'total_cents' => null]]);
        $this->assertRefused(PackageQuantityOutOfRange::class, $raffle, [['quantity' => 0, 'total_cents' => null]]);
        $this->assertRefused(PackageQuantityOutOfRange::class, $raffle, [['quantity' => 201, 'total_cents' => null]]);
    }

    public function testAQuantityCannotRepeat(): void
    {
        $this->assertRefused(DuplicatePackageQuantity::class, $this->quotaDraft(), [['quantity' => 50, 'total_cents' => null], ['quantity' => 50, 'total_cents' => 100]]);
    }

    public function testThereAreAtMostEightPackages(): void
    {
        $raffle = $this->quotaDraft();
        $packages = fn (int $count): array => array_map(fn (int $n): array => ['quantity' => $n, 'total_cents' => null], range(2, $count + 1));

        $this->update($raffle, $packages(8));
        $this->assertSame(8, $raffle->packages()->count());

        $this->assertRefused(TooManyPackages::class, $raffle, $packages(9));
        $this->assertSame(8, $raffle->packages()->count());
    }

    public function testTheBiggestPackageMustFitInTheReservationLimitOfTheBuyer(): void
    {
        $raffle = $this->quotaDraft(['max_simultaneous_reservations' => 100]);

        $this->update($raffle, [['quantity' => 100, 'total_cents' => null]]);

        $this->assertRefused(PackageAboveReservationLimit::class, $raffle, [['quantity' => 101, 'total_cents' => null]]);
    }

    public function testOnlyARaffleOfRandomQuotasHasPackages(): void
    {
        $raffle = $this->quotaDraft(['modality' => RaffleModality::FixedNumbers, 'total_numbers' => 50]);

        $this->assertRefused(PackagesNeedRandomQuotas::class, $raffle, [['quantity' => 10, 'total_cents' => null]]);
    }

    public function testNeedsTheNumbersFirst(): void
    {
        $this->assertRefused(RaffleNumbersNotSet::class, Raffle::factory()->firstStepOnly()->create(), []);
    }

    public function testThePackagesLockWhenTheRaffleIsPublished(): void
    {
        $raffle = Raffle::factory()->active()->create(['modality' => RaffleModality::RandomQuotas, 'tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 25]);

        $this->assertRefused(RaffleFieldsLocked::class, $raffle, [['quantity' => 10, 'total_cents' => null]]);
    }

    /**
     * Run the action under test.
     *
     * @param array<int, array{quantity: int, total_cents: int|null}> $packages
     */
    private function update(Raffle $raffle, array $packages): void
    {
        app(UpdateRafflePackagesAction::class)->handle($raffle, new RafflePackagesDto($packages));
    }

    /**
     * Run the action and say it must be refused with the given exception.
     *
     * @param class-string<\Throwable> $exception
     * @param array<int, array{quantity: int, total_cents: int|null}> $packages
     */
    private function assertRefused(string $exception, Raffle $raffle, array $packages): void
    {
        try {
            $this->update($raffle, $packages);
            $this->fail('The packages should have been refused.');
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($exception, $thrown);
        }
    }

    /**
     * Create a draft of random quotas, 200 quotas of R$ 0,25, where a buyer can reserve up to 200.
     *
     * @param array<string, mixed> $attributes
     */
    private function quotaDraft(array $attributes = []): Raffle
    {
        return Raffle::factory()->create($attributes + [
            'modality' => RaffleModality::RandomQuotas,
            'tier' => RaffleTier::Basic,
            'total_numbers' => 200,
            'number_price_cents' => 25,
            'max_simultaneous_reservations' => 200,
        ]);
    }
}
