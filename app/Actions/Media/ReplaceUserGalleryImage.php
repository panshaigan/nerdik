<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Actions\Activities\DeleteUploadedActivityLogo;
use App\Actions\Events\DeleteUploadedEventLogo;
use App\Enums\AvatarSource;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Support\Media\UserGalleryCatalog;
use App\Support\Performance\PersistenceTiming;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class ReplaceUserGalleryImage
{
    public function __construct(
        private UserGalleryCatalog $catalog,
        private StoreUserGalleryImage $storeUserGalleryImage,
        private DeleteUserGalleryImage $deleteUserGalleryImage,
        private DeleteUploadedActivityLogo $deleteUploadedActivityLogo,
        private DeleteUploadedEventLogo $deleteUploadedEventLogo,
    ) {}

    public function __invoke(
        User $user,
        Media|int $media,
        TemporaryUploadedFile|UploadedFile $file,
        int $width,
        int $height,
        TemporaryUploadedFile|UploadedFile|null $sourceFile = null,
        ?PersistenceTiming $timing = null,
    ): Media {
        $oldMediaId = $media instanceof Media ? (int) $media->id : $media;
        $owned = $this->catalog->findForUser($oldMediaId, $user);

        if ($owned === null) {
            throw new AuthorizationException('Gallery image does not belong to this user.');
        }

        $activities = Activity::withTrashed()
            ->where('gallery_media_id', $oldMediaId)
            ->get();
        $events = Event::withTrashed()
            ->where('gallery_media_id', $oldMediaId)
            ->get();

        $newMedia = ($this->storeUserGalleryImage)(
            $user,
            $file,
            $width,
            $height,
            $sourceFile,
            $timing,
        );
        $newMediaId = (int) $newMedia->id;

        DB::transaction(function () use ($user, $oldMediaId, $newMediaId, $activities, $events): void {
            Activity::withTrashed()
                ->where('gallery_media_id', $oldMediaId)
                ->update(['gallery_media_id' => $newMediaId]);

            Event::withTrashed()
                ->where('gallery_media_id', $oldMediaId)
                ->update(['gallery_media_id' => $newMediaId]);

            $profile = $user->profile;
            if ($profile !== null && (int) $profile->gallery_media_id === $oldMediaId) {
                $profile->forceFill(['gallery_media_id' => $newMediaId])->save();

                if ($profile->avatar_source === AvatarSource::Gallery) {
                    $user->clearMediaCollection('avatar');
                }
            }

            foreach ($activities as $activity) {
                ($this->deleteUploadedActivityLogo)($activity);
            }

            foreach ($events as $event) {
                ($this->deleteUploadedEventLogo)($event);
            }
        });

        ($this->deleteUserGalleryImage)($user, $oldMediaId);

        return $newMedia;
    }
}
