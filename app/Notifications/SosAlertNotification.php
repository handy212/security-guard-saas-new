<?php

namespace App\Notifications;

use App\Models\SosAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SosAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public SosAlert $alert) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'SOS alert — immediate attention',
            'body' => $this->alert->message ?? 'A guard has raised an SOS alert.',
            'action_url' => '/dispatch',
            'type' => 'sos',
            'event_type' => 'sos.raised',
            'severity' => 'critical',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('SOS ALERT — immediate attention required')
            ->line($this->toDatabase($notifiable)['body'])
            ->line('Location: '.($this->alert->latitude !== null && $this->alert->longitude !== null
                ? $this->alert->latitude.', '.$this->alert->longitude
                : ($this->alert->site?->name ?? 'Unavailable')))
            ->action('Open control room', url('/dispatch'));
    }
}
