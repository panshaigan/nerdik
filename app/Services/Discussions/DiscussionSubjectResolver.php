<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Support\Discussions\DiscussionSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

final class DiscussionSubjectResolver
{
    public function resolve(string $discussableType, int $discussableId): Model
    {
        $class = Relation::getMorphedModel($discussableType);
        if (! is_string($class) || $class === '') {
            abort(404);
        }

        if (! in_array($class, DiscussionSubject::supportedClasses(), true)) {
            abort(404);
        }

        $query = $class::query()->whereKey($discussableId);

        if (method_exists($class, 'scopeVisibleTo')) {
            $query->visibleTo(auth()->user());
        }

        /** @var Model $subject */
        $subject = $query->firstOrFail();

        abort_unless(DiscussionSubject::isVisibleTo($subject, auth()->user()), 404);

        return $subject;
    }
}
