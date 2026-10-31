<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email báo có việc với một phiếu; đi qua hàng đợi nên không làm chậm thao tác duyệt. */
class ProposalMailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly string $url,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('['.config('app.name').'] '.$this->title)
            ->greeting('Xin chào '.$notifiable->name.',')
            ->line($this->title)
            ->line($this->body)
            ->action('Xem phiếu', $this->url)
            ->salutation('Hệ thống '.config('app.name'));
    }
}
