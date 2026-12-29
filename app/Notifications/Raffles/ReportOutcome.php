<?php

namespace App\Notifications\Raffles;

use App\Enums\Raffles\ReportStatus;
use App\Models\Raffle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReportOutcome extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the analysis was saved. It says only whether the report was filed away or sent on to the
     * administration, never the note of the Support, which is internal.
     *
     * @param \App\Models\Raffle $raffle
     * @param \App\Enums\Raffles\ReportStatus $outcome Dismissed or Escalated
     *
     * @return void
     */
    public function __construct(public Raffle $raffle, public ReportStatus $outcome)
    {
        $this->afterCommit();
    }

    /**
     * Get the channels of the notification.
     *
     * @param mixed $notifiable
     *
     * @return array<int, string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build the message: that the report was analyzed and what happened to it in general terms, and that nothing more is said about it.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('reports.reporter_mail.subject'))
            ->greeting(__('reports.reporter_mail.greeting'))
            ->line(__('reports.reporter_mail.intro', ['prize' => $this->raffle->prize_name]))
            ->line(__('reports.reporter_mail.'.$this->outcome->value))
            ->line(__('reports.reporter_mail.privacy'))
            ->line(__('reports.reporter_mail.not_you'));
    }
}
