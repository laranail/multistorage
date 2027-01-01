<?php

declare(strict_types=1);

namespace Simtabi\Laranail\MultiStorage\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Simtabi\Laranail\MultiStorage\Events\UploadRefused;

final class UploadRefusedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly UploadRefused $upload) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The name is the client's; keep only what cannot form a link or markup in the mail.
        $name = mb_substr((string) preg_replace('/[^\p{L}\p{N} _-]+/u', ' ', $this->upload->name), 0, 100);

        return (new MailMessage)
            ->subject("Upload refused: {$this->upload->reason}")
            ->line($this->upload->message)
            ->line("File: {$name}")
            ->line('User: ' . ($this->upload->userId ?? 'guest'));
    }
}
