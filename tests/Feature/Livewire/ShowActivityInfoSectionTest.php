<?php

declare(strict_types=1);

namespace Tests\Feature\Livewire;

use App\Livewire\Activities\ShowActivity;
use App\Models\Activity;
use App\Models\ActivityWaitlistEntry;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ShowActivityInfoSectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_info_section_with_badges_and_participant_stats(): void
    {
        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $triggerCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_TRIGGER]);
        $gameTag = Tag::factory()->for($gameCategory, 'tagCategory')->create();
        $triggerTag = Tag::factory()->for($triggerCategory, 'tagCategory')->create();
        TagTranslation::factory()->create(['tag_id' => $gameTag->id, 'locale' => 'en', 'label' => 'Blades in the Dark']);
        TagTranslation::factory()->create(['tag_id' => $triggerTag->id, 'locale' => 'en', 'label' => 'Mental Illness']);

        $activity = Activity::factory()->selfHosted()->create([
            'max_participants' => 4,
        ]);
        $activity->tags()->attach([$gameTag->id, $triggerTag->id]);

        $html = Livewire::test(ShowActivity::class, ['activity' => $activity])->html();

        $this->assertStringContainsString('data-ui="activity-show-info-section"', $html);
        $this->assertStringContainsString('data-ui="activity-show-participants-stat"', $html);
        $this->assertStringNotContainsString('data-ui="activity-show-waitlist-stat"', $html);
        $this->assertStringContainsString('data-ui="activity-show-interest-count"', $html);
        $this->assertStringContainsString('0 / 4', $html);
        $this->assertStringContainsString('Blades in the Dark', $html);
        $this->assertStringContainsString('Mental Illness', $html);
    }

    #[Test]
    public function it_renders_waitlist_stat_next_to_participants_when_waitlist_is_not_empty(): void
    {
        $activity = Activity::factory()->selfHosted()->create([
            'max_participants' => 4,
        ]);
        ActivityWaitlistEntry::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => User::factory()->create()->id,
            'position' => 1,
        ]);
        ActivityWaitlistEntry::factory()->create([
            'activity_id' => $activity->id,
            'user_id' => User::factory()->create()->id,
            'position' => 2,
        ]);

        $html = Livewire::test(ShowActivity::class, ['activity' => $activity->fresh(['participants', 'waitlist'])])->html();

        $this->assertStringContainsString('data-ui="activity-show-participants-stat"', $html);
        $this->assertStringContainsString('data-ui="activity-show-waitlist-stat"', $html);
        $this->assertStringContainsString(__('ui.activities.show_waitlist'), $html);
        $this->assertStringContainsString('>2</', $html);
    }
}
