<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\MarkPurchaseAsPaidAction;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Exceptions\Tickets\NotEnoughQuotas;
use App\Exceptions\Tickets\ReservationExpired;
use App\Exceptions\Tickets\ReservationReleased;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\Tickets\PaymentConfirmed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use OwenIt\Auditing\Models\Audit;
use Tests\TestCase;

class MarkPurchaseAsPaidActionTest extends TestCase
{
    use RefreshDatabase;

    public function testMarksAReservedPurchaseOfFixedNumbersAsPaidKeepingItsNumbers(): void
    {
        $raffle = $this->raffle(RaffleModality::FixedNumbers);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 2]);
        Ticket::factory()->for($purchase)->create(['number' => 3]);
        Ticket::factory()->for($purchase)->create(['number' => 8]);

        $result = $this->pay($purchase);

        $fresh = $purchase->fresh();
        $this->assertTrue($result->is($purchase));
        $this->assertSame(PurchaseStatus::Paid, $fresh->status);
        $this->assertNull($fresh->expires_at);
        $this->assertSame([3, 8], $fresh->tickets()->orderBy('number')->pluck('number')->all());
    }

    public function testRecordsWhoConfirmedThePaymentInTheAuditTrail(): void
    {
        config(['audit.console' => true]);
        $raffle = Raffle::factory()->active()->create(['total_numbers' => 10]);
        $purchase = Purchase::factory()->underReview()->for($raffle)->create(['amount_cents' => 1_500]);
        $organizer = User::factory()->create();
        $this->actingAs($organizer);

        app(MarkPurchaseAsPaidAction::class)->handle($purchase);

        $audit = Audit::query()->where('event', 'payment_confirmed')->sole();
        $this->assertSame($purchase->id, $audit->auditable_id);
        $this->assertSame($organizer->id, $audit->user_id);
        $this->assertSame(['status' => 'under_review'], $audit->old_values);
        $this->assertSame(['status' => 'paid', 'amount_cents' => 1_500], $audit->new_values);
    }

    public function testConfirmingAPurchaseThatIsAlreadyPaidRecordsNothingNew(): void
    {
        config(['audit.console' => true]);
        $purchase = Purchase::factory()->paid()->create();

        app(MarkPurchaseAsPaidAction::class)->handle($purchase);

        $this->assertSame(0, Audit::query()->count());
    }

    public function testMarksAPurchaseUnderReviewAsPaid(): void
    {
        $purchase = Purchase::factory()->underReview()->for($this->raffle(RaffleModality::FixedNumbers))->create();

        $this->pay($purchase);

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }

    public function testAcceptsAReservationWhoseTimeRanOutBeforeItWasReleased(): void
    {
        $purchase = Purchase::factory()->for($this->raffle(RaffleModality::FixedNumbers))->create([
            'expires_at' => now()->subMinute(),
        ]);

        $this->pay($purchase);

        $this->assertSame(PurchaseStatus::Paid, $purchase->fresh()->status);
    }

    public function testChangesNothingWhenThePurchaseIsAlreadyPaid(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 3]);
        $this->pay($purchase);
        $numbers = $purchase->tickets()->orderBy('number')->pluck('number')->all();

        $this->pay($purchase->fresh());

        $this->assertSame($numbers, $purchase->tickets()->orderBy('number')->pluck('number')->all());
    }

    public function testRejectsAReservationThatWasReleased(): void
    {
        $purchase = Purchase::factory()->expired()->for($this->raffle(RaffleModality::RandomQuotas))->create(['quantity' => 2]);

        try {
            $this->pay($purchase);

            $this->fail('A released reservation was paid.');
        } catch (ReservationExpired) {
            $this->assertSame(PurchaseStatus::Expired, $purchase->fresh()->status);
            $this->assertSame(0, $purchase->tickets()->count());
        }
    }

    public function testRejectsAReservationThatTheOrganizerReleased(): void
    {
        $purchase = Purchase::factory()->for($this->raffle(RaffleModality::RandomQuotas))->create(['status' => PurchaseStatus::Released, 'quantity' => 2]);

        try {
            $this->pay($purchase);

            $this->fail('A released reservation was paid.');
        } catch (ReservationReleased) {
            $this->assertSame(PurchaseStatus::Released, $purchase->fresh()->status);
            $this->assertSame(0, $purchase->tickets()->count());
        }
    }

    public function testGivesTheQuotasDistinctNumbersInsideTheRaffle(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 100);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 30]);

        $this->pay($purchase);

        $numbers = $purchase->tickets()->pluck('number');
        $this->assertCount(30, $numbers);
        $this->assertCount(30, $numbers->unique());
        $this->assertTrue($numbers->every(fn (int $number): bool => $number >= 0 && $number <= 99));
        $this->assertSame([$raffle->id], $purchase->tickets()->pluck('raffle_id')->unique()->all());
    }

    public function testChoosesOnlyAmongTheNumbersThatNoOneHolds(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 10);
        $other = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 6]);
        foreach ([0, 1, 2, 3, 4, 5] as $number) {
            Ticket::factory()->for($other)->create(['number' => $number]);
        }
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 4]);

        $this->pay($purchase);

        $this->assertSame([6, 7, 8, 9], $purchase->tickets()->orderBy('number')->pluck('number')->all());
    }

    public function testNeverGivesTheSameNumberToTwoPurchases(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 10);
        $first = Purchase::factory()->for($raffle)->create(['quantity' => 5]);
        $second = Purchase::factory()->for($raffle)->create(['quantity' => 5]);

        $this->pay($first);
        $this->pay($second);

        $this->assertSame(range(0, 9), $raffle->tickets()->orderBy('number')->pluck('number')->all());
    }

    public function testRefusesWhenThereAreFewerFreeNumbersThanQuotasAndChangesNothing(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 10);
        $other = Purchase::factory()->paid()->for($raffle)->create(['quantity' => 8]);
        foreach (range(0, 7) as $number) {
            Ticket::factory()->for($other)->create(['number' => $number]);
        }
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 3]);

        try {
            $this->pay($purchase);

            $this->fail('Quotas were paid without free numbers to give them.');
        } catch (NotEnoughQuotas) {
            $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
            $this->assertSame(0, $purchase->tickets()->count());
        }
    }

    public function testGivesNumbersToAllTheQuotasOfALargeRaffle(): void
    {
        $raffle = $this->raffle(RaffleModality::RandomQuotas, total: 5_000);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 5_000]);

        $this->pay($purchase);

        $this->assertSame(5_000, $purchase->tickets()->count());
        $this->assertSame(5_000, $purchase->tickets()->distinct()->count('number'));
    }

    public function testSeesThatTheReservationWasReleasedByAConcurrentRequest(): void
    {
        $purchase = Purchase::factory()->for($this->raffle(RaffleModality::FixedNumbers))->create();
        Purchase::query()->whereKey($purchase->id)->update(['status' => 'expired']);

        $this->expectException(ReservationExpired::class);

        $this->pay($purchase);
    }

    public function testConfirmsThePaymentToTheBuyerByEmailOnlyOnce(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->for($this->raffle(RaffleModality::RandomQuotas))->create([
            'quantity' => 2,
            'buyer_email' => 'maria@example.com',
            'buyer_name' => 'Maria Silva',
        ]);

        $this->pay($purchase);
        $this->pay($purchase->fresh());

        Notification::assertSentOnDemandTimes(PaymentConfirmed::class, 1);
        Notification::assertSentOnDemand(
            PaymentConfirmed::class,
            fn (PaymentConfirmed $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === ['maria@example.com' => 'Maria Silva']
                && $notification->purchase->is($purchase),
        );
    }

    public function testSendsNoEmailWhenTheReservationWasReleased(): void
    {
        Notification::fake();
        $purchase = Purchase::factory()->expired()->for($this->raffle(RaffleModality::FixedNumbers))->create();

        try {
            $this->pay($purchase);
        } catch (ReservationExpired) {
            // the refusal is what this test is about
        }

        Notification::assertNothingSent();
    }

    /**
     * Create a raffle on sale of the given modality.
     */
    private function raffle(RaffleModality $modality, int $total = 10): Raffle
    {
        return Raffle::factory()->active()->create([
            'modality' => $modality,
            'total_numbers' => $total,
            'max_simultaneous_reservations' => $total,
        ]);
    }

    /**
     * Confirm the payment with the action under test.
     */
    private function pay(Purchase $purchase): Purchase
    {
        return app(MarkPurchaseAsPaidAction::class)->handle($purchase);
    }
}
