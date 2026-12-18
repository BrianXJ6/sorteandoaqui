<?php

namespace Tests\Feature\Jobs\Tickets;

use App\Enums\Tickets\PurchaseStatus;
use App\Jobs\Tickets\ReleaseExpiredReservations;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\Ticket;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReleaseExpiredReservationsTest extends TestCase
{
    use RefreshDatabase;

    public function testReleasesOnlyTheReservationsThatExpired(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = Raffle::factory()->active()->create();
        $expired = $this->hold($raffle, 1, Purchase::factory()->for($raffle)->create(['expires_at' => '2027-01-15 11:00:00']));
        $held = $this->hold($raffle, 2, Purchase::factory()->for($raffle)->create(['expires_at' => '2027-01-15 13:00:00']));
        $review = $this->hold($raffle, 3, Purchase::factory()->underReview()->for($raffle)->create());
        $paid = $this->hold($raffle, 4, Purchase::factory()->paid()->for($raffle)->create());

        $this->runJob();

        $this->assertSame(PurchaseStatus::Expired, $expired->fresh()->status);
        $this->assertSame(PurchaseStatus::Reserved, $held->fresh()->status);
        $this->assertSame(PurchaseStatus::UnderReview, $review->fresh()->status);
        $this->assertSame(PurchaseStatus::Paid, $paid->fresh()->status);
        $this->assertSame([2, 3, 4], $raffle->tickets()->orderBy('number')->pluck('number')->all());
    }

    public function testReleasesTheExpiredReservationsOfEveryRaffle(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $first = Purchase::factory()->create(['expires_at' => '2027-01-15 11:00:00']);
        $second = Purchase::factory()->create(['expires_at' => '2027-01-15 11:30:00']);

        $this->runJob();

        $this->assertSame(PurchaseStatus::Expired, $first->fresh()->status);
        $this->assertSame(PurchaseStatus::Expired, $second->fresh()->status);
    }

    public function testGoesThroughMoreReservationsThanItLoadsAtATime(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $raffle = Raffle::factory()->active()->create();
        Purchase::factory()->count(250)->for($raffle)->create(['expires_at' => '2027-01-15 11:00:00']);

        $this->runJob();

        $this->assertSame(250, $raffle->purchases()->where('status', PurchaseStatus::Expired)->count());
    }

    public function testDoesNothingWhenNothingExpired(): void
    {
        $purchase = Purchase::factory()->create();

        $this->runJob();

        $this->assertSame(PurchaseStatus::Reserved, $purchase->fresh()->status);
    }

    public function testRunsEveryMinuteOnTheScheduler(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains($event->description ?? $event->command ?? '', ReleaseExpiredReservations::class));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
    }

    /**
     * Make the purchase hold a number.
     */
    private function hold(Raffle $raffle, int $number, Purchase $purchase): Purchase
    {
        Ticket::factory()->for($purchase)->create(['number' => $number]);

        return $purchase;
    }

    /**
     * Run the job under test the way the queue worker does.
     */
    private function runJob(): void
    {
        app()->call([new ReleaseExpiredReservations(), 'handle']);
    }
}
