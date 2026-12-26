<?php

namespace App\Infrastructure\Auth;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AccountDeletionCode extends Notification
{
    public const MINUTES = 10;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('deletion.subject'))
            ->greeting(__('deletion.title'))
            ->line(__('deletion.mail', ['name' => '@'.$notifiable->username, 'minutes' => self::MINUTES]))
            ->line($this->code)
            ->line(__('deletion.ignore'))
            ->salutation(config('app.name'));
    }
}
