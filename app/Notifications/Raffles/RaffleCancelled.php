<?php

namespace App\Notifications\Raffles;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class RaffleCancelled extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification. It leaves only after the cancellation was saved, and in the queue, since a raffle can have many buyers.
     *
     * @param \App\Models\Purchase $purchase the purchase of the buyer who is being told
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
     * Build the e-mail that tells the buyer that the organizer cancelled the raffle and that, if they paid, the money comes back from the
     * organizer and not from the platform, with the link to their purchase.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $purchase = $this->purchase->loadMissing('raffle.company');
        $raffle = $purchase->raffle;

        return (new MailMessage())
            ->subject(__('raffles.mail.cancelled.subject', ['prize' => $raffle->prize_name]))
            ->greeting(__('raffles.mail.cancelled.greeting', ['name' => Str::squish($purchase->buyer_name)]))
            ->line(__('raffles.mail.cancelled.cancelled', ['organizer' => $raffle->company->name, 'prize' => $raffle->prize_name]))
            ->line(__('raffles.mail.cancelled.refund', ['organizer' => $raffle->company->name]))
            ->action(__('raffles.mail.cancelled.action'), route('purchases.show', $purchase->token));
    }
}
