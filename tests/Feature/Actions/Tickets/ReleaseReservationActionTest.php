<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReleaseReservationAction;
use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseCannotBeReleased;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class ReleaseReservationActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReleasesAReservationBeforeItsTimeRunsOut(): void
    {
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [3, 4]);

        $result = $this->release($purchase);

        $fresh = $purchase->fresh();
        $this->assertTrue($result->is($purchase));
        $this->assertSame(PurchaseStatus::Released, $fresh->status);
        $this->assertNull($fresh->expires_at);
        $this->assertSame(0, $raffle->tickets()->count());
    }

    public function testRecordsTheReleaseInTheAuditTrailButNotWhenNothingHappened(): void
    {
        config(['audit.console' => true]);
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [3]);
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        $this->release($purchase);
        $this->release($purchase->fresh());

        $audit = Audit::query()->where('event', 'reservation_released')->sole();
        $this->assertSame([$purchase->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame(['status' => 'released'], $audit->new_values);
    }

    public function testLetsAnotherBuyerTakeTheNumbersThatWereReleased(): void
    {
        $raffle = $this->raffle();
        $this->release($this->reservation($raffle, [3]));

        $purchase = app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('João', 'joao@example.com', null, [3]),
        );

        $this->assertSame([3], $purchase->tickets()->pluck('number')->all());
    }

    public function testStopsCountingTheQuantityOfAReleasedQuotaReservation(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 10]);

        $this->release($purchase);

        $this->assertSame(10, $raffle->availability()['available']);
    }

    public function testRefusesToReleaseAPurchaseThatTheBuyerSaidWasPaid(): void
    {
        $purchase = Purchase::factory()->underReview()->for($this->raffle())->create();

        try {
            $this->release($purchase);

            $this->fail('A purchase under review was released.');
        } catch (PurchaseCannotBeReleased $exception) {
            $this->assertSame('purchase', $exception->field());
        }

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testRefusesToReleaseAPaidPurchaseAndKeepsItsNumbers(): void
    {
        $raffle = $this->raffle();
        $purchase = Purchase::factory()->paid()->for($raffle)->create();
        Ticket::factory()->for($purchase)->create(['number' => 5]);

        try {
            $this->release($purchase);

            $this->fail('A paid purchase was released.');
        } catch (PurchaseCannotBeReleased) {
            $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
            $this->assertSame(1, $raffle->tickets()->count());
        }
    }

    public function testChangesNothingWhenThePurchaseIsAlreadyReleasedOrExpired(): void
    {
        $raffle = $this->raffle();

        $released = $this->release(Purchase::factory()->for($raffle)->create(['status' => PurchaseStatus::Released]));
        $expired = $this->release(Purchase::factory()->expired()->for($raffle)->create());

        $this->assertSame(PurchaseStatus::Released, $released->status);
        $this->assertSame(PurchaseStatus::Expired, $expired->status);
    }

    public function testKeepsTheNumbersOfABuyerWhoReportedThePaymentInTheMeantime(): void
    {
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [5]);
        Purchase::query()->whereKey($purchase->id)->update(['status' => 'under_review', 'expires_at' => null]);

        $this->expectException(PurchaseCannotBeReleased::class);

        try {
            $this->release($purchase);
        } finally {
            $this->assertSame(1, $raffle->tickets()->count());
        }
    }

    /**
     * Create a raffle on sale of the given modality with 10 numbers.
     */
    private function raffle(RaffleModality $modality = RaffleModality::FixedNumbers): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => $modality,
            'total_numbers' => 10,
            'max_simultaneous_reservations' => 10,
        ]);
    }

    /**
     * Create a reservation that holds the given numbers.
     *
     * @param array<int, int> $numbers
     */
    private function reservation(Raffle $raffle, array $numbers): Purchase
    {
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => count($numbers)]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }

    /**
     * Release the reservation with the action under test.
     */
    private function release(Purchase $purchase): Purchase
    {
        return app(ReleaseReservationAction::class)->handle($purchase);
    }
}
