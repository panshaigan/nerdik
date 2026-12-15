<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Filament\Admin\Resources\Tags\Pages\EditTag;
use App\Filament\Admin\Resources\Tags\Pages\ListTags;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TagFilamentTranslationLabelsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function tags_table_shows_english_and_polish_translation_labels(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->createMany([
            ['locale' => 'en', 'label' => 'Death'],
            ['locale' => 'pl', 'label' => 'Śmierć'],
        ]);

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->assertTableColumnStateSet('label_en', 'Death', $tag)
            ->assertTableColumnStateSet('label_pl', 'Śmierć', $tag);
    }

    #[Test]
    public function tags_table_shows_empty_english_when_english_translation_is_missing(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->create([
            'locale' => 'pl',
            'label' => 'Śmierć',
        ]);

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->assertTableColumnStateSet('label_en', '', $tag)
            ->assertTableColumnStateSet('label_pl', 'Śmierć', $tag);
    }

    #[Test]
    public function tags_table_updates_english_and_polish_translation_labels_inline(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->create([
            'locale' => 'en',
            'label' => 'Death',
        ]);

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->call('updateTableColumnState', 'label_en', (string) $tag->getKey(), 'Doom')
            ->call('updateTableColumnState', 'label_pl', (string) $tag->getKey(), 'Zagłada');

        $tag->refresh()->load('translations');

        $this->assertSame('Doom', $tag->translationLabel('en'));
        $this->assertSame('Zagłada', $tag->translationLabel('pl'));
        $this->assertDatabaseHas('tag_translations', [
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => 'Doom',
        ]);
        $this->assertDatabaseHas('tag_translations', [
            'tag_id' => $tag->id,
            'locale' => 'pl',
            'label' => 'Zagłada',
        ]);
    }

    #[Test]
    public function tags_table_creates_missing_translation_when_edited_inline(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->assertTableColumnStateSet('label_en', '', $tag)
            ->call('updateTableColumnState', 'label_en', (string) $tag->getKey(), 'Fresh Tag');

        $this->assertDatabaseHas('tag_translations', [
            'tag_id' => $tag->id,
            'locale' => 'en',
            'label' => 'Fresh Tag',
        ]);
    }

    #[Test]
    public function tags_table_clears_translation_when_inline_label_is_emptied(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->create([
            'locale' => 'en',
            'label' => 'Death',
        ]);

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->call('updateTableColumnState', 'label_en', (string) $tag->getKey(), '');

        $this->assertDatabaseMissing('tag_translations', [
            'tag_id' => $tag->id,
            'locale' => 'en',
        ]);
    }

    #[Test]
    public function tags_table_updates_category_inline(): void
    {
        $admin = User::factory()->admin()->create();
        $originalCategory = TagCategory::factory()->create(['key' => 'genre']);
        $newCategory = TagCategory::factory()->create(['key' => 'mechanic']);
        $newCategory->translations()->create([
            'locale' => 'en',
            'label' => 'Mechanic',
        ]);
        $tag = Tag::factory()->create([
            'tag_category_id' => $originalCategory->id,
        ]);

        Livewire::actingAs($admin)
            ->test(ListTags::class)
            ->assertTableColumnStateSet('tag_category_id', $originalCategory->id, $tag)
            ->call('updateTableColumnState', 'tag_category_id', (string) $tag->getKey(), (string) $newCategory->id);

        $this->assertSame($newCategory->id, $tag->fresh()->tag_category_id);
    }

    #[Test]
    public function edit_tag_page_title_shows_both_labels_when_they_differ(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->createMany([
            ['locale' => 'en', 'label' => 'Death'],
            ['locale' => 'pl', 'label' => 'Śmierć'],
        ]);

        Livewire::actingAs($admin)
            ->test(EditTag::class, ['record' => $tag->id])
            ->assertSee('Edit Death / Śmierć');
    }

    #[Test]
    public function edit_tag_page_title_shows_single_label_when_only_one_locale_exists(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();
        $tag->translations()->create([
            'locale' => 'en',
            'label' => 'Death',
        ]);

        Livewire::actingAs($admin)
            ->test(EditTag::class, ['record' => $tag->id])
            ->assertSee('Edit Death')
            ->assertDontSee('Edit Death / Death');
    }

    #[Test]
    public function edit_tag_page_title_falls_back_to_id_when_no_translations_exist(): void
    {
        $admin = User::factory()->admin()->create();
        $tag = Tag::factory()->create();

        Livewire::actingAs($admin)
            ->test(EditTag::class, ['record' => $tag->id])
            ->assertSee('Edit #'.$tag->getKey());
    }
}
