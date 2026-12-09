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
use Illuminate\Support\Facades\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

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
            ActivityProposal::class => self::proposalPostUrl($subject, $post),
            default => route('notifications.index', [], false),
        };
    }

    /**
     * Prefer the dedicated discussion redirect when the running process has that
     * route. Fall back to event/index URLs so queued notification workers that
     * booted before the route existed can still persist database + broadcast payloads.
     */
    private static function proposalPostUrl(ActivityProposal $proposal, DiscussionPost $post): string
    {
        try {
            if (Route::has('activity-proposals.discussion')) {
                return route('activity-proposals.discussion', [
                    'proposal' => $proposal,
                    'proposal_post' => $post->id,
                ], false);
            }
        } catch (RouteNotFoundException) {
        }

        $proposal->loadMissing('event');
        $event = $proposal->event;
        $query = [
            'proposal_discussion' => $proposal->id,
            'proposal_post' => $post->id,
        ];

        if ($event !== null) {
            return route('events.show', [
                'event' => $event,
                'tab' => 'proposals',
                ...$query,
            ], false);
        }

        return route('activity-proposals.index', $query, false);
    }
}
