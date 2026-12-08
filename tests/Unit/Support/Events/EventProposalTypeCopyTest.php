<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Events;

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Slot;
use App\Support\Events\EventProposalTypeCopy;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EventProposalTypeCopyTest extends TestCase
{
    private EventProposalTypeCopy $copy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->copy = new EventProposalTypeCopy;
    }

    #[Test]
    public function it_returns_fallback_when_there_are_no_slots(): void
    {
        $phrase = $this->copy->typesPhraseForSlots(collect());

        $this->assertSame(__('ui.activities.propose_noun_fallback'), $phrase);
    }

    #[Test]
    public function it_returns_fallback_when_every_slot_accepts_any_type_and_is_empty(): void
    {
        $slot = new Slot;
        $slot->setRelation('activityTypes', collect());
        $slot->setRelation('activity', null);

        $phrase = $this->copy->typesPhraseForSlots(collect([$slot]));

        $this->assertSame(__('ui.activities.propose_noun_fallback'), $phrase);
    }

    #[Test]
    public function it_uses_rpg_propose_noun_when_a_slot_allows_rpg_only(): void
    {
        $slot = $this->slotWithTypeSlugs(['rpg']);

        $phrase = $this->copy->typesPhraseForSlots(collect([$slot]));

        $this->assertSame(__('ui.activities.propose_nouns.rpg'), $phrase);
    }

    #[Test]
    public function it_still_uses_rpg_noun_when_mixed_with_an_unrestricted_empty_slot(): void
    {
        $unrestricted = new Slot;
        $unrestricted->setRelation('activityTypes', collect());
        $unrestricted->setRelation('activity', null);

        $rpgSlot = $this->slotWithTypeSlugs(['rpg']);

        $phrase = $this->copy->typesPhraseForSlots(collect([$unrestricted, $rpgSlot]));

        $this->assertSame(__('ui.activities.propose_nouns.rpg'), $phrase);
    }

    #[Test]
    public function it_uses_occupied_activity_type_when_slot_has_no_allowed_types(): void
    {
        $rpgType = new ActivityType(['slug' => ActivityType::SLUG_RPG]);
        $activity = new Activity;
        $activity->setRelation('activityType', $rpgType);

        $slot = new Slot;
        $slot->setRelation('activityTypes', collect());
        $slot->setRelation('activity', $activity);

        $phrase = $this->copy->typesPhraseForSlots(collect([$slot]));

        $this->assertSame(__('ui.activities.propose_nouns.rpg'), $phrase);
    }

    #[Test]
    public function it_deduplicates_board_and_card_into_one_game_noun(): void
    {
        $slot = $this->slotWithTypeSlugs(['board', 'card']);

        $phrase = $this->copy->typesPhraseForSlots(collect([$slot]));

        $this->assertSame(__('ui.activities.propose_nouns.board'), $phrase);
    }

    #[Test]
    public function it_joins_three_distinct_nouns(): void
    {
        $slots = collect([
            $this->slotWithTypeSlugs(['rpg']),
            $this->slotWithTypeSlugs(['board']),
            $this->slotWithTypeSlugs(['workshop']),
        ]);

        $phrase = $this->copy->typesPhraseForSlots($slots);

        $this->assertSame(
            __('ui.events.propose_types_triple', [
                'first' => __('ui.activities.propose_nouns.rpg'),
                'second' => __('ui.activities.propose_nouns.board'),
                'third' => __('ui.activities.propose_nouns.workshop'),
            ]),
            $phrase,
        );
    }

    #[Test]
    public function it_lists_three_nouns_and_overflow_when_more_types_exist(): void
    {
        $slots = collect([
            $this->slotWithTypeSlugs(['rpg']),
            $this->slotWithTypeSlugs(['board']),
            $this->slotWithTypeSlugs(['workshop']),
            $this->slotWithTypeSlugs(['lecture']),
        ]);

        $phrase = $this->copy->typesPhraseForSlots($slots);

        $expected = trim(__('ui.events.propose_types_triple', [
            'first' => __('ui.activities.propose_nouns.rpg'),
            'second' => __('ui.activities.propose_nouns.board'),
            'third' => __('ui.activities.propose_nouns.lecture'),
        ]).' '.__('ui.events.propose_types_overflow'));

        $this->assertSame($expected, $phrase);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function slotWithTypeSlugs(array $slugs): Slot
    {
        $slot = new Slot;
        $slot->setRelation('activity', null);
        $types = Collection::make($slugs)->map(
            fn (string $slug): ActivityType => new ActivityType(['slug' => $slug]),
        );
        $slot->setRelation('activityTypes', $types);

        return $slot;
    }
}
