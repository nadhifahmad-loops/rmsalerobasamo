<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class SubscriptionBillingNotification extends Notification
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public readonly string $subject,
        public readonly array $lines,
        public readonly ?string $url = null,
        public readonly string $urlText = 'Lihat detail',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject)
            ->greeting('Halo,');

        foreach ($this->lines as $line) {
            $message->line($line);
        }

        if ($this->url !== null) {
            $message->action($this->urlText, $this->url);
        }

        return $message->line('Email ini dikirim otomatis oleh sistem tagihan langganan.');
    }
}
