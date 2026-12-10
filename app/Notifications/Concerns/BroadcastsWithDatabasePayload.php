<?php

namespace App\Notifications\Concerns;

use App\Support\Notifications\DatabaseNotificationOpenUrl;
use Illuminate\Notifications\Messages\BroadcastMessage;

trait BroadcastsWithDatabasePayload
{
    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->broadcastPayload($notifiable));
    }

    /**
     * @return array<string, mixed>
     */
    protected function broadcastPayload(object $notifiable): array
    {
        $payload = $this->toArray($notifiable);
        $id = isset($this->id) ? trim((string) $this->id) : '';

        if ($id !== '') {
            $payload['notification_id'] = $id;
        }

        return $payload;
    }

    protected function markedReadActionUrl(object $notifiable, string $destinationUrl): string
    {
        $id = isset($this->id) ? trim((string) $this->id) : '';

        if ($id === '' || ! in_array('database', $this->via($notifiable), true)) {
            return $destinationUrl;
        }

        return DatabaseNotificationOpenUrl::absolute($id);
    }
}
