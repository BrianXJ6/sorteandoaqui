<?php

namespace App\Notifications\Tickets;

use App\Concerns\BuildsMarkdownLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentsAwaitingReview extends Notification implements ShouldQueue
{
    use BuildsMarkdownLinks;
    use Queueable;

    /**
     * Create the notification, in the queue so the job that sends the reminders does not wait for the mail server.
     *
     * @param array<int, array{prize_name: string, count: int, url: string}> $raffles
     *
     * @return void
     */
    public function __construct(public array $raffles)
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
     * Build the reminder: how many buyers said they paid and wait for the organizer to check it, with one link to
     * the sales screen of each raffle that has payments to check.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $total = array_sum(array_column($this->raffles, 'count'));

        $mail = (new MailMessage())
            ->subject(trans_choice('tickets.mail.reminder.subject', $total, ['count' => $total]))
            ->greeting(__('tickets.mail.reminder.greeting'))
            ->line(__('tickets.mail.reminder.intro'));

        foreach ($this->raffles as $raffle) {
            $mail->line($this->markdownLink(
                $raffle['prize_name'].' — '.trans_choice('tickets.mail.reminder.line', $raffle['count'], ['count' => $raffle['count']]),
                $raffle['url'],
            ));
        }

        return $mail->line(__('tickets.mail.reminder.outro'));
    }
}
