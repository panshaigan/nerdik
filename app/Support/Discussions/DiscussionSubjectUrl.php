<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\DiscussionPost;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use Illuminate\Database\Eloquent\Model;

final class DiscussionSubjectUrl
{
    public static function forPost(DiscussionPost $post): string
    {
        $post->loadMissing('discussion.discussable');
        $subject = $post->discussion->discussable;
        if (! $subject instanceof Model) {
            return route('notifications.index', [], false);
        }

        $params = ['tab' => 'discussion', 'post' => $post->id];

        return match ($subject::class) {
            Event::class => route('events.show', ['event' => $subject, ...$params], false),
            Activity::class => route('activities.show', ['activity' => $subject, ...$params], false),
            Group::class => route('groups.show', ['group' => $subject, ...$params], false),
            EventSeries::class => route('event-series.show', ['eventSeries' => $subject, ...$params], false),
            ActivitySeries::class => route('activity-series.show', ['activitySeries' => $subject, ...$params], false),
            default => route('notifications.index', [], false),
        };
    }
}
