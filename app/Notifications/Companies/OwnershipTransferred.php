<?php

namespace App\Notifications\Companies;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OwnershipTransferred extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the transfer was saved.
     *
     * @param \App\Models\Company $company
     * @param string $previousName the name of the owner who passed the ownership on
     *
     * @return void
     */
    public function __construct(public Company $company, public string $previousName)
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
     * Build the message: who passed the ownership, what the new owner can do now, and the link of the company.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('companies.team.ownership_mail.subject', ['company' => $this->company->name]))
            ->greeting(__('companies.team.ownership_mail.greeting'))
            ->line(__('companies.team.ownership_mail.intro', ['previous' => $this->previousName, 'company' => $this->company->name]))
            ->action(__('companies.team.ownership_mail.action'), route('company.dashboard', $this->company));
    }
}
