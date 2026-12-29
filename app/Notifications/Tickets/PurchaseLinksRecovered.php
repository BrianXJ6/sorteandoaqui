<?php

namespace App\Notifications\Tickets;

use App\Concerns\BuildsMarkdownLinks;
use App\Models\Purchase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PurchaseLinksRecovered extends Notification implements ShouldQueue
{
    use BuildsMarkdownLinks;
    use Queueable;

    /**
     * Create the notification, in the queue so the visitor does not wait for the mail server.
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, \App\Models\Purchase> $purchases
     *
     * @return void
     */
    public function __construct(public Collection $purchases)
    {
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
     * Build the e-mail with one link for each purchase, with the raffle and the state of the purchase, so the
     * buyer picks the right one.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject(__('tickets.mail.recovered.subject'))
            ->greeting(__('tickets.mail.recovered.greeting'))
            ->line(__('tickets.mail.recovered.intro'));

        foreach ($this->purchases as $purchase) {
            /** @var Purchase $purchase */
            $mail->line($this->markdownLink(
                $purchase->raffle->prize_name.' — '.$purchase->status->label(),
                route('purchases.show', $purchase->token),
            ));
        }

        return $mail->line(__('tickets.mail.recovered.ignore'));
    }
}
