<?php

namespace App\Services;

use App\Actions\Activities\CopyActivityLogoMedia;
use App\Actions\Activities\DeleteUploadedActivityLogo;
use App\Actions\Media\AttachEntityLogoCrop;
use App\Actions\Media\StoreUserGalleryImage;
use App\Enums\ActivityLogoSource;
use App\Enums\ActivityProposalStatus;
use App\Enums\ParticipationMode;
use App\Jobs\RecalculateTagPopularityJob;
use App\Livewire\Activities\ManageActivityForm;
use App\Models\Activity;
use App\Models\ActivityLotteryDraw;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\Place;
use App\Models\User;
use App\Support\Activities\ActivityExternalFormUrl;
use App\Support\Performance\PersistenceTiming;
use App\Support\RichText;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ActivityFormService
{
    public function __construct(
        private readonly SlotScheduleSyncService $slotScheduleSync,
        private readonly ActivityProposalFlowService $proposalFlow,
        private readonly GroupCalendarActivityPrefillService $groupCalendarPrefill,
        private readonly ActivityTimelineService $timeline,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public function persist(
        ManageActivityForm $form,
        array $validated,
        TagSelectionService $tagSelectionService,
        ActivityHostingModeService $hostingModes,
        LocationResolver $locationResolver,
        PersistenceTiming $timing,
    ): mixed {
        $validated['description'] = RichText::sanitize($validated['description'] ?? null);
        $validated['participants_only_description'] = RichText::sanitize($validated['participants_only_description'] ?? null);
        $timing->checkpoint('rich_text_sanitization');
        $validated['participation_mode'] = ParticipationMode::tryFrom((string) ($validated['participation_mode'] ?? ''))
            ?? ParticipationMode::Open;
        $validated['allows_observers'] = (bool) ($validated['allows_observers'] ?? false);
        $validated['collect_familiarity'] = (bool) ($validated['collect_familiarity'] ?? false);
        $validated['external_form_url'] = ActivityExternalFormUrl::normalizeStored($validated['external_form_url'] ?? null);
        $validated['is_host_passive'] = (bool) ($validated['is_host_passive'] ?? false);

        $payload = Arr::except(
            $validated,
            [
                'proposal_event_id',
                'proposal_preferred_start_time',
                'proposal_slot_ids',
                'tag_ids',
                'new_tags',
                'logo_source',
                'selected_tag_media_id',
                'gallery_media_id',
                'croppedLogo',
                'sourceImage',
                'activity_series_name',
                'organization_name',
                'provided_bring_item_ids',
                'suggested_bring_extras',
            ]
        );

        $tagIds = $tagSelectionService->resolveFinalTagIds(
            $form->tag_ids,
            $form->new_tags
        );
        $timing->checkpoint('preparation');

        if ($form->editingActivityId !== null) {
            $activity = Activity::query()->findOrFail($form->editingActivityId);
            $activity->loadMissing('slot.activityTypes');
            $timelineBefore = $this->timeline->snapshotActivity($activity);
            $slotTimelineBefore = $this->timeline->snapshotSlot($activity->slot);
            $participationModeChanged = $activity->participation_mode !== $validated['participation_mode'];
            $lotteryDrawHoursChanged = (int) ($activity->lottery_draw_in_hours ?? 0) !== (int) ($validated['lottery_draw_in_hours'] ?? 0);
            if ($participationModeChanged || $lotteryDrawHoursChanged) {
                $payload['lottery_resolved_at'] = null;
            }
            $slot = $activity->slot;
            if ($slot !== null) {
                $merged = $activity->replicate();
                $merged->fill($payload);
                $slot->loadMissing('activityTypes');
                if (! $slot->fitsProposalActivity($merged)) {
                    throw ValidationException::withMessages([
                        'max_participants' => [__('ui.activities.activity_no_longer_fits_assigned_slot')],
                    ]);
                }
            }
            $timing->checkpoint('slot_fit');
            $activity->update($payload);
            if ($participationModeChanged || $lotteryDrawHoursChanged) {
                ActivityLotteryDraw::query()->where('activity_id', $activity->id)->delete();
            }
            $timing->checkpoint('model');
            $this->resolveSelfHostedPlaceSelection($form, $activity, $locationResolver);
            $this->applyHostingModeFromForm($form, $activity, $hostingModes);
            $timing->checkpoint('location_hosting');
            $this->syncActivityTags($activity, $tagIds);
            $timing->checkpoint('tags');
            $this->syncActivitySuggestedBring($form, $activity);
            $timing->checkpoint('suggested_bring');
            $this->applyActivityLogoFromForm($form, $activity, $timing);
            $proposalCreated = $this->createProposalForActivityIfRequested($form, $activity, $hostingModes);
            $timing->checkpoint('proposal');
            $message = $proposalCreated
                ? __('ui.status.activity_updated_with_proposal', ['event' => $proposalCreated->event->name])
                : __('Activity updated.');
            $timelineActivityId = $activity->id;
            $timelineBeforePersist = $timelineBefore;
            $slotTimelineBeforePersist = $slotTimelineBefore;
        } else {
            $duplicateSource = $form->duplicateSourceActivity();
            if ($duplicateSource?->created_by !== null) {
                $payload['created_by'] = $duplicateSource->created_by;
            }
            $activity = Activity::create($payload);
            $timing->checkpoint('model');
            $this->resolveSelfHostedPlaceSelection($form, $activity, $locationResolver);
            $this->applyHostingModeFromForm($form, $activity, $hostingModes);
            $timing->checkpoint('location_hosting');
            $this->syncActivityTags($activity, $tagIds);
            $timing->checkpoint('tags');
            $this->syncActivitySuggestedBring($form, $activity);
            $timing->checkpoint('suggested_bring');
            $logoMediaSource = $this->duplicateSourceToCopyLogoFrom($form);
            $this->applyActivityLogoFromForm($form, $activity, $timing);
            if ($logoMediaSource !== null) {
                app(CopyActivityLogoMedia::class)($logoMediaSource, $activity);
                $timing->checkpoint('image_copy');
            }
            $proposalCreated = $this->createProposalForActivityIfRequested($form, $activity, $hostingModes);
            $timing->checkpoint('proposal');
            $this->enrollGroupCalendarMembersIfRequested($form, $activity);
            $timing->checkpoint('group_calendar_enroll');
            $message = $proposalCreated
                ? __('ui.status.activity_saved_with_proposal', ['event' => $proposalCreated->event->name])
                : __('Activity created.');
        }

        $activity->refresh();
        $this->syncSlotScheduleAfterActivityChange($activity);
        $timing->checkpoint('schedule');

        if (isset($timelineActivityId, $timelineBeforePersist)) {
            $actor = Auth::user();
            if ($actor instanceof User && (int) $activity->id === (int) $timelineActivityId) {
                $activity->loadMissing('slot');
                $this->timeline->recordEditDiffs(
                    $activity,
                    $timelineBeforePersist,
                    $slotTimelineBeforePersist,
                    $actor,
                );
            }
        }

        $url = match (true) {
            $proposalCreated !== null => route('events.show', $proposalCreated->event),
            $form->editingActivityId !== null => route('activities.show', $activity),
            default => route('search.index'),
        };
        $timing->checkpoint('redirect');

        return [
            'message' => $message,
            'url' => $url,
        ];
    }

    private function syncSlotScheduleAfterActivityChange(Activity $activity): void
    {
        $activity->loadMissing('slot.event');
        $slot = $activity->slot;
        if ($slot === null || $slot->event_id === null) {
            return;
        }
        $event = $slot->event;
        $event->load(['slots.activity']);
        $this->slotScheduleSync->syncSlotEndsForEvent($event);
    }

    /**
     * @param  list<int>  $tagIds
     */
    private function syncActivityTags(Activity $activity, array $tagIds): void
    {
        $existingTagIds = array_values(array_unique(
            $activity->tags()->pluck('tags.id')->map(fn (mixed $id): int => (int) $id)->all()
        ));
        $normalizedTagIds = array_values(array_unique(array_map('intval', $tagIds)));

        $sortedExistingTagIds = $existingTagIds;
        $sortedNormalizedTagIds = $normalizedTagIds;
        sort($sortedExistingTagIds);
        sort($sortedNormalizedTagIds);

        $activity->tags()->sync($normalizedTagIds);

        if ($sortedExistingTagIds === $sortedNormalizedTagIds) {
            return;
        }

        $affectedTagIds = array_values(array_unique(array_merge($existingTagIds, $normalizedTagIds)));
        if ($affectedTagIds === []) {
            return;
        }

        RecalculateTagPopularityJob::dispatch($affectedTagIds)->afterCommit();
    }

    private function syncActivitySuggestedBring(ManageActivityForm $form, Activity $activity): void
    {
        app(ActivitySuggestedBringService::class)->syncActivityKit(
            $activity,
            $form->provided_bring_item_ids,
            $form->dismissed_bring_item_ids,
            $form->suggested_bring_extras,
        );
    }

    private function createProposalForActivityIfRequested(
        ManageActivityForm $form,
        Activity $activity,
        ActivityHostingModeService $hostingModes,
    ): ?ActivityProposal {
        if ($form->proposal_event_id === null || $form->proposal_event_id === 0) {
            return null;
        }

        $hasActiveProposal = ActivityProposal::query()
            ->where('activity_id', $activity->id)
            ->whereIn('status', [ActivityProposalStatus::Pending, ActivityProposalStatus::Accepted])
            ->exists();
        if ($hasActiveProposal) {
            return null;
        }

        $event = Event::findOrFail($form->proposal_event_id);

        $preferred = $form->proposal_preferred_start_time;
        $preferredUtc = $preferred !== null && $preferred !== ''
            ? parse_datetime_to_utc((string) $preferred)?->toDateTimeString()
            : null;

        $proposal = ActivityProposal::create([
            'activity_id' => $activity->id,
            'event_id' => $event->id,
            'created_by' => auth()->id(),
            'preferred_start_time' => $preferredUtc,
            'status' => ActivityProposalStatus::Pending,
        ]);
        $proposal->load(['activity', 'event', 'creator']);

        $hostingModes->markProposedToEvent($activity);

        $this->proposalFlow->notifyHostOfNewProposal($proposal);
        $this->proposalFlow->attachProposedSlotsAndTryAutoAccept($proposal, $event, $activity, $form->proposal_slot_ids);

        return $proposal;
    }

    private function applyHostingModeFromForm(ManageActivityForm $form, Activity $activity, ActivityHostingModeService $hostingModes): void
    {
        if ($activity->hosting_mode === Activity::HOSTING_MODE_SCHEDULED_ON_EVENT) {
            return;
        }

        if ($form->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED) {
            if ($form->self_hosted_place_id === null || $form->self_hosted_starts_at === null) {
                throw ValidationException::withMessages([
                    'hosting_mode' => [__('ui.activities.self_hosted_requires_place_and_start')],
                ]);
            }
            $hostingModes->setSelfHosted($activity, (int) $form->self_hosted_place_id, (string) $form->self_hosted_starts_at);

            return;
        }

        if ($form->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
            if ($activity->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED) {
                $hostingModes->moveSelfHostedToProposed($activity);
            } else {
                $hostingModes->markProposedToEvent($activity);
            }

            return;
        }

        $hostingModes->setDraft($activity);
    }

    private function resolveSelfHostedPlaceSelection(ManageActivityForm $form, Activity $activity, LocationResolver $locationResolver): void
    {
        if ($form->hosting_mode !== Activity::HOSTING_MODE_SELF_HOSTED) {
            return;
        }

        if ($form->self_hosted_venue_place_id === null && $form->new_places !== []) {
            $form->self_hosted_place_id = null;
            foreach ($form->new_places as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $name = trim((string) ($row['name'] ?? ''));
                $lat = $row['latitude'] ?? null;
                $lng = $row['longitude'] ?? null;
                if ($name === '' || $lat === null || $lat === '' || $lng === null || $lng === '') {
                    continue;
                }

                $resolved = $locationResolver->resolvePlaceRow($row);
                $newVenue = Place::create([
                    'name' => $name,
                    'address' => trim((string) ($row['address'] ?? '')) ?: null,
                    'type' => 'venue',
                    'city_id' => $resolved['city_id'],
                    'country_id' => $resolved['country_id'],
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                    'is_online' => false,
                ]);
                $form->self_hosted_venue_place_id = $newVenue->id;
                break;
            }
        }

        if ($form->self_hosted_venue_place_id === null) {
            return;
        }

        $venue = Place::query()
            ->whereKey($form->self_hosted_venue_place_id)
            ->where('type', 'venue')
            ->first();
        if ($venue === null) {
            return;
        }

        if ($form->self_hosted_room_name !== null) {
            $room = Place::query()
                ->where('type', 'room')
                ->where('parent_id', $venue->id)
                ->whereRaw('LOWER(name) = LOWER(?)', [$form->self_hosted_room_name])
                ->first();
            if ($room === null) {
                $room = Place::create([
                    'name' => $form->self_hosted_room_name,
                    'type' => 'room',
                    'parent_id' => $venue->id,
                    'city_id' => $venue->city_id,
                    'country_id' => $venue->country_id,
                    'is_online' => false,
                ]);
            }
            $form->self_hosted_place_id = $room->id;

            return;
        }

        $form->self_hosted_place_id = $venue->id;
    }

    /**
     * Duplicate source whose entity-owned logo crop should be copied: only while the form still
     * points at the source's image (same gallery pick or kept upload) and no new crop was made.
     */
    private function duplicateSourceToCopyLogoFrom(ManageActivityForm $form): ?Activity
    {
        if ($form->croppedLogo !== null) {
            return null;
        }

        $source = $form->duplicateSourceActivity();
        if ($source === null) {
            return null;
        }

        $formSource = ActivityLogoSource::tryFrom((string) ($form->logo_source ?? ''));
        $keepsGalleryCrop = $formSource === ActivityLogoSource::Gallery
            && $source->logo_source === ActivityLogoSource::Gallery
            && $form->gallery_media_id !== null
            && (int) $form->gallery_media_id === (int) $source->gallery_media_id;
        $keepsUpload = $formSource === ActivityLogoSource::Upload
            && $source->logo_source === ActivityLogoSource::Upload;

        return $keepsGalleryCrop || $keepsUpload ? $source : null;
    }

    private function applyActivityLogoFromForm(
        ManageActivityForm $form,
        Activity $activity,
        PersistenceTiming $timing,
    ): void {
        $source = ActivityLogoSource::tryFrom((string) ($form->logo_source ?? ''));
        $user = Auth::user();

        if ($source === ActivityLogoSource::Tag) {
            app(DeleteUploadedActivityLogo::class)($activity);
            $activity->logo_source = ActivityLogoSource::Tag;
            $activity->tag_media_id = $form->selected_tag_media_id;
            $activity->gallery_media_id = null;
            $activity->logo_path = null;
        } elseif ($source === ActivityLogoSource::Gallery) {
            $previousGalleryMediaId = $activity->gallery_media_id !== null
                ? (int) $activity->gallery_media_id
                : null;
            $selectedGalleryMediaId = $form->gallery_media_id !== null
                ? (int) $form->gallery_media_id
                : null;

            $activity->logo_source = ActivityLogoSource::Gallery;
            $activity->tag_media_id = null;
            $activity->gallery_media_id = $selectedGalleryMediaId;
            $activity->logo_path = null;

            if ($form->croppedLogo !== null) {
                app(DeleteUploadedActivityLogo::class)($activity);
                app(AttachEntityLogoCrop::class)($activity, $form->croppedLogo, 1280, 720, $timing);
            } elseif ($selectedGalleryMediaId !== $previousGalleryMediaId) {
                app(DeleteUploadedActivityLogo::class)($activity);
            }
        } elseif ($source === ActivityLogoSource::Upload) {
            if ($form->croppedLogo !== null && $user !== null) {
                app(DeleteUploadedActivityLogo::class)($activity);
                $media = app(StoreUserGalleryImage::class)(
                    $user,
                    $form->croppedLogo,
                    1280,
                    720,
                    $form->sourceImage,
                    $timing,
                );
                $activity->logo_source = ActivityLogoSource::Gallery;
                $activity->tag_media_id = null;
                $activity->gallery_media_id = (int) $media->id;
                $activity->logo_path = null;
            } else {
                $activity->logo_source = ActivityLogoSource::Upload;
                $activity->tag_media_id = null;
                $activity->gallery_media_id = null;
            }
        } else {
            app(DeleteUploadedActivityLogo::class)($activity);
            $activity->logo_source = null;
            $activity->tag_media_id = null;
            $activity->gallery_media_id = null;
            $activity->logo_path = null;
        }

        $activity->save();
        $timing->checkpoint('image_state');
        $form->reset('croppedLogo', 'sourceImage');
    }

    private function enrollGroupCalendarMembersIfRequested(ManageActivityForm $form, Activity $activity): void
    {
        if ($form->groupCalendarToken === null || $form->groupCalendarToken === '') {
            return;
        }

        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $resolved = $this->groupCalendarPrefill->resolve($form->groupCalendarToken, $user);
        if ($resolved === null) {
            return;
        }

        if (! $activity->isJoinableMode() || $activity->isCancelled()) {
            return;
        }

        $this->groupCalendarPrefill->enrollFromResolved($activity, $resolved, $user);
    }
}
