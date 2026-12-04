<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ActivityLogoSource;
use App\Enums\AvatarSource;
use App\Enums\EventLogoSource;
use App\Models\Activity;
use App\Models\Event;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Models\User;
use App\Services\ContentModerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AttachesFixtureMedia;
use Tests\Support\SeedsListingDefaultMedia;
use Tests\TestCase;

final class ContentModerationServiceTest extends TestCase
{
    use AttachesFixtureMedia;
    use RefreshDatabase;
    use SeedsListingDefaultMedia;

    #[Test]
    public function removing_activity_picture_clears_logo_source_and_uses_tag_fallback(): void
    {
        $activity = Activity::factory()->create([
            'logo_source' => ActivityLogoSource::Upload,
        ]);

        $this->attachTagSampleMedia($activity, collection: 'logo');

        $tag = Tag::factory()->create();
        $this->attachTagSampleMedia($tag);
        $activity->tags()->attach($tag->id);

        app(ContentModerationService::class)->removeActivityPicture($activity->fresh());

        $activity->refresh();

        $this->assertNull($activity->logo_source);
        $this->assertNull($activity->tag_media_id);
        $this->assertNull($activity->gallery_media_id);
        $this->assertNull($activity->getFirstMedia('logo'));
    }

    #[Test]
    public function updating_activity_name_preserves_slug(): void
    {
        $activity = Activity::factory()->create([
            'name' => 'Original title',
        ]);

        $originalSlug = $activity->slug;

        app(ContentModerationService::class)->updateActivityText(
            $activity,
            'Moderated title',
            'New description',
        );

        $activity->refresh();

        $this->assertSame('Moderated title', $activity->name);
        $this->assertSame('New description', $activity->description);
        $this->assertSame($originalSlug, $activity->slug);
    }

    #[Test]
    public function profile_placeholder_nickname_is_unique(): void
    {
        $user = User::factory()->create(['nickname' => 'offensive_name']);
        User::factory()->create(['nickname' => 'removed_'.$user->id]);

        app(ContentModerationService::class)->applyPlaceholderToProfile($user);

        $user->refresh();

        $this->assertSame('removed_'.$user->id.'_2', $user->nickname);
    }

    #[Test]
    public function removing_profile_picture_resets_avatar_source_to_generated(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'avatar_source' => AvatarSource::Uploaded,
        ]);

        $this->attachTagSampleMedia($user, collection: 'avatar');

        app(ContentModerationService::class)->removeProfilePicture($user->fresh(['profile']));

        $user->refresh();

        $this->assertSame(AvatarSource::Generated, $user->profile?->avatar_source);
        $this->assertNull($user->getFirstMedia('avatar'));
    }

    #[Test]
    public function removing_event_picture_clears_logo_source(): void
    {
        $event = Event::factory()->create([
            'logo_source' => EventLogoSource::Upload,
        ]);

        $this->attachTagSampleMedia($event, collection: 'logo');

        app(ContentModerationService::class)->removeEventPicture($event->fresh());

        $event->refresh();

        $this->assertNull($event->logo_source);
        $this->assertNull($event->listing_media_id);
        $this->assertNull($event->gallery_media_id);
    }

    #[Test]
    public function profile_preview_hides_generated_avatar_and_shows_user_chosen(): void
    {
        $moderation = app(ContentModerationService::class);

        $generated = User::factory()->create();
        $this->assertNull($moderation->profilePreviewImageUrl($generated->fresh(['profile'])));

        $uploaded = User::factory()->create();
        $uploaded->profile()->update([
            'avatar_source' => AvatarSource::Uploaded,
        ]);
        $this->attachTagSampleMedia($uploaded, collection: 'avatar');

        $url = $moderation->profilePreviewImageUrl($uploaded->fresh(['profile']));

        $this->assertNotNull($url);
        $this->assertStringNotContainsString('ui-avatars.com', $url);
    }

    #[Test]
    public function activity_preview_hides_tag_fallback_and_shows_user_chosen(): void
    {
        $moderation = app(ContentModerationService::class);

        $gameCategory = TagCategory::factory()->create(['key' => TagCategory::KEY_GAME]);
        $gameTag = Tag::factory()->create(['tag_category_id' => $gameCategory->id]);
        $this->attachTagSampleMedia($gameTag);

        $fallback = Activity::factory()->create([
            'logo_source' => null,
            'tag_media_id' => null,
        ]);
        $fallback->tags()->attach($gameTag->id);

        $this->assertNull(
            $moderation->activityPreviewImageUrl($fallback->fresh(Activity::listingCardEagerLoad())),
        );

        $uploaded = Activity::factory()->create([
            'logo_source' => ActivityLogoSource::Upload,
        ]);
        $this->attachTagSampleMedia($uploaded, collection: 'logo');

        $this->assertNotNull(
            $moderation->activityPreviewImageUrl($uploaded->fresh(Activity::listingCardEagerLoad())),
        );
    }

    #[Test]
    public function event_preview_hides_global_default_and_shows_user_chosen(): void
    {
        $this->seedListingDefaultMedia();

        $moderation = app(ContentModerationService::class);

        $fallback = Event::factory()->create([
            'logo_source' => null,
            'listing_media_id' => null,
        ]);

        $this->assertNull(
            $moderation->eventPreviewImageUrl($fallback->fresh(['listingMedia', 'galleryMedia', 'media'])),
        );

        $uploaded = Event::factory()->create([
            'logo_source' => EventLogoSource::Upload,
        ]);
        $this->attachTagSampleMedia($uploaded, collection: 'logo');

        $this->assertNotNull(
            $moderation->eventPreviewImageUrl($uploaded->fresh(['listingMedia', 'galleryMedia', 'media'])),
        );
    }

    #[Test]
    public function user_query_excludes_generated_avatars_and_includes_user_chosen(): void
    {
        $moderation = app(ContentModerationService::class);

        $generated = User::factory()->create();
        $uploaded = User::factory()->create();
        $uploaded->profile()->update([
            'avatar_source' => AvatarSource::Uploaded,
        ]);
        $this->attachTagSampleMedia($uploaded, collection: 'avatar');

        $ids = $moderation->constrainUsersWithChosenImage(User::query())
            ->pluck('id')
            ->all();

        $this->assertNotContains($generated->id, $ids);
        $this->assertContains($uploaded->id, $ids);
    }

    #[Test]
    public function activity_and_event_queries_require_chosen_logo_source(): void
    {
        $moderation = app(ContentModerationService::class);

        $activityFallback = Activity::factory()->create(['logo_source' => null]);
        $activityChosen = Activity::factory()->create(['logo_source' => ActivityLogoSource::Upload]);
        $eventFallback = Event::factory()->create(['logo_source' => null]);
        $eventChosen = Event::factory()->create(['logo_source' => EventLogoSource::Upload]);

        $activityIds = $moderation->constrainActivitiesWithChosenImage(Activity::query())
            ->pluck('id')
            ->all();
        $eventIds = $moderation->constrainEventsWithChosenImage(Event::query())
            ->pluck('id')
            ->all();

        $this->assertNotContains($activityFallback->id, $activityIds);
        $this->assertContains($activityChosen->id, $activityIds);
        $this->assertNotContains($eventFallback->id, $eventIds);
        $this->assertContains($eventChosen->id, $eventIds);
    }
}
