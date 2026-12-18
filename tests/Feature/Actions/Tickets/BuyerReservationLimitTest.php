<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Exceptions\Tickets\ReservationLimitReached;
use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyerReservationLimitTest extends TestCase
{
    use RefreshDatabase;

    public function testAllowsReservingUpToTheLimitAndNoMore(): void
    {
        $raffle = $this->raffle(limit: 3);

        $this->reserve($raffle, [0, 1]);
        $this->reserve($raffle, [2]);

        $this->expectException(ReservationLimitReached::class);

        $this->reserve($raffle, [3]);
    }

    public function testRejectsAReservationThatWouldPassTheLimitAndReservesNothing(): void
    {
        $raffle = $this->raffle(limit: 3);
        $this->reserve($raffle, [0, 1]);

        try {
            $this->reserve($raffle, [2, 3]);

            $this->fail('A reservation past the limit was accepted.');
        } catch (ReservationLimitReached $exception) {
            $this->assertSame('reservation', $exception->field());
        }

        $this->assertSame(1, Purchase::query()->count());
    }

    public function testCountsThePurchasesUnderReviewAndSaysHowMuchIsHeldAndHowMuchIsLeft(): void
    {
        $raffle = $this->raffle(limit: 5);
        Purchase::factory()->for($raffle)->create(['buyer_email' => 'maria@example.com', 'quantity' => 1]);
        Purchase::factory()->underReview()->for($raffle)->create(['buyer_email' => 'maria@example.com', 'quantity' => 2]);

        try {
            $this->reserve($raffle, [7, 8, 9]);

            $this->fail('A reservation past the limit was accepted.');
        } catch (ReservationLimitReached $exception) {
            $this->assertStringContainsString('1 em reserva e 2 em validação', $exception->getMessage());
            $this->assertStringContainsString('limite é de 5', $exception->getMessage());
            $this->assertStringContainsString('ainda pode reservar 2', $exception->getMessage());
        }

        $this->assertSame(2, $this->reserve($raffle, [7, 8])->quantity);
    }

    public function testSaysThereIsNothingLeftToReserveWhenTheBuyerIsAtTheLimit(): void
    {
        $raffle = $this->raffle(limit: 2);
        Purchase::factory()->underReview()->for($raffle)->create(['buyer_email' => 'maria@example.com', 'quantity' => 2]);

        $this->expectExceptionMessage('Por isso não dá para reservar mais agora');

        $this->reserve($raffle, [0]);
    }

    public function testDoesNotCountWhatWasAlreadyPaidOrHasExpired(): void
    {
        $raffle = $this->raffle(limit: 3);
        Purchase::factory()->paid()->for($raffle)->create(['buyer_email' => 'maria@example.com', 'quantity' => 3]);
        Purchase::factory()->expired()->for($raffle)->create(['buyer_email' => 'maria@example.com', 'quantity' => 3]);

        $this->assertSame(3, $this->reserve($raffle, [0, 1, 2])->quantity);
    }

    public function testRecognizesTheBuyerByTheEmailWhateverItsCase(): void
    {
        $raffle = $this->raffle(limit: 1);
        $this->reserve($raffle, [0], email: 'maria@example.com');

        $this->expectException(ReservationLimitReached::class);

        $this->reserve($raffle, [1], email: '  MARIA@Example.com ');
    }

    public function testRecognizesTheBuyerByThePhoneEvenWithAnotherEmail(): void
    {
        $raffle = $this->raffle(limit: 1);
        $this->reserve($raffle, [0], email: 'maria@example.com', phone: '(81) 99999-9999');

        $this->expectException(ReservationLimitReached::class);

        $this->reserve($raffle, [1], email: 'outro@example.com', phone: '81999999999');
    }

    public function testDoesNotJoinDifferentBuyersThatHaveNoPhone(): void
    {
        $raffle = $this->raffle(limit: 1);
        $this->reserve($raffle, [0], email: 'maria@example.com');

        $purchase = $this->reserve($raffle, [1], email: 'joao@example.com');

        $this->assertSame([1], $purchase->tickets()->pluck('number')->all());
    }

    public function testDoesNotJoinDifferentPeopleThatShareNothing(): void
    {
        $raffle = $this->raffle(limit: 1);
        $this->reserve($raffle, [0], email: 'maria@example.com', phone: '81999999999');

        $this->assertSame(1, $this->reserve($raffle, [1], email: 'joao@example.com', phone: '81988887777')->quantity);
    }

    public function testCountsEachRaffleSeparately(): void
    {
        $this->reserve($this->raffle(limit: 1), [0]);

        $this->assertSame(1, $this->reserve($this->raffle(limit: 1), [0])->quantity);
    }

    public function testLimitsTheQuantityOfRandomQuotasToo(): void
    {
        $raffle = $this->raffle(limit: 10, modality: RaffleModality::RandomQuotas, total: 100);
        $this->reserveQuotas($raffle, 6);

        try {
            $this->reserveQuotas($raffle, 5);

            $this->fail('A quantity past the limit was reserved.');
        } catch (ReservationLimitReached $exception) {
            $this->assertStringContainsString('ainda pode reservar 4', $exception->getMessage());
        }

        $this->assertSame(4, $this->reserveQuotas($raffle, 4)->quantity);
    }

    public function testTellsTheLimitBeforeTellingThatThereAreNotEnoughQuotas(): void
    {
        $raffle = $this->raffle(limit: 3, modality: RaffleModality::RandomQuotas, total: 5);
        Purchase::factory()->for($raffle)->create(['buyer_email' => 'joao@example.com', 'quantity' => 3]);

        $this->expectException(ReservationLimitReached::class);

        $this->reserveQuotas($raffle, 4);
    }

    /**
     * Create a raffle on sale with the given limit of reservations.
     */
    private function raffle(int $limit, RaffleModality $modality = RaffleModality::FixedNumbers, int $total = 10): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => $modality,
            'total_numbers' => $total,
            'max_simultaneous_reservations' => $limit,
        ]);
    }

    /**
     * Reserve fixed numbers with the action under test.
     *
     * @param array<int, int> $numbers
     */
    private function reserve(Raffle $raffle, array $numbers, string $email = 'maria@example.com', ?string $phone = null): Purchase
    {
        return app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('Maria Silva', $email, $phone, $numbers),
        );
    }

    /**
     * Reserve a quantity of random quotas with the action under test.
     */
    private function reserveQuotas(Raffle $raffle, int $quantity): Purchase
    {
        return app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('Maria Silva', 'maria@example.com', null, null, $quantity),
        );
    }
}
