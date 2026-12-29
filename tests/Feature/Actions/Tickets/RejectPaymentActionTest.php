<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\RejectPaymentAction;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\PaymentNotReported;
use App\Exceptions\Tickets\PurchaseAlreadyPaid;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\PaymentNotFound;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class RejectPaymentActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReleasesTheNumbersOfAPurchaseWhosePaymentWasNotFound(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create();
        $purchase = Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 2]);
        Ticket::factory()->for($purchase)->create(['number' => 3]);
        Ticket::factory()->for($purchase)->create(['number' => 4]);

        $result = $this->reject($purchase);

        $this->assertTrue($result->is($purchase));
        $this->assertSame(PurchaseStatus::Released, $purchase->fresh()->status);
        $this->assertSame(0, $raffle->tickets()->count());
        $this->assertSame(10, $raffle->availability()['available']);
    }

    public function testRecordsThatThePaymentWasNotFoundInTheAuditTrail(): void
    {
        config(['audit.console' => true]);
        Notification::fake();
        $purchase = Purchase::factory()->underReview()->for(Raffle::factory()->active()->create(['total_numbers' => 10]))->create();
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        app(RejectPaymentAction::class)->handle($purchase);

        $audit = Audit::query()->where('event', 'payment_not_found')->sole();
        $this->assertSame([$purchase->id, $organizer->id], [$audit->auditable_id, $audit->user_id]);
        $this->assertSame(['status' => 'under_review'], $audit->old_values);
        $this->assertSame(['status' => 'released'], $audit->new_values);
    }

    public function testTellsTheBuyerByEmailExactlyOnce(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->underReview()->create(['buyer_email' => 'maria@example.com', 'buyer_name' => 'Maria Silva']);

        $this->reject($purchase);
        $this->reject($purchase->fresh());

        Notification::assertSentOnDemandTimes(PaymentNotFound::class, 1);
        Notification::assertSentOnDemand(
            PaymentNotFound::class,
            fn (PaymentNotFound $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === ['maria@example.com' => 'Maria Silva']
                && $notification->purchase->is($purchase),
        );
    }

    public function testQuotasStopCountingToo(): void
    {
        Notification::fake();
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $purchase = Purchase::factory()->underReview()->for($raffle)->create(['quantity' => 6]);
        $this->assertSame(4, $raffle->availability()['available']);

        $this->reject($purchase);

        $this->assertSame(10, $raffle->availability()['available']);
    }

    public function testAsksToReleaseInsteadWhenTheBuyerNeverSaidTheyPaid(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->create();

        try {
            $this->reject($purchase);

            $this->fail('A reservation that was not reported was rejected.');
        } catch (PaymentNotReported $exception) {
            $this->assertStringContainsString('liberar', $exception->getMessage());
        }

        $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
        Notification::assertNothingSent();
    }

    public function testDoesNotUndoAPaidPurchase(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->paid()->create();
        Ticket::factory()->for($purchase)->create(['number' => 1]);

        try {
            $this->reject($purchase);

            $this->fail('A paid purchase was rejected.');
        } catch (PurchaseAlreadyPaid) {
            $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
            $this->assertSame(1, $purchase->tickets()->count());
        }

        Notification::assertNothingSent();
    }

    public function testChangesNothingAndSendsNothingWhenAlreadyReleasedOrExpired(): void
    {
        Notification::fake();

        $this->assertSame(PurchaseStatus::Released, $this->reject(Purchase::factory()->create(['status' => PurchaseStatus::Released]))->status);
        $this->assertSame(PurchaseStatus::Expired, $this->reject(Purchase::factory()->expired()->create())->status);

        Notification::assertNothingSent();
    }

    public function testSeesThatTheBuyerWasPaidInTheMeantime(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->underReview()->create();
        Purchase::query()->whereKey($purchase->id)->update(['status' => 'paid']);

        $this->expectException(PurchaseAlreadyPaid::class);

        $this->reject($purchase);
    }

    /**
     * Answer the report with "not found" using the action under test.
     */
    private function reject(Purchase $purchase): Purchase
    {
        return app(RejectPaymentAction::class)->handle($purchase);
    }
}
