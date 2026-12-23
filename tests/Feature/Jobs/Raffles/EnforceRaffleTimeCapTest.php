<?php

namespace Tests\Feature\Jobs\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Jobs\Raffles\EnforceRaffleTimeCap;
use App\Models\CompanyMember;
use App\Models\Raffle;
use App\Notifications\Raffles\RaffleNearTheTimeCap;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EnforceRaffleTimeCapTest extends TestCase
{
    use RefreshDatabase;

    public function testWarnsTheOnesNearTheLimitAndCancelsTheOnesThatPassedItInTheSameRun(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-07-01 12:00:00'));
        $near = CompanyMember::factory()->owner()->create();
        $nearRaffle = Raffle::factory()->active()->for($near->company)->create(['published_at' => Carbon::parse('2027-01-15 10:00:00')]);
        $late = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-01-01 10:00:00')]);
        $fresh = Raffle::factory()->active()->create(['published_at' => Carbon::parse('2027-06-01 10:00:00')]);

        app()->call([new EnforceRaffleTimeCap(), 'handle']);

        Notification::assertSentTo($near->user, RaffleNearTheTimeCap::class);
        $this->assertSame(RaffleStatus::Active, $nearRaffle->fresh()->status);
        $this->assertSame(RaffleStatus::Cancelled, $late->fresh()->status);
        $this->assertSame(RaffleStatus::Active, $fresh->fresh()->status);
    }

    public function testRunsOnceADayAtThreeInTheMorningOnTheScheduler(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains($event->description ?? $event->command ?? '', EnforceRaffleTimeCap::class));

        $this->assertCount(1, $events);
        $this->assertSame('0 3 * * *', $events->first()->expression);
    }
}
