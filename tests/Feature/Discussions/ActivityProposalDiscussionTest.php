<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Enums\DiscussionNotificationReason;
use App\Livewire\ActivityProposals\ProposalDiscussionSheet;
use App\Livewire\ActivityProposals\ProposalIndex;
use App\Livewire\Discussions\DiscussionPanel;
use App\Livewire\Events\EventShowProposalsTab;
use App\Livewire\Events\ShowEvent;
use App\Livewire\Notifications\NotificationDropdown;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\ProposalDiscussionNotification;
use App\Services\Discussions\DiscussionAccessService;
use App\Services\Discussions\DiscussionDefaultAudienceService;
use App\Services\Discussions\DiscussionPostService;
use App\Services\Discussions\DiscussionProvisionerService;
use App\Support\Discussions\DiscussionSubjectUrl;
use App\Support\Discussions\ProposalDiscussionPresence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityProposalDiscussionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{host: User, organizer: User, event: Event, proposal: ActivityProposal}
     */
    private function hostProposalFixture(): array
    {
        $host = User::factory()->create();
        $organizer = User::factory()->create();
        $event = Event::factory()->create(['created_by' => $organizer->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $host->id]);

        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $host->id,
        ]);

        return compact('host', 'organizer', 'event', 'proposal');
    }

    public function test_defaults_are_private_context_audience(): void
    {
        $proposal = $this->hostProposalFixture()['proposal'];

        $defaults = app(DiscussionDefaultAudienceService::class)->defaultsFor($proposal);

        $this->assertSame(DiscussionAudience::Context, $defaults['read']);
        $this->assertSame(DiscussionAudience::Context, $defaults['write']);
        $this->assertFalse(app(DiscussionDefaultAudienceService::class)->canOfferEveryoneRead($proposal));
    }

    public function test_player_kind_cannot_be_provisioned(): void
    {
        $proposal = ActivityProposal::factory()->player()->create();

        $this->expectException(InvalidArgumentException::class);

        app(DiscussionProvisionerService::class)->defaultFor($proposal);
    }

    public function test_host_and_organizer_can_read_and_write(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);
        $access = app(DiscussionAccessService::class);

        $this->assertTrue($access->canReadDiscussion($discussion, $host));
        $this->assertTrue($access->canWriteDiscussion($discussion, $host));
        $this->assertTrue($access->canReadDiscussion($discussion, $organizer));
        $this->assertTrue($access->canWriteDiscussion($discussion, $organizer));
        $this->assertFalse($access->canManageSettings($proposal, $organizer));
    }

    public function test_stranger_cannot_read_proposal_discussion(): void
    {
        ['proposal' => $proposal] = $this->hostProposalFixture();
        $outsider = User::factory()->create();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        $this->assertFalse(app(DiscussionAccessService::class)->canReadDiscussion($discussion, $outsider));
    }

    public function test_open_sheet_skips_notification_for_messages_the_viewer_can_see(): void
    {
        Notification::fake();

        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        Livewire::actingAs($organizer)
            ->test(ProposalDiscussionSheet::class)
            ->call('openDiscussion', $proposal->id);

        $this->assertTrue(ProposalDiscussionPresence::isViewing($organizer, (int) $proposal->id));

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'While sheet open');

        Notification::assertNotSentTo($organizer, ProposalDiscussionNotification::class);
    }

    public function test_closing_sheet_allows_notification_for_later_messages(): void
    {
        Notification::fake();

        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        Livewire::actingAs($organizer)
            ->test(ProposalDiscussionSheet::class)
            ->call('openDiscussion', $proposal->id)
            ->call('closeDiscussion');

        $this->assertFalse(ProposalDiscussionPresence::isViewing($organizer, (int) $proposal->id));

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'After close');

        Notification::assertSentTo($organizer, ProposalDiscussionNotification::class);
    }

    public function test_mounting_discussion_panel_alone_does_not_suppress_notification(): void
    {
        Notification::fake();

        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        Livewire::actingAs($organizer)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity_proposal',
                'discussableId' => $proposal->id,
                'compactComposer' => true,
            ]);

        $this->assertFalse(ProposalDiscussionPresence::isViewing($organizer, (int) $proposal->id));

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Panel without sheet');

        Notification::assertSentTo($organizer, ProposalDiscussionNotification::class);
    }

    public function test_leave_presence_endpoint_clears_viewing_flag(): void
    {
        ['organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        ProposalDiscussionPresence::markViewing($organizer, (int) $proposal->id);

        $this->actingAs($organizer)
            ->post(route('activity-proposals.discussion.leave-presence', $proposal))
            ->assertNoContent();

        $this->assertFalse(ProposalDiscussionPresence::isViewing($organizer, (int) $proposal->id));
    }

    public function test_new_post_notifies_other_context_member(): void
    {
        Notification::fake();

        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Hello organizer');

        Notification::assertSentTo($organizer, ProposalDiscussionNotification::class);
        Notification::assertNotSentTo($host, ProposalDiscussionNotification::class);
    }

    public function test_livewire_submit_writes_in_app_notification_for_other_party(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        app(DiscussionProvisionerService::class)->defaultFor($proposal);

        Livewire::actingAs($host)
            ->test(DiscussionPanel::class, [
                'discussableType' => 'activity_proposal',
                'discussableId' => $proposal->id,
                'compactComposer' => true,
            ])
            ->call('submitPost', '<p>Hello from the sheet</p>')
            ->assertHasNoErrors();

        $organizer->refresh();
        $this->assertSame(1, $organizer->unreadNotifications()->count());
        $this->assertSame(
            'proposal_discussion',
            $organizer->unreadNotifications()->first()?->data['type'] ?? null,
        );
        $this->assertSame(0, $host->fresh()->unreadNotifications()->count());
    }

    public function test_proposal_notification_url_is_buildable(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);
        $post = app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Hello');

        $url = DiscussionSubjectUrl::forPost($post);

        $this->assertNotSame('', $url);
        $this->assertStringContainsString((string) $proposal->id, $url);
    }

    public function test_proposal_message_notifies_in_app_even_when_discussions_in_app_disabled(): void
    {
        Notification::fake();

        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        UserProfile::query()->updateOrCreate(
            ['user_id' => $organizer->id],
            [
                'notification_preferences' => [
                    'discussions' => [
                        'in_app' => false,
                        'email' => true,
                        'push' => false,
                    ],
                ],
            ],
        );
        $organizer->load('profile');

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Hello organizer');

        Notification::assertSentTo($organizer, ProposalDiscussionNotification::class);

        $notification = Notification::sent($organizer, ProposalDiscussionNotification::class)->first();
        $this->assertNotNull($notification);
        $this->assertContains('database', $notification->via($organizer));
        $this->assertContains('broadcast', $notification->via($organizer));
    }

    public function test_discussion_redirect_sends_organizer_to_event_proposals(): void
    {
        ['organizer' => $organizer, 'event' => $event, 'proposal' => $proposal] = $this->hostProposalFixture();

        $this->actingAs($organizer)
            ->get(route('activity-proposals.discussion', $proposal))
            ->assertRedirect(route('events.show', [
                'event' => $event,
                'tab' => 'proposals',
                'proposal_discussion' => $proposal->id,
            ]));
    }

    public function test_discussion_redirect_sends_host_to_my_proposals(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        $this->actingAs($host)
            ->get(route('activity-proposals.discussion', $proposal))
            ->assertRedirect(route('activity-proposals.index', [
                'proposal_discussion' => $proposal->id,
            ]));
    }

    public function test_organizer_can_open_proposal_discussion_from_inbox(): void
    {
        ['organizer' => $organizer, 'event' => $event, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($organizer)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('openProposalDiscussion', $proposal->id)
            ->assertDispatched('open-proposal-discussion');
    }

    public function test_opening_discussion_from_my_proposals_does_not_write_query_string(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($host)
            ->test(ProposalIndex::class)
            ->call('openProposalDiscussion', $proposal->id)
            ->assertSet('proposalDiscussionId', null)
            ->assertSet('proposalPostId', null);
    }

    public function test_closing_discussion_clears_deep_link_query_string(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($host)
            ->withQueryParams(['proposal_discussion' => $proposal->id, 'proposal_post' => 9])
            ->test(ProposalIndex::class)
            ->assertSet('proposalDiscussionId', $proposal->id)
            ->dispatch('proposal-discussion-closed')
            ->assertSet('proposalDiscussionId', null)
            ->assertSet('proposalPostId', null);
    }

    public function test_closing_event_discussion_clears_deep_link_query_string(): void
    {
        ['organizer' => $organizer, 'event' => $event, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($organizer)
            ->withQueryParams([
                'tab' => 'proposals',
                'proposal_discussion' => $proposal->id,
                'proposal_post' => 9,
            ])
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSet('proposal_discussion', $proposal->id)
            ->dispatch('proposal-discussion-closed')
            ->assertSet('proposal_discussion', null)
            ->assertSet('proposal_post', null);
    }

    public function test_discussion_sheet_opens_for_visible_proposal(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($host)
            ->test(ProposalDiscussionSheet::class)
            ->call('openDiscussion', $proposal->id)
            ->assertSet('modalOpen', true)
            ->assertSet('activeProposalId', $proposal->id)
            ->assertDispatched('proposal-discussion-opened');
    }

    public function test_open_from_event_does_not_reopen_an_already_open_sheet(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($host)
            ->test(ProposalDiscussionSheet::class, ['initialProposalId' => $proposal->id])
            ->assertSet('modalOpen', true)
            ->assertSet('activeProposalId', $proposal->id)
            ->call('openFromEvent', $proposal->id)
            ->assertSet('modalOpen', true)
            ->assertSet('activeProposalId', $proposal->id);
    }

    public function test_query_string_opens_sheet_for_host_on_my_proposals(): void
    {
        ['host' => $host, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($host)
            ->withQueryParams(['proposal_discussion' => $proposal->id])
            ->test(ProposalIndex::class)
            ->assertSet('proposalDiscussionId', $proposal->id);

        Livewire::actingAs($host)
            ->test(ProposalDiscussionSheet::class, ['initialProposalId' => $proposal->id])
            ->assertSet('modalOpen', true)
            ->assertSet('activeProposalId', $proposal->id);

        $this->actingAs($host)
            ->get(route('activity-proposals.index', ['proposal_discussion' => $proposal->id]))
            ->assertOk()
            ->assertSee('data-proposal-discussion-open="'.$proposal->id.'"', false)
            ->assertSee('data-proposal-discussion-sheet-open="1"', false)
            ->assertDontSee('data-ui="proposal-discussion-opening"', false);
    }

    public function test_query_string_opens_sheet_for_organizer_on_event_proposals(): void
    {
        ['organizer' => $organizer, 'event' => $event, 'proposal' => $proposal] = $this->hostProposalFixture();

        Livewire::actingAs($organizer)
            ->withQueryParams([
                'tab' => 'proposals',
                'proposal_discussion' => $proposal->id,
            ])
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSet('proposal_discussion', $proposal->id)
            ->assertSet('tab', 'proposals')
            ->assertNotDispatched('open-proposal-discussion');

        $this->actingAs($organizer)
            ->get(route('events.show', [
                'event' => $event,
                'tab' => 'proposals',
                'proposal_discussion' => $proposal->id,
            ]))
            ->assertOk()
            ->assertSee('data-proposal-discussion-open="'.$proposal->id.'"', false)
            ->assertSee('data-proposal-discussion-sheet-open="1"', false)
            ->assertDontSee('data-ui="proposal-discussion-opening"', false);
    }

    public function test_host_notification_click_redirects_to_discussion_url(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);
        $post = app(DiscussionPostService::class)->create($discussion, $proposal, $organizer, 'Hello host');

        $notification = $host->fresh()->unreadNotifications()->first();
        $this->assertNotNull($notification);

        $expectedUrl = DiscussionSubjectUrl::forPost($post);

        Livewire::actingAs($host)
            ->test(NotificationDropdown::class)
            ->assertSee(route('notifications.open', $notification->id), false);

        $this->actingAs($host)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect($expectedUrl);
    }

    public function test_host_notification_open_url_redirects_to_the_discussion(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);
        $post = app(DiscussionPostService::class)->create($discussion, $proposal, $organizer, 'Hello host');

        $notification = $host->fresh()->unreadNotifications()->first();
        $this->assertNotNull($notification);

        $this->actingAs($host)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect(DiscussionSubjectUrl::forPost($post));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_proposal_notification_payload_includes_toast_url_and_broadcast_type(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);
        $post = app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Hello organizer');

        $notification = new ProposalDiscussionNotification(
            $post,
            $host,
            DiscussionNotificationReason::Reply,
        );

        $this->assertSame('proposal_discussion', $notification->broadcastType());

        $payload = $notification->toArray($organizer);
        $this->assertSame('proposal_discussion', $payload['type']);
        $this->assertSame((int) $proposal->id, $payload['proposal_id']);
        $this->assertNotSame('', $payload['url']);
        $this->assertNotSame('', $payload['toast_title']);
        $this->assertStringContainsString((string) $proposal->id, (string) $payload['url']);
    }

    public function test_new_post_persists_database_notification_without_fake(): void
    {
        ['host' => $host, 'organizer' => $organizer, 'proposal' => $proposal] = $this->hostProposalFixture();

        $discussion = app(DiscussionProvisionerService::class)->defaultFor($proposal);

        app(DiscussionPostService::class)->create($discussion, $proposal, $host, 'Hello organizer');

        $this->assertSame(1, $organizer->fresh()->unreadNotifications()->count());
        $data = $organizer->unreadNotifications()->first()?->data ?? [];
        $this->assertSame('proposal_discussion', $data['type'] ?? null);
    }
}
