<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Browse;

use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagCategory;
use App\Models\TagTranslation;
use App\Support\Browse\BrowseTagSelectorPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BrowseTagSelectorPayloadTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function compact_payload_keeps_locale_labels_and_omits_aliases(): void
    {
        $category = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $tag = Tag::factory()->create(['tag_category_id' => $category->id, 'popularity_score' => 12]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => 'Vampire',
            'slug' => 'vampire',
        ]);
        TagTranslation::factory()->create([
            'tag_id' => $tag->id,
            'locale' => 'pl',
            'label' => 'Wampir',
            'slug' => 'wampir',
        ]);
        TagAlias::query()->create([
            'tag_id' => $tag->id,
            'locale' => 'en',
            'alias' => 'VtM',
        ]);

        $tag->load(['translations', 'aliases', 'tagCategory.translations']);

        $full = BrowseTagSelectorPayload::fromTag($tag, 'pl');
        $compact = BrowseTagSelectorPayload::fromTag($tag, 'pl', compact: true);

        $this->assertArrayHasKey('aliases', $full);
        $this->assertContains('VtM', $full['aliases']);
        $this->assertSame('Vampire', $full['labels']['en']);
        $this->assertSame('Wampir', $full['labels']['pl']);

        $this->assertArrayNotHasKey('aliases', $compact);
        $this->assertSame('Wampir', $compact['labels']['pl']);
        $this->assertSame('Vampire', $compact['labels']['en']);
        $this->assertCount(2, $compact['labels']);
        $this->assertSame(12, $compact['popularity_score']);
        $this->assertSame('wampir', $compact['slug']);
    }
}
