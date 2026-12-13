<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class UserGalleryCatalog
{
    public const COLLECTION = 'gallery';

    public const SOURCE_PATH_PROPERTY = 'source_path';

    public const PROFILE_PAGE_SIZE = 12;

    /**
     * @return list<array{media_id: int, sources: MediaPictureSources}>
     */
    public function forUser(User $user): array
    {
        return $user->getMedia(self::COLLECTION)
            ->sortByDesc('id')
            ->values()
            ->map(fn (Media $media): array => [
                'media_id' => (int) $media->id,
                'sources' => MediaPictureSources::fromMediaWithPreset($media, 'listing_card'),
            ])
            ->all();
    }

    /**
     * @return LengthAwarePaginator<int, array{media_id: int, sources: MediaPictureSources}>
     */
    public function paginateForUser(User $user, int $perPage = self::PROFILE_PAGE_SIZE): LengthAwarePaginator
    {
        return Media::query()
            ->where('collection_name', self::COLLECTION)
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->getKey())
            ->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Media $media): array => [
                'media_id' => (int) $media->id,
                'sources' => MediaPictureSources::fromMediaWithPreset($media, 'listing_card'),
            ]);
    }

    public function isAllowedGalleryMediaId(int $mediaId, User $user, ?int $currentlyAttachedId = null): bool
    {
        if ($this->mediaBelongsToUser($mediaId, $user)) {
            return true;
        }

        return $currentlyAttachedId !== null && $mediaId === $currentlyAttachedId;
    }

    /**
     * @return list<int>
     */
    public function availableMediaIds(User $user): array
    {
        return array_map(
            static fn (array $image): int => $image['media_id'],
            $this->forUser($user),
        );
    }

    public function mediaBelongsToUser(int $mediaId, User $user): bool
    {
        return Media::query()
            ->whereKey($mediaId)
            ->where('collection_name', self::COLLECTION)
            ->where('model_type', $user->getMorphClass())
            ->where('model_id', $user->getKey())
            ->exists();
    }

    public function findForUser(int $mediaId, User $user): ?Media
    {
        if (! $this->mediaBelongsToUser($mediaId, $user)) {
            return null;
        }

        return Media::query()->find($mediaId);
    }

    public static function sourceRelativePath(int $mediaId): string
    {
        return 'gallery-sources/'.$mediaId.'.webp';
    }

    public function sourceUrl(Media $media): ?string
    {
        $path = $media->getCustomProperty(self::SOURCE_PATH_PROPERTY);

        if (is_string($path) && $path !== '' && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        $fallback = $media->getUrl();

        return $fallback !== '' ? $fallback : null;
    }

    public function previewUrl(Media $media): ?string
    {
        $sources = MediaPictureSources::fromMediaWithPreset($media, 'listing_card');
        $url = $sources->webpSrc();

        return $url !== '' ? $url : null;
    }

    public function deleteSourceFile(Media $media): void
    {
        $path = $media->getCustomProperty(self::SOURCE_PATH_PROPERTY);

        if (is_string($path) && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * @return array{events: int, activities: int, avatar: bool}
     */
    public function usageCounts(int $mediaId, User $user): array
    {
        return [
            'events' => Event::query()->where('gallery_media_id', $mediaId)->count(),
            'activities' => Activity::query()->where('gallery_media_id', $mediaId)->count(),
            'avatar' => (int) ($user->profile?->gallery_media_id) === $mediaId,
        ];
    }

    /**
     * @param  array{events: int, activities: int, avatar: bool}  $usage
     */
    public function deleteConfirmMessage(array $usage): string
    {
        $lines = [__('ui.profile.gallery_delete_modal_message')];

        $usageLine = $this->usageSummaryLine($usage, 'ui.profile.gallery_delete_modal_used_by');
        if ($usageLine !== null) {
            $lines[] = $usageLine;
        }

        if ($usage['avatar']) {
            $lines[] = __('ui.profile.gallery_delete_modal_avatar');
        }

        return implode("\n\n", $lines);
    }

    /**
     * @param  array{events: int, activities: int, avatar: bool}  $usage
     */
    public function replaceUsageHint(array $usage): ?string
    {
        $lines = [];

        $usageLine = $this->usageSummaryLine($usage, 'ui.profile.gallery_replace_usage');
        if ($usageLine !== null) {
            $lines[] = $usageLine;
        }

        if ($usage['avatar']) {
            $lines[] = __('ui.profile.gallery_replace_avatar');
        }

        return $lines === [] ? null : implode(' ', $lines);
    }

    /**
     * @param  array{events: int, activities: int, avatar: bool}  $usage
     */
    private function usageSummaryLine(array $usage, string $messageKey): ?string
    {
        $parts = [];
        if ($usage['activities'] > 0) {
            $parts[] = trans_choice(
                'ui.profile.gallery_delete_usage_activities',
                $usage['activities'],
                ['count' => $usage['activities']],
            );
        }
        if ($usage['events'] > 0) {
            $parts[] = trans_choice(
                'ui.profile.gallery_delete_usage_events',
                $usage['events'],
                ['count' => $usage['events']],
            );
        }

        if ($parts === []) {
            return null;
        }

        return __($messageKey, [
            'usage' => $this->joinUsageParts($parts),
        ]);
    }

    /**
     * @param  list<string>  $parts
     */
    private function joinUsageParts(array $parts): string
    {
        $parts = array_values($parts);
        $count = count($parts);

        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return $parts[0];
        }

        $last = array_pop($parts);

        return implode(', ', $parts).__('ui.profile.gallery_delete_usage_join').$last;
    }
}
