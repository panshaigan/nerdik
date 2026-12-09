<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\GroupVisibility;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Support\Discussions\DiscussionSubject;
use Illuminate\Database\Eloquent\Model;

final class DiscussionDefaultAudienceService
{
    /**
     * @return array{read: DiscussionAudience, write: DiscussionAudience}
     */
    public function defaultsFor(Model $subject): array
    {
        $read = DiscussionAudience::Everyone;
        $write = DiscussionAudience::Everyone;

        if ($subject instanceof Activity || ($subject instanceof Group && $subject->visibility === GroupVisibility::Public)) {
            $write = DiscussionAudience::Context;
        }

        if ($subject instanceof Group && $subject->visibility === GroupVisibility::Private) {
            $read = DiscussionAudience::Context;
            $write = DiscussionAudience::Context;
        }

        if ($subject instanceof Event || $subject instanceof EventSeries || $subject instanceof ActivitySeries) {
            $read = DiscussionAudience::Everyone;
            $write = DiscussionAudience::Everyone;
        }

        if ($subject instanceof ActivityProposal) {
            $read = DiscussionAudience::Context;
            $write = DiscussionAudience::Context;
        }

        return $this->applyPublicCeiling($subject, $read, $write);
    }

    /**
     * @return array{read: DiscussionAudience, write: DiscussionAudience}
     */
    public function applyPublicCeiling(
        Model $subject,
        DiscussionAudience $read,
        DiscussionAudience $write,
    ): array {
        if ($subject instanceof Group) {
            if ($write === DiscussionAudience::Everyone && $read === DiscussionAudience::Context) {
                $write = DiscussionAudience::Context;
            }

            return ['read' => $read, 'write' => $write];
        }

        if (! DiscussionSubject::isVisibleTo($subject, null)) {
            $read = DiscussionAudience::Context;
            $write = DiscussionAudience::Context;
        }

        if ($write === DiscussionAudience::Everyone && $read === DiscussionAudience::Context) {
            $write = DiscussionAudience::Context;
        }

        return ['read' => $read, 'write' => $write];
    }

    public function canOfferEveryoneRead(Model $subject): bool
    {
        if ($subject instanceof ActivityProposal) {
            return false;
        }

        if ($subject instanceof Group) {
            return true;
        }

        return DiscussionSubject::isVisibleTo($subject, null);
    }
}
