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
     * @param string $memberName the name that the person gave when they signed up
     * @param string $memberEmail the address that the invitation was sent to
     *
     * @return void
     */
    public function __construct(public Company $company, public string $memberName, public string $memberEmail)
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
     * Tell the owner who accepted the invitation and where to remove the person if that was a mistake. The name is chosen by the person who
     * signed up, so the characters that the mail would read as a link or as formatting are taken out of it, since the mail comes from the platform
     * and the owner trusts it.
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
            ->line(__('companies.team.joined_mail.intro', [
                'name' => trim((string) preg_replace('/[\[\]()<>`*_~|\\\\]/u', '', $this->memberName)),
                'email' => $this->memberEmail,
                'company' => $this->company->name,
            ]))
            ->line(__('companies.team.joined_mail.advice'))
            ->action(__('companies.team.joined_mail.action'), route('company.team.index', $this->company));
    }
}
