<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Actions\E2E\PrepareE2EFixtures;
use App\Enums\ActivityProposalStatus;
use App\Enums\GroupVisibility;
use App\Enums\ParticipationMode;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivityUser;
use App\Models\ActivityWaitlistEntry;
use App\Models\DiscussionPost;
use App\Models\Event;
use App\Models\EventEnrollmentWindow;
use App\Models\Group;
use App\Models\Slot;
use App\Models\User;
use App\Models\UserPlayArea;
use App\Notifications\ProposalSubmittedNotification;
use App\Services\Discussions\DiscussionProvisionerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PrepareE2ECommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_upserts_join_fixtures_and_writes_json(): void
    {
        $this->artisan('e2e:prepare')
            ->expectsOutputToContain('Wrote Playwright fixtures')
            ->assertSuccessful();

        $organizer = User::query()->where('email', PrepareE2EFixtures::ORGANIZER_EMAIL)->first();
        $player = User::query()->where('email', PrepareE2EFixtures::PLAYER_EMAIL)->first();
        $event = Event::query()->where('slug', PrepareE2EFixtures::EVENT_SLUG)->first();
        $activity = Activity::query()->where('slug', PrepareE2EFixtures::ACTIVITY_SLUG)->first();

        $this->assertNotNull($organizer);
        $this->assertTrue($organizer->is_event_organizer);
        $this->assertTrue(Hash::check(PrepareE2EFixtures::PASSWORD, $organizer->password));
        $this->assertNotNull($organizer->email_verified_at);
        $this->assertNotNull($player);
        $this->assertFalse($player->is_event_organizer);
        $this->assertNotNull($player->email_verified_at);
        $this->assertNotNull($event);
        $this->assertTrue((bool) $event->is_public);
        $this->assertTrue(
            EventEnrollmentWindow::query()
                ->where('event_id', $event->id)
                ->where('name', PrepareE2EFixtures::ENROLLMENT_NAME)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->exists(),
        );
        $this->assertNotNull($activity);
        $this->assertSame(Activity::HOSTING_MODE_SCHEDULED_ON_EVENT, (int) $activity->hosting_mode);
        $this->assertSame(ParticipationMode::Open, $activity->participation_mode);
        $this->assertTrue(
            Slot::query()
                ->where('event_id', $event->id)
                ->where('activity_id', $activity->id)
                ->exists(),
        );

        $path = PrepareE2EFixtures::fixturePath();
        $this->assertFileExists($path);
        $decoded = json_decode((string) File::get($path), true);
        $this->assertIsArray($decoded);
        $this->assertSame(PrepareE2EFixtures::PLAYER_EMAIL, $decoded['player']['email'] ?? null);
        $this->assertSame('/events/'.PrepareE2EFixtures::EVENT_SLUG, $decoded['event']['path'] ?? null);
        $this->assertStringContainsString('map_view=1', (string) ($decoded['map']['path'] ?? ''));
        $this->assertStringContainsString(rawurlencode(PrepareE2EFixtures::EVENT_NAME), (string) ($decoded['map']['path'] ?? ''));
        $this->assertSame('/events/'.PrepareE2EFixtures::EVENT_SLUG.'/edit', $decoded['event']['edit_path'] ?? null);
        $this->assertNotNull($decoded['slot']['id'] ?? null);
        $this->assertNotNull($decoded['empty_slot']['id'] ?? null);

        $waitlistActivity = Activity::query()->where('slug', PrepareE2EFixtures::WAITLIST_ACTIVITY_SLUG)->first();
        $this->assertNotNull($waitlistActivity);
        $this->assertSame(ParticipationMode::HostApproval, $waitlistActivity->participation_mode);

        $pendingProposal = ActivityProposal::query()
            ->whereHas('activity', fn ($q) => $q->where('slug', PrepareE2EFixtures::PENDING_PROPOSAL_ACTIVITY_SLUG))
            ->first();
        $this->assertNotNull($pendingProposal);
        $this->assertSame(ActivityProposalStatus::Pending, $pendingProposal->status);

        $discussionProposal = ActivityProposal::query()
            ->whereHas('activity', fn ($q) => $q->where('slug', PrepareE2EFixtures::DISCUSSION_PROPOSAL_ACTIVITY_SLUG))
            ->first();
        $this->assertNotNull($discussionProposal);
        $this->assertSame(ActivityProposalStatus::Pending, $discussionProposal->status);
        $this->assertNotNull($decoded['discussion_proposal']['proposal_id'] ?? null);
        $this->assertSame($discussionProposal->id, $decoded['discussion_proposal']['proposal_id']);

        $this->assertTrue(
            DatabaseNotification::query()
                ->where('notifiable_id', $organizer->id)
                ->where('type', ProposalSubmittedNotification::class)
                ->whereNull('read_at')
                ->exists(),
        );

        $emptySlot = Slot::query()->find($decoded['empty_slot']['id']);
        $pendingActivity = Activity::query()
            ->where('slug', PrepareE2EFixtures::PENDING_PROPOSAL_ACTIVITY_SLUG)
            ->first();
        $this->assertNotNull($emptySlot);
        $this->assertNotNull($pendingActivity);
        $this->assertTrue($emptySlot->fitsProposalActivity($pendingActivity));

        $publicGroup = Group::query()->where('slug', PrepareE2EFixtures::PUBLIC_GROUP_SLUG)->first();
        $this->assertNotNull($publicGroup);
        $this->assertSame(GroupVisibility::Public, $publicGroup->visibility);
        $this->assertFalse($publicGroup->users()->whereKey($player->id)->exists());

        $this->assertNotNull(
            UserPlayArea::query()->where('user_id', $player->id)->first(),
        );
        $this->assertNotNull($decoded['public_group']['path'] ?? null);
        $this->assertNotNull($decoded['play_preferences']['tag_id'] ?? null);
        $this->assertNotNull($decoded['schedule_activity']['starts_at'] ?? null);
    }

    #[Test]
    public function it_clears_fixture_discussion_posts_and_rate_limits(): void
    {
        $this->artisan('e2e:prepare')->assertSuccessful();

        $organizer = User::query()->where('email', PrepareE2EFixtures::ORGANIZER_EMAIL)->firstOrFail();
        $activity = Activity::query()->where('slug', PrepareE2EFixtures::ACTIVITY_SLUG)->firstOrFail();
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        DiscussionPost::factory()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $organizer->id,
        ]);

        Config::set('discussions.posts_burst', 1);
        RateLimiter::hit('discussion-post:burst:'.$organizer->id, 30);
        RateLimiter::hit('discussion-post:minute:'.$organizer->id, 60);

        $this->assertTrue(RateLimiter::tooManyAttempts('discussion-post:burst:'.$organizer->id, 1));

        $this->artisan('e2e:prepare')->assertSuccessful();

        $this->assertFalse(
            DiscussionPost::query()->where('user_id', $organizer->id)->exists(),
        );
        $this->assertFalse(
            RateLimiter::tooManyAttempts('discussion-post:burst:'.$organizer->id, 1),
        );
    }

    #[Test]
    public function it_is_idempotent_and_clears_the_player_signup(): void
    {
        $this->artisan('e2e:prepare')->assertSuccessful();

        $player = User::query()->where('email', PrepareE2EFixtures::PLAYER_EMAIL)->firstOrFail();
        $activity = Activity::query()->where('slug', PrepareE2EFixtures::ACTIVITY_SLUG)->firstOrFail();
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $player->id,
        ]);

        $this->artisan('e2e:prepare')->assertSuccessful();

        $this->assertSame(1, User::query()->where('email', PrepareE2EFixtures::ORGANIZER_EMAIL)->count());
        $this->assertSame(1, Event::query()->where('slug', PrepareE2EFixtures::EVENT_SLUG)->count());
        $this->assertFalse(
            ActivityUser::query()
                ->where('activity_id', $activity->id)
                ->where('user_id', $player->id)
                ->exists(),
        );

        $waitlistActivity = Activity::query()->where('slug', PrepareE2EFixtures::WAITLIST_ACTIVITY_SLUG)->firstOrFail();
        ActivityWaitlistEntry::query()->create([
            'activity_id' => $waitlistActivity->id,
            'user_id' => $player->id,
        ]);

        $this->artisan('e2e:prepare')->assertSuccessful();

        $this->assertFalse(
            ActivityWaitlistEntry::query()
                ->where('activity_id', $waitlistActivity->id)
                ->where('user_id', $player->id)
                ->exists(),
        );
    }

    #[Test]
    public function it_refuses_fresh_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('e2e:prepare', ['--fresh' => true])
            ->expectsOutputToContain('Refusing --fresh in production.')
            ->assertFailed();
    }

    #[Test]
    public function it_removes_playwright_created_events_and_activities(): void
    {
        $this->artisan('e2e:prepare')->assertSuccessful();

        $organizer = User::query()->where('email', PrepareE2EFixtures::ORGANIZER_EMAIL)->firstOrFail();
        $player = User::query()->where('email', PrepareE2EFixtures::PLAYER_EMAIL)->firstOrFail();

        $extraEvent = Event::factory()->create([
            'created_by' => $organizer->id,
            'updated_by' => $organizer->id,
            'name' => 'E2E Created Event leftover',
        ]);
        $extraActivity = Activity::factory()->create([
            'created_by' => $player->id,
            'updated_by' => $player->id,
            'name' => 'E2E Proposed Activity leftover',
        ]);

        $this->artisan('e2e:prepare')->assertSuccessful();

        $this->assertNull(Event::query()->find($extraEvent->id));
        $this->assertNull(Activity::query()->find($extraActivity->id));
        $this->assertSame(1, Event::query()->where('slug', PrepareE2EFixtures::EVENT_SLUG)->count());
    }

    #[Test]
    public function it_resets_the_fixture_empty_slot_after_a_playwright_rename(): void
    {
        $this->artisan('e2e:prepare')->assertSuccessful();

        $payload = json_decode((string) File::get(PrepareE2EFixtures::fixturePath()), true);
        $emptySlot = Slot::query()->findOrFail($payload['empty_slot']['id']);
        $emptySlot->forceFill(['name' => 'E2E Edited Slot 12345'])->save();

        Slot::query()->create([
            'event_id' => $emptySlot->event_id,
            'activity_id' => null,
            'name' => 'Duplicate empty slot',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
            'place_id' => $emptySlot->place_id,
            'created_by' => $emptySlot->created_by,
            'max_capacity' => 6,
            'requires_approval' => false,
        ]);

        $this->artisan('e2e:prepare')->assertSuccessful();

        $this->assertSame(
            1,
            Slot::query()
                ->where('event_id', $emptySlot->event_id)
                ->whereNull('activity_id')
                ->count(),
        );

        $resetSlot = Slot::query()
            ->where('event_id', $emptySlot->event_id)
            ->whereNull('activity_id')
            ->firstOrFail();

        $this->assertSame(PrepareE2EFixtures::EMPTY_SLOT_NAME, $resetSlot->name);
    }
}
