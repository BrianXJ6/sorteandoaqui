<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReleaseUnpaidReservationsAction;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ReleaseUnpaidReservationsActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReleasesTheReservationsThatWereNotPaidAndFreesTheirNumbers(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $reserved = $this->hold($raffle, 2, PurchaseStatus::Reserved);

        $this->release($raffle);

        $this->assertSame(PurchaseStatus::Released, $reserved->fresh()->status);
        $this->assertNull($reserved->fresh()->expires_at);
        $this->assertSame(0, $reserved->tickets()->count());
    }

    public function testLeavesThePaidAndTheOnesUnderReviewAndTheOnesThatAlreadyEndedAsTheyAre(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $paid = $this->hold($raffle, 1, PurchaseStatus::Paid);
        $review = $this->hold($raffle, 2, PurchaseStatus::UnderReview);
        $expired = Purchase::factory()->expired()->for($raffle)->create();

        $this->release($raffle);

        $this->assertSame(PurchaseStatus::Paid, $paid->fresh()->status);
        $this->assertSame(1, $paid->tickets()->count());
        $this->assertSame(PurchaseStatus::UnderReview, $review->fresh()->status);
        $this->assertSame(1, $review->tickets()->count());
        $this->assertSame(PurchaseStatus::Expired, $expired->fresh()->status);
    }

    public function testGivesBackWhatWasReleasedAsItWasBeforeSoTheCallerCanWarnTheBuyers(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $reserved = $this->hold($raffle, 2, PurchaseStatus::Reserved);
        $this->hold($raffle, 3, PurchaseStatus::Paid);

        $released = $this->release($raffle);

        $this->assertCount(1, $released);
        $this->assertTrue($released->first()->is($reserved));
        $this->assertSame(PurchaseStatus::Reserved, $released->first()->status);
    }

    public function testOnlyTouchesTheRaffleItWasAskedAbout(): void
    {
        $raffle = Raffle::factory()->active()->create();
        $other = $this->hold(Raffle::factory()->active()->create(), 4, PurchaseStatus::Reserved);

        $this->release($raffle);

        $this->assertSame(PurchaseStatus::Reserved, $other->fresh()->status);
        $this->assertSame(1, $other->tickets()->count());
    }

    public function testWarnsNobody(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $this->hold($raffle, 2, PurchaseStatus::Reserved);

        $this->release($raffle);

        Notification::assertNothingSent();
    }

    public function testDoesNothingWhenThereIsNothingToRelease(): void
    {
        $this->assertCount(0, $this->release(Raffle::factory()->active()->create()));
    }

    /**
     * Make a purchase with the given status hold a number of the raffle.
     */
    private function hold(Raffle $raffle, int $number, PurchaseStatus $status): Purchase
    {
        $purchase = Purchase::factory()->for($raffle)->create(['status' => $status, 'quantity' => 1]);
        Ticket::factory()->for($purchase)->create(['number' => $number]);

        return $purchase;
    }

    /**
     * Release the reservations with the action under test.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Purchase>
     */
    private function release(Raffle $raffle)
    {
        return app(ReleaseUnpaidReservationsAction::class)->handle($raffle);
    }
}
