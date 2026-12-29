<?php

namespace App\Notifications\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompanyStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create the notification, in the queue and only after the change was saved. It carries what the Admin decided, since the
     * company may change again before the e-mail goes out.
     *
     * @param \App\Models\Company $company
     * @param \App\Enums\Companies\CompanyStatus $status the status that was set
     * @param string|null $reason why, for a suspension or a block
     *
     * @return void
     */
    public function __construct(public Company $company, public CompanyStatus $status, public ?string $reason)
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
     * Build the message: what happened to the account, the reason the Admin gave, what that means for the sales and what to do. A
     * reactivation only says that everything is back.
     *
     * @param mixed $notifiable
     *
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject(__('companies.status_mail.'.$this->status->value.'.subject', ['company' => $this->company->name]))
            ->greeting(__('companies.status_mail.greeting'))
            ->line(__('companies.status_mail.'.$this->status->value.'.intro', ['company' => $this->company->name]));

        if ($this->status !== CompanyStatus::Active && $this->reason !== null) {
            $mail->line(__('companies.status_mail.reason', ['reason' => $this->reason]));
        }

        return $mail
            ->line(__('companies.status_mail.'.$this->status->value.'.effect'))
            ->action(__('companies.status_mail.action'), route('company.dashboard', $this->company));
    }
}
