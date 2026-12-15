<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ActivityProposalStatus;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use App\Services\EventShowReadCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EventShowReadCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_programme_activity_counts_load_multiple_event_cards_in_one_query(): void
    {
        $user = User::factory()->create();
        $firstEvent = Event::factory()->public()->create(['created_by' => $user->id]);
        $secondEvent = Event::factory()->public()->create(['created_by' => $user->id]);
        $emptyEvent = Event::factory()->public()->create(['created_by' => $user->id]);

        $firstActivity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'cancelled_at' => null,
        ]);
        $secondActivity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'cancelled_at' => null,
        ]);
        $cancelledActivity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'cancelled_at' => now(),
        ]);

        Slot::factory()->create(['event_id' => $firstEvent->id, 'activity_id' => $firstActivity->id]);
        Slot::factory()->create(['event_id' => $firstEvent->id, 'activity_id' => $secondActivity->id]);
        Slot::factory()->create(['event_id' => $secondEvent->id, 'activity_id' => $cancelledActivity->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $counts = app(EventShowReadCache::class)->programmeActivityCounts([
            (int) $firstEvent->id,
            (int) $secondEvent->id,
            (int) $emptyEvent->id,
        ]);

        $this->assertSame([
            (int) $firstEvent->id => 2,
            (int) $secondEvent->id => 0,
            (int) $emptyEvent->id => 0,
        ], $counts);
        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_programme_stats_for_event_ids_reuses_cache_and_fills_misses(): void
    {
        config(['cache.default' => 'array']);

        $user = User::factory()->create();
        $cachedEvent = Event::factory()->public()->create(['created_by' => $user->id]);
        $missEvent = Event::factory()->public()->create(['created_by' => $user->id]);

        $cachedActivity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => 4,
            'is_host_passive' => false,
        ]);
        $missActivity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => 2,
            'is_host_passive' => false,
        ]);

        Slot::factory()->create(['event_id' => $cachedEvent->id, 'activity_id' => $cachedActivity->id]);
        Slot::factory()->create(['event_id' => $missEvent->id, 'activity_id' => $missActivity->id]);

        $cache = app(EventShowReadCache::class);
        $warmed = $cache->programmeStats((int) $cachedEvent->id);

        $batched = $cache->programmeStatsForEventIds([
            (int) $cachedEvent->id,
            (int) $missEvent->id,
        ]);

        $this->assertSame($warmed, $batched[(int) $cachedEvent->id]);
        $this->assertSame(
            $cache->programmeStats((int) $missEvent->id),
            $batched[(int) $missEvent->id],
        );
    }

    public function test_event_interested_counts_batch_in_one_query(): void
    {
        $owner = User::factory()->create();
        $firstEvent = Event::factory()->public()->create(['created_by' => $owner->id]);
        $secondEvent = Event::factory()->public()->create(['created_by' => $owner->id]);
        $emptyEvent = Event::factory()->public()->create(['created_by' => $owner->id]);

        User::factory()->count(2)->create()
            ->each(fn (User $follower) => $follower->interestedEvents()->attach($firstEvent->id));
        User::factory()->create()
            ->interestedEvents()->attach($secondEvent->id);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $counts = app(EventShowReadCache::class)->eventInterestedCounts([
            (int) $firstEvent->id,
            (int) $secondEvent->id,
            (int) $emptyEvent->id,
        ]);

        $this->assertSame([
            (int) $firstEvent->id => 2,
            (int) $secondEvent->id => 1,
            (int) $emptyEvent->id => 0,
        ], $counts);
        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_programme_stats_cache_is_invalidated_when_slot_is_updated(): void
    {
        config(['cache.default' => 'array']);

        $user = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);
        $activity = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
        ]);

        $cache = app(EventShowReadCache::class);

        $first = $cache->programmeStats((int) $event->id);
        $this->assertIsArray($first);
        $this->assertArrayHasKey(0, $first);

        $this->assertTrue(Cache::has('event_show.programme_stats.v6.'.$event->id));

        $slot = Slot::query()->where('event_id', $event->id)->firstOrFail();
        $slot->update(['name' => 'Renamed slot for cache bust']);

        $this->assertFalse(Cache::has('event_show.programme_stats.v6.'.$event->id));
    }

    public function test_programme_stats_sums_capacity_when_all_activities_are_capped(): void
    {
        config(['cache.default' => 'array']);

        $user = User::factory()->create();
        $participant = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);

        $first = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => 4,
        ]);
        $second = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => 6,
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $first->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $second->id,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $first->id,
            'user_id' => $participant->id,
        ]);

        $cache = app(EventShowReadCache::class);
        [$activities, $participants, $availablePlaces] = $cache->programmeStats((int) $event->id);

        $this->assertSame(2, $activities);
        $this->assertSame(2, $participants);
        $this->assertSame(1, $cache->programmeSignupCount((int) $event->id));
        $this->assertSame(10, $cache->programmeSignupCapacity((int) $event->id));
        $this->assertSame(11, $availablePlaces);
    }

    public function test_programme_stats_returns_null_available_places_when_any_activity_is_uncapped(): void
    {
        config(['cache.default' => 'array']);

        $user = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);

        $capped = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => 4,
        ]);
        $uncapped = Activity::factory()->scheduled()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'max_participants' => null,
        ]);

        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $capped->id,
        ]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $uncapped->id,
        ]);

        [$activities, $participants, $availablePlaces] = app(EventShowReadCache::class)
            ->programmeStats((int) $event->id);

        $this->assertSame(2, $activities);
        $this->assertSame(1, $participants);
        $this->assertNull($availablePlaces);
    }

    public function test_event_interested_count_cache_invalidates_after_forget(): void
    {
        config(['cache.default' => 'array']);

        $user = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);

        $cache = app(EventShowReadCache::class);

        $this->assertSame(0, $cache->eventInterestedCount((int) $event->id));
        $this->assertTrue(Cache::has('event_show.interested_count.v1.'.$event->id));

        $user->interestedEvents()->syncWithoutDetaching([$event->id]);

        $this->assertSame(0, $cache->eventInterestedCount((int) $event->id));

        $cache->forgetEventInterestedCount((int) $event->id);

        $this->assertSame(1, $cache->eventInterestedCount((int) $event->id));
    }

    public function test_pending_proposals_flag_invalidates_when_proposal_saved(): void
    {
        config(['cache.default' => 'array']);

        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_PROPOSED_TO_EVENT,
        ]);

        $cache = app(EventShowReadCache::class);

        $this->assertFalse($cache->hasPendingProposals((int) $event->id));
        $this->assertTrue(Cache::has('event_show.pending_proposals.v4.'.$event->id));

        ActivityProposal::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $this->assertFalse(Cache::has('event_show.pending_proposals.v4.'.$event->id));

        $this->assertTrue($cache->hasPendingProposals((int) $event->id));
    }

    public function test_ignored_proposals_do_not_count_toward_pending_badge_but_keep_inbox_visible(): void
    {
        config(['cache.default' => 'array']);

        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_PROPOSED_TO_EVENT,
        ]);

        ActivityProposal::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
            'ignored_at' => now(),
        ]);

        $cache = app(EventShowReadCache::class);

        $this->assertFalse($cache->hasPendingProposals((int) $event->id));
        $this->assertTrue($cache->hasOrganizerProposalInbox((int) $event->id));
        $this->assertSame(0, $cache->pendingProposalsCount((int) $event->id));
        $this->assertSame(1, $cache->ignoredProposalsCount((int) $event->id));
    }

    public function test_pending_proposal_save_does_not_invalidate_programme_stats_cache(): void
    {
        config(['cache.default' => 'array']);

        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->create([
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_PROPOSED_TO_EVENT,
        ]);

        $cache = app(EventShowReadCache::class);
        $cache->programmeStats((int) $event->id);

        $this->assertTrue(Cache::has('event_show.programme_stats.v6.'.$event->id));

        ActivityProposal::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $this->assertTrue(Cache::has('event_show.programme_stats.v6.'.$event->id));
    }
}
