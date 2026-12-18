<?php

namespace Tests\Feature\Actions\Tickets;

use App\Actions\Tickets\ExpireReservationAction;
use App\Actions\Tickets\ReserveNumbersAction;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Enums\Tickets\PurchaseStatus;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExpireReservationActionTest extends TestCase
{
    use RefreshDatabase;

    public function testReleasesTheNumbersOfAReservationWhoseTimeRanOut(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [3, 4], expiresAt: '2027-01-15 11:00:00');

        $released = $this->expire($purchase);

        $this->assertTrue($released);
        $this->assertSame(PurchaseStatus::Expired, $purchase->fresh()->status);
        $this->assertSame(0, $raffle->tickets()->count());
    }

    public function testLetsAnotherBuyerReserveTheNumbersThatWereReleased(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();
        $this->expire($this->reservation($raffle, [3], expiresAt: '2027-01-15 11:00:00'));

        $purchase = app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('João', 'joao@example.com', null, [3]),
        );

        $this->assertSame([3], $purchase->tickets()->pluck('number')->all());
    }

    public function testStopsCountingTheQuantityOfAReleasedQuotaReservation(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle(RaffleModality::RandomQuotas);
        $purchase = Purchase::factory()->for($raffle)->create(['quantity' => 10, 'expires_at' => '2027-01-15 11:00:00']);

        $this->expire($purchase);

        $reserved = app(ReserveNumbersAction::class)->handle(
            $raffle,
            new ReserveNumbersDto('João', 'joao@example.com', null, null, 10),
        );
        $this->assertSame(10, $reserved->quantity);
    }

    public function testReleasesAtTheExactMomentItExpires(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $purchase = $this->reservation($this->raffle(), [1], expiresAt: '2027-01-15 12:00:00');

        $this->assertTrue($this->expire($purchase));
    }

    public function testKeepsAReservationThatIsStillHeld(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [1], expiresAt: '2027-01-15 12:00:01');

        $released = $this->expire($purchase);

        $this->assertFalse($released);
        $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
        $this->assertSame(1, $raffle->tickets()->count());
    }

    public function testNeverReleasesAPurchaseUnderReviewOrPaid(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();

        foreach (['underReview' => 1, 'paid' => 2] as $state => $number) {
            $purchase = Purchase::factory()->{$state}()->for($raffle)->create(['expires_at' => '2027-01-15 11:00:00']);
            Ticket::factory()->for($purchase)->create(['number' => $number]);

            $this->assertFalse($this->expire($purchase));
        }

        $this->assertSame(2, $raffle->tickets()->count());
    }

    public function testKeepsTheNumbersOfABuyerWhoReportedThePaymentInTheMeantime(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();
        $purchase = $this->reservation($raffle, [5], expiresAt: '2027-01-15 11:00:00');
        Purchase::query()->whereKey($purchase->id)->update(['status' => 'under_review', 'expires_at' => null]);

        $released = $this->expire($purchase);

        $this->assertFalse($released);
        $this->assertSame(PurchaseStatus::UnderReview, $purchase->fresh()->status);
        $this->assertSame(1, $raffle->tickets()->count());
    }

    public function testDoesNotTouchTheOtherReservations(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = $this->raffle();
        $other = $this->reservation($raffle, [8], expiresAt: '2027-01-15 13:00:00');

        $this->expire($this->reservation($raffle, [1], expiresAt: '2027-01-15 11:00:00'));

        $this->assertSame(PurchaseStatus::Reserved, $other->fresh()->status);
        $this->assertSame([8], $raffle->tickets()->pluck('number')->all());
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
     * Create a reservation that holds the given numbers and expires at the given moment.
     *
     * @param array<int, int> $numbers
     */
    private function reservation(Raffle $raffle, array $numbers, string $expiresAt): Purchase
    {
        $purchase = Purchase::factory()->for($raffle)->create([
            'quantity' => count($numbers),
            'expires_at' => Carbon::parse($expiresAt),
        ]);

        foreach ($numbers as $number) {
            Ticket::factory()->for($purchase)->create(['number' => $number]);
        }

        return $purchase;
    }

    /**
     * Release the reservation with the action under test.
     */
    private function expire(Purchase $purchase): bool
    {
        return app(ExpireReservationAction::class)->handle($purchase);
    }
}
