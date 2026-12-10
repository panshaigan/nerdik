<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Support\Notifications\DatabaseNotificationOpenUrl;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

trait SendsWebPushFromDatabasePayload
{
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $payload = $this->toArray($notifiable);

        $title = (string) ($payload['toast_title'] ?? config('app.name'));
        $body = (string) ($payload['toast_description'] ?? '');
        $fallbackUrl = isset($payload['url']) ? (string) $payload['url'] : '/';
        $id = isset($notification->id) ? trim((string) $notification->id) : '';
        $url = $id !== '' && in_array('database', $this->via($notifiable), true)
            ? DatabaseNotificationOpenUrl::path($id)
            : $fallbackUrl;

        return (new WebPushMessage)
            ->title($title)
            ->body($body)
            ->icon('/favicon.svg')
            ->badge('/favicon.svg')
            ->data([
                'url' => $url,
            ]);
    }
}
