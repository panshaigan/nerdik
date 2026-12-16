<?php

namespace App\Services;

use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\User;
use App\Notifications\ActivityRemovedByHostNotification;
use App\Support\Activities\ActivityExternalFormUrl;
use Illuminate\Support\Facades\DB;

class ActivityParticipantRosterService
{
    public function __construct(
        private readonly EventActivitySignupService $signupService,
        private readonly ActivityTimelineService $timeline,
    ) {}

    public function removeParticipant(
        ActivityUser $participant,
        ?User $actor = null,
        ?ActivityTimelineSource $source = null,
    ): void {
        $user = $participant->user;
        $activity = $participant->activity;

        $participant->delete();

        if ($user instanceof User && $activity !== null) {
            $resolvedSource = $source ?? ($actor !== null
                ? $this->timeline->sourceForActor($activity, $actor, $user)
                : ActivityTimelineSource::Host);
            $this->timeline->record(
                $activity,
                ActivityTimelineEventType::HostRemoved,
                $resolvedSource,
                $actor,
                $user,
            );
        }

        $this->signupService->promoteWaitlistReplacement($activity);

        if ($user instanceof User && $activity !== null) {
            $user->notify(new ActivityRemovedByHostNotification(
                $activity,
                ActivityRemovedByHostNotification::MODE_REMOVED,
            ));
        }

        if ($activity !== null) {
            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);
        }
    }

    /**
     * Remove a participant and append them to the activity waitlist (host-initiated; does not auto-promote others).
     */
    public function moveParticipantToWaitlist(ActivityUser $participant, ?User $actor = null): void
    {
        $activity = $participant->activity;
        $userId = $participant->user_id;
        $user = $participant->user;

        DB::transaction(function () use ($activity, $participant, $userId) {
            $familiarity = is_array($participant->familiarity) ? $participant->familiarity : null;
            $participant->delete();
            $nextPosition = ((int) $activity->waitlist()->max('position')) + 1;
            $payload = [
                'user_id' => $userId,
                'position' => $nextPosition,
            ];
            if ($familiarity !== null) {
                $payload['familiarity'] = $familiarity;
            }
            $activity->waitlist()->create(
                ActivityExternalFormUrl::mergeWaitlistCreatePayload($payload, $participant->external_form_acknowledged_at)
            );
        });

        if ($user instanceof User && $activity !== null) {
            $this->timeline->record(
                $activity,
                ActivityTimelineEventType::MovedToWaitlist,
                $actor !== null ? $this->timeline->sourceForActor($activity, $actor, $user) : ActivityTimelineSource::Host,
                $actor,
                $user,
            );

            $user->notify(new ActivityRemovedByHostNotification(
                $activity,
                ActivityRemovedByHostNotification::MODE_MOVED_TO_WAITLIST,
            ));
        }

        if ($activity !== null) {
            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);
        }
    }

    public function clearParticipantAbsent(ActivityUser $participant, ?User $actor = null): void
    {
        $participant->update(['is_absent' => false]);
        $activity = $participant->activity;
        $subject = $participant->user;
        if ($activity !== null && $subject instanceof User) {
            $this->timeline->record(
                $activity,
                ActivityTimelineEventType::UnmarkedAbsent,
                $actor !== null ? $this->timeline->sourceForActor($activity, $actor, $subject) : ActivityTimelineSource::Host,
                $actor,
                $subject,
            );
        }

        ActivityParticipationBroadcaster::rosterChanged((int) $participant->activity_id);
    }

    public function markParticipantAbsent(ActivityUser $participant, ?User $actor = null): void
    {
        $participant->update(['is_absent' => true]);
        $activity = $participant->activity;
        $subject = $participant->user;
        if ($activity !== null && $subject instanceof User) {
            $this->timeline->record(
                $activity,
                ActivityTimelineEventType::MarkedAbsent,
                $actor !== null ? $this->timeline->sourceForActor($activity, $actor, $subject) : ActivityTimelineSource::Host,
                $actor,
                $subject,
            );
        }

        ActivityParticipationBroadcaster::rosterChanged((int) $participant->activity_id);
    }

    /**
     * Persist lateness for a roster participant, or for the host without enrolling them.
     */
    public function setLateMinutes(Activity $activity, int $userId, ?int $lateMinutes, ?User $actor = null): void
    {
        $isHost = (int) ($activity->created_by ?? 0) === $userId;
        $participant = ActivityUser::query()
            ->where('activity_id', $activity->id)
            ->where('user_id', $userId)
            ->first();

        $subject = User::query()->find($userId);

        if ($participant !== null) {
            $participant->update(['late_minutes' => $lateMinutes]);

            if ($isHost && $activity->host_late_minutes !== null) {
                $activity->update(['host_late_minutes' => null]);
            }

            $this->recordLateMinutes($activity, $lateMinutes, $actor, $subject);

            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);

            return;
        }

        if ($isHost) {
            $activity->update(['host_late_minutes' => $lateMinutes]);
            $this->recordLateMinutes($activity, $lateMinutes, $actor, $subject);
            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);

            return;
        }

        // Non-host targets must already be enrolled (enforced by the participation service).
        abort(403, __('ui.activities.late_announce_target_invalid'));
    }

    private function recordLateMinutes(Activity $activity, ?int $lateMinutes, ?User $actor, ?User $subject): void
    {
        if (! $subject instanceof User) {
            return;
        }

        if ($lateMinutes === null) {
            $this->timeline->record(
                $activity,
                ActivityTimelineEventType::LateCleared,
                $this->timeline->sourceForActor($activity, $actor, $subject),
                $actor,
                $subject,
            );

            return;
        }

        $this->timeline->record(
            $activity,
            ActivityTimelineEventType::LateSet,
            $this->timeline->sourceForActor($activity, $actor, $subject),
            $actor,
            $subject,
            ['minutes' => $lateMinutes],
        );
    }
}
