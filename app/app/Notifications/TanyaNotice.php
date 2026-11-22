<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** In-app notice stored in the notifications table and shown on the user's dashboard. */
class TanyaNotice extends Notification
{
    public function __construct(public string $title, public string $body, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }
}
