<?php

namespace App\Notifications\Tickets;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class PaymentConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification. It leaves only after the payment was saved as confirmed, and in the queue.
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
     * Build the e-mail that confirms the payment with the numbers of the buyer, which in a raffle of quotas
     * are only known now, and the link to see them again.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $purchase = $this->purchase->loadMissing('raffle');
        $numbers = $purchase->tickets()->orderBy('number')->pluck('number')
            ->map(fn (int $number): string => $purchase->raffle->formatNumber($number))
            ->implode(', ');

        return (new MailMessage())
            ->subject(__('tickets.mail.paid.subject', ['prize' => $purchase->raffle->prize_name]))
            ->greeting(__('tickets.mail.greeting', ['name' => Str::squish($purchase->buyer_name)]))
            ->line(__('tickets.mail.paid.confirmed', ['prize' => $purchase->raffle->prize_name]))
            ->line(trans_choice('tickets.mail.paid.numbers', $purchase->quantity, ['numbers' => $numbers]))
            ->action(__('tickets.mail.paid.action'), route('purchases.show', $purchase->token))
            ->line(__('tickets.mail.paid.luck'));
    }
}
