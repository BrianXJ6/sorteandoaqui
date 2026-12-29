<?php

namespace App\Notifications\Raffles;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ExtraPrizesWon extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the raffle was closed.
     *
     * @param \App\Models\Purchase $purchase a purchase of the winner, which gives the name and the link
     * @param array<int, string> $prizes the names of the extra prizes that the person won
     *
     * @return void
     */
    public function __construct(public Purchase $purchase, public array $prizes)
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
     * Build the message: which extra prizes the person won, who to talk to about the delivery, and the link of the purchase.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $raffle = $this->purchase->loadMissing('raffle.company')->raffle;

        $mail = (new MailMessage())
            ->subject(trans_choice('raffles.mail.extra_prizes.subject', count($this->prizes), ['prize' => $raffle->prize_name]))
            ->greeting(__('raffles.mail.extra_prizes.greeting', ['name' => Str::squish($this->purchase->buyer_name)]))
            ->line(trans_choice('raffles.mail.extra_prizes.intro', count($this->prizes), ['prize' => $raffle->prize_name]));

        foreach ($this->prizes as $name) {
            $mail->line('- '.$name);
        }

        return $mail
            ->line(__('raffles.mail.extra_prizes.organizer', ['organizer' => $raffle->company->name]))
            ->action(__('raffles.mail.extra_prizes.action'), route('purchases.show', $this->purchase->token));
    }
}
