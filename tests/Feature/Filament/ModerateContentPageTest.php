<?php

declare(strict_types=1);

namespace Tests\Feature\Filament;

use App\Enums\ActivityLogoSource;
use App\Enums\AvatarSource;
use App\Filament\Admin\Pages\ModerateContent;
use App\Models\Activity;
use App\Models\DiscussionPost;
use App\Models\DiscussionReport;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AttachesFixtureMedia;
use Tests\TestCase;

final class ModerateContentPageTest extends TestCase
{
    use AttachesFixtureMedia;
    use RefreshDatabase;

    #[Test]
    public function admin_can_open_content_moderation_page(): void
    {
        $admin = User::factory()->admin()->create();
        $activity = Activity::factory()->create([
            'name' => 'Moderation target activity',
            'logo_source' => ActivityLogoSource::Upload,
        ]);
        $this->attachTagSampleMedia($activity, collection: 'logo');

        Livewire::actingAs($admin)
            ->test(ModerateContent::class)
            ->set('activeTab', 'activities')
            ->assertOk()
            ->assertCanSeeTableRecords([$activity]);
    }

    #[Test]
    public function profiles_tab_lists_only_users_with_chosen_images(): void
    {
        $admin = User::factory()->admin()->create();

        $generated = User::factory()->create(['nickname' => 'initials_only']);
        $uploaded = User::factory()->create(['nickname' => 'custom_avatar']);
        $uploaded->profile()->update([
            'avatar_source' => AvatarSource::Uploaded,
        ]);
        $this->attachTagSampleMedia($uploaded, collection: 'avatar');

        Livewire::actingAs($admin)
            ->test(ModerateContent::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$uploaded])
            ->assertCanNotSeeTableRecords([$generated]);
    }

    #[Test]
    public function activities_tab_excludes_records_without_chosen_logo(): void
    {
        $admin = User::factory()->admin()->create();
        $fallback = Activity::factory()->create([
            'name' => 'Fallback only activity',
            'logo_source' => null,
        ]);
        $chosen = Activity::factory()->create([
            'name' => 'Chosen logo activity',
            'logo_source' => ActivityLogoSource::Upload,
        ]);
        $this->attachTagSampleMedia($chosen, collection: 'logo');

        Livewire::actingAs($admin)
            ->test(ModerateContent::class)
            ->set('activeTab', 'activities')
            ->assertOk()
            ->assertCanSeeTableRecords([$chosen])
            ->assertCanNotSeeTableRecords([$fallback]);
    }

    #[Test]
    public function reported_posts_tab_opens_message_content_from_the_row(): void
    {
        $admin = User::factory()->admin()->create();
        $post = DiscussionPost::factory()->create([
            'body' => '<p>Unique reported message body</p>',
        ]);
        DiscussionReport::factory()->create([
            'post_id' => $post->id,
            'note' => 'Looks like spam',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(ModerateContent::class)
            ->set('activeTab', 'discussions')
            ->assertOk()
            ->assertCanSeeTableRecords([$post])
            ->assertSee('Unique reported message body')
            ->mountAction(TestAction::make('view')->table($post))
            ->assertActionMounted(TestAction::make('view')->table($post));

        $modalHtml = $component->getMountedActionModalHtml();

        $this->assertStringContainsString('Unique reported message body', $modalHtml);
        $this->assertStringContainsString('Looks like spam', $modalHtml);
    }

    #[Test]
    public function non_admin_cannot_open_content_moderation_page(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->get(ModerateContent::getUrl())
            ->assertNotFound();
    }
}
