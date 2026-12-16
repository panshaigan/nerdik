<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\GroupVisibility;
use App\Livewire\Activities\ShowActivity;
use App\Livewire\Activities\UserContactPopover;
use App\Livewire\Discussions\DiscussionPanel;
use App\Models\Activity;
use App\Models\ActivitySeries;
use App\Models\ActivityUser;
use App\Models\Discussion;
use App\Models\DiscussionBlockedTerm;
use App\Models\DiscussionPost;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Group;
use App\Models\Slot;
use App\Models\User;
use App\Notifications\DiscussionNotification;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionDefaultAudienceService;
use App\Services\Discussions\DiscussionMentionSuggestionService;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use App\Services\Discussions\DiscussionSettingsService;
use App\Support\Discussions\DiscussionPostCount;
use App\Support\Discussions\DiscussionShowTab;
use App\Support\Discussions\DiscussionTabLabel;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class DiscussionEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_default_discussion_audiences(): void
    {
        $activity = Activity::factory()->selfHosted()->create();
        $defaults = app(DiscussionDefaultAudienceService::class)->defaultsFor($activity);

        $this->assertSame(DiscussionAudience::Everyone, $defaults['read']);
        $this->assertSame(DiscussionAudience::Context, $defaults['write']);
    }

    public function test_private_group_forces_context_audiences(): void
    {
        $group = Group::factory()->create([
            'visibility' => GroupVisibility::Private,
        ]);

        $defaults = app(DiscussionDefaultAudienceService::class)->defaultsFor($group);

        $this->assertSame(DiscussionAudience::Context, $defaults['read']);
        $this->assertSame(DiscussionAudience::Context, $defaults['write']);
    }

    public function test_participant_can_post_when_write_audience_is_context(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();

        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
        ]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Context,
        ]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $participant,
            '<p>Hello table</p>',
        );

        $this->assertDatabaseHas('discussion_posts', [
            'id' => $post->id,
            'user_id' => $participant->id,
        ]);
    }

    public function test_profanity_is_stored_and_masked_on_display(): void
    {
        DiscussionBlockedTerm::factory()->create(['word' => 'badword']);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $user,
            '<p>This contains badword here</p>',
        );

        $this->assertStringContainsString('badword', $post->body);
        $this->assertStringContainsString('b*****d', (string) RichText::html($post->body, false, 'discussion'));
        $this->assertStringNotContainsString('badword', (string) RichText::html($post->body, false, 'discussion'));
    }

    public function test_reply_notifies_parent_author(): void
    {
        Notification::fake();

        $host = User::factory()->create();
        $participant = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);

        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $parent = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Parent</p>',
        );

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $participant,
            '<p>Reply</p>',
            $parent->id,
        );

        Notification::assertSentTo($host, DiscussionNotification::class);
    }

    public function test_guest_can_read_open_discussion_on_public_event(): void
    {
        $event = Event::factory()->public()->create();
        $discussion = Discussion::factory()->create([
            'discussable_type' => 'event',
            'discussable_id' => $event->id,
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Everyone,
        ]);

        $access = app(DiscussionAccessService::class);

        $this->assertTrue($access->canReadDiscussion($discussion->fresh(['discussable']), null));
        $this->assertFalse($access->canWriteDiscussion($discussion->fresh(['discussable']), null));
    }

    public function test_discussion_panel_renders_for_activity(): void
    {
        $activity = Activity::factory()->selfHosted()->create();

        Livewire::test(DiscussionPanel::class, [
            'discussableType' => 'activity',
            'discussableId' => $activity->id,
        ])->assertOk();
    }

    public function test_discussion_composer_loads_mention_autocompleter_with_the_editor(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $host->id,
        ]);

        Livewire::actingAs($host)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->assertSee("addAutocompleter('nerdikMentions'", false)
            ->call('mentionSuggestions', $host->nickname)
            ->assertReturned(function (array $items) use ($host): bool {
                return collect($items)->contains(
                    fn (array $item): bool => $item['id'] === 'user:'.$host->id
                        && $item['name'] === '@'.$host->nickname,
                );
            });
    }

    public function test_mention_suggestions_include_all_users_with_context_users_first(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create(['nickname' => 'baa_in_context']);
        $outsider = User::factory()->create(['nickname' => 'aaa_outsider']);

        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $host->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $items = app(DiscussionMentionSuggestionService::class)->suggestions(
            $activity,
            $discussion,
            $host,
            'aa',
        );

        $userIds = collect($items)
            ->where('type', 'user')
            ->pluck('id')
            ->values()
            ->all();

        $this->assertContains('user:'.$outsider->id, $userIds);
        $this->assertContains('user:'.$participant->id, $userIds);

        $participantIndex = array_search('user:'.$participant->id, $userIds, true);
        $outsiderIndex = array_search('user:'.$outsider->id, $userIds, true);

        $this->assertIsInt($participantIndex);
        $this->assertIsInt($outsiderIndex);
        $this->assertLessThan($outsiderIndex, $participantIndex);
    }

    public function test_event_discussion_submit_accepts_editor_body_argument(): void
    {
        $user = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $user->id]);
        Slot::factory()->create([
            'event_id' => $event->id,
            'created_by' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'event',
                'discussableId' => $event->id,
            ])
            ->call('submitPost', '<p>Hello from the event</p>')
            ->assertSet('composerBody', '')
            ->assertSee('Hello from the event');
    }

    public function test_event_discussion_mentions_do_not_include_slot_activity_participants(): void
    {
        $owner = User::factory()->create();
        $maintainer = User::factory()->create();
        $participant = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $event->maintainers()->attach($maintainer->id);
        $activity = Activity::factory()->selfHosted()->create();
        Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => $activity->id,
            'created_by' => $owner->id,
        ]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($event);
        $ids = app(DiscussionMentionSuggestionService::class)
            ->mentionableUserIds($event, $discussion)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            collect([$owner->id, $maintainer->id])->sort()->values()->all(),
            $ids,
        );
    }

    public function test_show_activity_accepts_discussion_tab_when_viewer_can_write(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);

        Livewire::actingAs($host)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('showDiscussionTab', true)
            ->set('tab', 'discussion')
            ->assertSet('tab', 'discussion');
    }

    public function test_empty_discussion_tab_hidden_when_viewer_cannot_write(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Context,
            'write_audience' => DiscussionAudience::Context,
        ]);

        $this->assertFalse(DiscussionShowTab::forSubject($activity, $stranger));

        Livewire::actingAs($stranger)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('showDiscussionTab', false)
            ->set('tab', 'discussion')
            ->assertSet('tab', 'info');
    }

    public function test_discussion_tab_shown_when_posts_exist_even_if_viewer_cannot_write(): void
    {
        $host = User::factory()->create();
        $participant = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        ActivityUser::query()->create([
            'activity_id' => $activity->id,
            'user_id' => $participant->id,
        ]);

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update([
            'read_audience' => DiscussionAudience::Everyone,
            'write_audience' => DiscussionAudience::Context,
        ]);

        app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hello</p>',
        );

        $this->assertTrue(DiscussionShowTab::forSubject($activity, $stranger));

        Livewire::actingAs($stranger)
            ->test(ShowActivity::class, ['activity' => $activity])
            ->assertViewHas('showDiscussionTab', true);
    }

    public function test_empty_body_does_not_consume_rate_limit(): void
    {
        Config::set('discussions.posts_burst', 1);
        Config::set('discussions.posts_per_minute', 1);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $service = app(DiscussionPostService::class);

        try {
            $service->create($discussion, $activity, $user, '');
        } catch (ValidationException) {
            // expected
        }

        $post = $service->create($discussion, $activity, $user, '<p>Real post</p>');

        $this->assertSame('<p>Real post</p>', $post->body);

        $this->clearDiscussionRateLimits($user);
    }

    public function test_rate_limit_rejects_posts_beyond_burst_window(): void
    {
        Config::set('discussions.posts_burst', 2);
        Config::set('discussions.posts_burst_seconds', 30);
        Config::set('discussions.posts_per_minute', 20);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $service = app(DiscussionPostService::class);

        $service->create($discussion, $activity, $user, '<p>Post 1</p>');
        $service->create($discussion, $activity, $user, '<p>Post 2</p>');

        $this->expectException(ValidationException::class);

        try {
            $service->create($discussion, $activity, $user, '<p>Post 3</p>');
        } finally {
            $this->clearDiscussionRateLimits($user);
        }
    }

    public function test_rate_limit_rejects_posts_beyond_per_minute_cap(): void
    {
        Config::set('discussions.posts_burst', 20);
        Config::set('discussions.posts_per_minute', 5);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $service = app(DiscussionPostService::class);

        for ($i = 0; $i < 5; $i++) {
            $service->create($discussion, $activity, $user, '<p>Post '.$i.'</p>');
        }

        $this->expectException(ValidationException::class);

        try {
            $service->create($discussion, $activity, $user, '<p>One too many</p>');
        } finally {
            $this->clearDiscussionRateLimits($user);
        }
    }

    public function test_event_series_discussion_is_separate_from_event_discussion(): void
    {
        $user = User::factory()->create();
        $series = EventSeries::factory()->create(['created_by' => $user->id]);
        $event = Event::factory()->public()->create([
            'created_by' => $user->id,
            'event_series_id' => $series->id,
        ]);

        $seriesDiscussion = app(DiscussionProvisionerService::class)->defaultFor($series);
        $eventDiscussion = app(DiscussionProvisionerService::class)->defaultFor($event);

        $this->assertNotSame($seriesDiscussion->id, $eventDiscussion->id);

        $eventDiscussion->update(['write_audience' => DiscussionAudience::Everyone, 'read_audience' => DiscussionAudience::Everyone]);
        $seriesDiscussion->update(['read_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $eventDiscussion,
            $event,
            $user,
            '<p>On the edition only</p>',
        );

        $this->assertSame(0, DiscussionPostCount::forSubject($series));
        $this->assertSame(1, DiscussionPostCount::forSubject($event));

        Livewire::actingAs($user)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'event_series',
                'discussableId' => $series->id,
            ])
            ->assertDontSee('On the edition only');
    }

    public function test_activity_series_discussion_is_separate_from_activity_discussion(): void
    {
        $user = User::factory()->create();
        $series = ActivitySeries::factory()->create(['created_by' => $user->id]);
        $activity = Activity::factory()->selfHosted()->create([
            'created_by' => $user->id,
            'activity_series_id' => $series->id,
        ]);

        $seriesDiscussion = app(DiscussionProvisionerService::class)->defaultFor($series);
        $activityDiscussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->assertNotSame($seriesDiscussion->id, $activityDiscussion->id);

        $activityDiscussion->update(['write_audience' => DiscussionAudience::Everyone]);
        $seriesDiscussion->update(['read_audience' => DiscussionAudience::Everyone]);

        app(DiscussionPostService::class)->create(
            $activityDiscussion,
            $activity,
            $user,
            '<p>On the session only</p>',
        );

        $this->assertSame(0, DiscussionPostCount::forSubject($series));
        $this->assertSame(1, DiscussionPostCount::forSubject($activity));

        Livewire::actingAs($user)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity_series',
                'discussableId' => $series->id,
            ])
            ->assertDontSee('On the session only');
    }

    public function test_public_group_owner_can_save_everyone_audiences(): void
    {
        $owner = User::factory()->create();
        $group = Group::factory()->public()->create(['created_by' => $owner->id]);

        $defaults = app(DiscussionDefaultAudienceService::class);
        $this->assertTrue($defaults->canOfferEveryoneRead($group));

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($group);

        $updated = app(DiscussionSettingsService::class)->updateAudiences(
            $discussion,
            $group,
            $owner,
            DiscussionAudience::Everyone,
            DiscussionAudience::Everyone,
        );

        $this->assertSame(DiscussionAudience::Everyone, $updated->fresh()->read_audience);
        $this->assertSame(DiscussionAudience::Everyone, $updated->fresh()->write_audience);
    }

    public function test_event_discussion_panel_hides_audience_settings(): void
    {
        $event = Event::factory()->public()->create();

        Livewire::test(DiscussionPanel::class, [
            'discussableType' => 'event',
            'discussableId' => $event->id,
        ])
            ->assertOk()
            ->assertViewHas('canShowAudienceSettings', false);
    }

    public function test_moderator_can_unhide_post(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        $post = app(DiscussionPostService::class)->create(
            $discussion,
            $activity,
            $host,
            '<p>Hidden soon</p>',
        );

        app(DiscussionPostService::class)->hide($post, $host);
        $this->assertNotNull($post->fresh()->hidden_at);

        app(DiscussionPostService::class)->restore($post->fresh(), $host);
        $this->assertNull($post->fresh()->hidden_at);
    }

    public function test_discussion_panel_opens_on_last_page_when_thread_spans_pages(): void
    {
        Config::set('discussions.posts_page_size', 2);

        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        DiscussionPost::factory()->count(4)->create([
            'discussion_id' => $discussion->id,
            'user_id' => $user->id,
        ]);

        Livewire::actingAs($user)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity',
                'discussableId' => $activity->id,
            ])
            ->assertSet('discussionPage', 2);
    }

    public function test_discussion_tab_label_shows_count_when_posts_exist(): void
    {
        $user = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $user->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        DiscussionPost::factory()->count(3)->create([
            'discussion_id' => $discussion->id,
            'user_id' => $user->id,
        ]);

        $this->assertSame(3, DiscussionPostCount::forSubject($activity));
        $this->assertStringContainsString('badge badge-primary', DiscussionTabLabel::forCount(3));
        $this->assertStringContainsString('>3<', DiscussionTabLabel::forCount(3));
    }

    public function test_user_contact_popover_includes_discussion_post_count(): void
    {
        $viewer = User::factory()->create();
        $author = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $author->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);
        $discussion->update(['write_audience' => DiscussionAudience::Everyone]);

        DiscussionPost::factory()->count(2)->create([
            'discussion_id' => $discussion->id,
            'user_id' => $author->id,
        ]);

        Livewire::actingAs($viewer)
            ->test(UserContactPopover::class, [
                'targetUserId' => $author->id,
            ])
            ->assertSee(__('ui.profile.contact_discussion_posts_stat'))
            ->assertSeeHtml('data-ui="user-contact-popover-discussion-post-count"')
            ->assertSee('2');
    }

    public function test_private_group_owner_can_save_everyone_audiences(): void
    {
        $owner = User::factory()->create();
        $group = Group::factory()->create(['created_by' => $owner->id]);

        $this->assertTrue(app(DiscussionDefaultAudienceService::class)->canOfferEveryoneRead($group));

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($group);

        $updated = app(DiscussionSettingsService::class)->updateAudiences(
            $discussion,
            $group,
            $owner,
            DiscussionAudience::Everyone,
            DiscussionAudience::Everyone,
        );

        $this->assertSame(DiscussionAudience::Everyone, $updated->fresh()->read_audience);
        $this->assertSame(DiscussionAudience::Everyone, $updated->fresh()->write_audience);
    }

    private function clearDiscussionRateLimits(User $user): void
    {
        RateLimiter::clear('discussion-post:minute:'.$user->id);
        RateLimiter::clear('discussion-post:burst:'.$user->id);
    }
}
