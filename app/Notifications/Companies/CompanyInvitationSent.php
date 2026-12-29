<?php

namespace App\Notifications\Companies;

use App\Models\Company;
use App\Models\CompanyInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyInvitationSent extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the invitation was saved. The token travels here and in the e-mail only,
     * since the database keeps just its hash.
     *
     * @param \App\Models\Company $company
     * @param string $inviterName
     * @param string $token
     *
     * @return void
     */
    public function __construct(public Company $company, public string $inviterName, public string $token)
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
     * Build the invitation: who invited, to which company, how long it lasts and the link, which works only for the invited e-mail.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('companies.team.mail.subject', ['company' => $this->company->name]))
            ->greeting(__('companies.team.mail.greeting'))
            ->line(__('companies.team.mail.intro', ['inviter' => $this->inviterName, 'company' => $this->company->name]))
            ->line(__('companies.team.mail.valid', ['days' => CompanyInvitation::VALIDITY_DAYS]))
            ->action(__('companies.team.mail.action'), route('invitations.show', $this->token));
    }
}
