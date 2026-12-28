<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\UpdateRaffleRulesAction;
use App\DTOs\Raffles\RaffleRulesDto;
use App\Exceptions\Raffles\RaffleNumbersNotSet;
use App\Exceptions\Raffles\ReservationLimitAboveTotal;
use App\Exceptions\Raffles\ReservationLimitBelowPackage;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UpdateRaffleRulesActionTest extends TestCase
{
    use RefreshDatabase;

    public function testSetsTheReservationRulesAndTheExpectedDate(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 50]);

        $this->action($raffle, new RaffleRulesDto(24, 5, Carbon::parse('2027-03-10')));

        $fresh = $raffle->fresh();
        $this->assertSame(24, $fresh->reservation_expiry_hours);
        $this->assertSame(5, $fresh->max_simultaneous_reservations);
        $this->assertSame('2027-03-10', $fresh->expected_draw_date->toDateString());
    }

    public function testClearsTheExpectedDateWhenItIsLeftEmpty(): void
    {
        $raffle = Raffle::factory()->create(['expected_draw_date' => '2027-03-10']);

        $this->action($raffle, new RaffleRulesDto(1, 5));

        $this->assertNull($raffle->fresh()->expected_draw_date);
    }

    public function testAcceptsALimitEqualToTheQuantityOfNumbers(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 10]);

        $this->action($raffle, new RaffleRulesDto(1, 10));

        $this->assertSame(10, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testRejectsALimitSmallerThanTheBiggestPackage(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 200, 'max_simultaneous_reservations' => 100]);
        RafflePackage::factory()->for($raffle)->of(100)->create();
        RafflePackage::factory()->for($raffle)->of(50)->create();

        try {
            $this->action($raffle, new RaffleRulesDto(2, 99));

            $this->fail('A limit smaller than the biggest package was accepted.');
        } catch (ReservationLimitBelowPackage $exception) {
            $this->assertSame('max_simultaneous_reservations', $exception->field());
            $this->assertStringContainsString('100', $exception->getMessage());
        }

        $this->assertSame(100, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testAcceptsALimitEqualToTheBiggestPackage(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 200, 'max_simultaneous_reservations' => 150]);
        RafflePackage::factory()->for($raffle)->of(100)->create();

        $this->action($raffle, new RaffleRulesDto(2, 100));

        $this->assertSame(100, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testAnotherRafflesPackagesDoNotLimitThisOne(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 200]);
        RafflePackage::factory()->of(100)->create();

        $this->action($raffle, new RaffleRulesDto(2, 5));

        $this->assertSame(5, $raffle->fresh()->max_simultaneous_reservations);
    }

    public function testRejectsALimitAboveTheQuantityOfNumbers(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 10, 'max_simultaneous_reservations' => 4]);

        try {
            $this->action($raffle, new RaffleRulesDto(2, 11));

            $this->fail('A limit above the quantity of numbers was accepted.');
        } catch (ReservationLimitAboveTotal $exception) {
            $this->assertSame('max_simultaneous_reservations', $exception->field());
        }

        $this->assertSame(4, $raffle->fresh()->max_simultaneous_reservations);
        $this->assertSame(1, $raffle->fresh()->reservation_expiry_hours);
    }

    public function testRequiresTheQuantityOfNumbersToBeSetFirst(): void
    {
        $raffle = Raffle::factory()->firstStepOnly()->create();

        $this->expectException(RaffleNumbersNotSet::class);

        $this->action($raffle, new RaffleRulesDto(1, 5));
    }

    public function testStillChangesTheRulesOfAPublishedRaffle(): void
    {
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);

        $this->action($raffle, new RaffleRulesDto(48, 3, Carbon::parse('2027-04-01')));

        $this->assertSame(48, $raffle->fresh()->reservation_expiry_hours);
    }

    public function testChecksTheLimitAgainstTheQuantityThatWasChangedByAConcurrentRequest(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 50]);
        Raffle::query()->whereKey($raffle->id)->update(['total_numbers' => 5]);

        $this->expectException(ReservationLimitAboveTotal::class);

        $this->action($raffle, new RaffleRulesDto(1, 8));
    }

    /**
     * Run the action under test.
     */
    private function action(Raffle $raffle, RaffleRulesDto $dto): Raffle
    {
        return app(UpdateRaffleRulesAction::class)->handle($raffle, $dto);
    }

    public function testAFreshRaffleIsListedInTheShowcaseByDefault(): void
    {
        $this->assertTrue(Raffle::factory()->create()->fresh()->is_listed);
    }

    public function testTakesTheRaffleOutOfTheShowcaseAndPutsItBack(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 50]);

        $this->action($raffle, new RaffleRulesDto(24, 5, null, false));
        $this->assertFalse($raffle->fresh()->is_listed);

        $this->action($raffle->fresh(), new RaffleRulesDto(24, 5, null, true));
        $this->assertTrue($raffle->fresh()->is_listed);
    }

    public function testLeavesTheListingAsItIsWhenNothingIsSaidAboutIt(): void
    {
        $raffle = Raffle::factory()->create(['total_numbers' => 50, 'is_listed' => false]);

        $this->action($raffle, new RaffleRulesDto(24, 5));

        $this->assertFalse($raffle->fresh()->is_listed);
    }
}
