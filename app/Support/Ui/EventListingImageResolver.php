<?php

declare(strict_types=1);

namespace App\Support\Ui;

use App\Enums\EventLogoSource;
use App\Models\Event;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class EventListingImageResolver
{
    public const EVENT_LISTING_COLLECTION = 'event_listing';

    /** @deprecated Use EVENT_LISTING_COLLECTION; kept for legacy data migration only */
    public const LISTING_ROLE = 'event_listing_default';

    private const string REQUEST_DEFAULT_MEDIA_MEMO_KEY = 'nerdik.event_listing_default_media';

    public function resolve(?Event $event = null, string $preset = 'listing_card'): ListingCardPicture
    {
        if ($event !== null) {
            $userChosen = $this->resolveUserChosen($event, $preset);
            if ($userChosen !== null) {
                return $userChosen;
            }
        }

        return $this->resolveGlobalDefault($preset);
    }

    private function resolveUserChosen(Event $event, string $preset): ?ListingCardPicture
    {
        $source = $event->logo_source;

        if ($source === EventLogoSource::Default && $event->listing_media_id !== null) {
            $media = $this->resolveListingMediaRelation($event);

            if ($media !== null) {
                return ListingCardPicture::fromMedia($media, (string) $event->name, $preset);
            }
        }

        if ($source === EventLogoSource::Gallery && $event->gallery_media_id !== null) {
            $entityCrop = $this->resolveUploadedLogoMedia($event);

            if ($entityCrop !== null) {
                return ListingCardPicture::fromMedia($entityCrop, (string) $event->name, $preset);
            }

            $media = $this->resolveGalleryMediaRelation($event);

            if ($media !== null) {
                return ListingCardPicture::fromMedia($media, (string) $event->name, $preset);
            }
        }

        if ($source === EventLogoSource::Upload) {
            $media = $this->resolveUploadedLogoMedia($event);

            if ($media !== null) {
                return ListingCardPicture::fromMedia($media, (string) $event->name, $preset);
            }
        }

        return null;
    }

    private function resolveUploadedLogoMedia(Event $event): ?Media
    {
        if ($event->relationLoaded('media')) {
            $logoMedia = $event->getMedia('logo')->first();

            if ($logoMedia !== null) {
                return $logoMedia;
            }
        }

        return $event->getFirstMedia('logo');
    }

    private function resolveListingMediaRelation(Event $event): ?Media
    {
        if ($event->relationLoaded('listingMedia')) {
            return $event->listingMedia;
        }

        return $event->listingMedia()->first();
    }

    private function resolveGalleryMediaRelation(Event $event): ?Media
    {
        if ($event->relationLoaded('galleryMedia')) {
            return $event->galleryMedia;
        }

        return $event->galleryMedia()->first();
    }

    private function resolveGlobalDefault(string $preset): ListingCardPicture
    {
        $media = $this->defaultListingMedia();

        if ($media !== null) {
            return ListingCardPicture::fromMedia($media, preset: $preset);
        }

        return ListingCardPicture::empty();
    }

    private function defaultListingMedia(): ?Media
    {
        if (request()->attributes->has(self::REQUEST_DEFAULT_MEDIA_MEMO_KEY)) {
            /** @var Media|null $memoized */
            $memoized = request()->attributes->get(self::REQUEST_DEFAULT_MEDIA_MEMO_KEY);

            return $memoized;
        }

        $media = Media::query()
            ->where('collection_name', self::EVENT_LISTING_COLLECTION)
            ->orderBy('id')
            ->first();

        request()->attributes->set(self::REQUEST_DEFAULT_MEDIA_MEMO_KEY, $media);

        return $media;
    }
}
