<?php

namespace Tests\Feature\Jobs\Payments;

use App\Actions\Payments\ReconcileActivationChargesAction;
use App\Jobs\Payments\ReconcileActivationCharges;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

class ReconcileActivationChargesTest extends TestCase
{
    public function testRunsTheReconciliation(): void
    {
        $action = $this->mock(ReconcileActivationChargesAction::class);
        $action->shouldReceive('handle')->once()->andReturn(0);

        app()->call([new ReconcileActivationCharges(), 'handle']);
    }

    public function testIsQueuedAndUnique(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new ReconcileActivationCharges());
        $this->assertInstanceOf(ShouldBeUnique::class, new ReconcileActivationCharges());
    }

    public function testRunsEveryMinuteOnTheScheduler(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains($event->description ?? $event->command ?? '', ReconcileActivationCharges::class));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
    }
}
