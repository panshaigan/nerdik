<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ui;

use App\Actions\Events\StoreUploadedEventLogo;
use App\Actions\Seeders\AttachModelMediaFromPublic;
use App\Enums\EventLogoSource;
use App\Models\ActivityType;
use App\Models\Event;
use App\Support\Events\EventDefaultImageCatalog;
use App\Support\Ui\EventListingImageResolver;
use Database\Seeders\ActivityTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SeedsListingDefaultMedia;
use Tests\TestCase;

final class EventListingImageResolverTest extends TestCase
{
    use RefreshDatabase;
    use SeedsListingDefaultMedia;

    #[Test]
    public function it_uses_seeded_event_listing_default_media(): void
    {
        $this->seedListingDefaultMedia();

        $picture = app(EventListingImageResolver::class)->resolve();

        $this->assertNotNull($picture->sources);
        $this->assertTrue($picture->hasDisplayableImage());
    }

    #[Test]
    public function it_memoizes_default_listing_media_within_the_same_request(): void
    {
        $this->seedListingDefaultMedia();

        $resolver = app(EventListingImageResolver::class);
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $first = $resolver->resolve();
        $afterFirst = $queryCount;
        $second = $resolver->resolve();

        $this->assertTrue($first->hasDisplayableImage());
        $this->assertTrue($second->hasDisplayableImage());
        $this->assertSame($afterFirst, $queryCount);
    }

    #[Test]
    public function it_returns_empty_picture_when_no_seeded_media(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        $picture = app(EventListingImageResolver::class)->resolve();

        $this->assertFalse($picture->hasDisplayableImage());
        $this->assertNull($picture->sources);
    }

    #[Test]
    public function seeded_event_default_is_attached_to_event_listing_collection(): void
    {
        $this->seed(ActivityTypeSeeder::class);

        $rpgType = ActivityType::findBySlug(ActivityType::SLUG_RPG);
        $this->assertNotNull($rpgType);

        app(AttachModelMediaFromPublic::class)->attachFile(
            $rpgType,
            base_path('tests/fixtures/tag-sample.jpg'),
            'tests/fixtures/test-event-default.jpg',
            collection: EventListingImageResolver::EVENT_LISTING_COLLECTION,
        );

        $picture = app(EventListingImageResolver::class)->resolve();

        $this->assertNotNull($picture->sources);
        $this->assertCount(1, $rpgType->refresh()->getMedia(EventListingImageResolver::EVENT_LISTING_COLLECTION));
    }

    #[Test]
    public function it_uses_uploaded_logo_media_when_event_logo_source_is_upload(): void
    {
        Storage::fake('public');
        $event = Event::factory()->create([
            'logo_source' => EventLogoSource::Upload,
            'logo_path' => null,
            'listing_media_id' => null,
        ]);

        app(StoreUploadedEventLogo::class)($event, UploadedFile::fake()->image('upload.jpg', 800, 450));

        $picture = app(EventListingImageResolver::class)->resolve($event->fresh());

        $this->assertNotNull($picture->sources);
        $this->assertTrue($picture->hasDisplayableImage());
    }

    #[Test]
    public function it_uses_selected_default_media_for_event(): void
    {
        $this->seedListingDefaultMedia();

        $mediaId = (int) app(EventDefaultImageCatalog::class)->availableMediaIds()[0];

        $event = Event::factory()->create([
            'logo_source' => EventLogoSource::Default,
            'listing_media_id' => $mediaId,
            'logo_path' => null,
        ]);

        $picture = app(EventListingImageResolver::class)->resolve($event);

        $this->assertNotNull($picture->sources);
        $this->assertTrue($picture->hasDisplayableImage());
    }
}
