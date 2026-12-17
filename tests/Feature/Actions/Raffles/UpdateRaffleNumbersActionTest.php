<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRaffleNumbersAction;
use App\DTOs\Raffles\RaffleNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Raffles\RaffleTier;
use App\Exceptions\Raffles\ModalityNotAllowed;
use App\Exceptions\Raffles\RaffleFieldsLocked;
use App\Models\Raffle;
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
