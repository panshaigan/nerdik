<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Enums\DiscussionAudience;
use App\Models\Discussion;
use App\Models\User;
use App\Support\Discussions\DiscussionContextRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class DiscussionSettingsService
{
    public function __construct(
        private readonly DiscussionAccessService $access,
        private readonly DiscussionDefaultAudienceService $defaultAudience,
        private readonly DiscussionContextRegistry $contextRegistry,
    ) {}

    public function updateAudiences(
        Discussion $discussion,
        Model $subject,
        User $actor,
        DiscussionAudience $read,
        DiscussionAudience $write,
    ): Discussion {
        abort_unless($this->access->canManageSettings($subject, $actor), 403);

        if ($write === DiscussionAudience::Everyone && $read === DiscussionAudience::Context) {
            throw ValidationException::withMessages([
                'write_audience' => [__('ui.discussions.write_cannot_exceed_read')],
            ]);
        }

        if ($read === DiscussionAudience::Everyone && ! $this->defaultAudience->canOfferEveryoneRead($subject)) {
            throw ValidationException::withMessages([
                'read_audience' => [__('ui.discussions.everyone_read_not_allowed')],
            ]);
        }

        if ($read === DiscussionAudience::Context && ! $this->contextRegistry->supportsContext($subject)) {
            throw ValidationException::withMessages([
                'read_audience' => [__('ui.discussions.context_not_available')],
            ]);
        }

        if ($write === DiscussionAudience::Context && ! $this->contextRegistry->supportsContext($subject)) {
            throw ValidationException::withMessages([
                'write_audience' => [__('ui.discussions.context_not_available')],
            ]);
        }

        [$read, $write] = array_values($this->defaultAudience->applyPublicCeiling($subject, $read, $write));

        $discussion->update([
            'read_audience' => $read,
            'write_audience' => $write,
        ]);

        return $discussion->fresh();
    }

    public function setLocked(Discussion $discussion, Model $subject, User $actor, bool $locked): Discussion
    {
        abort_unless($this->access->canManageSettings($subject, $actor), 403);

        $discussion->update([
            'locked_at' => $locked ? now() : null,
        ]);

        return $discussion->fresh();
    }
}
