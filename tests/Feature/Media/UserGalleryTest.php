<?php

declare(strict_types=1);

namespace Tests\Feature\Media;

use App\Actions\Media\DeleteUserGalleryImage;
use App\Actions\Media\StoreUserGalleryImage;
use App\Enums\ActivityLogoSource;
use App\Enums\AvatarSource;
use App\Enums\EventLogoSource;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Support\Media\UserGalleryCatalog;
use App\Support\Ui\EventListingImageResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('slow')]
final class UserGalleryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function user_can_store_and_list_gallery_images(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('cover.jpg', 800, 450);

        $media = app(StoreUserGalleryImage::class)($user, $file, 1280, 720);

        $this->assertSame(UserGalleryCatalog::COLLECTION, $media->collection_name);
        $this->assertSame($user->id, (int) $media->model_id);

        $catalog = app(UserGalleryCatalog::class)->forUser($user->fresh());
        $this->assertCount(1, $catalog);
        $this->assertSame((int) $media->id, $catalog[0]['media_id']);
        $this->assertTrue(app(UserGalleryCatalog::class)->mediaBelongsToUser((int) $media->id, $user));
    }

    #[Test]
    public function store_persists_optional_source_image_and_delete_removes_it(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $file = UploadedFile::fake()->image('cover.jpg', 800, 450);
        $source = UploadedFile::fake()->image('original.jpg', 640, 360);

        $media = app(StoreUserGalleryImage::class)($user, $file, 1280, 720, $source);
        $media->refresh();

        $sourcePath = $media->getCustomProperty(UserGalleryCatalog::SOURCE_PATH_PROPERTY);
        $this->assertIsString($sourcePath);
        $this->assertSame(UserGalleryCatalog::sourceRelativePath((int) $media->id), $sourcePath);
        Storage::disk('public')->assertExists($sourcePath);

        $catalog = app(UserGalleryCatalog::class);
        $this->assertNotNull($catalog->sourceUrl($media));

        app(DeleteUserGalleryImage::class)($user, (int) $media->id);

        Storage::disk('public')->assertMissing($sourcePath);
        $this->assertNull($catalog->findForUser((int) $media->id, $user));
    }

    #[Test]
    public function user_cannot_delete_another_users_gallery_image(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $media = app(StoreUserGalleryImage::class)(
            $owner,
            UploadedFile::fake()->image('cover.jpg', 800, 450),
            1280,
            720,
        );

        $this->expectException(AuthorizationException::class);
        app(DeleteUserGalleryImage::class)($other, (int) $media->id);
    }

    #[Test]
    public function deleting_gallery_image_nulls_event_and_avatar_references(): void
    {
        Storage::fake('public');
        $user = User::factory()->organizer()->create();
        $media = app(StoreUserGalleryImage::class)(
            $user,
            UploadedFile::fake()->image('cover.jpg', 800, 450),
            1280,
            720,
        );

        $event = Event::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'logo_source' => EventLogoSource::Gallery,
            'gallery_media_id' => $media->id,
            'listing_media_id' => null,
            'logo_path' => null,
        ]);

        $profile = $user->profile()->firstOrCreate();
        $profile->forceFill([
            'avatar_source' => AvatarSource::Gallery,
            'gallery_media_id' => $media->id,
        ])->save();

        app(DeleteUserGalleryImage::class)($user, (int) $media->id);

        $event->refresh();
        $profile->refresh();

        $this->assertNull($event->gallery_media_id);
        $this->assertNull($profile->gallery_media_id);
        $this->assertFalse(
            app(EventListingImageResolver::class)->resolve($event->fresh())->hasDisplayableImage()
        );
    }

    #[Test]
    public function profile_gallery_component_can_upload_and_delete(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('profile.manage-gallery-form')
            ->set('croppedLogo', UploadedFile::fake()->image('gallery.jpg', 800, 450))
            ->call('uploadImage')
            ->assertHasNoErrors();

        $this->assertCount(1, $user->fresh()->getMedia(UserGalleryCatalog::COLLECTION));
        $mediaId = (int) $user->fresh()->getMedia(UserGalleryCatalog::COLLECTION)->first()->id;

        Volt::test('profile.manage-gallery-form')
            ->call('confirmDelete', $mediaId)
            ->assertSet('confirmingDelete', true)
            ->assertSet('confirmingDeleteMediaId', $mediaId)
            ->assertSet('deleteConfirmMessage', __('ui.profile.gallery_delete_modal_message'))
            ->call('deleteImage')
            ->assertSet('confirmingDelete', false)
            ->assertHasNoErrors();

        $this->assertCount(0, $user->fresh()->getMedia(UserGalleryCatalog::COLLECTION));
    }

    #[Test]
    public function profile_gallery_delete_confirm_lists_activity_and_event_usage(): void
    {
        Storage::fake('public');
        $user = User::factory()->organizer()->create();
        $media = app(StoreUserGalleryImage::class)(
            $user,
            UploadedFile::fake()->image('cover.jpg', 800, 450),
            1280,
            720,
        );

        Event::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'logo_source' => EventLogoSource::Gallery,
            'gallery_media_id' => $media->id,
            'listing_media_id' => null,
            'logo_path' => null,
        ]);
        Activity::factory()->create([
            'created_by' => $user->id,
            'updated_by' => $user->id,
            'logo_source' => ActivityLogoSource::Gallery,
            'gallery_media_id' => $media->id,
            'tag_media_id' => null,
            'logo_path' => null,
        ]);

        $profile = $user->profile()->firstOrCreate();
        $profile->forceFill([
            'avatar_source' => AvatarSource::Gallery,
            'gallery_media_id' => $media->id,
        ])->save();

        $catalog = app(UserGalleryCatalog::class);
        $expectedMessage = $catalog->deleteConfirmMessage(
            $catalog->usageCounts((int) $media->id, $user->fresh()),
        );

        $this->assertSame([
            'events' => 1,
            'activities' => 1,
            'avatar' => true,
        ], $catalog->usageCounts((int) $media->id, $user->fresh()));

        $this->actingAs($user);

        Volt::test('profile.manage-gallery-form')
            ->call('confirmDelete', (int) $media->id)
            ->assertSet('confirmingDelete', true)
            ->assertSet('deleteConfirmMessage', $expectedMessage);

        $this->assertStringContainsString(
            __('ui.profile.gallery_delete_modal_used_by', [
                'usage' => trans_choice('ui.profile.gallery_delete_usage_activities', 1, ['count' => 1])
                    .__('ui.profile.gallery_delete_usage_join')
                    .trans_choice('ui.profile.gallery_delete_usage_events', 1, ['count' => 1]),
            ]),
            $expectedMessage,
        );
        $this->assertStringContainsString(__('ui.profile.gallery_delete_modal_avatar'), $expectedMessage);
    }

    #[Test]
    public function profile_gallery_paginates_images(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $store = app(StoreUserGalleryImage::class);

        $mediaIds = [];
        for ($i = 0; $i < UserGalleryCatalog::PROFILE_PAGE_SIZE + 1; $i++) {
            $media = $store(
                $user,
                UploadedFile::fake()->image("gallery-{$i}.jpg", 800, 450),
                1280,
                720,
            );
            $mediaIds[] = (int) $media->id;
        }

        // Newest first: last uploaded is first on page 1; earliest is alone on page 2.
        $newestId = $mediaIds[UserGalleryCatalog::PROFILE_PAGE_SIZE];
        $oldestId = $mediaIds[0];

        $this->actingAs($user);

        Volt::test('profile.manage-gallery-form')
            ->assertSeeHtml('wire:key="gallery-media-'.$newestId.'"')
            ->assertDontSeeHtml('wire:key="gallery-media-'.$oldestId.'"')
            ->call('gotoPage', 2)
            ->assertSeeHtml('wire:key="gallery-media-'.$oldestId.'"')
            ->assertDontSeeHtml('wire:key="gallery-media-'.$newestId.'"');
    }

    #[Test]
    public function is_allowed_gallery_media_id_accepts_own_or_currently_attached(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create();
        $editor = User::factory()->create();
        $owned = app(StoreUserGalleryImage::class)(
            $owner,
            UploadedFile::fake()->image('owner.jpg', 800, 450),
            1280,
            720,
        );
        $foreign = app(StoreUserGalleryImage::class)(
            $owner,
            UploadedFile::fake()->image('other.jpg', 800, 450),
            1280,
            720,
        );
        $editorOwn = app(StoreUserGalleryImage::class)(
            $editor,
            UploadedFile::fake()->image('editor.jpg', 800, 450),
            1280,
            720,
        );

        $catalog = app(UserGalleryCatalog::class);

        $this->assertTrue($catalog->isAllowedGalleryMediaId((int) $editorOwn->id, $editor));
        $this->assertTrue($catalog->isAllowedGalleryMediaId((int) $owned->id, $editor, (int) $owned->id));
        $this->assertFalse($catalog->isAllowedGalleryMediaId((int) $foreign->id, $editor, (int) $owned->id));
        $this->assertFalse($catalog->isAllowedGalleryMediaId((int) $owned->id, $editor));
    }
}
