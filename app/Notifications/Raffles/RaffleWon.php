<?php

namespace App\Notifications\Raffles;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class RaffleWon extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification. It leaves only after the result was saved, and in the queue.
     *
     * @param \App\Models\Purchase $purchase the purchase that holds the number that was drawn
     *
     * @return void
     */
    public function __construct(public Purchase $purchase)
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
     * Build the e-mail that tells the buyer that the number they hold was drawn, who the organizer is, so they can
     * arrange the prize, and the link to the purchase.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $raffle = $this->purchase->loadMissing('raffle.company')->raffle;

        return (new MailMessage())
            ->subject(__('raffles.mail.won.subject', ['prize' => $raffle->prize_name]))
            ->greeting(__('raffles.mail.won.greeting', ['name' => Str::squish($this->purchase->buyer_name)]))
            ->line(__('raffles.mail.won.drawn', [
                'number' => $raffle->formatNumber((int) $raffle->winning_number),
                'prize' => $raffle->prize_name,
            ]))
            ->line(__('raffles.mail.won.organizer', ['organizer' => $raffle->company->name]))
            ->action(__('raffles.mail.won.action'), route('purchases.show', $this->purchase->token));
    }
}
