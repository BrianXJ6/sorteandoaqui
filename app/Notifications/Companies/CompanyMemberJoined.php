<?php

namespace App\Notifications\Companies;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyMemberJoined extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @param \App\Models\Company $company the company that the person joined
     * @param string $memberEmail the address that the owner typed in the invitation
     *
     * @return void
     */
    public function __construct(public Company $company, public string $memberEmail)
    {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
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
     * Tell the owner which invitation was accepted and where to remove the person if that was a mistake. The person is named by the address that the
     * owner typed, never by the name that the person chose when signing up: that is free text from someone else, which a mail would read as a link
     * or as formatting inside a message that comes from the platform and that the owner trusts.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('companies.team.joined_mail.subject', ['company' => $this->company->name]))
            ->greeting(__('companies.team.joined_mail.greeting'))
            ->line(__('companies.team.joined_mail.intro', ['email' => $this->memberEmail, 'company' => $this->company->name]))
            ->line(__('companies.team.joined_mail.advice'))
            ->action(__('companies.team.joined_mail.action'), route('company.team.index', $this->company));
    }
}
