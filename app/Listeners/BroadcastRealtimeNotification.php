<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\RealtimeNotificationService;
use Illuminate\Notifications\Events\NotificationSent;

class BroadcastRealtimeNotification
{
    public function __construct(
        protected RealtimeNotificationService $realtimeService
    ) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database') {
            return;
        }

        if (!$event->notifiable instanceof User) {
            return;
        }

        $notif = $event->response;
        $payload = [];

        if (is_object($notif) && isset($notif->id)) {
            $payload = RealtimeNotificationService::formatDatabaseNotification($notif);
        } elseif (method_exists($event->notification, 'toArray')) {
            $data = $event->notification->toArray($event->notifiable);
            $type = $data['type'] ?? 'info';
            $payload = [
                'id'         => (string) ($event->notification->id ?? uniqid('ntf_')),
                'is_read'    => false,
                'type'       => $type,
                'category'   => $data['category'] ?? RealtimeNotificationService::inferCategory($type),
                'title'      => $data['title'] ?? 'Pemberitahuan Baru',
                'message'    => $data['message'] ?? '',
                'url'        => $data['url'] ?? null,
                'icon'       => $data['icon'] ?? RealtimeNotificationService::inferIcon($type),
                'accent'     => $data['accent'] ?? RealtimeNotificationService::inferAccent($type),
                'created_ts' => time(),
                'time_ago'   => 'Baru saja',
            ];
        }

        $this->realtimeService->pushForUser((int) $event->notifiable->id, $payload);
    }
}
