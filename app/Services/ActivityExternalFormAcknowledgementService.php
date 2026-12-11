<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Activity;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\User;
use Illuminate\Support\Carbon;

class ActivityExternalFormAcknowledgementService
{
    public function acknowledgeForUser(Activity $activity, User $user): void
    {
        if (! filled($activity->external_form_url)) {
            return;
        }

        $participant = $activity->participants()->where('user_id', $user->id)->first();
        if ($participant instanceof ActivityUser) {
            $participant->update(['external_form_acknowledged_at' => Carbon::now()]);

            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);

            return;
        }

        $entry = $activity->waitlist()->where('user_id', $user->id)->first();
        if ($entry instanceof ActivityWaitlistEntry) {
            $entry->update(['external_form_acknowledged_at' => Carbon::now()]);

            ActivityParticipationBroadcaster::rosterChanged((int) $activity->id);
        }
    }
}
