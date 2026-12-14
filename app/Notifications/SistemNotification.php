<?php

namespace App\Notifications;

use App\Services\RealtimeNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SistemNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $type,
        public string $title,
        public string $message,
        public ?string $url = null,
        public ?string $category = null,
        public ?string $icon = null,
        public ?string $accent = null,
        public array $extra = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return array_merge([
            'type'     => $this->type,
            'category' => $this->category ?? RealtimeNotificationService::inferCategory($this->type),
            'title'    => $this->title,
            'message'  => $this->message,
            'url'      => $this->url,
            'icon'     => $this->icon ?? RealtimeNotificationService::inferIcon($this->type),
            'accent'   => $this->accent ?? RealtimeNotificationService::inferAccent($this->type),
        ], $this->extra);
    }
}
