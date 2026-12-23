<?php

namespace Tests\Feature\Actions\Raffles;

use App\Actions\Raffles\CancelRaffleAction;
use App\Actions\Raffles\CancelRafflesPastTheTimeCapAction;
use App\Actions\Tickets\ReleaseUnpaidReservationsAction;
use App\Enums\Raffles\RaffleStatus;
use App\Exceptions\Raffles\RaffleNotCancellable;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CancelRafflesPastTheTimeCapActionTest extends TestCase
{
    use RefreshDatabase;

    public function testCancelsTheRaffleThatReachedTheLimitAndWarnsItsBuyers(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        Purchase::factory()->paid()->for($raffle)->create();

        $cancelled = $this->cancelThoseThatPassed();

        $this->assertSame(1, $cancelled);
        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 1);
    }

    public function testDoesNotCancelBeforeTheLimit(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 12:00:01')]);

        $this->assertSame(0, $this->cancelThoseThatPassed());

        $this->assertSame(RaffleStatus::Active, $raffle->fresh()->status);
    }

    public function testCancelsExactlyAtTheLimit(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 12:00:00')]);

        $this->assertSame(1, $this->cancelThoseThatPassed());
    }

    public function testCountsTheMonthsOfTheCalendarSoAnEndOfMonthDoesNotOverflow(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-02-28 12:00:00'));
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2026-08-31 10:00:00')]);

        $this->assertSame(1, $this->cancelThoseThatPassed());
        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
    }

    public function testLeavesTheOnesThatAreNotOnSaleAlone(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $old = Carbon::parse('2026-12-01 10:00:00');
        $closed = Raffle::factory()->closed()->create(['published_at' => $old]);
        $cancelled = Raffle::factory()->cancelled()->create(['published_at' => $old, 'cancelled_at' => Carbon::parse('2027-02-01 10:00:00')]);
        $draft = Raffle::factory()->create();

        $this->assertSame(0, $this->cancelThoseThatPassed());

        $this->assertSame(RaffleStatus::Closed, $closed->fresh()->status);
        $this->assertSame('2027-02-01 10:00:00', $cancelled->fresh()->cancelled_at->toDateTimeString());
        $this->assertSame(RaffleStatus::Draft, $draft->fresh()->status);
    }

    public function testCancelsEvenWhenTheAccountWasSuspendedSinceNoRaffleHangsForever(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $raffle = Raffle::factory()->active()->for(Company::factory()->suspended())->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);

        $this->assertSame(1, $this->cancelThoseThatPassed());
        $this->assertSame(RaffleStatus::Cancelled, $raffle->fresh()->status);
    }

    public function testOneRaffleThatCannotBeCancelledDoesNotStopTheOthers(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $first = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        $second = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        $this->instance(CancelRaffleAction::class, new class (app(ReleaseUnpaidReservationsAction::class), $first->id) extends CancelRaffleAction
        {
            public function __construct(ReleaseUnpaidReservationsAction $release, private readonly int $refusedId)
            {
                parent::__construct($release);
            }

            public function handle(Raffle $raffle): Raffle
            {
                if ($raffle->id === $this->refusedId) {
                    throw new RaffleNotCancellable();
                }

                return parent::handle($raffle);
            }
        });

        $cancelled = $this->cancelThoseThatPassed();

        $this->assertSame(1, $cancelled);
        $this->assertSame(RaffleStatus::Active, $first->fresh()->status);
        $this->assertSame(RaffleStatus::Cancelled, $second->fresh()->status);
    }

    public function testRunningAgainChangesNothingAndWarnsNobodyAgain(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $raffle = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        Purchase::factory()->paid()->for($raffle)->create();
        $this->cancelThoseThatPassed();

        $this->assertSame(0, $this->cancelThoseThatPassed());

        Notification::assertSentOnDemandTimes(RaffleCancelled::class, 1);
    }

    /**
     * Cancel the raffles that passed the limit with the action under test.
     */
    private function cancelThoseThatPassed(): int
    {
        return app(CancelRafflesPastTheTimeCapAction::class)->handle();
    }
}
