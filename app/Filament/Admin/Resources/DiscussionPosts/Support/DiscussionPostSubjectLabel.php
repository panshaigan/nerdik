<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\DiscussionPosts\Support;

use App\Models\Discussion;
use App\Models\DiscussionPost;
use App\Support\Filament\FilamentRecordLabel;
use Illuminate\Database\Eloquent\Model;

final class DiscussionPostSubjectLabel
{
    public static function forPost(DiscussionPost $post): string
    {
        $post->loadMissing('discussion.discussable');

        return self::forDiscussion($post->discussion);
    }

    public static function forDiscussion(?Discussion $discussion): string
    {
        if ($discussion === null) {
            return '—';
        }

        $discussion->loadMissing('discussable');
        $subject = $discussion->discussable;

        if (! $subject instanceof Model) {
            return 'Discussion #'.$discussion->getKey();
        }

        $type = is_string($discussion->discussable_type) && $discussion->discussable_type !== ''
            ? $discussion->discussable_type
            : class_basename($subject);

        return $type.': '.FilamentRecordLabel::for($subject);
    }
}
