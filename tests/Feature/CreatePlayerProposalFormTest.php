<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\ActivityProposals\CreatePlayerProposalForm;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagRelation;
use App\Models\TagTranslation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CreatePlayerProposalFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_save_uses_game_tag_when_lower_id_related_tag_is_also_in_tag_ids(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);

        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $genreCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GENRE]);

        $relatedGenre = Tag::factory()->for($genreCategory, 'tagCategory')->create();
        $gameTag = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        TagTranslation::query()->create([
            'tag_id' => $gameTag->id,
            'locale' => 'en',
            'label' => 'Tales from the Loop',
        ]);

        if ((int) $relatedGenre->id > (int) $gameTag->id) {
            $relatedGenre->delete();
            $relatedGenre = Tag::factory()->for($genreCategory, 'tagCategory')->create();
        }

        TagRelation::query()->create([
            'tag_id' => $gameTag->id,
            'related_tag_id' => $relatedGenre->id,
        ]);

        Livewire::withoutLazyLoading()
            ->actingAs($player)
            ->test(CreatePlayerProposalForm::class, ['eventId' => (int) $event->id])
            ->set('tag_ids', [(int) $relatedGenre->id, (int) $gameTag->id])
            ->call('save')
            ->assertHasNoErrors();

        $proposal = ActivityProposal::query()
            ->where('event_id', $event->id)
            ->where('created_by', $player->id)
            ->first();

        $this->assertNotNull($proposal);
        $this->assertSame((int) $gameTag->id, (int) $proposal->tag_id);
    }

    public function test_save_rejects_more_than_one_game_tag(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);

        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $gameA = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        $gameB = Tag::factory()->for($gameCategory, 'tagCategory')->create();

        Livewire::withoutLazyLoading()
            ->actingAs($player)
            ->test(CreatePlayerProposalForm::class, ['eventId' => (int) $event->id])
            ->set('tag_ids', [(int) $gameA->id, (int) $gameB->id])
            ->call('save');

        $this->assertSame(0, ActivityProposal::query()->where('event_id', $event->id)->count());
    }

    public function test_open_player_proposal_event_opens_modal(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-05-01 12:00:00', 'UTC'));

        $owner = User::factory()->create();
        $player = User::factory()->create();
        $event = Event::factory()->public()->create([
            'created_by' => $owner->id,
            'starts_at' => Carbon::parse('2026-05-10 12:00:00', 'UTC'),
        ]);

        Livewire::actingAs($player)
            ->test(CreatePlayerProposalForm::class, ['eventId' => (int) $event->id])
            ->assertSet('modalOpen', false)
            ->dispatch('open-player-proposal', eventId: (int) $event->id)
            ->assertSet('modalOpen', true);

        Carbon::setTestNow();
    }
}
