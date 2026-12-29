<?php

namespace App\Notifications\Raffles;

use App\Models\Raffle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RaffleWasReported extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the report was saved. It carries the reason that was chosen and nothing that the
     * visitor wrote, nor who they are, so the organizer knows to check the sales and talk to the buyers without learning who complained.
     *
     * @param \App\Models\Raffle $raffle
     * @param string $reasonLabel
     *
     * @return void
     */
    public function __construct(public Raffle $raffle, public string $reasonLabel)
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
     * Build the message: that someone reported the raffle and why, that the Support will analyze it, what the organizer can do meanwhile, and the
     * link of the sales.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $raffle = $this->raffle->loadMissing('company');

        return (new MailMessage())
            ->subject(__('reports.organizer_mail.subject', ['prize' => $raffle->prize_name]))
            ->greeting(__('reports.organizer_mail.greeting'))
            ->line(__('reports.organizer_mail.intro', ['prize' => $raffle->prize_name, 'reason' => $this->reasonLabel]))
            ->line(__('reports.organizer_mail.next'))
            ->line(__('reports.organizer_mail.advice'))
            ->action(__('reports.organizer_mail.action'), route('company.raffles.sales', [$raffle->company, $raffle]));
    }
}
