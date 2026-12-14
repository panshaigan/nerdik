<?php

use App\Actions\Media\DeleteUserGalleryImage;
use App\Actions\Media\ReplaceUserGalleryImage;
use App\Actions\Media\StoreUserGalleryImage;
use App\Livewire\Profile\Concerns\ReportsProfileTabValidation;
use App\Support\Media\UserGalleryCatalog;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new class extends Component
{
    use ReportsProfileTabValidation;
    use WithFileUploads;
    use WithPagination;

    /** @var mixed */
    public $croppedLogo = null;

    /** @var mixed */
    public $sourceImage = null;

    public bool $confirmingDelete = false;

    public ?int $confirmingDeleteMediaId = null;

    public string $deleteConfirmMessage = '';

    public ?int $replacingMediaId = null;

    public ?string $replaceUsageHint = null;

    public function clearCroppedLogo(): void
    {
        $this->reset('croppedLogo');
    }

    public function clearSourceImage(): void
    {
        $this->reset('sourceImage');
    }

    public function getGalleryImagesProperty(): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return app(UserGalleryCatalog::class)->paginateForUser(Auth::user());
    }

    public function startReplace(int $mediaId): void
    {
        $user = Auth::user();
        $catalog = app(UserGalleryCatalog::class);
        $owned = $catalog->findForUser($mediaId, $user);

        if ($owned === null) {
            return;
        }

        $this->confirmingDelete = false;
        $this->confirmingDeleteMediaId = null;
        $this->deleteConfirmMessage = '';
        $this->reset('croppedLogo', 'sourceImage');
        $this->replacingMediaId = $mediaId;
        $this->replaceUsageHint = $catalog->replaceUsageHint(
            $catalog->usageCounts($mediaId, $user),
        );

        $this->js(
            "document.querySelector('[data-ui=\"profile-gallery-upload-form\"]')?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
        );
    }

    public function cancelReplace(): void
    {
        $this->replacingMediaId = null;
        $this->replaceUsageHint = null;
        $this->reset('croppedLogo', 'sourceImage');
    }

    public function uploadImage(): void
    {
        $this->reportProfileTabValidation('images', function (): void {
            $this->validate([
                'croppedLogo' => ['required', 'image', 'max:5120', 'mimes:jpeg,jpg,png,webp'],
                'sourceImage' => ['nullable', 'image', 'max:12288', 'mimes:jpeg,jpg,png,webp'],
            ]);

            $user = Auth::user();

            if ($this->replacingMediaId !== null) {
                app(ReplaceUserGalleryImage::class)(
                    $user,
                    $this->replacingMediaId,
                    $this->croppedLogo,
                    1280,
                    720,
                    $this->sourceImage,
                );

                $this->replacingMediaId = null;
                $this->replaceUsageHint = null;
                $this->reset('croppedLogo', 'sourceImage');
                session()->flash('status', __('ui.profile.gallery_replaced_success'));

                return;
            }

            app(StoreUserGalleryImage::class)(
                $user,
                $this->croppedLogo,
                1280,
                720,
                $this->sourceImage,
            );

            $this->reset('croppedLogo', 'sourceImage');
            $this->resetPage();
            session()->flash('status', __('ui.profile.gallery_uploaded_success'));
        });
    }

    public function confirmDelete(int $mediaId): void
    {
        $user = Auth::user();
        $catalog = app(UserGalleryCatalog::class);
        $owned = $catalog->findForUser($mediaId, $user);

        if ($owned === null) {
            return;
        }

        $this->cancelReplace();
        $this->confirmingDeleteMediaId = $mediaId;
        $this->deleteConfirmMessage = $catalog->deleteConfirmMessage(
            $catalog->usageCounts($mediaId, $user),
        );
        $this->confirmingDelete = true;
    }

    public function deleteImage(): void
    {
        $mediaId = $this->confirmingDeleteMediaId;
        if ($mediaId === null) {
            $this->confirmingDelete = false;

            return;
        }

        $this->reportProfileTabValidation('images', function () use ($mediaId): void {
            app(DeleteUserGalleryImage::class)(Auth::user(), $mediaId);
            $this->confirmingDelete = false;
            $this->confirmingDeleteMediaId = null;
            $this->deleteConfirmMessage = '';

            if ($this->galleryImages->isEmpty() && $this->getPage() > 1) {
                $this->previousPage();
            }

            session()->flash('status', __('ui.profile.gallery_deleted_success'));
        });
    }
}; ?>

