<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

final class DiscussionSubject
{
    /** @return list<class-string<Model>> */
    public static function supportedClasses(): array
    {
        return [
            Event::class,
            EventSeries::class,
            Activity::class,
            ActivitySeries::class,
            Group::class,
            ActivityProposal::class,
        ];
    }

    public static function supports(Model $subject): bool
    {
        if (! in_array($subject::class, self::supportedClasses(), true)) {
            return false;
        }

        if ($subject instanceof ActivityProposal) {
            return $subject->isHostKind();
        }

        return true;
    }

    public static function morphType(Model $subject): string
    {
        $alias = Relation::getMorphAlias($subject::class);

        return is_string($alias) && $alias !== ''
            ? $alias
            : $subject->getMorphClass();
    }

    public static function isVisibleTo(Model $subject, ?User $user): bool
    {
        if (method_exists($subject, 'isVisibleTo')) {
            return $subject->isVisibleTo($user);
        }

        return $user !== null;
    }

    public static function routeName(Model $subject): string
    {
        return match ($subject::class) {
            Event::class => 'events.show',
            EventSeries::class => 'event-series.show',
            Activity::class => 'activities.show',
            ActivitySeries::class => 'activity-series.show',
            Group::class => 'groups.show',
            ActivityProposal::class => 'activity-proposals.discussion',
            default => throw new \InvalidArgumentException('Unsupported discussion subject.'),
        };
    }

    public static function routeParameter(Model $subject): mixed
    {
        return match ($subject::class) {
            Event::class, Activity::class, Group::class => $subject,
            EventSeries::class, ActivitySeries::class => $subject,
            ActivityProposal::class => $subject,
            default => $subject->getKey(),
        };
    }
}
