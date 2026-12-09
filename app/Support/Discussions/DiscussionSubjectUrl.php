<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Activity;
use App\Models\ActivityProposal;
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

        return match ($subject::class) {
            Event::class => route('events.show', ['event' => $subject, 'tab' => 'discussion', 'post' => $post->id], false),
            Activity::class => route('activities.show', ['activity' => $subject, 'tab' => 'discussion', 'post' => $post->id], false),
            Group::class => route('groups.show', ['group' => $subject, 'tab' => 'discussion', 'post' => $post->id], false),
            EventSeries::class => route('event-series.show', ['eventSeries' => $subject, 'tab' => 'discussion', 'post' => $post->id], false),
            ActivitySeries::class => route('activity-series.show', ['activitySeries' => $subject, 'tab' => 'discussion', 'post' => $post->id], false),
            ActivityProposal::class => route('activity-proposals.discussion', ['proposal' => $subject, 'proposal_post' => $post->id], false),
            default => route('notifications.index', [], false),
        };
    }
}