<section class="space-y-8" data-ui="profile-gallery-section">
    <div>
        <h2 class="text-lg font-semibold text-base-content">{{ __('ui.profile.gallery_title') }}</h2>
        <p class="mt-1 text-sm text-base-content/70">{{ __('ui.profile.gallery_hint') }}</p>
    </div>

    <form wire:submit="uploadImage" class="space-y-4" data-ui="profile-gallery-upload-form" data-profile-gallery-form>
        @if ($replacingMediaId !== null)
            <div class="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-base-content" data-ui="profile-gallery-replace-banner">
                <p class="font-medium">{{ __('ui.profile.gallery_replace_title') }}</p>
                @if (filled($replaceUsageHint))
                    <p class="mt-1 text-base-content/80">{{ $replaceUsageHint }}</p>
                @endif
            </div>
        @endif

        <x-image-crop-upload
            aspect="video"
            wire-property="croppedLogo"
            clear-method="clearCroppedLogo"
            error-field="croppedLogo"
            form-selector="data-profile-gallery-form"
            file-input-id="ui-profile-gallery-file"
            :upload-title="$replacingMediaId !== null ? __('ui.profile.gallery_replace_title') : __('ui.profile.gallery_upload')"
            :upload-help="__('ui.common.cover_image_upload_help', ['max' => '5 MB'])"
            output-size="1280,720"
            file-name="gallery.webp"
            :modal-title="__('ui.common.crop_cover_image')"
            :wire:key="$replacingMediaId !== null ? 'gallery-replace-'.$replacingMediaId : 'gallery-upload'"
        />

        <div class="flex flex-wrap items-center justify-end gap-2">
            @if ($replacingMediaId !== null)
                <button type="button" class="btn btn-ghost" wire:click="cancelReplace">
                    {{ __('ui.profile.gallery_replace_cancel') }}
                </button>
            @endif
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">
                {{ $replacingMediaId !== null ? __('ui.profile.gallery_replace_submit') : __('ui.profile.gallery_upload_submit') }}
            </button>
        </div>
    </form>

    <div>
        <h3 class="mb-3 text-sm font-semibold text-base-content">{{ __('ui.profile.gallery_your_images') }}</h3>

        @if ($this->galleryImages->isEmpty())
            <p class="text-sm text-base-content/70">{{ __('ui.profile.gallery_empty') }}</p>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->galleryImages as $image)
                    @php
                        $mediaId = (int) $image['media_id'];
                        $isReplacing = $replacingMediaId === $mediaId;
                    @endphp
                    <div
                        class="group relative overflow-visible rounded-xl border {{ $isReplacing ? 'border-warning' : 'border-base-300' }}"
                        wire:key="gallery-media-{{ $mediaId }}"
                        data-ui="profile-gallery-tile"
                    >
                        <div class="overflow-hidden rounded-[calc(0.75rem-1px)]">
                            <x-media-picture
                                :sources="$image['sources']"
                                class="aspect-video w-full object-cover"
                            />
                        </div>
                        <div
                            class="absolute right-2 top-2 z-20 flex gap-1"
                            data-ui="profile-gallery-tile-actions"
                        >
                            <x-button
                                type="button"
                                wire:click="startReplace({{ $mediaId }})"
                                class="btn btn-square h-11 w-11 min-h-11 rounded-lg border-base-300 bg-base-100/85 ui-tooltip-elevated profile-gallery-tile-tooltip"
                                :tooltip-top="__('ui.profile.gallery_replace')"
                                :aria-label="__('ui.profile.gallery_replace')"
                                icon="o-arrow-path"
                                :disabled="$isReplacing"
                                data-ui="profile-gallery-replace-{{ $mediaId }}"
                            />
                            <x-button
                                type="button"
                                wire:click="confirmDelete({{ $mediaId }})"
                                class="btn btn-square h-11 w-11 min-h-11 rounded-lg border-base-300 bg-base-100/85 text-error ui-tooltip-elevated profile-gallery-tile-tooltip"
                                :tooltip-top="__('ui.profile.gallery_delete')"
                                :aria-label="__('ui.profile.gallery_delete')"
                                icon="o-trash"
                                data-ui="profile-gallery-delete-{{ $mediaId }}"
                            />
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($this->galleryImages->hasPages())
                <div class="mt-4">
                    {{ $this->galleryImages->links() }}
                </div>
            @endif
        @endif
    </div>

    <x-ui.confirm-modal
        wire:model="confirmingDelete"
        :title="__('ui.profile.gallery_delete_modal_title')"
        :message="$deleteConfirmMessage"
        confirm-action="deleteImage"
    />
</section>
