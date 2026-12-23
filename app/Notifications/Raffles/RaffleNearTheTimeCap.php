<?php

namespace App\Notifications\Raffles;

use App\Models\Raffle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class RaffleNearTheTimeCap extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the warning was recorded.
     *
     * @param \App\Models\Raffle $raffle the raffle that is about to reach the time limit
     *
     * @return void
     */
    public function __construct(public Raffle $raffle)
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
     * Build the warning: how many days are left, what happens at the limit and what the organizer can do before it, with the link to the sales
     * of the raffle.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $raffle = $this->raffle->loadMissing('company');
        $capAt = $raffle->timeCapAt() ?? Carbon::now();
        $days = max(1, (int) ceil(Carbon::now()->diffInDays($capAt, false)));

        return (new MailMessage())
            ->subject(__('raffles.mail.time_cap.subject', ['prize' => $raffle->prize_name, 'days' => $days]))
            ->greeting(__('raffles.mail.time_cap.greeting'))
            ->line(__('raffles.mail.time_cap.limit', ['prize' => $raffle->prize_name, 'date' => $capAt->format('d/m/Y')]))
            ->line(__('raffles.mail.time_cap.consequence'))
            ->line(__('raffles.mail.time_cap.act'))
            ->action(__('raffles.mail.time_cap.action'), route('company.raffles.sales', [$raffle->company, $raffle]));
    }
}
