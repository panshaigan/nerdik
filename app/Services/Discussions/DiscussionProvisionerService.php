<?php

declare(strict_types=1);

namespace App\Services\Discussions;

use App\Models\ActivityProposal;
use App\Models\Discussion;
use App\Support\Discussions\DiscussionSubject;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

final class DiscussionProvisionerService
{
    public function __construct(
        private readonly DiscussionDefaultAudienceService $defaultAudience,
    ) {}

    public function defaultFor(Model $subject): Discussion
    {
        if ($subject instanceof ActivityProposal && $subject->isPlayerKind()) {
            throw new \InvalidArgumentException('Unsupported discussion subject.');
        }

        if (! DiscussionSubject::supports($subject)) {
            throw new \InvalidArgumentException('Unsupported discussion subject.');
        }

        $type = DiscussionSubject::morphType($subject);
        $id = (int) $subject->getKey();

        $existing = Discussion::query()
            ->where('discussable_type', $type)
            ->where('discussable_id', $id)
            ->where('key', Discussion::DEFAULT_KEY)
            ->first();

        if ($existing instanceof Discussion) {
            return $existing;
        }

        return DB::transaction(function () use ($type, $id, $subject): Discussion {
            $locked = Discussion::query()
                ->where('discussable_type', $type)
                ->where('discussable_id', $id)
                ->where('key', Discussion::DEFAULT_KEY)
                ->lockForUpdate()
                ->first();

            if ($locked instanceof Discussion) {
                return $locked;
            }

            $defaults = $this->defaultAudience->defaultsFor($subject);

            return Discussion::query()->create([
                'discussable_type' => $type,
                'discussable_id' => $id,
                'key' => Discussion::DEFAULT_KEY,
                'read_audience' => $defaults['read'],
                'write_audience' => $defaults['write'],
            ]);
        });
    }

    /**
     * @return Collection<int, Discussion>
     */
    public function allFor(Model $subject)
    {
        $type = DiscussionSubject::morphType($subject);

        return Discussion::query()
            ->where('discussable_type', $type)
            ->where('discussable_id', (int) $subject->getKey())
            ->orderBy('id')
            ->get();
    }
}
