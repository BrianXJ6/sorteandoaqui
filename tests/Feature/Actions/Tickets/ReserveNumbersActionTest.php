<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NotEnoughQuotas;
use App\Exceptions\Tickets\NumberOutOfRange;
use App\Exceptions\Tickets\NumbersUnavailable;
use App\Exceptions\Tickets\RaffleNotOnSale;
use App\Exceptions\Tickets\ReservationTypeMismatch;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\RafflePackage;
use App\Models\Ticket;
use App\Notifications\Tickets\PurchaseReserved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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

    public function testReservesAQuantityOfQuotasWithoutChoosingNumbers(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->quotaRaffle(['number_price_cents' => 200, 'reservation_expiry_hours' => 2]);

        $purchase = $this->reserveQuotas($raffle, 4);

        $this->assertSame(PurchaseStatus::Reserved, $purchase->status);
        $this->assertSame(4, $purchase->quantity);
        $this->assertSame(800, $purchase->amount_cents);
        $this->assertSame('2027-01-15 14:00:00', $purchase->expires_at->toDateTimeString());
        $this->assertSame(0, $purchase->tickets()->count());
    }

    public function testAQuantityThatIsAPackageCostsWhatThePackageCosts(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 200, 'number_price_cents' => 25, 'max_simultaneous_reservations' => 200]);
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();
        RafflePackage::factory()->for($raffle)->of(100)->create();

        $this->assertSame(1_200, $this->reserveQuotas($raffle, 50)->amount_cents);
        $this->assertSame(2_500, $this->reserveQuotas($raffle, 100)->amount_cents);
    }

    public function testAnyOtherQuantityCostsTheFullPriceAndPackagesAreNotCombined(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 200, 'number_price_cents' => 25, 'max_simultaneous_reservations' => 200]);
        RafflePackage::factory()->for($raffle)->of(50, 1_200)->create();

        $this->assertSame(49 * 25, $this->reserveQuotas($raffle, 49)->amount_cents);
        $this->assertSame(51 * 25, $this->reserveQuotas($raffle, 51)->amount_cents);
        $this->assertSame(100 * 25, $this->reserveQuotas($raffle, 100)->amount_cents);
    }

    public function testThePackagesOfAnotherRaffleDoNotApply(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 200, 'number_price_cents' => 25, 'max_simultaneous_reservations' => 200]);
        RafflePackage::factory()->of(50, 100)->create();

        $this->assertSame(1_250, $this->reserveQuotas($raffle, 50)->amount_cents);
    }

    public function testCountsTheAssignedNumbersAndTheUnpaidQuantitiesAsTaken(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 10]);
        $paid = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 3]);
        foreach ([0, 1, 2] as $number) {
            Ticket::factory()->for($paid)->create(['number' => $number]);
        }
        Purchase::factory()->for($raffle)->create(['quantity' => 2]);
        Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 1]);

        $this->assertSame(4, $this->reserveQuotas($raffle, 4)->quantity);

        try {
            $this->reserveQuotas($raffle, 1);

            $this->fail('A quota beyond the total was reserved.');
        } catch (NotEnoughQuotas $exception) {
            $this->assertSame('quantity', $exception->field());
            $this->assertStringContainsString('Não há mais cotas', $exception->getMessage());
        }
    }

    public function testTellsHowManyQuotasAreLeftWhenAskedForMore(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 10]);
        Purchase::factory()->for($raffle)->create(['quantity' => 7]);

        try {
            $this->reserveQuotas($raffle, 4);

            $this->fail('More quotas than the available were reserved.');
        } catch (NotEnoughQuotas $exception) {
            $this->assertStringContainsString('Só restam 3 cotas', $exception->getMessage());
        }

        $this->assertSame(1, Purchase::query()->count());
    }

    public function testSaysInTheSingularWhenOnlyOneQuotaIsLeft(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 10]);
        Purchase::factory()->for($raffle)->create(['quantity' => 9]);

        $this->expectExceptionMessage('Só resta 1 cota disponível.');

        $this->reserveQuotas($raffle, 2);
    }

    public function testDoesNotCountExpiredReservationsOrAnotherRaffle(): void
    {
        $raffle = $this->quotaRaffle(['total_numbers' => 10]);
        Purchase::factory()->expired()->for($raffle)->create(['quantity' => 10]);
        Purchase::factory()->for($this->quotaRaffle(['total_numbers' => 10]))->create(['quantity' => 10]);

        $this->assertSame(10, $this->reserveQuotas($raffle, 10)->quantity);
    }

    public function testAsksForAQuantityOfAtLeastOne(): void
    {
        foreach ([null, 0, -3] as $quantity) {
            try {
                $this->reserveQuotas($this->quotaRaffle(), $quantity);

                $this->fail('A reservation without a valid quantity was accepted.');
            } catch (ReservationTypeMismatch $exception) {
                $this->assertStringContainsString('quantidade', $exception->getMessage());
            }
        }
    }

    public function testIgnoresChosenNumbersInARaffleOfQuotas(): void
    {
        $purchase = app(ReserveNumbersAction::class)->handle(
            $this->quotaRaffle(),
            new ReserveNumbersDto('Maria Silva', 'maria@example.com', null, [1, 2, 3], 2),
        );

        $this->assertSame(2, $purchase->quantity);
        $this->assertSame(0, $purchase->tickets()->count());
    }

    public function testSendsTheBuyerTheLinkOfThePurchaseByEmail(): void
    {
        Notification::fake();

        $purchase = $this->reserve($this->raffle(), [1], buyerEmail: '  Maria.Silva@Example.COM ');

        Notification::assertSentOnDemand(
            PurchaseReserved::class,
            fn (PurchaseReserved $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === ['maria.silva@example.com' => 'Maria Silva']
                && $notification->purchase->is($purchase),
        );
        Notification::assertSentOnDemandTimes(PurchaseReserved::class, 1);
    }

    public function testSendsTheEmailOfARaffleOfQuotasToo(): void
    {
        Notification::fake();

        $this->reserveQuotas($this->quotaRaffle(), 3);

        Notification::assertSentOnDemandTimes(PurchaseReserved::class, 1);
    }

    public function testSendsNoEmailWhenTheReservationFails(): void
    {
        Notification::fake();
        $raffle = $this->raffle();
        $this->holdNumber($raffle, 5, PurchaseStatus::Paid);
        Notification::fake();

        try {
            $this->reserve($raffle, [5]);
        } catch (NumbersUnavailable) {
            // the failure is what this test is about
        }

        Notification::assertNothingSent();
    }

    public function testQueuesTheEmailSoTheBuyerDoesNotWaitForTheMailServer(): void
    {
        Queue::fake();

        $this->reserve($this->raffle(), [1]);

        Queue::assertPushed(SendQueuedNotifications::class, 1);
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
     * Create a raffle of random quotas on sale, with 10 quotas unless told otherwise.
     *
     * @param array<string, mixed> $attributes
     */
    private function quotaRaffle(array $attributes = []): Raffle
    {
        return $this->raffle([
            'modality' => RaffleModality::RandomQuotas,
            'total_numbers' => 10,
            ...$attributes,
        ]);
    }

    /**
     * Reserve a quantity of quotas with the action under test.
     */
    private function reserveQuotas(Raffle $raffle, ?int $quantity): Purchase
    {
        return app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('Maria Silva', 'maria@example.com', null, null, $quantity),
        );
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

    public function testRefusesToReserveWhileTheAccountIsSuspendedOrBlockedAndKeepsTheNumbersFree(): void
    {
        Notification::fake();
        foreach ([Company::factory()->suspended()->create(), Company::factory()->blocked()->create()] as $company) {
            $raffle = $this->raffle(['company_id' => $company->id]);

            try {
                $this->reserve($raffle, [1]);

                $this->fail('A reservation was made in the raffle of an account that cannot operate.');
            } catch (RaffleNotOnSale) {
                // the refusal is what this test is about
            }

            $this->assertSame(0, $raffle->tickets()->count());
        }

        $this->assertSame(0, Purchase::query()->count());
        Notification::assertNothingSent();
    }

    public function testReservesAgainOnceTheAccountIsActiveAgain(): void
    {
        $company = Company::factory()->suspended()->create();
        $raffle = $this->raffle(['company_id' => $company->id]);
        Company::query()->whereKey($company->id)->update(['status' => 'active', 'status_reason' => null]);

        $purchase = $this->reserve($raffle, [1]);

        $this->assertSame(PurchaseStatus::Reserved, $purchase->status);
    }
}
