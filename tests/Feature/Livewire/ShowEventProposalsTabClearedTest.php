<?php

namespace Tests\Feature\Livewire;

use App\Enums\ActivityProposalStatus;
use App\Livewire\Events\EventShowProposalsTab;
use App\Livewire\Events\ShowEvent;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\User;
use App\Notifications\ProposalRejectedNotification;
use App\Services\EventShowReadCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventProposalsTabClearedTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_switches_to_plan_when_proposals_tab_has_no_pending(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);

        $shell = Livewire::actingAs($owner)
            ->withQueryParams(['tab' => 'proposals'])
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSet('tab', 'plan');

        $this->assertContains('plan', $shell->get('mountedTabs'));
    }

    public function test_clearing_last_pending_proposal_switches_shell_to_plan_tab(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $proposer->id]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $shell = Livewire::actingAs($owner)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSet('tab', 'proposals');

        Livewire::actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('rejectPendingProposal', $proposal->id)
            ->assertHasNoErrors()
            ->assertDispatched('event-show-shell-refresh');

        $this->assertFalse(app(EventShowReadCache::class)->hasPendingProposals((int) $event->id));

        $shell->call('refreshShellFromNestedTabs')
            ->assertSet('tab', 'plan')
            ->assertDontSee(__('ui.events.show_proposals'));

        $this->assertContains('plan', $shell->get('mountedTabs'));
    }

    public function test_ignore_pending_proposal_hides_without_notification(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $proposer->id]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        Livewire::actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('ignorePendingProposal', $proposal->id)
            ->assertHasNoErrors()
            ->assertDispatched('event-show-shell-refresh');

        $fresh = $proposal->fresh();
        $this->assertSame(ActivityProposalStatus::Pending, $fresh->status);
        $this->assertNotNull($fresh->ignored_at);
        Notification::assertNotSentTo($proposer, ProposalRejectedNotification::class);
    }

    public function test_ignoring_last_pending_keeps_proposals_tab_when_ignored_rows_remain(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $proposer->id]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
        ]);

        $cache = app(EventShowReadCache::class);

        $shell = Livewire::actingAs($owner)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSet('tab', 'proposals');

        Livewire::actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('ignorePendingProposal', $proposal->id);

        $this->assertFalse($cache->hasPendingProposals((int) $event->id));
        $this->assertTrue($cache->hasOrganizerProposalInbox((int) $event->id));

        $shell->call('refreshShellFromNestedTabs')
            ->assertSet('tab', 'proposals')
            ->assertViewHas('hasOrganizerProposalInbox', true);
    }

    public function test_only_ignored_proposals_open_ignored_list_by_default(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $proposer->id]);
        ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
            'ignored_at' => now(),
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->assertSet('showIgnoredProposals', true);
    }

    public function test_unignore_restores_proposal_to_pending_inbox(): void
    {
        $owner = User::factory()->create();
        $proposer = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $activity = Activity::factory()->proposed()->create(['created_by' => $proposer->id]);
        $proposal = ActivityProposal::factory()->create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => $proposer->id,
            'status' => ActivityProposalStatus::Pending,
            'ignored_at' => now(),
        ]);

        Livewire::actingAs($owner)
            ->test(EventShowProposalsTab::class, ['eventId' => $event->id])
            ->call('unignoreProposal', $proposal->id)
            ->assertHasNoErrors()
            ->assertNotDispatched('event-show-shell-refresh');

        $fresh = $proposal->fresh();
        $this->assertNull($fresh->ignored_at);
        $this->assertTrue(app(EventShowReadCache::class)->hasPendingProposals((int) $event->id));
    }
}
