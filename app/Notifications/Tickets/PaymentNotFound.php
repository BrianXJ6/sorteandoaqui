<?php

namespace App\Notifications\Tickets;

use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class PaymentNotFound extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification. It leaves only after the release was saved, and in the queue.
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
     * Build the e-mail that tells the buyer that the organizer did not find the payment and that the numbers
     * were released, says what to do if they did pay, and links to the public page of the raffle.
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
            ->subject(__('tickets.mail.not_found.subject', ['prize' => $raffle->prize_name]))
            ->greeting(__('tickets.mail.greeting', ['name' => Str::squish($purchase->buyer_name)]))
            ->line(__('tickets.mail.not_found.body', ['prize' => $raffle->prize_name, 'organizer' => $raffle->company->name]))
            ->line(__('tickets.mail.not_found.help'))
            ->action(__('tickets.mail.not_found.action'), route('raffles.public', $raffle->slug));
    }
}
