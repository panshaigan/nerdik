<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ActivityProposalKind;
use App\Enums\ActivityProposalStatus;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivityType;
use App\Models\ActivityUser;
use App\Models\Event;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagRelation;
use App\Models\TagTranslation;
use App\Models\User;
use App\Notifications\ProposalAcceptedNotification;
use App\Notifications\ProposalSubmittedNotification;
use App\Services\EventShowReadCache;
use App\Services\PlayerProposalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlayerProposalServiceTest extends TestCase
{
    use RefreshDatabase;

    private function gameTag(string $label = 'Catan'): Tag
    {
        $category = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $tag = Tag::factory()->for($category, 'tagCategory')->create();
        TagTranslation::query()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => $label,
        ]);

        return $tag->fresh(['translations', 'tagCategory']);
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduledOnEventActivityAttributes(User $owner): array
    {
        $rpg = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);

        return [
            'activity_type_id' => $rpg->id,
            'created_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
            'duration_in_minutes' => null,
            'max_participants' => 10,
        ];
    }

    public function test_submit_creates_player_proposal_and_notifies_organizer(): void
    {
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 20:00:00', 'UTC'),
        ]);
        $tag = $this->gameTag();

        $proposal = app(PlayerProposalService::class)->submit($event, $player, (int) $tag->id, null);

        $this->assertSame(ActivityProposalKind::Player, $proposal->kind);
        $this->assertSame(ActivityProposalStatus::Pending, $proposal->status);
        $this->assertNull($proposal->activity_id);
        $this->assertSame((int) $tag->id, (int) $proposal->tag_id);

        Notification::assertSentTo($owner, ProposalSubmittedNotification::class);
    }

    public function test_duplicate_pending_player_proposal_is_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);
        $tag = $this->gameTag();

        app(PlayerProposalService::class)->submit($event, $player, (int) $tag->id, null);

        $this->expectException(ValidationException::class);
        app(PlayerProposalService::class)->submit($event, $player, (int) $tag->id, null);
    }

    public function test_host_inbox_counts_exclude_player_proposals(): void
    {
        config(['cache.default' => 'array']);
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);
        $tag = $this->gameTag();
        $activity = Activity::factory()->create(['created_by' => $player->id]);

        ActivityProposal::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $player->id,
            'kind' => ActivityProposalKind::Host,
        ]);

        ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $tag->id,
            'created_by' => $player->id,
        ]);

        $cache = app(EventShowReadCache::class);

        $this->assertSame(1, $cache->pendingProposalsCount((int) $event->id));
        $this->assertSame(1, $cache->pendingPlayerProposalGroupsCount((int) $event->id));
    }

    public function test_fulfill_accepts_group_enrolls_players_and_syncs_related_tags(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $playerA = User::factory()->create();
        $playerB = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $gameTag = $this->gameTag('Root Game');
        $relatedCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);
        $relatedTag = Tag::factory()->for($relatedCategory, 'tagCategory')->create();
        TagRelation::query()->create([
            'tag_id' => $gameTag->id,
            'related_tag_id' => $relatedTag->id,
        ]);

        foreach ([$playerA, $playerB] as $player) {
            ActivityProposal::factory()->player()->create([
                'event_id' => $event->id,
                'tag_id' => $gameTag->id,
                'created_by' => $player->id,
            ]);
        }

        $rpg = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);

        $activity = Activity::factory()->create([
            'activity_type_id' => $rpg->id,
            'created_by' => $owner->id,
            'hosting_mode' => Activity::HOSTING_MODE_SCHEDULED_ON_EVENT,
            'max_participants' => 10,
        ]);
        $slot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
        ]);

        app(PlayerProposalService::class)->fulfill($event, $owner, (int) $gameTag->id, $activity, $slot);

        $activity->refresh();
        $syncedIds = $activity->tags()->pluck('tags.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertContains((int) $gameTag->id, $syncedIds);
        $this->assertContains((int) $relatedTag->id, $syncedIds);

        $this->assertSame(
            0,
            ActivityProposal::query()
                ->where('event_id', $event->id)
                ->where('tag_id', $gameTag->id)
                ->player()
                ->where('status', ActivityProposalStatus::Pending)
                ->count(),
        );

        $this->assertTrue($activity->participants()->where('user_id', $playerA->id)->exists());
        $this->assertTrue($activity->participants()->where('user_id', $playerB->id)->exists());

        Notification::assertSentTo($playerA, ProposalAcceptedNotification::class);
        Notification::assertSentTo($playerB, ProposalAcceptedNotification::class);
    }

    public function test_fulfill_skips_auto_enroll_when_requester_has_overlapping_signup(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $gameTag = $this->gameTag('Requested Game');
        $slotStart = Carbon::parse('2026-05-10 14:00:00', 'UTC');

        $existingActivity = Activity::factory()->create($this->scheduledOnEventActivityAttributes($owner));
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $existingActivity->id,
            'created_by' => $owner->id,
            'starts_at' => $slotStart,
            'ends_at' => $slotStart->copy()->addHours(2),
        ]);
        ActivityUser::query()->create([
            'activity_id' => $existingActivity->id,
            'user_id' => $player->id,
            'is_absent' => false,
        ]);

        ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $gameTag->id,
            'created_by' => $player->id,
        ]);

        $newActivity = Activity::factory()->create($this->scheduledOnEventActivityAttributes($owner));
        $newSlot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $newActivity->id,
            'created_by' => $owner->id,
            'starts_at' => $slotStart->copy()->addHour(),
            'ends_at' => $slotStart->copy()->addHours(3),
        ]);

        app(PlayerProposalService::class)->fulfill($event, $owner, (int) $gameTag->id, $newActivity, $newSlot);

        $this->assertFalse($newActivity->participants()->where('user_id', $player->id)->exists());

        Notification::assertSentTo(
            $player,
            ProposalAcceptedNotification::class,
            static fn (ProposalAcceptedNotification $notification): bool => $notification->autoEnrolled === false,
        );
    }

    public function test_fulfill_auto_enrolls_when_existing_signup_does_not_overlap(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $gameTag = $this->gameTag('Later Game');
        $slotStart = Carbon::parse('2026-05-10 14:00:00', 'UTC');

        $existingActivity = Activity::factory()->create($this->scheduledOnEventActivityAttributes($owner));
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $existingActivity->id,
            'created_by' => $owner->id,
            'starts_at' => $slotStart,
            'ends_at' => $slotStart->copy()->addHours(2),
        ]);
        ActivityUser::query()->create([
            'activity_id' => $existingActivity->id,
            'user_id' => $player->id,
            'is_absent' => false,
        ]);

        ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $gameTag->id,
            'created_by' => $player->id,
        ]);

        $newActivity = Activity::factory()->create($this->scheduledOnEventActivityAttributes($owner));
        $newSlot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $newActivity->id,
            'created_by' => $owner->id,
            'starts_at' => $slotStart->copy()->addHours(3),
            'ends_at' => $slotStart->copy()->addHours(5),
        ]);

        app(PlayerProposalService::class)->fulfill($event, $owner, (int) $gameTag->id, $newActivity, $newSlot);

        $this->assertTrue($newActivity->participants()->where('user_id', $player->id)->exists());

        Notification::assertSentTo(
            $player,
            ProposalAcceptedNotification::class,
            static fn (ProposalAcceptedNotification $notification): bool => $notification->autoEnrolled === true,
        );
    }

    public function test_withdraw_soft_deletes_pending_player_proposal(): void
    {
        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $tag = $this->gameTag();

        $proposal = ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $tag->id,
            'created_by' => $player->id,
        ]);

        app(PlayerProposalService::class)->withdraw($proposal, $player);

        $this->assertSoftDeleted('activity_proposals', ['id' => $proposal->id]);
        $this->assertSame(
            0,
            ActivityProposal::query()
                ->where('event_id', $event->id)
                ->player()
                ->where('status', ActivityProposalStatus::Pending)
                ->count(),
        );
    }

    public function test_withdraw_allows_resubmitting_same_game(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);
        $tag = $this->gameTag();

        $proposal = ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $tag->id,
            'created_by' => $player->id,
            'ignored_at' => now(),
        ]);

        app(PlayerProposalService::class)->withdraw($proposal, $player);

        $resubmitted = app(PlayerProposalService::class)->submit($event, $player, (int) $tag->id, null);

        $this->assertSame(ActivityProposalStatus::Pending, $resubmitted->status);
        $this->assertNull($resubmitted->ignored_at);
    }

    public function test_submit_blocks_duplicate_pending_including_ignored(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);
        $tag = $this->gameTag();

        ActivityProposal::factory()->player()->create([
            'event_id' => $event->id,
            'tag_id' => $tag->id,
            'created_by' => $player->id,
            'ignored_at' => now(),
        ]);

        $this->expectException(ValidationException::class);
        app(PlayerProposalService::class)->submit($event, $player, (int) $tag->id, null);
    }
}
