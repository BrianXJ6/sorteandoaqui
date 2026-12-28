<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRaffleNumbersAction;
use App\DTOs\Raffles\RaffleNumbersDto;
use App\Enums\Raffles\BonusReveal;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ModalityNotAllowed;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Models\Raffle;
use App\Models\RafflePackage;
use App\Models\RafflePrize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpdateRaffleNumbersActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{int, int, RaffleModality, RaffleTier}>
     */
    public static function validNumbers(): array
    {
        return [
            'a Free raffle' => [10, 500, RaffleModality::FixedNumbers, RaffleTier::Free],
            'a Basic raffle on a grid' => [50, 1_000, RaffleModality::FixedNumbers, RaffleTier::Basic],
            'cheap quotas, which are Basic because of the quantity' => [200, 200, RaffleModality::RandomQuotas, RaffleTier::Basic],
            'an Advanced raffle' => [1_000, 1_500, RaffleModality::RandomQuotas, RaffleTier::Advanced],
        ];
    }

    /**
     * @return array<string, array{int, int, RaffleModality}>
     */
    public static function modalitiesThatAreNotAllowed(): array
    {
        return [
            'random quotas on a Free raffle' => [10, 500, RaffleModality::RandomQuotas],
            'fixed numbers above the grid limit' => [101, 1_000, RaffleModality::FixedNumbers],
        ];
    }

    #[DataProvider('validNumbers')]
    public function testSetsTheNumbersAndClassifiesTheTier(
        int $totalNumbers,
        int $priceCents,
        RaffleModality $modality,
        RaffleTier $tier,
    ): void {
        $raffle = Raffle::factory()->firstStepOnly()->create();

        $result = $this->action($raffle, new RaffleNumbersDto($totalNumbers, $priceCents, $modality));

        $fresh = $raffle->fresh();
        $this->assertTrue($result->is($raffle));
        $this->assertSame($totalNumbers, $fresh->total_numbers);
        $this->assertSame($priceCents, $fresh->number_price_cents);
        $this->assertSame($modality, $fresh->modality);
        $this->assertSame($tier, $fresh->tier);
    }

    public function testClassifiesAgainWhenThePriceChanges(): void
    {
        $raffle = Raffle::factory()->create();
        $this->assertSame(RaffleTier::Free, $raffle->tier);

        $this->action($raffle, new RaffleNumbersDto(10, 20_000, RaffleModality::FixedNumbers));

        $this->assertSame(RaffleTier::Basic, $raffle->fresh()->tier);
    }

    #[DataProvider('modalitiesThatAreNotAllowed')]
    public function testRejectsAModalityThatTheQuantityAndTheTierDoNotAllow(
        int $totalNumbers,
        int $priceCents,
        RaffleModality $modality,
    ): void {
        $raffle = Raffle::factory()->create();

        try {
            $this->action($raffle, new RaffleNumbersDto($totalNumbers, $priceCents, $modality));

            $this->fail('A modality that is not allowed was accepted.');
        } catch (ModalityNotAllowed $exception) {
            $this->assertSame('modality', $exception->field());
        }

        $this->assertSame(10, $raffle->fresh()->total_numbers);
        $this->assertSame(RaffleModality::FixedNumbers, $raffle->fresh()->modality);
    }

    public function testBecomingFreeRemovesTheExtraPrizesAndTheirReveal(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200, 'bonus_reveal' => BonusReveal::AtClose]);
        RafflePrize::factory()->for($raffle)->bonus(7)->create();
        RafflePrize::factory()->for($raffle)->ranking(1)->create();

        $this->action($raffle, new RaffleNumbersDto(10, 500, RaffleModality::FixedNumbers));

        $this->assertSame(RaffleTier::Free, $raffle->fresh()->tier);
        $this->assertSame(0, $raffle->extraPrizes()->count());
        $this->assertSame(BonusReveal::Immediate, $raffle->fresh()->bonus_reveal);
    }

    public function testShrinkingTheRaffleRemovesOnlyTheBonusNumbersThatNoLongerExist(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200, 'bonus_reveal' => BonusReveal::AtClose]);
        RafflePrize::factory()->for($raffle)->bonus(40)->create();
        RafflePrize::factory()->for($raffle)->bonus(50)->create();
        RafflePrize::factory()->for($raffle)->bonus(51)->create();
        RafflePrize::factory()->for($raffle)->ranking(1)->create();

        $this->action($raffle, new RaffleNumbersDto(51, 200, RaffleModality::FixedNumbers));

        $this->assertSame([40, 50], $raffle->extraPrizes()->whereNotNull('number')->orderBy('number')->pluck('number')->all());
        $this->assertSame(1, $raffle->extraPrizes()->whereNotNull('position')->count());
        $this->assertSame(BonusReveal::AtClose, $raffle->fresh()->bonus_reveal);
    }

    public function testGrowingTheRaffleKeepsEveryExtraPrize(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'total_numbers' => 200, 'number_price_cents' => 200]);
        RafflePrize::factory()->for($raffle)->bonus(150)->create();

        $this->action($raffle, new RaffleNumbersDto(300, 200, RaffleModality::RandomQuotas));

        $this->assertSame([150], $raffle->extraPrizes()->pluck('number')->all());
    }

    public function testSwitchingToFixedNumbersRemovesThePackages(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'modality' => RaffleModality::RandomQuotas, 'total_numbers' => 200, 'number_price_cents' => 25]);
        RafflePackage::factory()->for($raffle)->of(50)->create();

        $this->action($raffle, new RaffleNumbersDto(50, 25, RaffleModality::FixedNumbers));

        $this->assertSame(0, $raffle->packages()->count());
    }

    public function testShrinkingTheRaffleRemovesOnlyThePackagesBiggerThanIt(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'modality' => RaffleModality::RandomQuotas, 'total_numbers' => 200, 'number_price_cents' => 25, 'max_simultaneous_reservations' => 200]);
        RafflePackage::factory()->for($raffle)->of(50)->create();
        RafflePackage::factory()->for($raffle)->of(120)->create();
        RafflePackage::factory()->for($raffle)->of(121)->create();

        $this->action($raffle, new RaffleNumbersDto(120, 25, RaffleModality::RandomQuotas));

        $this->assertSame([50, 120], $raffle->packages()->orderBy('quantity')->pluck('quantity')->all());
    }

    public function testAPromotionThatBecameMoreExpensiveThanTheFullPriceBecomesAShortcut(): void
    {
        $raffle = Raffle::factory()->create(['tier' => RaffleTier::Basic, 'modality' => RaffleModality::RandomQuotas, 'total_numbers' => 200, 'number_price_cents' => 25]);
        $kept = RafflePackage::factory()->for($raffle)->of(50, 1_000)->create();
        $dropped = RafflePackage::factory()->for($raffle)->of(100, 2_400)->create();

        $this->action($raffle, new RaffleNumbersDto(200, 20, RaffleModality::RandomQuotas));

        $this->assertSame(1_000, $kept->fresh()->total_cents);
        $this->assertNull($dropped->fresh()->total_cents);
    }

    public function testLowersTheReservationLimitWhenTheQuantityDropsBelowIt(): void
    {
        $raffle = Raffle::factory()->create(['max_simultaneous_reservations' => 10]);

        $this->action($raffle, new RaffleNumbersDto(5, 500, RaffleModality::FixedNumbers));

        $this->assertSame(5, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testKeepsTheReservationLimitWhenTheQuantityStaysAboveIt(): void
    {
        $raffle = Raffle::factory()->create(['max_simultaneous_reservations' => 3]);

        $this->action($raffle, new RaffleNumbersDto(50, 1_000, RaffleModality::FixedNumbers));

        $this->assertSame(3, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testLocksTheNumbersOfAPublishedRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create();

        try {
            $this->action($raffle, new RaffleNumbersDto(10, 1, RaffleModality::FixedNumbers));

            $this->fail('The price of a published raffle was changed.');
        } catch (RaffleFieldsLocked $exception) {
            $this->assertSame('total_numbers', $exception->field());
        }

        $this->assertSame(500, $raffle->fresh()->number_price_cents);
    }

    public function testSeesThatTheRaffleWasPublishedByAConcurrentRequest(): void
    {
        $raffle = Raffle::factory()->create();
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'active']);

        $this->expectException(RaffleFieldsLocked::class);

        $this->action($raffle, new RaffleNumbersDto(10, 1, RaffleModality::FixedNumbers));
    }

    /**
     * Run the action under test.
     */
    private function action(Raffle $raffle, RaffleNumbersDto $dto): Raffle
    {
        return app(UpdateRaffleNumbersAction::class)->handle($raffle, $dto);
    }
}
