<?php

namespace App\Notifications\Tickets;

use App\Models\Purchase;
use App\Models\Raffle;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class PurchaseRefunded extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the refund was recorded.
     *
     * @param \App\Models\Purchase $purchase the purchase whose money the organizer gave back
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
     * Build the message: that the organizer recorded the refund, how much it was, and that the buyer should talk to the organizer when the
     * money did not arrive, since the platform does not move it.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $raffle = $this->purchase->loadMissing('raffle.company')->raffle;

        return (new MailMessage())
            ->subject(__('tickets.mail.refunded.subject', ['prize' => $raffle->prize_name]))
            ->greeting(__('tickets.mail.refunded.greeting', ['name' => Str::squish($this->purchase->buyer_name)]))
            ->line(__('tickets.mail.refunded.recorded', [
                'organizer' => $raffle->company->name,
                'amount' => Raffle::formatReais($this->purchase->amount_cents),
                'prize' => $raffle->prize_name,
            ]))
            ->line(__('tickets.mail.refunded.not_received'))
            ->action(__('tickets.mail.refunded.action'), route('purchases.show', $this->purchase->token));
    }
}
