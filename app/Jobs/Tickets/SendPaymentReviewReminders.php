<?php

namespace App\Jobs\Tickets;

use App\Actions\Tickets\SendPaymentReviewRemindersAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPaymentReviewReminders implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Remind the organizers of the payments that wait to be checked. It runs every hour, and the action decides
     * which companies are due, so running it more often than needed sends nothing extra.
     *
     * @param \App\Actions\Tickets\SendPaymentReviewRemindersAction $sendReminders
     *
     * @return void
     */
    public function handle(SendPaymentReviewRemindersAction $sendReminders): void
    {
        $sendReminders->handle();
    }
}
