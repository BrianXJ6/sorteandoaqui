<?php

namespace Tests\Feature\Jobs\Tickets;

use App\Jobs\Tickets\SendPaymentReviewReminders;
use App\Models\CompanyMember;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Notifications\Tickets\PaymentsAwaitingReview;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendPaymentReviewRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function testSendsTheRemindersWhenItRuns(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
        $member = CompanyMember::factory()->owner()->create();
        $raffle = Raffle::factory()->active()->for($member->company)->create();
        Purchase::factory()->underReview()->for($raffle)->create(['reported_at' => Carbon::parse('2027-01-13 10:00:00')]);

        app()->call([new SendPaymentReviewReminders(), 'handle']);

        Notification::assertSentTo($member->user, PaymentsAwaitingReview::class);
    }

    public function testRunsEveryHourOnTheScheduler(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains($event->description ?? $event->command ?? '', SendPaymentReviewReminders::class));

        $this->assertCount(1, $events);
        $this->assertSame('0 * * * *', $events->first()->expression);
    }
}
