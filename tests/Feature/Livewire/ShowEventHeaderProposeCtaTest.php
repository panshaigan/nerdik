<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Events\ShowEvent;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Slot;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShowEventHeaderProposeCtaTest extends TestCase
{
    use RefreshDatabase;

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_event_shell_exposes_propose_scroll_cta_when_eligible(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));
        $user = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $user->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 20:00:00', 'UTC'),
        ]);

        $fallback = (string) __('ui.activities.propose_noun_fallback');
        $scrollLabel = __('ui.events.want_to_propose_activity', ['types' => $fallback]);

        Livewire::withoutLazyLoading()
            ->actingAs($user)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertViewHas('canShowPlanActivityProposalUi', true)
            ->assertSee($scrollLabel, false);
    }

    public function test_event_shell_uses_rpg_propose_noun_from_programme_slots(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));
        $user = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $user->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 20:00:00', 'UTC'),
        ]);
        $rpgType = ActivityType::query()->where('slug', ActivityType::SLUG_RPG)->first()
            ?? ActivityType::factory()->create(['slug' => ActivityType::SLUG_RPG]);
        $slot = Slot::factory()->create([
            'event_id' => $event->id,
            'activity_id' => null,
            'name' => 'RPG slot',
        ]);
        $slot->activityTypes()->sync([$rpgType->id]);

        $rpgNoun = (string) __('ui.activities.propose_nouns.rpg');
        $scrollLabel = __('ui.events.want_to_propose_activity', ['types' => $rpgNoun]);

        Livewire::withoutLazyLoading()
            ->actingAs($user)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertViewHas('proposalTypesPhrase', $rpgNoun)
            ->assertSee($scrollLabel, false);
    }

    public function test_event_shell_hides_propose_scroll_cta_when_not_eligible(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-11 12:00:00', 'UTC'));
        $user = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $user->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 20:00:00', 'UTC'),
        ]);

        $fallback = (string) __('ui.activities.propose_noun_fallback');
        $scrollLabel = __('ui.events.want_to_propose_activity', ['types' => $fallback]);

        Livewire::withoutLazyLoading()
            ->actingAs($user)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertViewHas('canShowPlanActivityProposalUi', false)
            ->assertDontSee($scrollLabel, false);
    }

    public function test_event_shell_exposes_host_propose_create_url_in_menu(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));
        $user = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $user->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
            'ends_at' => Carbon::parse('2026-05-10 20:00:00', 'UTC'),
        ]);

        $expectedCreatePath = route('activities.create', ['proposal_event_id' => $event->id], false);

        Livewire::withoutLazyLoading()
            ->actingAs($user)
            ->test(ShowEvent::class, ['event' => $event])
            ->assertSeeHtml($expectedCreatePath)
            ->assertSee(__('ui.proposals.propose_as_host'), false)
            ->assertSee(__('ui.proposals.propose_as_player'), false);
    }
}
