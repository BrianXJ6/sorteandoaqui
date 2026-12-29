<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\RefundPurchaseAction;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PurchaseCannotBeRefunded;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\PurchaseRefunded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class RefundPurchaseActionTest extends TestCase
{
    use RefreshDatabase;

    public function testRefundsAPaidPurchaseOfARaffleOnSaleGivingTheNumbersBackAndTellingTheBuyer(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $purchase = $this->paid($raffle, [3, 4]);

        $result = $this->refund($purchase);

        $fresh = $purchase->fresh();
        $this->assertTrue($result->is($purchase));
        $this->assertSame(PurchaseStatus::Refunded, $fresh->status);
        $this->assertSame('2027-01-15 12:00:00', $fresh->refunded_at->toDateTimeString());
        $this->assertSame(0, $raffle->tickets()->count());
        $this->assertSame(0, $raffle->availability()['sold']);
        $this->assertSame(10, $raffle->availability()['available']);
        Notification::assertSentOnDemandTimes(PurchaseRefunded::class, 1);
    }

    public function testRecordsTheRefundInTheAuditTrailOnlyTheFirstTime(): void
    {
        config(['audit.console' => true]);
        Notification::fake();
        $purchase = $this->paid(Raffle::factory()->active()->create(['total_numbers' => 10]), [3]);
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        $this->refund($purchase);
        $this->refund($purchase->fresh());

        $audit = Audit::query()->where('event', 'refund_recorded')->sole();
        $this->assertSame([$purchase->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame(['status' => 'paid'], $audit->old_values);
        $this->assertSame(['status' => 'refunded', 'amount_cents' => 500], $audit->new_values);
    }

    public function testTheNumbersCanBeBoughtAgainAfterTheRefund(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $purchase = $this->paid($raffle, [3]);
        $this->refund($purchase);

        $this->paid($raffle, [3]);

        $this->assertSame(1, $raffle->tickets()->where('number', 3)->count());
    }

    public function testInACancelledRaffleItKeepsTheNumbersAsARecordOfWhoGotTheMoneyBack(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->cancelled()->create(['total_numbers' => 10]);
        $purchase = $this->paid($raffle, [3, 4]);

        $this->refund($purchase);

        $this->assertSame(PurchaseStatus::Refunded, $purchase->fresh()->status);
        $this->assertSame(2, $purchase->tickets()->count());
        Notification::assertSentOnDemandTimes(PurchaseRefunded::class, 1);
    }

    public function testRefundingTwiceChangesNothingAndTellsNobodyAgain(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = $this->paid(Raffle::factory()->active()->create(['total_numbers' => 10]), [3]);
        $this->refund($purchase);
        $this->travelTo(Carbon::parse('2027-01-16 12:00:00'));

        $this->refund($purchase);

        $this->assertSame('2027-01-15 12:00:00', $purchase->fresh()->refunded_at->toDateTimeString());
        Notification::assertSentOnDemandTimes(PurchaseRefunded::class, 1);
    }

    public function testOnlyAPaidPurchaseCanBeRefunded(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);

        foreach ([Purchase::factory()->for($raffle)->create(), Purchase::factory()->underReview()->for($raffle)->create(), Purchase::factory()->expired()->for($raffle)->create()] as $purchase) {
            $before = $purchase->status;

            $this->assertCannotBeRefunded($purchase);
            $this->assertSame($before, $purchase->fresh()->status);
        }

        Notification::assertNothingSent();
    }

    public function testNotWhileTheRaffleIsADraftNorAfterTheResult(): void
    {
        Notification::fake();
        $closed = Raffle::factory()->closed(3)->create(['total_numbers' => 10]);
        $loser = Purchase::factory()->paid()->for($closed)->create();
        $draft = Raffle::factory()->create();
        $paidInDraft = Purchase::factory()->paid()->for($draft)->create();

        $this->assertCannotBeRefunded($loser);
        $this->assertCannotBeRefunded($closed->winnerPurchase);
        $this->assertCannotBeRefunded($paidInDraft);

        $this->assertSame(PurchaseStatus::Paid, $closed->winnerPurchase->fresh()->status);
        Notification::assertNothingSent();
    }

    /**
     * Run the action under test.
     */
    private function refund(Purchase $purchase): Purchase
    {
        return app(RefundPurchaseAction::class)->handle($purchase);
    }

    /**
     * Say that the refund of the purchase must be refused.
     */
    private function assertCannotBeRefunded(Purchase $purchase): void
    {
        try {
            $this->refund($purchase);
            $this->fail('The refund should have been refused.');
        } catch (PurchaseCannotBeRefunded $exception) {
            $this->assertSame('purchase', $exception->field());
        }
    }

    /**
     * Create a paid purchase that holds the given numbers.
     *
     * @param array<int, int> $numbers
     */
    private function paid(Raffle $raffle, array $numbers): Purchase
    {
        $purchase = Purchase::factory()->paid()->for($raffle)->create(['quantity' => count($numbers), 'amount_cents' => 500 * count($numbers)]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }
}
