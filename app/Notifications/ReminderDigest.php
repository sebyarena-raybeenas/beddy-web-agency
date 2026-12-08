<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One email a day per person, summarising the reminders sent to them in the app that morning.
 */
class ReminderDigest extends Notification
{
    /**
     * @param  array<int, array{title: string, message: string, url: string}>  $items
     */
    public function __construct(public array $items) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->items);

        $mail = (new MailMessage)
            ->subject($count === 1 ? 'Beddy: 1 promemoria per oggi' : "Beddy: {$count} promemoria per oggi")
            ->greeting("Ciao {$notifiable->name},")
            ->line($count === 1 ? 'ecco il promemoria di oggi:' : "ecco i {$count} promemoria di oggi:");

        foreach ($this->items as $item) {
            $mail->line('**'.$item['title'].'** — '.$item['message'].' ['.'Apri'.']('.$item['url'].')');
        }

        return $mail
            ->action('Apri Beddy Web Agency', url('/'))
            ->line('Ricevi questa email perché sei il responsabile di questi progetti o attività.');
    }
}
