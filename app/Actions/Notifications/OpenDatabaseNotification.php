<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use App\Support\Notifications\RelativeAppUrl;

final class OpenDatabaseNotification
{
    public function destinationAfterMarkingRead(User $user, string $id): string
    {
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();

        $data = $notification->data;
        $isActionable = ($data['actionable'] ?? false) === true
            && isset($data['request_id']);

        if ($isActionable) {
            return route('requests.index', ['request' => $data['request_id']]);
        }

        if (($data['type'] ?? '') === 'scheduled_periodic_digest') {
            $items = $data['items'] ?? [];
            if (count($items) === 1) {
                $itemUrl = RelativeAppUrl::normalize((string) ($items[0]['url'] ?? ''));
                if ($itemUrl !== null) {
                    return $itemUrl;
                }
            }
        }

        return RelativeAppUrl::normalize((string) ($data['url'] ?? ''))
            ?? route('dashboard', [], false);
    }
}
