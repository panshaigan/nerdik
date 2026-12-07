<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

trait SendsWebPushFromDatabasePayload
{
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $payload = $this->toArray($notifiable);

        $title = (string) ($payload['toast_title'] ?? config('app.name'));
        $body = (string) ($payload['toast_description'] ?? '');
        $url = isset($payload['url']) ? (string) $payload['url'] : '/';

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
