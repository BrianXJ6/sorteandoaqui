<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\NumbersUnavailable;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Exceptions\Tickets\ReservationTypeMismatch;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReserveNumbersActionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<int, mixed>}>
     */
    public static function numbersOutsideTheRaffle(): array
    {
        return [
            'below the first number' => [[-1]],
            'right above the last number' => [[10]],
            'far above' => [[500]],
            'one valid and one invalid' => [[3, 10]],
        ];
    }

    /**
     * @return array<string, array{PurchaseStatus}>
     */
    public static function statusesThatHoldTheNumber(): array
    {
        return [
            'reserved' => [PurchaseStatus::Reserved],
            'under review' => [PurchaseStatus::UnderReview],
            'paid' => [PurchaseStatus::Paid],
        ];
    }

    public function testReservesTheChosenNumbersForTheBuyer(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle(['reservation_expiry_hours' => 3, 'number_price_cents' => 250]);

        $purchase = $this->reserve($raffle, [4, 2, 7]);

        $this->assertSame(PurchaseStatus::Reserved, $purchase->status);
        $this->assertSame(3, $purchase->quantity);
        $this->assertSame(750, $purchase->amount_cents);
        $this->assertSame('2027-01-15 15:00:00', $purchase->expires_at->toDateTimeString());
        $this->assertSame(40, strlen($purchase->token));
        $this->assertSame([2, 4, 7], $purchase->tickets()->orderBy('number')->pluck('number')->all());
        $this->assertTrue($purchase->raffle->is($raffle));
    }

    public function testKeepsTheBuyerDataInTheFormatThatTheLimitCanCompare(): void
    {
        $purchase = $this->reserve($this->raffle(), [1], buyerEmail: '  Maria.Silva@Example.COM ', buyerPhone: '(81) 99999-9999');

        $this->assertSame('maria.silva@example.com', $purchase->buyer_email);
        $this->assertSame('81999999999', $purchase->buyer_phone);
    }

    public function testKeepsNoPhoneWhenTheBuyerGaveNone(): void
    {
        $this->assertNull($this->reserve($this->raffle(), [1])->buyer_phone);
        $this->assertNull($this->reserve($this->raffle(), [1], buyerPhone: '  ')->buyer_phone);
    }

    public function testGivesAUniqueTokenToEachPurchase(): void
    {
        $raffle = $this->raffle();

        $this->assertNotSame($this->reserve($raffle, [1])->token, $this->reserve($raffle, [2])->token);
    }

    public function testCountsARepeatedNumberOnce(): void
    {
        $purchase = $this->reserve($this->raffle(), [3, 3, '3']);

        $this->assertSame(1, $purchase->quantity);
        $this->assertSame(1, $purchase->tickets()->count());
    }

    public function testAcceptsTheFirstAndTheLastNumber(): void
    {
        $purchase = $this->reserve($this->raffle(), [0, 9]);

        $this->assertSame([0, 9], $purchase->tickets()->orderBy('number')->pluck('number')->all());
    }

    #[DataProvider('numbersOutsideTheRaffle')]
    public function testRejectsANumberThatIsNotInTheRaffle(array $numbers): void
    {
        $raffle = $this->raffle();

        try {
            $this->reserve($raffle, $numbers);

            $this->fail('A number outside the raffle was reserved.');
        } catch (NumberOutOfRange $exception) {
            $this->assertSame('numbers', $exception->field());
            $this->assertStringContainsString('0 a 9', $exception->getMessage());
        }

        $this->assertSame(0, Purchase::query()->count());
    }

    #[DataProvider('statusesThatHoldTheNumber')]
    public function testRejectsANumberThatAnotherPurchaseHolds(PurchaseStatus $status): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 5, $status);

        try {
            $this->reserve($raffle, [5]);

            $this->fail('A number that is held was reserved again.');
        } catch (NumbersUnavailable $exception) {
            $this->assertSame('numbers', $exception->field());
            $this->assertStringContainsString('5', $exception->getMessage());
        }

        $this->assertSame(1, Purchase::query()->count());
    }

    public function testReservesNothingWhenOneOfTheNumbersIsTaken(): void
    {
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 5, PurchaseStatus::Reserved);

        try {
            $this->reserve($raffle, [4, 5, 6]);

            $this->fail('A purchase with a taken number was accepted.');
        } catch (NumbersUnavailable $exception) {
            $this->assertStringContainsString('5', $exception->getMessage());
        }

        $this->assertSame(1, Ticket::query()->count());
        $this->assertSame(1, Purchase::query()->count());
    }

    public function testListsEveryNumberThatIsTakenWithTheZerosOfTheRaffle(): void
    {
        $raffle = $this->raffle(['total_numbers' => 100]);
        $this->holdNumber($raffle, 5, PurchaseStatus::Reserved);
        $this->holdNumber($raffle, 12, PurchaseStatus::Paid);

        try {
            $this->reserve($raffle, [5, 12, 40]);

            $this->fail('A purchase with taken numbers was accepted.');
        } catch (NumbersUnavailable $exception) {
            $this->assertStringContainsString('05, 12', $exception->getMessage());
        }
    }

    public function testGivesTheNumberOfAnExpiredReservationToAnotherBuyer(): void
    {
        $raffle = $this->raffle();
        Purchase::factory()->expired()->for($raffle)->create();

        $purchase = $this->reserve($raffle, [5]);

        $this->assertSame([5], $purchase->tickets()->pluck('number')->all());
    }

    public function testAllowsTheSameNumberInAnotherRaffle(): void
    {
        $this->holdNumber($this->raffle(), 5, PurchaseStatus::Paid);

        $purchase = $this->reserve($this->raffle(), [5]);

        $this->assertSame(1, $purchase->quantity);
    }

    public function testRejectsARaffleThatIsNotOnSale(): void
    {
        $draft = Raffle::factory()->create();

        $this->expectException(RaffleNotOnSale::class);

        $this->reserve($draft, [1]);
    }

    public function testSeesThatTheRaffleIsNotOnSaleEvenWithAStaleCopy(): void
    {
        $raffle = $this->raffle();
        Raffle::query()->whereKey($raffle->id)->update(['status' => 'draft']);

        $this->expectException(RaffleNotOnSale::class);

        $this->reserve($raffle, [1]);
    }

    public function testAsksForTheNumbersWhenNoneWasChosen(): void
    {
        $this->expectException(ReservationTypeMismatch::class);

        $this->reserve($this->raffle(), []);
    }

    public function testRefusesToReserveNumbersInARaffleOfQuotas(): void
    {
        $raffle = $this->raffle(['modality' => RaffleModality::RandomQuotas, 'total_numbers' => 200]);

        try {
            $this->reserve($raffle, [1, 2]);

            $this->fail('Numbers were chosen in a raffle of random quotas.');
        } catch (ReservationTypeMismatch $exception) {
            $this->assertStringContainsString('quantidade', $exception->getMessage());
        }
    }

    /**
     * Create a raffle on sale with 10 fixed numbers, from 0 to 9.
     *
     * @param array<string, mixed> $attributes
     */
    private function raffle(array $attributes = []): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => RaffleModality::FixedNumbers,
            'total_numbers' => 10,
            'max_simultaneous_reservations' => 10,
            ...$attributes,
        ]);
    }

    /**
     * Make a purchase with the given status hold one number of the raffle.
     */
    private function holdNumber(Raffle $raffle, int $number, PurchaseStatus $status): void
    {
        $purchase = Purchase::factory()->for($raffle)->create(['status' => $status]);
        Ticket::factory()->for($purchase)->create(['number' => $number]);
    }

    /**
     * Reserve numbers with the action under test.
     *
     * @param array<int, mixed> $numbers
     */
    private function reserve(
        Raffle $raffle,
        array $numbers,
        string $buyerEmail = 'maria@example.com',
        ?string $buyerPhone = null,
    ): Purchase {
        return app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('Maria Silva', $buyerEmail, $buyerPhone, $numbers),
        );
    }
}
