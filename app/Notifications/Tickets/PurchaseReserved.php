<?php

namespace App\Notifications\Tickets;

use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class PurchaseReserved extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification. It leaves only after the reservation was saved, so the buyer never gets a
     * link to something that does not exist, and in the queue, so the buyer does not wait for the mail server.
     *
     * @param \App\Models\Purchase $purchase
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
     * Build the e-mail with the secret link where the buyer sees the reservation and pays. It says when the
     * reservation expires, because the numbers go back to the others after that. The e-mail is queued, so by the time
     * it is built the buyer may already have said that they paid, or the organizer may have answered, and then the
     * purchase has no deadline anymore: the e-mail is still sent, since it carries the link to the purchase, only
     * without the line about the deadline.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $purchase = $this->purchase->loadMissing('raffle');

        return (new MailMessage())
            ->subject(__('tickets.mail.reserved.subject', ['prize' => $purchase->raffle->prize_name]))
            ->greeting(__('tickets.mail.greeting', ['name' => Str::squish($purchase->buyer_name)]))
            ->line(trans_choice('tickets.mail.reserved.summary', $purchase->quantity, [
                'quantity' => $purchase->quantity,
                'prize' => $purchase->raffle->prize_name,
                'amount' => Raffle::formatReais($purchase->amount_cents),
            ]))
            ->when($purchase->expires_at !== null, fn (MailMessage $mail): MailMessage => $mail
                ->line(__('tickets.mail.reserved.deadline', ['deadline' => $purchase->expires_at->format('d/m/Y H:i')])))
            ->action(__('tickets.mail.reserved.action'), route('purchases.show', $purchase->token))
            ->line(__('tickets.mail.reserved.keep'));
    }
}
