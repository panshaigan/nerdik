<?php

declare(strict_types=1);

namespace App\Support\Discussions;

use App\Models\User;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Database\Eloquent\Model;

final class DiscussionShowTab
{
    /**
     * Whether the subject page should expose a discussion tab/panel for this viewer.
     *
     * Hidden when there are no visible posts and the viewer cannot start the thread.
     */
    public static function forSubject(Model $subject, ?User $user): bool
    {
        if (! DiscussionSubject::supports($subject)) {
            return false;
        }

        if (DiscussionPostCount::forSubject($subject) > 0) {
            return true;
        }

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($subject);
        $discussion->setRelation('discussable', $subject);

        return app(DiscussionAccessService::class)->canWriteDiscussion($discussion, $user);
    }
}
