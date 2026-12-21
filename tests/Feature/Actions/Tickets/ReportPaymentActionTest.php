<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ReportPaymentAction;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseAlreadyPaid;
use App\Exceptions\Tickets\ReservationExpired;
use App\Exceptions\Tickets\ReservationReleased;
use App\Models\Purchase;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportPaymentActionTest extends TestCase
{
    use RefreshDatabase;

    public function testPutsAReservedPurchaseUnderReviewAndStopsItsExpiry(): void
    {
        $purchase = Purchase::factory()->create();

        $result = $this->report($purchase);

        $fresh = $purchase->fresh();
        $this->assertTrue($result->is($purchase));
        $this->assertSame(PurchaseStatus::UnderReview, $fresh->status);
        $this->assertNull($fresh->expires_at);
    }

    public function testKeepsTheNumbersHeldWhileTheOrganizerChecks(): void
    {
        $purchase = Purchase::factory()->create();
        Ticket::factory()->for($purchase)->create(['number' => 7]);

        $this->report($purchase);

        $this->assertSame([7], $purchase->tickets()->pluck('number')->all());
    }

    public function testStillAcceptsAReservationWhoseTimeRanOutBeforeItWasReleased(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = Purchase::factory()->create(['expires_at' => Carbon::parse('2027-01-15 11:59:00')]);

        $this->report($purchase);

        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
    }

    public function testChangesNothingWhenItIsReportedAgain(): void
    {
        $purchase = Purchase::factory()->underReview()->create();

        $result = $this->report($purchase);

        $this->assertSame(PurchaseStatus::UnderReview, $result->status);
        $this->assertNull($purchase->fresh()->expires_at);
    }

    public function testRejectsAPurchaseThatIsAlreadyPaid(): void
    {
        $purchase = Purchase::factory()->paid()->create();

        try {
            $this->report($purchase);

            $this->fail('A paid purchase was reported again.');
        } catch (PurchaseAlreadyPaid $exception) {
            $this->assertSame('purchase', $exception->field());
        }

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }

    public function testRejectsAReservationThatWasReleased(): void
    {
        $purchase = Purchase::factory()->expired()->create();

        try {
            $this->report($purchase);

            $this->fail('An expired reservation was reported as paid.');
        } catch (ReservationExpired $exception) {
            $this->assertStringContainsString('venceu', $exception->getMessage());
        }

        $this->assertSame(PurchaseStatus::Expired, $purchase->fresh()->status);
    }

    public function testSeesThatTheReservationWasReleasedByAConcurrentRequest(): void
    {
        $purchase = Purchase::factory()->create();
        Purchase::query()->whereKey($purchase->id)->update(['status' => 'expired']);

        $this->expectException(ReservationExpired::class);

        $this->report($purchase);
    }

    /**
     * Report the payment with the action under test.
     */
    private function report(Purchase $purchase): Purchase
    {
        return app(ReportPaymentAction::class)->handle($purchase);
    }

    public function testRejectsAReservationThatTheOrganizerReleased(): void
    {
        $purchase = Purchase::factory()->create(['status' => PurchaseStatus::Released]);

        try {
            $this->report($purchase);

            $this->fail('A released reservation was reported as paid.');
        } catch (ReservationReleased $exception) {
            $this->assertStringContainsString('organizador liberou', $exception->getMessage());
        }

        $this->assertSame(PurchaseStatus::Released, $purchase->fresh()->status);
    }

    public function testWritesDownWhenTheBuyerSaidTheyPaid(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = Purchase::factory()->create();

        $this->report($purchase);

        $this->assertSame('2027-01-15 12:00:00', $purchase->fresh()->reported_at->toDateTimeString());
    }

    public function testKeepsTheFirstMomentWhenTheButtonIsPressedAgain(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = Purchase::factory()->create();
        $this->report($purchase);

        $this->travelTo(Carbon::parse('2027-01-16 09:00:00'));
        $this->report($purchase->fresh());

        $this->assertSame('2027-01-15 12:00:00', $purchase->fresh()->reported_at->toDateTimeString());
    }
}
