<?php

namespace App\Livewire\Activities;

use App\Enums\ActivityLogoSource;
use App\Enums\ActivityProposalStatus;
use App\Enums\ParticipationMode;
use App\Livewire\Concerns\WithUiConfirmModal;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\ActivitySeries;
use App\Models\ActivityType;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Place;
use App\Models\Slot;
use App\Models\Tag;
use App\Models\TagCategory;
use App\Rules\ActivityExternalFormUrlRule;
use App\Services\ActivityFormService;
use App\Services\ActivityHostingModeService;
use App\Services\ActivitySuggestedBringService;
use App\Services\GroupCalendarActivityPrefillService;
use App\Services\LocationResolver;
use App\Services\SlotParticipationConstraintService;
use App\Services\TagSelectionService;
use App\Support\Activities\ActivityTagImageCatalog;
use App\Support\Events\EventEditionDateBumper;
use App\Support\Media\MediaPictureSources;
use App\Support\Media\UserGalleryCatalog;
use App\Support\Performance\PersistenceTiming;
use App\Support\Tags\ActivityTypeSuggestedTagCategories;
use App\Support\Ui\ManageFormBackUrl;
use App\Traits\AuthorizesOwnership;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Mary\Traits\Toast;

class ManageActivityForm extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithFileUploads;
    use WithUiConfirmModal {
        closeConfirm as protected traitCloseConfirm;
    }

    private const PROPOSAL_EVENT_SUGGESTIONS_LIMIT = 8;

    private const ACTIVITY_SERIES_SUGGESTIONS_LIMIT = 500;

    private const ORGANIZATION_SUGGESTIONS_LIMIT = 500;

    private const PAST_ACTIVITY_PREFILL_SUGGESTIONS_LIMIT = 30;

    /** @var list<string> */
    private const FORM_TAB_ORDER = ['main-details', 'minor-details', 'participation-rules', 'tags', 'image', 'hosting-mode'];

    public ?int $editingActivityId = null;

    public string $tab = 'main-details';

    public ?int $initialHostingMode = null;

    public ?int $pendingHostingMode = null;

    public ?int $hostingModeBeforeChange = null;

    public bool $initialProposalCancelled = false;

    public bool $proposalFieldsReadonly = false;

    /** User confirmed saving while some suggested tag categories are still empty. */
    public bool $confirmedSkipSuggestedTagCategories = false;

    /**
     * Feature tests opt into the suggested-tag confirm; other Livewire saves in the suite
     * skip the prompt so they can keep asserting persist/validation without remounting.
     */
    public bool $enforceSuggestedTagCategoriesConfirmInTests = false;

    /** @var list<int>|null */
    public ?array $proposal_allowed_activity_type_ids = null;

    protected array $queryString = [
        'tab' => ['except' => 'main-details'],
    ];

    public string $name = '';

    public string $description = '';

    public string $participants_only_description = '';

    public string $slug = '';

    public ?int $activity_type_id = null;

    public ?int $activity_series_id = null;

    public string $activity_series_name = '';

    public ?int $organization_id = null;

    public string $organization_name = '';

    public ?int $min_participants = null;

    public ?int $max_participants = null;

    public ?int $minimum_age = null;

    public ?int $maximum_age = null;

    public ?int $duration_in_minutes = null;

    public ?int $cancellation_deadline_in_hours = null;

    public ?int $lottery_draw_in_hours = null;

    public bool $is_host_passive = false;

    public string $participation_mode = 'open';

    public bool $allows_observers = false;

    public bool $collect_familiarity = false;

    public ?string $external_form_url = null;

    public bool $participationConstrainedBySlots = false;

    /** @var list<string> */
    public array $allowedParticipationModes = [];

    /** @var list<int> */
    public array $allowedLotteryDrawHours = [];

    /** @var list<bool> */
    public array $allowedAllowsObservers = [];

    public bool $lotteryDrawHoursLockedBySlots = false;

    public bool $allowsObserversLockedBySlots = false;

    public ?int $proposal_event_id = null;

    public string $proposal_event_search = '';

    public ?int $past_activity_prefill_activity_id = null;

    public string $past_activity_prefill_label = '';

    public int $hosting_mode = Activity::HOSTING_MODE_DRAFT;

    public ?string $self_hosted_starts_at = null;

    public ?int $self_hosted_venue_place_id = null;

    public ?string $self_hosted_room_name = null;

    public ?int $self_hosted_place_id = null;

    /** @var list<int> */
    public array $place_ids = [];

    /** @var list<array<string, mixed>> */
    public array $new_places = [];

    public ?string $proposal_preferred_start_time = null;

    /** @var list<int> */
    public array $proposal_slot_ids = [];

    /** @var list<int> */
    public array $tag_ids = [];

    /** @var list<array{label: string, category_id: int|string, suggested_bring?: list<string>}> */
    public array $new_tags = [];

    /** @var list<int> */
    public array $provided_bring_item_ids = [];

    /** @var list<int> */
    public array $dismissed_bring_item_ids = [];

    /** @var list<array{label: string, host_provides: bool}> */
    public array $suggested_bring_extras = [];

    public ?string $logo_source = null;

    public ?int $selected_tag_media_id = null;

    public ?int $gallery_media_id = null;

    /** @var mixed */
    public $croppedLogo = null;

    /** @var mixed */
    public $sourceImage = null;

    /**
     * Must be public so Livewire dehydrates it across requests; otherwise the map's
     * debounced place_ids sync looks like a venue change and clears the room name.
     *
     * @see updatedPlaceIds()
     */
    #[Locked]
    public ?string $cachedSelfHostedPlaceIdsFingerprint = null;

    /** @see updatedNewPlaces() */
    #[Locked]
    public ?string $cachedSelfHostedNewPlacesFingerprint = null;

    #[Locked]
    public ?string $groupCalendarToken = null;

    #[Locked]
    public ?int $duplicateSourceActivityId = null;

    private bool $allowHostingModeChangeWithoutConfirm = false;

    public function mount(?Activity $activity = null): void
    {
        if ($activity?->exists) {
            $this->authorizeCreatedBy($activity);
            $activity->load(['tags', 'place.parent', 'slot.event', 'activitySeries', 'organization', 'providedSuggestedBringItems', 'dismissedSuggestedBringItems', 'suggestedBringExtras.translations']);
            $this->editingActivityId = $activity->id;
            $this->name = (string) $activity->name;
            $this->description = (string) ($activity->description ?? '');
            $this->participants_only_description = (string) ($activity->participants_only_description ?? '');
            $this->activity_type_id = $activity->activity_type_id;
            $this->activity_series_id = $activity->activity_series_id;
            $this->activity_series_name = (string) (optional($activity->activitySeries)->name ?? '');
            $this->organization_id = $activity->organization_id;
            $this->organization_name = (string) (optional($activity->organization)->name ?? '');
            $this->min_participants = $activity->min_participants;
            $this->max_participants = $activity->max_participants;
            $this->normalizeParticipantBounds();
            $this->minimum_age = $activity->minimum_age;
            $this->maximum_age = $activity->maximum_age;
            $this->normalizeAgeBounds();
            $this->duration_in_minutes = $activity->duration_in_minutes;
            $this->cancellation_deadline_in_hours = $activity->cancellation_deadline_in_hours;
            $this->lottery_draw_in_hours = $activity->lottery_draw_in_hours;
            $this->is_host_passive = (bool) $activity->is_host_passive;
            $this->participation_mode = $activity->participationMode()->value;
            $this->allows_observers = (bool) $activity->allows_observers;
            $this->collect_familiarity = (bool) $activity->collect_familiarity;
            $this->external_form_url = $activity->external_form_url;
            $this->hosting_mode = (int) ($activity->hosting_mode ?: Activity::HOSTING_MODE_DRAFT);
            $this->initialHostingMode = $this->hosting_mode;
            $this->self_hosted_place_id = $activity->place_id;
            $this->slug = $activity->slug;
            $selfHostedPlace = $activity->place;
            if ($selfHostedPlace?->type === 'room') {
                $this->self_hosted_venue_place_id = $selfHostedPlace->parent_id;
                $this->self_hosted_room_name = $selfHostedPlace->name;
            } elseif ($selfHostedPlace?->type === 'venue') {
                $this->self_hosted_venue_place_id = $selfHostedPlace->id;
                $this->self_hosted_room_name = null;
            }
            if ($this->self_hosted_venue_place_id !== null) {
                $this->place_ids = [$this->self_hosted_venue_place_id];
            }
            $this->self_hosted_starts_at = format_datetime_local_input($activity->starts_at);
            $this->tag_ids = $activity->tags->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $this->new_tags = [];
            $this->provided_bring_item_ids = $activity->providedSuggestedBringItems
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
            $this->dismissed_bring_item_ids = $activity->dismissedSuggestedBringItems
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
            $this->suggested_bring_extras = $activity->suggestedBringExtras
                ->map(fn ($item): array => [
                    'label' => $item->displayLabel(),
                    'host_provides' => (bool) $item->host_provides,
                ])
                ->values()
                ->all();
            $this->hydrateLogoFieldsFromActivity($activity);
            if ($this->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
                $proposal = $activity->proposals()
                    ->where('status', ActivityProposalStatus::Pending)
                    ->latest('id')
                    ->first()
                    ?? $activity->proposals()
                        ->where('status', ActivityProposalStatus::Accepted)
                        ->latest('id')
                        ->first();
                if ($proposal !== null) {
                    $proposal->loadMissing('event');
                    $this->proposal_event_id = (int) $proposal->event_id;
                    $this->proposal_event_search = $proposal->event ? $this->proposalEventLabel($proposal->event) : '';
                }
                $this->proposalFieldsReadonly = true;
            }
        } elseif (($dupSlug = $this->duplicateQuerySlug()) !== null) {
            $source = Activity::query()
                ->with(['tags', 'activitySeries', 'organization', 'place.parent'])
                ->where('slug', $dupSlug)
                ->first();
            if ($source !== null && Auth::user()?->canModifyEntity($source)) {
                $this->applyDuplicatePrefillFromActivity($source, appendCopySuffix: true, preserveProposalContext: false, copySuggestedBring: false);
            }
        } elseif (request()->filled('proposal_event_id')) {
            $id = (int) request()->query('proposal_event_id');
            if ($id > 0) {
                $this->proposal_event_id = $id;
            }
        }

        if ($this->duplicateQuerySlug() === null && request()->has('proposal_slot_ids')) {
            $raw = request()->query('proposal_slot_ids');
            if (is_array($raw)) {
                $this->proposal_slot_ids = array_values(array_filter(array_map('intval', $raw)));
            } elseif (is_string($raw) && $raw !== '') {
                $this->proposal_slot_ids = array_values(array_filter(array_map('intval', explode(',', $raw))));
            }
        }

        $this->applyProposalContextPrefill();
        $this->syncProposalEventSearchFromId();
        $this->applyGroupCalendarPrefill();

        if ($this->editingActivityId === null && $this->activity_type_id === null) {
            $this->activity_type_id = $this->defaultActivityTypeId();
        }

        $this->normalizeParticipantBounds();

        if ($this->editingActivityId === null && $this->participation_mode === ParticipationMode::Lottery->value && $this->lottery_draw_in_hours === null) {
            $this->lottery_draw_in_hours = 24;
        }

        $this->resetSelfHostedRoomTrackingFingerprints();
        $this->tab = $this->normalizeFormTab($this->tab);
        $this->hostingModeBeforeChange = $this->hosting_mode;

        ManageFormBackUrl::captureFromRequest();
        $this->applySlotParticipationConstraints();
    }

    public function updatedParticipationMode(string $value): void
    {
        if ($value === ParticipationMode::Lottery->value && $this->lottery_draw_in_hours === null) {
            $this->lottery_draw_in_hours = 24;
        }

        $this->applySlotParticipationConstraints();
    }

    public function updatedLotteryDrawInHours(): void
    {
        $this->applySlotParticipationConstraints();
    }

    public function updatedAllowsObservers(): void
    {
        $this->applySlotParticipationConstraints();
    }

    public function updatedTab(string $value): void
    {
        $normalized = $this->normalizeFormTab($value);

        if ($normalized !== $value) {
            $this->tab = $normalized;

            return;
        }

        // Tab panels stay mounted (Alpine x-show). Re-morphing on every ?tab= sync reloads
        // wire:ignore map chrome when switching to self-hosted location.
        $this->skipRender();
    }

    public function updatedProvidedBringItemIds(): void
    {
        // Live host-provides toggles on the additional-info tab must not remorph TinyMCE.
        $this->skipRender();
    }

    private function normalizeFormTab(?string $value): string
    {
        return in_array($value, self::FORM_TAB_ORDER, true) ? $value : 'main-details';
    }

    /**
     * @return array<string, true>
     */
    public function tabsWithValidationErrors(): array
    {
        $tabs = [];

        foreach ($this->getErrorBag()->keys() as $key) {
            $tabs[$this->validationAttributeTab($key)] = true;
        }

        return $tabs;
    }

    public function tabLabel(string $tab, string $label): string
    {
        $escapedLabel = e($label);

        if (! isset($this->tabsWithValidationErrors()[$tab])) {
            return $escapedLabel;
        }

        return $escapedLabel.' <span class="badge badge-error badge-xs ms-1" aria-hidden="true">!</span>';
    }

    /**
     * @return list<array{id: int, label: string, inherited: bool, host_provides: bool}>
     */
    public function inheritedSuggestedBringRows(): array
    {
        $typeId = $this->activity_type_id !== null && $this->activity_type_id !== ''
            ? (int) $this->activity_type_id
            : null;

        return app(ActivitySuggestedBringService::class)->listInheritedForForm(
            $typeId,
            array_values(array_unique(array_map('intval', $this->tag_ids))),
            $this->provided_bring_item_ids,
            $this->dismissed_bring_item_ids,
        );
    }

    public function dismissInheritedSuggestedBringItem(int $itemId): void
    {
        $itemId = (int) $itemId;
        if ($itemId <= 0) {
            return;
        }

        if (! in_array($itemId, $this->dismissed_bring_item_ids, true)) {
            $this->dismissed_bring_item_ids[] = $itemId;
        }

        $this->provided_bring_item_ids = array_values(array_filter(
            $this->provided_bring_item_ids,
            static fn (int $id): bool => $id !== $itemId,
        ));
    }

    public function addSuggestedBringExtraRow(): void
    {
        $this->suggested_bring_extras[] = [
            'label' => '',
            'host_provides' => false,
        ];
    }

    public function removeSuggestedBringExtraRow(int $index): void
    {
        if (! array_key_exists($index, $this->suggested_bring_extras)) {
            return;
        }

        unset($this->suggested_bring_extras[$index]);
        $this->suggested_bring_extras = array_values($this->suggested_bring_extras);
    }

    public function addNewTagSuggestedBringLine(int $newTagIndex): void
    {
        if (! array_key_exists($newTagIndex, $this->new_tags)) {
            return;
        }

        if (! isset($this->new_tags[$newTagIndex]['suggested_bring']) || ! is_array($this->new_tags[$newTagIndex]['suggested_bring'])) {
            $this->new_tags[$newTagIndex]['suggested_bring'] = [];
        }

        $this->new_tags[$newTagIndex]['suggested_bring'][] = '';
    }

    public function removeNewTagSuggestedBringLine(int $newTagIndex, int $lineIndex): void
    {
        if (! isset($this->new_tags[$newTagIndex]['suggested_bring'][$lineIndex])) {
            return;
        }

        unset($this->new_tags[$newTagIndex]['suggested_bring'][$lineIndex]);
        $this->new_tags[$newTagIndex]['suggested_bring'] = array_values($this->new_tags[$newTagIndex]['suggested_bring']);
    }

    private function validationAttributeTab(string $attribute): string
    {
        $root = str_contains($attribute, '.') ? explode('.', $attribute, 2)[0] : $attribute;

        return match ($root) {
            'name', 'description', 'activity_type_id', 'min_participants', 'max_participants',
            'minimum_age', 'maximum_age', 'duration_in_minutes', 'cancellation_deadline_in_hours' => 'main-details',
            'participants_only_description', 'provided_bring_item_ids', 'dismissed_bring_item_ids', 'suggested_bring_extras' => 'minor-details',
            'lottery_draw_in_hours', 'participation_mode', 'allows_observers', 'collect_familiarity', 'external_form_url' => 'participation-rules',
            'tag_ids', 'new_tags' => 'tags',
            'logo_source', 'selected_tag_media_id', 'gallery_media_id', 'croppedLogo', 'sourceImage' => 'image',
            default => 'hosting-mode',
        };
    }

    private function focusTabForValidationErrors(ValidationException $exception): void
    {
        $this->focusTabForValidationErrorKeys(array_keys($exception->validator->errors()->messages()));
    }

    /**
     * @param  list<string>  $errorKeys
     */
    private function focusTabForValidationErrorKeys(array $errorKeys): void
    {
        $tabsWithErrors = [];

        foreach ($errorKeys as $key) {
            $tabsWithErrors[$this->validationAttributeTab($key)] = true;
        }

        foreach (self::FORM_TAB_ORDER as $tab) {
            if (isset($tabsWithErrors[$tab])) {
                $this->tab = $tab;

                break;
            }
        }
    }

    private function hydrateLogoFieldsFromActivity(Activity $activity): void
    {
        $rawLogoSource = $activity->logo_source;
        if ($rawLogoSource instanceof ActivityLogoSource) {
            $this->logo_source = $rawLogoSource->value;
        } elseif (is_string($rawLogoSource) && $rawLogoSource !== '') {
            $this->logo_source = $rawLogoSource;
        } else {
            $this->logo_source = null;
        }

        $this->selected_tag_media_id = $activity->tag_media_id !== null
            ? (int) $activity->tag_media_id
            : null;

        $this->gallery_media_id = $activity->gallery_media_id !== null
            ? (int) $activity->gallery_media_id
            : null;
    }

    /**
     * @return list<array{tag_id: int, label: string, images: list<array{media_id: int, sources: MediaPictureSources}>}>
     */
    public function getAvailableTagImagesProperty(): array
    {
        return app(ActivityTagImageCatalog::class)->forTagIds($this->tag_ids);
    }

    /**
     * @return list<array{media_id: int, sources: MediaPictureSources}>
     */
    public function getAvailableGalleryImagesProperty(): array
    {
        $user = Auth::user();

        return $user !== null ? app(UserGalleryCatalog::class)->forUser($user) : [];
    }

    public function updatedTagIds(): void
    {
        $this->confirmedSkipSuggestedTagCategories = false;
        $this->pruneInvalidTagMediaSelection();
    }

    public function updatedNewTags(): void
    {
        $this->confirmedSkipSuggestedTagCategories = false;
    }

    public function updatedLogoSource(?string $value): void
    {
        if ($value !== ActivityLogoSource::Tag->value) {
            $this->selected_tag_media_id = null;
        }

        if ($value !== ActivityLogoSource::Gallery->value && $value !== ActivityLogoSource::Upload->value) {
            $this->gallery_media_id = null;
        }

        $this->reset('croppedLogo', 'sourceImage');
    }

    public function updatedGalleryMediaId(?int $value): void
    {
        $this->reset('croppedLogo', 'sourceImage');
    }

    public function clearCroppedLogo(): void
    {
        $this->reset('croppedLogo');
    }

    public function clearSourceImage(): void
    {
        $this->reset('sourceImage');
    }

    private function hasExistingUploadedLogo(): bool
    {
        $activity = $this->editingActivityId !== null
            ? Activity::query()->find($this->editingActivityId)
            : $this->duplicateSourceActivity();
        if ($activity === null) {
            return false;
        }

        $source = $activity->logo_source;
        $isUpload = $source === ActivityLogoSource::Upload
            || (is_string($source) && $source === ActivityLogoSource::Upload->value);
        if (! $isUpload) {
            return false;
        }

        // Duplicates copy logo media only; a legacy logo_path file cannot be shared safely.
        return $activity->getFirstMedia('logo') !== null
            || ($this->editingActivityId !== null && filled($activity->logo_path));
    }

    /**
     * Source activity for a duplicate prefill, re-authorized (owner or admin) on every use.
     */
    public function duplicateSourceActivity(): ?Activity
    {
        if ($this->editingActivityId !== null || $this->duplicateSourceActivityId === null) {
            return null;
        }

        $source = Activity::query()->find($this->duplicateSourceActivityId);

        return $source !== null && Auth::user()?->canModifyEntity($source) ? $source : null;
    }

    private function pruneInvalidTagMediaSelection(): void
    {
        if ($this->selected_tag_media_id === null) {
            return;
        }

        $availableIds = app(ActivityTagImageCatalog::class)->availableMediaIds($this->tag_ids);
        if (! in_array($this->selected_tag_media_id, $availableIds, true)) {
            $this->selected_tag_media_id = null;
        }

        if ($availableIds === [] && $this->logo_source === ActivityLogoSource::Tag->value) {
            $this->logo_source = null;
        }
    }

    private function duplicateQuerySlug(): ?string
    {
        $raw = request()->query('duplicate');
        if (! is_string($raw)) {
            return null;
        }
        $trim = trim($raw);

        return $trim === '' ? null : $trim;
    }

    private function applyGroupCalendarPrefill(): void
    {
        if ($this->editingActivityId !== null
            || $this->duplicateQuerySlug() !== null
            || $this->proposal_event_id !== null) {
            return;
        }

        $rawToken = request()->query('group_calendar');
        if (! is_string($rawToken) || trim($rawToken) === '') {
            return;
        }

        $user = Auth::user();
        if ($user === null) {
            return;
        }

        $prefill = app(GroupCalendarActivityPrefillService::class)->resolve($rawToken, $user);
        if ($prefill === null) {
            return;
        }

        $this->groupCalendarToken = $rawToken;
        $this->hosting_mode = Activity::HOSTING_MODE_SELF_HOSTED;
        $this->self_hosted_starts_at = $prefill->selfHostedStartsAt;
        $this->participation_mode = ParticipationMode::HostApproval->value;
        $this->min_participants = $prefill->playerCount;
        $this->max_participants = $prefill->playerCount;

        if ($prefill->tagIds !== []) {
            $this->tag_ids = $prefill->tagIds;
            $this->new_tags = [];
        }
    }

    public function loadFromPastActivity(int $id): void
    {
        if ($this->editingActivityId !== null) {
            return;
        }

        $source = $this->pastActivitiesForPrefillQuery()
            ->with(['tags', 'activitySeries', 'organization', 'place.parent'])
            ->whereKey($id)
            ->first();

        if ($source === null || ! Auth::user()?->canModifyEntity($source)) {
            return;
        }

        $preserveProposal = $this->proposal_event_id !== null;

        $this->applyDuplicatePrefillFromActivity(
            $source,
            appendCopySuffix: false,
            preserveProposalContext: $preserveProposal,
            copySuggestedBring: true,
        );

        if ($preserveProposal) {
            $this->hosting_mode = Activity::HOSTING_MODE_PROPOSED_TO_EVENT;
            $this->reconcileProposalTypeAfterContentPrefill();
            $this->applySlotParticipationConstraints();
        }

        $this->past_activity_prefill_activity_id = (int) $source->id;
        $this->past_activity_prefill_label = $this->pastActivityPrefillLabel($source);
    }

    public function clearPastActivityPrefill(): void
    {
        if ($this->editingActivityId !== null) {
            return;
        }

        $preserveProposal = $this->proposal_event_id !== null;
        $proposalEventId = $this->proposal_event_id;
        $proposalEventSearch = $this->proposal_event_search;
        $proposalSlotIds = $this->proposal_slot_ids;
        $proposalPreferredStart = $this->proposal_preferred_start_time;

        $this->past_activity_prefill_activity_id = null;
        $this->past_activity_prefill_label = '';
        $this->applyBlankCreateFormState($preserveProposal);

        if ($preserveProposal && $proposalEventId !== null) {
            $this->proposal_event_id = $proposalEventId;
            $this->proposal_event_search = $proposalEventSearch;
            $this->proposal_slot_ids = $proposalSlotIds;
            $this->proposal_preferred_start_time = $proposalPreferredStart;
            $this->hosting_mode = Activity::HOSTING_MODE_PROPOSED_TO_EVENT;
            $this->syncProposalEventSearchFromId();
            $this->applyProposalContextPrefill();
            $this->applySlotParticipationConstraints();
        }
    }

    private function applyBlankCreateFormState(bool $preserveProposalContext): void
    {
        $this->name = '';
        $this->description = '';
        $this->participants_only_description = '';
        $this->slug = '';
        $this->activity_type_id = $this->defaultActivityTypeId();
        $this->activity_series_id = null;
        $this->activity_series_name = '';
        $this->organization_id = null;
        $this->organization_name = '';
        $this->min_participants = null;
        $this->max_participants = null;
        $this->minimum_age = null;
        $this->maximum_age = null;
        $this->duration_in_minutes = null;
        $this->cancellation_deadline_in_hours = null;
        $this->lottery_draw_in_hours = null;
        $this->is_host_passive = false;
        $this->participation_mode = ParticipationMode::Open->value;
        $this->allows_observers = false;
        $this->collect_familiarity = false;
        $this->external_form_url = null;
        $this->tag_ids = [];
        $this->new_tags = [];
        $this->provided_bring_item_ids = [];
        $this->dismissed_bring_item_ids = [];
        $this->suggested_bring_extras = [];
        $this->logo_source = null;
        $this->selected_tag_media_id = null;
        $this->gallery_media_id = null;
        $this->reset('croppedLogo', 'sourceImage');
        $this->duplicateSourceActivityId = null;
        $this->confirmedSkipSuggestedTagCategories = false;

        if ($preserveProposalContext) {
            $this->hosting_mode = Activity::HOSTING_MODE_PROPOSED_TO_EVENT;
        } else {
            $this->hosting_mode = Activity::HOSTING_MODE_DRAFT;
            $this->self_hosted_starts_at = null;
            $this->self_hosted_venue_place_id = null;
            $this->self_hosted_room_name = null;
            $this->self_hosted_place_id = null;
            $this->place_ids = [];
            $this->new_places = [];
            $this->proposal_event_id = null;
            $this->proposal_event_search = '';
            $this->proposal_preferred_start_time = null;
            $this->proposal_slot_ids = [];
            $this->proposal_allowed_activity_type_ids = null;
            $this->resetSlotParticipationConstraints();
        }

        if ($this->participation_mode === ParticipationMode::Lottery->value) {
            $this->lottery_draw_in_hours = 24;
        }

        $this->normalizeParticipantBounds();
        $this->resetSelfHostedRoomTrackingFingerprints();
    }

    private function syncProposalEventSearchFromId(): void
    {
        if ($this->proposal_event_id === null) {
            return;
        }

        $event = $this->proposalEligibleEventsQuery()
            ->whereKey($this->proposal_event_id)
            ->first();

        if ($event === null) {
            $this->proposal_event_id = null;
            $this->proposal_event_search = '';

            return;
        }

        $this->proposal_event_search = $this->proposalEventLabel($event);
    }

    /**
     * @return Builder<Activity>
     */
    protected function pastActivitiesForPrefillQuery(): Builder
    {
        $userId = Auth::id();
        if ($userId === null) {
            return Activity::query()->whereRaw('0 = 1');
        }

        $startsAtSql = Activity::scheduleStartsAtSql();

        return Activity::query()
            ->where('activities.created_by', $userId)
            ->whereNull('activities.cancelled_at')
            ->ended()
            ->with(['slot.event:id,name'])
            ->orderByRaw("{$startsAtSql} DESC")
            ->orderByDesc('activities.id');
    }

    protected function pastActivityPrefillLabel(Activity $activity): string
    {
        $label = (string) $activity->name;
        $startsAt = $activity->scheduleStartsAt();
        if ($startsAt !== null) {
            $label .= ' — '.format_in_user_tz($startsAt, 'Y-m-d H:i');
        }

        $eventName = $activity->slot?->event?->name;
        if (is_string($eventName) && $eventName !== '') {
            $label .= ' ('.$eventName.')';
        }

        return $label;
    }

    /**
     * @return array{id: int, label: string}[]
     */
    #[Renderless]
    public function searchPastActivitiesForPrefill(string $query = ''): array
    {
        if ($this->editingActivityId !== null || Auth::id() === null) {
            return [];
        }

        $trimmed = mb_strtolower(trim($query));
        $activities = $this->pastActivitiesForPrefillQuery()
            ->limit(self::PAST_ACTIVITY_PREFILL_SUGGESTIONS_LIMIT * ($trimmed === '' ? 1 : 10))
            ->get();

        if ($trimmed !== '') {
            $activities = $activities
                ->filter(function (Activity $activity) use ($trimmed): bool {
                    return str_contains(mb_strtolower($this->pastActivityPrefillLabel($activity)), $trimmed)
                        || str_contains(mb_strtolower((string) $activity->name), $trimmed);
                })
                ->take(self::PAST_ACTIVITY_PREFILL_SUGGESTIONS_LIMIT)
                ->values();
        }

        return $activities
            ->take(self::PAST_ACTIVITY_PREFILL_SUGGESTIONS_LIMIT)
            ->map(fn (Activity $activity): array => [
                'id' => (int) $activity->id,
                'label' => $this->pastActivityPrefillLabel($activity),
            ])
            ->values()
            ->all();
    }

    protected function userHasPastActivitiesForPrefill(): bool
    {
        if ($this->editingActivityId !== null || Auth::id() === null) {
            return false;
        }

        return $this->pastActivitiesForPrefillQuery()->exists();
    }

    /**
     * @return array{id: int, label: string}[]
     */
    protected function initialPastActivityPrefillSuggestions(): array
    {
        return $this->searchPastActivitiesForPrefill('');
    }

    private function reconcileProposalTypeAfterContentPrefill(): void
    {
        if ($this->proposal_event_id === null) {
            return;
        }

        $slots = $this->proposalEffectiveSlots();
        if ($slots->isEmpty()) {
            return;
        }

        $allowedTypeIds = $this->proposalAllowedActivityTypeIdsFromSlots($slots);
        $this->proposal_allowed_activity_type_ids = $allowedTypeIds;
        if ($this->activity_type_id !== null && ! in_array((int) $this->activity_type_id, $allowedTypeIds, true)) {
            $this->activity_type_id = null;
        }
    }

    private function hydrateSuggestedBringFromActivity(Activity $source): void
    {
        $source->loadMissing(['providedSuggestedBringItems', 'dismissedSuggestedBringItems', 'suggestedBringExtras.translations']);

        $this->provided_bring_item_ids = $source->providedSuggestedBringItems
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $this->dismissed_bring_item_ids = $source->dismissedSuggestedBringItems
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $this->suggested_bring_extras = $source->suggestedBringExtras
            ->map(fn ($item): array => [
                'label' => $item->displayLabel(),
                'host_provides' => (bool) $item->host_provides,
            ])
            ->values()
            ->all();
    }

    /**
     * Copy content/options fields; keep series linkage. Self-hosted duplicates keep
     * hosting and bump dates from the latest session in the series; slotted stay draft.
     */
    private function applyDuplicatePrefillFromActivity(
        Activity $source,
        bool $appendCopySuffix = true,
        bool $preserveProposalContext = false,
        bool $copySuggestedBring = false,
    ): void {
        $base = (string) $source->name;
        if ($appendCopySuffix) {
            $suffix = __('ui.activities.duplicate_name_suffix');
            $maxBase = max(0, 255 - mb_strlen($suffix));
            $this->name = mb_substr($base, 0, $maxBase).$suffix;
        } else {
            $this->name = mb_substr($base, 0, 255);
        }
        $this->description = (string) ($source->description ?? '');
        $this->participants_only_description = (string) ($source->participants_only_description ?? '');
        $this->activity_type_id = $source->activity_type_id;
        $this->activity_series_id = $source->activity_series_id;
        $this->activity_series_name = (string) (optional($source->activitySeries)->name ?? '');
        $this->organization_id = $source->organization_id;
        $this->organization_name = (string) (optional($source->organization)->name ?? '');
        $this->min_participants = $source->min_participants;
        $this->max_participants = $source->max_participants;
        $this->normalizeParticipantBounds();
        $this->minimum_age = $source->minimum_age;
        $this->maximum_age = $source->maximum_age;
        $this->normalizeAgeBounds();
        $this->duration_in_minutes = $source->duration_in_minutes;
        $this->cancellation_deadline_in_hours = $source->cancellation_deadline_in_hours;
        $this->lottery_draw_in_hours = $source->lottery_draw_in_hours;
        $this->is_host_passive = (bool) $source->is_host_passive;
        $this->participation_mode = $source->participationMode()->value;
        $this->allows_observers = (bool) $source->allows_observers;
        $this->collect_familiarity = (bool) $source->collect_familiarity;
        $this->external_form_url = $source->external_form_url;
        $this->tag_ids = $source->tags->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $this->new_tags = [];
        $this->duplicateSourceActivityId = (int) $source->id;
        $this->hydrateLogoFieldsFromActivity($source);
        if ($this->logo_source === ActivityLogoSource::Upload->value && ! $this->hasExistingUploadedLogo()) {
            $this->logo_source = null;
        }

        if ($copySuggestedBring) {
            $this->hydrateSuggestedBringFromActivity($source);
        }

        if ($preserveProposalContext) {
            return;
        }

        $this->proposal_event_id = null;
        $this->proposal_preferred_start_time = null;
        $this->proposal_slot_ids = [];

        if ((int) $source->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED) {
            $this->hosting_mode = Activity::HOSTING_MODE_SELF_HOSTED;
            $this->self_hosted_place_id = $source->place_id;
            $selfHostedPlace = $source->place;
            if ($selfHostedPlace?->type === 'room') {
                $this->self_hosted_venue_place_id = $selfHostedPlace->parent_id;
                $this->self_hosted_room_name = $selfHostedPlace->name;
            } elseif ($selfHostedPlace?->type === 'venue') {
                $this->self_hosted_venue_place_id = $selfHostedPlace->id;
                $this->self_hosted_room_name = null;
            } else {
                $this->self_hosted_venue_place_id = null;
                $this->self_hosted_room_name = null;
            }
            if ($this->self_hosted_venue_place_id !== null) {
                $this->place_ids = [$this->self_hosted_venue_place_id];
            } else {
                $this->place_ids = [];
            }
            $this->new_places = [];

            $dateSource = $this->latestSeriesActivityForDuplicateDates($source);
            $startsAt = $dateSource->starts_at ?? $dateSource->scheduleStartsAt();
            $this->self_hosted_starts_at = $startsAt !== null
                ? app(EventEditionDateBumper::class)->formatForDatetimeLocal($startsAt)
                : null;
        } else {
            $this->hosting_mode = Activity::HOSTING_MODE_DRAFT;
            $this->self_hosted_starts_at = null;
            $this->self_hosted_venue_place_id = null;
            $this->self_hosted_room_name = null;
            $this->self_hosted_place_id = null;
            $this->place_ids = [];
            $this->new_places = [];
        }
    }

    /**
     * Date source for duplicate: latest session in the series when linked, else the source activity.
     */
    private function latestSeriesActivityForDuplicateDates(Activity $activity): Activity
    {
        if ($activity->activity_series_id === null) {
            return $activity;
        }

        $startsAtSql = Activity::scheduleStartsAtSql();
        $latest = Activity::query()
            ->where('activity_series_id', $activity->activity_series_id)
            ->orderByRaw("{$startsAtSql} DESC")
            ->orderByDesc('activities.id')
            ->first();

        return $latest ?? $activity;
    }

    public function updatedProposalEventId(mixed $value): void
    {
        $this->proposal_slot_ids = [];
        $normalized = ($value === '' || $value === null || (int) $value === 0) ? null : (int) $value;
        if ($normalized === null) {
            $this->proposal_preferred_start_time = null;
            $this->proposal_allowed_activity_type_ids = null;

            return;
        }

        $selected = $this->proposalEligibleEventsQuery()
            ->whereKey($normalized)
            ->first();

        if (! $selected) {
            $this->proposal_event_id = null;
            $this->proposal_preferred_start_time = null;
            $this->proposal_event_search = '';
            $this->proposal_allowed_activity_type_ids = null;

            return;
        }

        $this->proposal_event_search = $this->proposalEventLabel($selected);
        $this->applyProposalContextPrefill();
    }

    public function updatedProposalEventSearch(string $value): void
    {
        if (trim($value) !== '') {
            return;
        }

        $this->proposal_event_id = null;
        $this->proposal_preferred_start_time = null;
        $this->proposal_slot_ids = [];
        $this->proposal_allowed_activity_type_ids = null;
    }

    public function clearProposalEventSelection(string $search = ''): void
    {
        $this->proposal_event_id = null;
        $this->proposal_event_search = $search;
        $this->proposal_preferred_start_time = null;
        $this->proposal_slot_ids = [];
        $this->proposal_allowed_activity_type_ids = null;
    }

    public function updatedProposalSlotIds(): void
    {
        $this->applyProposalContextPrefill();
    }

    public function updatingHostingMode(mixed $value): void
    {
        $this->hostingModeBeforeChange = (int) $this->hosting_mode;
    }

    public function updatedHostingMode(): void
    {
        $nextMode = (int) $this->hosting_mode;
        $prevMode = (int) ($this->hostingModeBeforeChange ?? $nextMode);

        if (
            ! $this->allowHostingModeChangeWithoutConfirm
            && $this->editingActivityId !== null
            && $nextMode !== $prevMode
            && in_array((int) $this->initialHostingMode, [
                Activity::HOSTING_MODE_SELF_HOSTED,
                Activity::HOSTING_MODE_PROPOSED_TO_EVENT,
            ], true)
        ) {
            $this->pendingHostingMode = $nextMode;
            /** @noinspection PhpFieldImmediatelyRewrittenInspection */
            $this->allowHostingModeChangeWithoutConfirm = true;
            $this->hosting_mode = $prevMode;
            $this->allowHostingModeChangeWithoutConfirm = false;

            if ((int) $this->initialHostingMode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
                $this->openConfirm(
                    'confirm_hosting_mode_change_from_proposed',
                    __('ui.activities.hosting_mode_change_confirm_title'),
                    __('ui.activities.hosting_mode_change_from_proposed_confirm'),
                );
            } else {
                $this->openConfirm(
                    'confirm_hosting_mode_change_from_self_hosted',
                    __('ui.activities.hosting_mode_change_confirm_title'),
                    __('ui.activities.hosting_mode_change_confirm'),
                );
            }

            return;
        }

        if ($this->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED) {
            $this->resetProposalFields();
        } elseif ($this->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
            $this->resetSelfHostedFields();
        } else {
            $this->resetSelfHostedFields();
            $this->resetProposalFields();
        }

        $this->proposalFieldsReadonly =
            $this->editingActivityId !== null
            && (int) $this->initialHostingMode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT
            && (int) $this->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT;

        $this->resetSelfHostedRoomTrackingFingerprints();
        $this->hostingModeBeforeChange = (int) $this->hosting_mode;
    }

    public function runConfirmedAction(
        ActivityHostingModeService $hostingModes,
        TagSelectionService $tagSelectionService,
        LocationResolver $locationResolver,
        ActivityFormService $activityForm,
        PersistenceTiming $timing,
    ): void {
        $action = $this->pendingAction;
        $this->traitCloseConfirm();

        if ($action === null) {
            $this->pendingHostingMode = null;

            return;
        }

        if ($action === 'confirm_save_without_suggested_tags') {
            $this->confirmedSkipSuggestedTagCategories = true;
            $this->save($tagSelectionService, $hostingModes, $locationResolver, $activityForm, $timing);

            return;
        }

        $targetMode = Activity::HOSTING_MODE_DRAFT;
        /** @noinspection PhpFieldImmediatelyRewrittenInspection */
        $this->allowHostingModeChangeWithoutConfirm = true;
        $this->hosting_mode = $targetMode;
        $this->allowHostingModeChangeWithoutConfirm = false;
        $this->pendingHostingMode = null;

        if ($this->editingActivityId === null) {
            return;
        }

        $activity = Activity::query()->findOrFail($this->editingActivityId);
        $this->authorizeCreatedBy($activity);

        if ($action === 'confirm_hosting_mode_change_from_proposed' && ! $this->initialProposalCancelled) {
            $latestPendingProposal = ActivityProposal::query()
                ->where('activity_id', $activity->id)
                ->where('status', ActivityProposalStatus::Pending)
                ->latest('id')
                ->first();
            $latestPendingProposal?->delete();
            $this->initialProposalCancelled = true;
        }

        $hostingModes->setDraft($activity);

        $editUrl = route('activities.edit', ['activity' => $activity, 'tab' => 'hosting-mode']);
        if (($return = ManageFormBackUrl::storedReturnUrl()) !== null) {
            $editUrl = url_with_return($editUrl, $return);
        }
        $this->redirect($editUrl, navigate: true);
    }

    public function closeConfirm(): void
    {
        $this->traitCloseConfirm();
        $this->pendingHostingMode = null;
        $this->proposalFieldsReadonly = false;
    }

    private function resetProposalFields(): void
    {
        $this->proposal_event_id = null;
        $this->proposal_event_search = '';
        $this->proposal_preferred_start_time = null;
        $this->proposal_slot_ids = [];
        $this->proposal_allowed_activity_type_ids = null;
    }

    private function resetSelfHostedFields(): void
    {
        $this->self_hosted_starts_at = null;
        $this->self_hosted_venue_place_id = null;
        $this->self_hosted_room_name = null;
        $this->self_hosted_place_id = null;
        $this->place_ids = [];
        $this->new_places = [];
    }

    public function updatedPlaceIds(): void
    {
        // Map JS debounces live $set of place_ids. Re-morphing reloads wire:ignore Leaflet.
        if ($this->hosting_mode !== Activity::HOSTING_MODE_SELF_HOSTED) {
            $this->resetSelfHostedRoomTrackingFingerprints();
            $this->skipRender();

            return;
        }

        $fp = $this->computeSelfHostedPlaceIdsFingerprint();
        if ($fp === $this->cachedSelfHostedPlaceIdsFingerprint) {
            $this->skipRender();

            return;
        }

        $this->cachedSelfHostedPlaceIdsFingerprint = $fp;
        $this->self_hosted_room_name = null;
        $this->skipRender();
    }

    public function updatedNewPlaces(): void
    {
        // Map JS debounces live $set of new_places. Re-morphing reloads wire:ignore Leaflet.
        if ($this->hosting_mode !== Activity::HOSTING_MODE_SELF_HOSTED) {
            $this->resetSelfHostedRoomTrackingFingerprints();
            $this->skipRender();

            return;
        }

        $fp = $this->computeSelfHostedNewPlacesFingerprint();
        if ($fp === $this->cachedSelfHostedNewPlacesFingerprint) {
            $this->skipRender();

            return;
        }

        $this->cachedSelfHostedNewPlacesFingerprint = $fp;
        $this->self_hosted_room_name = null;
        $this->skipRender();
    }

    private function resetSelfHostedRoomTrackingFingerprints(): void
    {
        $this->cachedSelfHostedPlaceIdsFingerprint = $this->computeSelfHostedPlaceIdsFingerprint();
        $this->cachedSelfHostedNewPlacesFingerprint = $this->computeSelfHostedNewPlacesFingerprint();
    }

    private function computeSelfHostedPlaceIdsFingerprint(): string
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->place_ids),
            fn (int $id) => $id > 0
        )));
        sort($ids);

        return implode(',', $ids);
    }

    private function computeSelfHostedNewPlacesFingerprint(): string
    {
        $raw = json_encode($this->new_places) ?: '[]';

        return md5($raw);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    #[\Override]
    protected function prepareForValidation($attributes)
    {
        foreach (['min_participants', 'max_participants', 'minimum_age', 'maximum_age', 'duration_in_minutes', 'cancellation_deadline_in_hours', 'lottery_draw_in_hours'] as $key) {
            if ($this->{$key} === '') {
                $this->{$key} = null;
            }
        }
        foreach (['cancellation_deadline_in_hours', 'lottery_draw_in_hours'] as $key) {
            if ($this->{$key} !== null) {
                $value = (int) $this->{$key};
                $this->{$key} = $value >= 1 ? $value : null;
            }
        }

        $this->normalizeCancellationDeadlineHours();

        if ($this->proposal_event_id === '' || $this->proposal_event_id === 0) {
            $this->proposal_event_id = null;
        } elseif ($this->proposal_event_id !== null) {
            $this->proposal_event_id = (int) $this->proposal_event_id;
        }

        if ($this->activity_series_id === '' || $this->activity_series_id === 0) {
            $this->activity_series_id = null;
        } elseif ($this->activity_series_id !== null) {
            $this->activity_series_id = (int) $this->activity_series_id;
        }

        if ($this->organization_id === '' || $this->organization_id === 0) {
            $this->organization_id = null;
        } elseif ($this->organization_id !== null) {
            $this->organization_id = (int) $this->organization_id;
        }

        if ($this->proposal_preferred_start_time === '') {
            $this->proposal_preferred_start_time = null;
        }
        $this->proposal_event_search = trim($this->proposal_event_search);
        if ($this->hosting_mode === 0 || $this->hosting_mode === '') {
            $this->hosting_mode = Activity::HOSTING_MODE_DRAFT;
        } else {
            $this->hosting_mode = (int) $this->hosting_mode;
        }
        if ($this->hosting_mode !== Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
            $this->proposal_event_id = null;
            $this->proposal_preferred_start_time = null;
            $this->proposal_slot_ids = [];
            $this->proposal_event_search = '';
        }
        if ($this->self_hosted_starts_at === '') {
            $this->self_hosted_starts_at = null;
        }
        if ($this->self_hosted_place_id === 0 || $this->self_hosted_place_id === '') {
            $this->self_hosted_place_id = null;
        }
        if ($this->self_hosted_venue_place_id === 0 || $this->self_hosted_venue_place_id === '') {
            $this->self_hosted_venue_place_id = null;
        }
        if ($this->self_hosted_room_name !== null) {
            $this->self_hosted_room_name = trim($this->self_hosted_room_name);
            if ($this->self_hosted_room_name === '') {
                $this->self_hosted_room_name = null;
            }
        }
        $this->place_ids = array_values(array_unique(array_filter(array_map('intval', $this->place_ids), fn (int $id) => $id > 0)));
        if (count($this->place_ids) > 1) {
            $this->place_ids = [(int) $this->place_ids[0]];
        }
        if ($this->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED && $this->new_places !== []) {
            // When a new venue is being created from the map, ignore stale existing venue selection.
            $this->self_hosted_venue_place_id = null;
            $this->place_ids = [];
        }
        if ($this->hosting_mode === Activity::HOSTING_MODE_SELF_HOSTED && $this->self_hosted_venue_place_id === null && $this->place_ids !== []) {
            $this->self_hosted_venue_place_id = $this->place_ids[0];
        }

        $this->proposal_slot_ids = array_values(array_unique(array_filter(
            array_map('intval', $this->proposal_slot_ids),
            fn (int $id) => $id > 0
        )));

        foreach (array_keys($attributes) as $key) {
            if (property_exists($this, $key)) {
                $attributes[$key] = $this->{$key};
            }
        }

        return $attributes;
    }

    public function save(
        TagSelectionService $tagSelectionService,
        ActivityHostingModeService $hostingModes,
        LocationResolver $locationResolver,
        ActivityFormService $activityForm,
        PersistenceTiming $timing,
    ): mixed {
        $operation = $this->editingActivityId === null ? 'activity.create' : 'activity.update';
        $timing->start($operation);

        try {
            $validated = $this->withValidator(function ($validator): void {
                $validator->after(function ($validator): void {
                    if ($validator->errors()->isNotEmpty()) {
                        $this->focusTabForValidationErrorKeys(array_keys($validator->errors()->messages()));
                    }
                });
            })->validate($this->rules());
            $timing->checkpoint('validation');

            $seriesName = isset($validated['activity_series_name']) ? trim((string) $validated['activity_series_name']) : '';
            $validated['activity_series_id'] = $this->resolveActivitySeriesIdFromRequest(
                $validated['activity_series_id'] ?? null,
                $seriesName !== '' ? $seriesName : null
            );
            unset($validated['activity_series_name']);

            $orgName = isset($validated['organization_name']) ? trim((string) $validated['organization_name']) : '';
            $validated['organization_id'] = $this->resolveOrganizationIdFromRequest(
                $validated['organization_id'] ?? null,
                $orgName !== '' ? $orgName : null
            );
            unset($validated['organization_name']);

            if ($this->editingActivityId !== null) {
                $activity = Activity::query()->findOrFail($this->editingActivityId);
                $this->authorizeCreatedBy($activity);
            }
            $timing->checkpoint('authorization');

            if ($this->shouldConfirmMissingSuggestedTagCategories()) {
                $missingSuggestedKeys = $this->missingSuggestedTagCategoryKeys();
                $this->tab = 'tags';
                $this->openConfirm(
                    'confirm_save_without_suggested_tags',
                    __('ui.tags.suggested_categories_confirm_title'),
                    __('ui.tags.suggested_categories_confirm_message', [
                        'categories' => $this->suggestedTagCategoryLabels($missingSuggestedKeys),
                    ]),
                );

                return null;
            }

            /** @var array{message: string, url: string} $result */
            $result = $activityForm->persist(
                $this,
                $validated,
                $tagSelectionService,
                $hostingModes,
                $locationResolver,
                $timing,
            );

            // Same pattern as ShowEvent/ShowActivity deletes: toast in this Livewire
            // response, then wire:navigate so the persisted Mary toaster stays visible.
            $this->success($result['message']);
            $this->redirect($result['url'], navigate: true);

            return null;
        } catch (ValidationException $exception) {
            $this->focusTabForValidationErrors($exception);

            throw $exception;
        } finally {
            $timing->recordIfSlow();
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $activityTypeRules = ['required', 'integer', 'exists:activity_types,id'];
        if ($this->proposal_allowed_activity_type_ids !== null) {
            $activityTypeRules[] = Rule::in($this->proposal_allowed_activity_type_ids);
        }

        $participantsLimit = $this->participantsMaxLimit();

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'participants_only_description' => ['nullable', 'string'],
            'activity_type_id' => $activityTypeRules,
            'activity_series_id' => ['nullable', 'integer', Rule::exists(ActivitySeries::class, 'id')->withoutTrashed()],
            'activity_series_name' => ['nullable', 'string', 'max:255'],
            'organization_id' => ['nullable', 'integer', Rule::exists(Organization::class, 'id')->withoutTrashed()],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'min_participants' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.$participantsLimit,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $max = $this->max_participants;
                    if ($max !== null && $max !== '' && (int) $value > (int) $max) {
                        $fail(__('ui.activities.min_participants_lte_max'));
                    }
                },
            ],
            'max_participants' => [
                'nullable',
                'integer',
                'min:1',
                'max:'.$participantsLimit,
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $min = $this->min_participants;
                    if ($min !== null && $min !== '' && (int) $value < (int) $min) {
                        $fail(__('ui.activities.max_participants_gte_min'));
                    }
                },
            ],
            'minimum_age' => [
                'nullable',
                'integer',
                'min:1',
                'max:18',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $max = $this->maximum_age;
                    if ($max !== null && $max !== '' && (int) $value > (int) $max) {
                        $fail(__('ui.activities.min_age_lte_max'));
                    }
                },
            ],
            'maximum_age' => [
                'nullable',
                'integer',
                'min:1',
                'max:18',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $min = $this->minimum_age;
                    if ($min !== null && $min !== '' && (int) $value < (int) $min) {
                        $fail(__('ui.activities.max_age_gte_min'));
                    }
                },
            ],
            'duration_in_minutes' => ['nullable', Rule::numeric()->integer()->min(0)->multipleOf(5)],
            'cancellation_deadline_in_hours' => ['nullable', 'integer', 'min:1'],
            'lottery_draw_in_hours' => [
                Rule::requiredIf(fn (): bool => $this->participation_mode === ParticipationMode::Lottery->value),
                'nullable',
                'integer',
                'min:1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->participationConstrainedBySlots || $this->participation_mode !== ParticipationMode::Lottery->value) {
                        return;
                    }
                    if ($this->allowedLotteryDrawHours !== [] && ! in_array((int) $value, $this->allowedLotteryDrawHours, true)) {
                        $fail(__('ui.slots.participation_lottery_hours_not_allowed'));
                    }
                },
            ],
            'participation_mode' => [
                'required',
                'string',
                Rule::in(ParticipationMode::values()),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->participationConstrainedBySlots) {
                        return;
                    }
                    if (! in_array((string) $value, $this->allowedParticipationModes, true)) {
                        $fail(__('ui.slots.participation_mode_not_allowed'));
                    }
                },
            ],
            'allows_observers' => [
                'nullable',
                'boolean',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->participationConstrainedBySlots || $this->allowedAllowsObservers === []) {
                        return;
                    }
                    $normalized = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($normalized === null) {
                        return;
                    }
                    if (! in_array($normalized, $this->allowedAllowsObservers, true)) {
                        $fail(__('ui.slots.participation_allows_observers_not_allowed'));
                    }
                },
            ],
            'collect_familiarity' => ['nullable', 'boolean'],
            'external_form_url' => ['nullable', 'string', 'max:2048', new ActivityExternalFormUrlRule],
            'is_host_passive' => ['nullable', 'boolean'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'new_tags' => ['nullable', 'array'],
            'new_tags.*.label' => ['nullable', 'string', 'max:255'],
            'new_tags.*.category_id' => ['nullable', 'integer', 'exists:tag_categories,id'],
            'new_tags.*.suggested_bring' => ['nullable', 'array'],
            'new_tags.*.suggested_bring.*' => ['nullable', 'string', 'max:255'],
            'provided_bring_item_ids' => ['nullable', 'array'],
            'provided_bring_item_ids.*' => ['integer', 'exists:suggested_bring_items,id'],
            'dismissed_bring_item_ids' => ['nullable', 'array'],
            'dismissed_bring_item_ids.*' => ['integer', 'exists:suggested_bring_items,id'],
            'suggested_bring_extras' => ['nullable', 'array'],
            'suggested_bring_extras.*.label' => ['nullable', 'string', 'max:255'],
            'suggested_bring_extras.*.host_provides' => ['nullable', 'boolean'],
            'logo_source' => ['nullable', 'string', Rule::in(array_map(static fn (ActivityLogoSource $s) => $s->value, ActivityLogoSource::cases()))],
            'selected_tag_media_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $this->logo_source === ActivityLogoSource::Tag->value),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->logo_source !== ActivityLogoSource::Tag->value) {
                        return;
                    }
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! app(ActivityTagImageCatalog::class)->mediaBelongsToSelectedTags((int) $value, $this->tag_ids)) {
                        $fail(__('ui.activities.image_invalid_tag_media'));
                    }
                },
            ],
            'gallery_media_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $this->logo_source === ActivityLogoSource::Gallery->value),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->logo_source !== ActivityLogoSource::Gallery->value) {
                        return;
                    }
                    if ($value === null || $value === '') {
                        return;
                    }
                    $user = Auth::user();
                    $currentlyAttachedId = $this->editingActivityId !== null
                        ? Activity::query()->whereKey($this->editingActivityId)->value('gallery_media_id')
                        : $this->duplicateSourceActivity()?->gallery_media_id;
                    $currentlyAttachedId = $currentlyAttachedId !== null ? (int) $currentlyAttachedId : null;
                    if ($user === null || ! app(UserGalleryCatalog::class)->isAllowedGalleryMediaId(
                        (int) $value,
                        $user,
                        $currentlyAttachedId,
                    )) {
                        $fail(__('ui.activities.image_invalid_gallery_media'));
                    }
                },
            ],
            'croppedLogo' => [
                Rule::requiredIf(fn (): bool => $this->logo_source === ActivityLogoSource::Upload->value
                    && ! $this->hasExistingUploadedLogo()),
                'nullable',
                'image',
                'max:5120',
                'mimes:jpeg,jpg,png,webp',
            ],
            'sourceImage' => [
                'nullable',
                'image',
                'max:12288',
                'mimes:jpeg,jpg,png,webp',
            ],
            'hosting_mode' => ['required', Rule::in(Activity::hostingModes())],
            'self_hosted_starts_at' => [
                'nullable',
                'date',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '' || $this->hosting_mode !== Activity::HOSTING_MODE_SELF_HOSTED) {
                        return;
                    }
                    $parsed = parse_datetime_to_utc((string) $value);
                    if ($parsed !== null && $parsed->lt(now()->setTimezone('UTC'))) {
                        $fail(__('ui.activities.self_hosted_starts_at_future_only'));
                    }
                },
            ],
            'self_hosted_venue_place_id' => ['nullable', 'integer', Rule::exists('places', 'id')->where(fn ($q) => $q->where('type', 'venue'))],
            'self_hosted_room_name' => ['nullable', 'string', 'max:255'],
            'self_hosted_place_id' => ['nullable', 'integer', 'exists:places,id'],
            'place_ids' => ['nullable', 'array'],
            'place_ids.*' => ['integer', Rule::exists('places', 'id')->where(fn ($q) => $q->where('type', 'venue'))],
            'new_places' => ['nullable', 'array'],
            'new_places.*.name' => ['nullable', 'string', 'max:255'],
            'new_places.*.address' => ['nullable', 'string', 'max:500'],
            'new_places.*.city' => ['nullable', 'string', 'max:255'],
            'new_places.*.country' => ['nullable', 'string', 'max:255'],
            'new_places.*.city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'new_places.*.country_id' => ['nullable', 'integer', 'exists:countries,id'],
            'new_places.*.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'new_places.*.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ...$this->proposalFieldValidationRules(),
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function proposalFieldValidationRules(): array
    {
        return [
            'proposal_event_id' => [
                Rule::requiredIf(fn (): bool => (int) $this->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT),
                'nullable',
                'integer',
                Rule::exists('events', 'id')->where(function ($query) {
                    $query->where(function ($q) {
                        $q->where('ends_at', '>', now())
                            ->orWhere(function ($q2) {
                                $q2->whereNull('ends_at')
                                    ->whereNotNull('starts_at')
                                    ->where('starts_at', '>', now());
                            });
                    });
                }),
            ],
            'proposal_slot_ids' => ['nullable', 'array'],
            'proposal_slot_ids.*' => [
                'integer',
                Rule::exists('slots', 'id')->where(function ($query) {
                    if ($this->proposal_event_id === null || $this->proposal_event_id === 0) {
                        $query->whereRaw('1 = 0');

                        return;
                    }
                    $query->where('event_id', $this->proposal_event_id)->whereNull('activity_id');
                }),
            ],
        ];
    }

    /**
     * @return Collection<int, Event>
     */
    protected function futureEventsForProposal(): Collection
    {
        return $this->proposalEligibleEventsQuery()
            ->orderBy('starts_at')
            ->get();
    }

    protected function proposalEligibleEventsQuery(): Builder
    {
        return Event::query()
            ->where(function ($q) {
                $q->where('ends_at', '>', now())
                    ->orWhere(function ($q2) {
                        $q2->whereNull('ends_at')
                            ->whereNotNull('starts_at')
                            ->where('starts_at', '>', now());
                    });
            });
    }

    /**
     * @return array{id: int, label: string}[]
     */
    #[Renderless]
    public function searchProposalEvents(string $query = ''): array
    {
        $trimmed = trim($query);
        $eventsQuery = $this->proposalEligibleEventsQuery()
            ->orderBy('starts_at');
        if ($trimmed === '') {
            $events = $eventsQuery
                ->limit(self::PROPOSAL_EVENT_SUGGESTIONS_LIMIT)
                ->get();
        } else {
            $normalizedQuery = mb_strtolower($trimmed);
            $events = $eventsQuery
                ->limit(self::PROPOSAL_EVENT_SUGGESTIONS_LIMIT * 10)
                ->get()
                ->filter(function (Event $event) use ($normalizedQuery): bool {
                    $label = mb_strtolower($this->proposalEventLabel($event));

                    return str_contains($label, $normalizedQuery);
                })
                ->take(self::PROPOSAL_EVENT_SUGGESTIONS_LIMIT)
                ->values();
        }

        return $events
            ->map(fn (Event $event): array => ['id' => (int) $event->id, 'label' => $this->proposalEventLabel($event)])
            ->values()
            ->all();
    }

    protected function proposalEventLabel(Event $event): string
    {
        $label = (string) $event->name;
        if ($event->starts_at) {
            $label .= ' — '.format_in_user_tz($event->starts_at, 'Y-m-d H:i');
        }

        return $label;
    }

    /**
     * Preferred slots explicitly selected for the proposal (empty when none chosen).
     *
     * @return Collection<int, Slot>
     */
    protected function proposalSelectedSlots(): Collection
    {
        if (! $this->proposal_event_id || $this->proposal_slot_ids === []) {
            return new Collection;
        }

        return Slot::query()
            ->with('activityTypes:id')
            ->where('event_id', $this->proposal_event_id)
            ->whereNull('activity_id')
            ->whereIn('id', $this->proposal_slot_ids)
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @return Collection<int, Slot>
     */
    protected function proposalEffectiveSlots(): Collection
    {
        if (! $this->proposal_event_id) {
            return new Collection;
        }

        $query = Slot::query()
            ->with('activityTypes:id')
            ->where('event_id', $this->proposal_event_id)
            ->whereNull('activity_id');

        if ($this->proposal_slot_ids !== []) {
            $query->whereIn('id', $this->proposal_slot_ids);
        }

        return $query
            ->orderBy('starts_at')
            ->get();
    }

    protected function applyProposalContextPrefill(): void
    {
        if ($this->editingActivityId !== null || $this->duplicateQuerySlug() !== null || ! $this->proposal_event_id) {
            return;
        }

        $this->hosting_mode = Activity::HOSTING_MODE_PROPOSED_TO_EVENT;

        $slots = $this->proposalEffectiveSlots();
        if ($slots->isEmpty()) {
            return;
        }

        $allowedTypeIds = $this->proposalAllowedActivityTypeIdsFromSlots($slots);
        $this->proposal_allowed_activity_type_ids = $allowedTypeIds;
        if ($this->activity_type_id !== null && ! in_array((int) $this->activity_type_id, $allowedTypeIds, true)) {
            $this->activity_type_id = null;
        }

        $prefilledMaxParticipants = $slots
            ->pluck('max_capacity')
            ->filter(fn (mixed $capacity): bool => $capacity !== null)
            ->map(fn (mixed $capacity): int => max(1, ((int) $capacity) - 1))
            ->max();
        if (is_int($prefilledMaxParticipants)) {
            $this->max_participants = $prefilledMaxParticipants;
        }

        $this->normalizeParticipantBounds();

        $prefilledDuration = $slots
            ->map(function (Slot $slot): ?int {
                if ($slot->starts_at === null || $slot->ends_at === null || $slot->ends_at->lte($slot->starts_at)) {
                    return null;
                }

                return $slot->starts_at->diffInMinutes($slot->ends_at);
            })
            ->filter(fn ($minutes) => $minutes > 0)
            ->min();
        if (is_int($prefilledDuration)) {
            $this->duration_in_minutes = $prefilledDuration;
        }

        $this->applySlotParticipationConstraints();
    }

    protected function applySlotParticipationConstraints(): void
    {
        if ($this->editingActivityId !== null || $this->duplicateQuerySlug() !== null || ! $this->proposal_event_id) {
            $this->resetSlotParticipationConstraints();

            return;
        }

        $slots = $this->proposalSelectedSlots();
        $forcingSlots = app(SlotParticipationConstraintService::class)->constrainingSlots($slots);

        if ($forcingSlots->isEmpty()) {
            $this->resetSlotParticipationConstraints();

            return;
        }

        $state = app(SlotParticipationConstraintService::class)->resolveConstraintState(
            $forcingSlots,
            $this->participation_mode,
            $this->lottery_draw_in_hours,
            $this->allows_observers,
        );

        $this->participationConstrainedBySlots = $state['constrained'];
        $this->allowedParticipationModes = $state['allowed_modes'];
        $this->allowedLotteryDrawHours = $state['allowed_lottery_draw_hours'];
        $this->allowedAllowsObservers = $state['allowed_allows_observers'];
        $this->lotteryDrawHoursLockedBySlots = $state['lottery_draw_hours_locked'];
        $this->allowsObserversLockedBySlots = $state['allows_observers_locked'];

        if (! in_array($this->participation_mode, $this->allowedParticipationModes, true)) {
            $this->participation_mode = $this->allowedParticipationModes[0] ?? ParticipationMode::Open->value;
        }

        if ($this->participation_mode === ParticipationMode::Lottery->value) {
            if ($this->allowedLotteryDrawHours !== []) {
                if ($this->lottery_draw_in_hours === null || ! in_array((int) $this->lottery_draw_in_hours, $this->allowedLotteryDrawHours, true)) {
                    $this->lottery_draw_in_hours = $this->allowedLotteryDrawHours[0];
                }
            } elseif ($this->lottery_draw_in_hours === null) {
                $this->lottery_draw_in_hours = 24;
            }
        }

        if ($this->allowedAllowsObservers !== []) {
            if (! in_array($this->allows_observers, $this->allowedAllowsObservers, true)) {
                $this->allows_observers = $this->allowedAllowsObservers[0];
            }
        }
    }

    protected function resetSlotParticipationConstraints(): void
    {
        $this->participationConstrainedBySlots = false;
        $this->allowedParticipationModes = ParticipationMode::values();
        $this->allowedLotteryDrawHours = [];
        $this->allowedAllowsObservers = [];
        $this->lotteryDrawHoursLockedBySlots = false;
        $this->allowsObserversLockedBySlots = false;
    }

    /**
     * @param  Collection<int, Slot>  $slots
     * @return list<int>
     */
    protected function proposalAllowedActivityTypeIdsFromSlots(Collection $slots): array
    {
        $allActivityTypeIds = ActivityType::query()->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $allowed = $allActivityTypeIds;

        foreach ($slots as $slot) {
            $slotAllowed = $slot->activity_types_ids;
            if ($slotAllowed === []) {
                continue;
            }
            $allowed = array_values(array_intersect($allowed, $slotAllowed));
        }

        return $allowed;
    }

    /**
     * @return array{min: ?string, max: ?string, minUtc: ?Carbon, maxUtc: ?Carbon}
     */
    protected function proposalEventPreferredTimeBounds(): array
    {
        if (! $this->proposal_event_id) {
            return ['min' => null, 'max' => null, 'minUtc' => null, 'maxUtc' => null];
        }

        $event = $this->proposalEligibleEventsQuery()
            ->whereKey($this->proposal_event_id)
            ->first();
        if (! $event) {
            return ['min' => null, 'max' => null, 'minUtc' => null, 'maxUtc' => null];
        }

        return [
            'min' => $event->starts_at ? format_datetime_local_input($event->starts_at) : null,
            'max' => $event->ends_at ? format_datetime_local_input($event->ends_at) : null,
            'minUtc' => $event->starts_at?->copy()->setTimezone('UTC'),
            'maxUtc' => $event->ends_at?->copy()->setTimezone('UTC'),
        ];
    }

    protected function preferredTimeWithinBounds(?string $preferredLocal, mixed $minUtc, mixed $maxUtc): bool
    {
        if ($preferredLocal === null || $preferredLocal === '') {
            return true;
        }
        $preferredUtc = parse_datetime_to_utc($preferredLocal);
        if ($preferredUtc === null) {
            return true;
        }
        if ($minUtc !== null && $preferredUtc->lt($minUtc)) {
            return false;
        }

        return $maxUtc === null || $preferredUtc->lte($maxUtc);
    }

    private function normalizeParticipantBounds(): void
    {
        $limit = $this->participantsMaxLimit();

        if ($this->min_participants !== null && $this->min_participants < 1) {
            $this->min_participants = 1;
        }
        if ($this->max_participants !== null && $this->max_participants < 1) {
            $this->max_participants = 1;
        }
        if ($this->min_participants !== null && $this->min_participants > $limit) {
            $this->min_participants = $limit;
        }
        if ($this->max_participants !== null && $this->max_participants > $limit) {
            $this->max_participants = $limit;
        }
        if ($this->min_participants !== null && $this->max_participants !== null && $this->min_participants > $this->max_participants) {
            $this->min_participants = $this->max_participants;
        }

        $this->normalizeCancellationDeadlineHours();
    }

    private function normalizeCancellationDeadlineHours(): void
    {
        if ($this->max_participants === null) {
            $this->cancellation_deadline_in_hours = null;

            return;
        }

        if ($this->editingActivityId === null && $this->cancellation_deadline_in_hours === null) {
            $this->cancellation_deadline_in_hours = 24;
        }
    }

    public function updatedMaxParticipants(mixed $value): void
    {
        if ($value === '' || $value === null) {
            $this->max_participants = null;
        } else {
            $this->max_participants = (int) $value;
        }

        $this->normalizeParticipantBounds();
    }

    private function normalizeAgeBounds(): void
    {
        $limit = 18;

        if ($this->minimum_age !== null && $this->minimum_age < 1) {
            $this->minimum_age = 1;
        }
        if ($this->maximum_age !== null && $this->maximum_age < 1) {
            $this->maximum_age = 1;
        }
        if ($this->minimum_age !== null && $this->minimum_age > $limit) {
            $this->minimum_age = $limit;
        }
        if ($this->maximum_age !== null && $this->maximum_age > $limit) {
            $this->maximum_age = $limit;
        }
        if ($this->minimum_age !== null && $this->maximum_age !== null && $this->minimum_age > $this->maximum_age) {
            $this->minimum_age = $this->maximum_age;
        }
    }

    public function participantsMaxLimit(): int
    {
        return ActivityType::maxParticipantsLimitForId($this->activity_type_id);
    }

    public function updatedActivityTypeId(mixed $value): void
    {
        $this->activity_type_id = $value !== null && $value !== '' ? (int) $value : null;
        $this->confirmedSkipSuggestedTagCategories = false;
        $this->normalizeParticipantBounds();
    }

    protected function shouldConfirmMissingSuggestedTagCategories(): bool
    {
        if ($this->confirmedSkipSuggestedTagCategories) {
            return false;
        }

        if (app()->runningUnitTests() && ! $this->enforceSuggestedTagCategoriesConfirmInTests) {
            return false;
        }

        return $this->missingSuggestedTagCategoryKeys() !== [];
    }

    /**
     * @return list<string>
     */
    protected function missingSuggestedTagCategoryKeys(): array
    {
        $slug = $this->activity_type_id !== null
            ? ActivityType::query()->whereKey($this->activity_type_id)->value('slug')
            : null;

        return ActivityTypeSuggestedTagCategories::missingKeysForSlug(
            is_string($slug) ? $slug : null,
            $this->filledTagCategoryKeys(),
        );
    }

    /**
     * @return list<string>
     */
    protected function filledTagCategoryKeys(): array
    {
        $keys = [];

        $tagIds = array_values(array_unique(array_filter(
            array_map('intval', $this->tag_ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($tagIds !== []) {
            $fromTags = Tag::query()
                ->whereIn('id', $tagIds)
                ->with('tagCategory')
                ->get()
                ->map(static fn (Tag $tag): ?string => $tag->tagCategory?->key)
                ->filter(static fn (?string $key): bool => is_string($key) && $key !== '')
                ->values()
                ->all();
            $keys = array_merge($keys, $fromTags);
        }

        $categoryIds = [];
        foreach ($this->new_tags as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $categoryId = (int) ($row['category_id'] ?? 0);
            if ($label === '' || $categoryId <= 0) {
                continue;
            }
            $categoryIds[] = $categoryId;
        }

        if ($categoryIds !== []) {
            $fromNew = TagCategory::query()
                ->whereIn('id', array_values(array_unique($categoryIds)))
                ->pluck('key')
                ->filter(static fn (mixed $key): bool => is_string($key) && $key !== '')
                ->values()
                ->all();
            $keys = array_merge($keys, $fromNew);
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param  list<string>  $categoryKeys
     */
    protected function suggestedTagCategoryLabels(array $categoryKeys): string
    {
        if ($categoryKeys === []) {
            return '';
        }

        $locale = app()->getLocale();
        $labelsByKey = TagCategory::query()
            ->with('translations')
            ->whereIn('key', $categoryKeys)
            ->get()
            ->mapWithKeys(static fn (TagCategory $category): array => [
                (string) $category->key => (string) $category->name($locale),
            ]);

        $labels = [];
        foreach ($categoryKeys as $key) {
            $labels[] = (string) ($labelsByKey[$key] ?? $key);
        }

        return implode(', ', $labels);
    }

    protected function defaultActivityTypeId(): ?int
    {
        $rpgTypeId = ActivityType::findBySlug(ActivityType::SLUG_RPG)?->id;
        if ($rpgTypeId !== null) {
            $rpgTypeId = (int) $rpgTypeId;
            if ($this->proposal_allowed_activity_type_ids === null
                || in_array($rpgTypeId, $this->proposal_allowed_activity_type_ids, true)) {
                return $rpgTypeId;
            }
        }

        if ($this->proposal_allowed_activity_type_ids !== null && count($this->proposal_allowed_activity_type_ids) === 1) {
            return (int) $this->proposal_allowed_activity_type_ids[0];
        }

        return null;
    }

    public function render()
    {
        $editingActivity = null;
        if ($this->editingActivityId !== null) {
            $editingActivity = Activity::query()
                ->with(['creator', 'canceller', 'slot.event'])
                ->find($this->editingActivityId);
        }

        $proposalEventSlots = collect();
        if ($this->proposal_event_id) {
            $proposalEventSlots = Event::query()
                ->whereKey($this->proposal_event_id)
                ->first()
                ?->slots()
                ->orderBy('starts_at')
                ->get() ?? collect();
        }

        $venues = Place::query()
            ->where('type', 'venue')
            ->orderBy('name')
            ->get();
        $placesUnified = $venues
            ->map(function (Place $place) {
                $loc = $place->locationLabel();

                return [
                    'id' => (int) $place->id,
                    'label' => $loc !== '' ? "{$place->name} ({$loc})" : $place->name,
                    'lat' => $place->latitude !== null ? (float) $place->latitude : null,
                    'lng' => $place->longitude !== null ? (float) $place->longitude : null,
                ];
            })
            ->values()
            ->all();
        $selfHostedPlacesConfig = [
            'places' => $placesUnified,
            'initialSelectedIds' => $this->self_hosted_venue_place_id
                ? [(int) $this->self_hosted_venue_place_id]
                : ($this->place_ids !== [] ? [(int) $this->place_ids[0]] : []),
            'initialNewPlaces' => $this->new_places,
            'searchUrl' => route('geocode.search'),
            'reverseUrl' => route('geocode.reverse'),
            'singleSelect' => true,
            'maxNewVenues' => 1,
            'disallowMixSelectedAndNew' => true,
            'hideSelectedChips' => true,
            'openSuggestionsOnFocus' => true,
            'emptyQuerySuggestions' => 'saved_places_only',
            'limitRemoteToViewport' => true,
            'debounceLivewireMs' => 450,
            'strings' => [
                'yourPlaces' => __('Saved Venues'),
                'mapSearch' => __('Map search'),
                'noResults' => __('No results'),
                'newVenuesHeading' => __('New venues (created when you save)'),
                'newVenueNumber' => __('Venue'),
                'removeVenue' => __('Remove'),
                'addedThisForm' => __('Added on this form'),
            ],
        ];
        $roomsFetchUrlTemplate = url('/places/__PLACE__/rooms');
        $proposalEventSuggestions = $this->searchProposalEvents();

        $locale = app()->getLocale();
        $tagSelection = app(TagSelectionService::class);
        $activityTypeSlug = $this->activity_type_id !== null
            ? ActivityType::query()->whereKey($this->activity_type_id)->value('slug')
            : null;
        $suggestedCategoryKeys = ActivityTypeSuggestedTagCategories::keysForSlug(
            is_string($activityTypeSlug) ? $activityTypeSlug : null
        );
        $tagCategories = TagCategory::query()
            ->with('translations')
            ->orderBy('key')
            ->get();
        $activityTagPickerConfig = [
            'locale' => $locale,
            'semanticByTagCategory' => config('activity-badges.semantic_by_tag_category', []),
            'defaultTaxonomySemantic' => config('activity-badges.semantic_by_kind.taxonomy_tag', 'neutral'),
            'suggestedCategoryKeys' => $suggestedCategoryKeys,
            'categories' => $tagCategories
                ->map(static fn (TagCategory $cat) => [
                    'id' => (int) $cat->id,
                    'key' => (string) $cat->key,
                    'name' => (string) $cat->name($locale),
                ])
                ->values()
                ->all(),
            'tags' => $tagSelection->tagsPayloadForActivityPicker(
                Tag::query()->forActivityFormPicker()->get(),
                $locale
            ),
            'initialSelectedIds' => $this->tag_ids,
            'initialNewTags' => $this->new_tags,
            'strings' => [
                'createTag' => __('Create tag'),
                'auto' => __('auto'),
            ],
        ];

        $activityTypesQuery = ActivityType::query()->orderBy('id');
        if ($this->proposal_allowed_activity_type_ids !== null) {
            $activityTypesQuery->whereIn('id', $this->proposal_allowed_activity_type_ids);
        }

        $logoPreviewUrl = null;
        $cropSourceImageUrl = null;
        $galleryCropSourceUrl = null;
        $galleryCropPreviewUrl = null;
        $catalog = app(UserGalleryCatalog::class);
        $logoImageActivity = $editingActivity ?? $this->duplicateSourceActivity();

        if ($this->logo_source === ActivityLogoSource::Gallery->value && $this->gallery_media_id !== null) {
            $user = Auth::user();
            $galleryMedia = $user !== null
                ? $catalog->findForUser((int) $this->gallery_media_id, $user)
                : null;

            if ($galleryMedia !== null) {
                $galleryCropSourceUrl = $catalog->sourceUrl($galleryMedia);
                $galleryCropPreviewUrl = $catalog->previewUrl($galleryMedia);
            }

            if ($logoImageActivity !== null && $logoImageActivity->logo_source === ActivityLogoSource::Gallery) {
                $logoMedia = $logoImageActivity->getFirstMedia('logo');
                if ($logoMedia !== null
                    && (int) $logoImageActivity->gallery_media_id === (int) $this->gallery_media_id
                ) {
                    $logoPreviewUrl = MediaPictureSources::fromMediaWithPreset($logoMedia, 'listing_card')->webpSrc();
                }
            }

            if ($logoPreviewUrl === null) {
                $logoPreviewUrl = $galleryCropPreviewUrl;
            }
        } elseif ($logoImageActivity !== null && $logoImageActivity->logo_source === ActivityLogoSource::Upload) {
            $logoMedia = $logoImageActivity->getFirstMedia('logo');
            if ($logoMedia !== null) {
                $logoPreviewUrl = MediaPictureSources::fromMediaWithPreset($logoMedia, 'listing_card')->webpSrc();
            }
            $cropSourceImageUrl = $logoImageActivity->cropSourceImageUrl();
        }

        if ($this->croppedLogo !== null) {
            $logoPreviewUrl = $this->croppedLogo->temporaryUrl();
        }

        return view('livewire.activities.manage-activity-form', [
            'logoPreviewUrl' => $logoPreviewUrl,
            'cropSourceImageUrl' => $cropSourceImageUrl,
            'galleryCropSourceUrl' => $galleryCropSourceUrl,
            'galleryCropPreviewUrl' => $logoPreviewUrl,
            'backUrl' => ManageFormBackUrl::resolve(
                $editingActivity !== null ? route('activities.show', $editingActivity) : null,
            ),
            'activityTagPickerConfig' => $activityTagPickerConfig,
            'suggestedTagCategoryKeys' => $suggestedCategoryKeys,
            'futureEvents' => $this->futureEventsForProposal(),
            'selfHostedPlacesConfig' => $selfHostedPlacesConfig,
            'selfHostedStartTimeMin' => format_datetime_local_input(now()),
            'roomsFetchUrlTemplate' => $roomsFetchUrlTemplate,
            'proposalEventSuggestions' => $proposalEventSuggestions,
            'proposalEventAutocompleteConfig' => [
                'initialSuggestions' => $proposalEventSuggestions,
                'noneLabel' => __('ui.activities.proposal_event_none'),
                'noResultsLabel' => __('ui.activities.proposal_event_search_no_results'),
                'initialSearch' => $this->proposal_event_search,
            ],
            'proposalEventSlots' => $proposalEventSlots,
            'activityTypes' => $activityTypesQuery->get(),
            'participantsMaxLimit' => $this->participantsMaxLimit(),
            'proposalFieldsReadonly' => $this->proposalFieldsReadonly,
            'participationConstrainedBySlots' => $this->participationConstrainedBySlots,
            'allowedParticipationModes' => $this->allowedParticipationModes,
            'lotteryDrawHoursLockedBySlots' => $this->lotteryDrawHoursLockedBySlots,
            'allowsObserversLockedBySlots' => $this->allowsObserversLockedBySlots,
            'editingActivity' => $editingActivity,
            'creator' => $editingActivity?->creator,
            'activitySeriesSuggestions' => $this->activitySeriesSuggestionsForCurrentUser(),
            'organizationSuggestions' => $this->organizationSuggestionsForCurrentUser(),
            'showPastActivityPrefillPicker' => $this->userHasPastActivitiesForPrefill(),
            'pastActivityPrefillSuggestions' => $this->initialPastActivityPrefillSuggestions(),
            'pastActivityPrefillConfig' => [
                'initialSuggestions' => $this->initialPastActivityPrefillSuggestions(),
                'noResultsLabel' => __('ui.activities.past_activity_prefill_no_results'),
                'selectedActivityId' => $this->past_activity_prefill_activity_id,
            ],
        ]);
    }

    protected function resolveOrganizationIdFromRequest(mixed $organizationId, ?string $organizationName): ?int
    {
        $id = $organizationId;
        if ($id === null || $id === '') {
            $id = null;
        } else {
            $id = (int) $id;
        }

        if ($id !== null) {
            if (Organization::query()->whereKey($id)->exists()) {
                return $id;
            }
        }

        $name = trim((string) $organizationName);
        if ($name === '') {
            return null;
        }

        return $this->findOrCreateOrganizationForUser($name)->id;
    }

    protected function findOrCreateOrganizationForUser(string $name): Organization
    {
        $existing = Organization::query()
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return Organization::create([
            'name' => $name,
        ]);
    }

    /**
     * Creator-scoped organization suggestions for autocomplete.
     *
     * @return list<array{id: int, name: string}>
     */
    protected function organizationSuggestionsForCurrentUser(): array
    {
        $userId = Auth::id();
        if ($userId === null) {
            return [];
        }

        return Organization::query()
            ->where('created_by', $userId)
            ->orderBy('name')
            ->limit(self::ORGANIZATION_SUGGESTIONS_LIMIT)
            ->get(['id', 'name'])
            ->map(fn (Organization $org) => ['id' => $org->id, 'name' => $org->name])
            ->values()
            ->all();
    }

    protected function resolveActivitySeriesIdFromRequest(mixed $activitySeriesId, ?string $activitySeriesName): ?int
    {
        $id = $activitySeriesId;
        if ($id === null || $id === '') {
            $id = null;
        } else {
            $id = (int) $id;
        }

        $userId = $this->seriesOwnerId();
        if ($id !== null && $userId !== null) {
            $owned = ActivitySeries::query()
                ->whereKey($id)
                ->where('created_by', $userId)
                ->exists();
            if ($owned) {
                return $id;
            }
        }

        $name = trim((string) $activitySeriesName);
        if ($name === '' || $userId === null) {
            return null;
        }

        return $this->findOrCreateActivitySeriesForUser($name)->id;
    }

    protected function findOrCreateActivitySeriesForUser(string $name): ActivitySeries
    {
        $userId = $this->seriesOwnerId();
        $existing = ActivitySeries::query()
            ->where('created_by', $userId)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return ActivitySeries::create([
            'name' => $name,
            'created_by' => $userId,
        ]);
    }

    /**
     * Series belong to the activity creator, so an admin duplicate stays in the owner's series.
     */
    private function seriesOwnerId(): ?int
    {
        $ownerId = $this->duplicateSourceActivity()?->created_by ?? Auth::id();

        return $ownerId !== null ? (int) $ownerId : null;
    }

    /**
     * Creator-scoped activity series suggestions for autocomplete.
     *
     * @return list<array{id: int, name: string}>
     */
    protected function activitySeriesSuggestionsForCurrentUser(): array
    {
        $userId = Auth::id();
        if ($userId === null) {
            return [];
        }

        return ActivitySeries::query()
            ->where('created_by', $userId)
            ->orderBy('name')
            ->limit(self::ACTIVITY_SERIES_SUGGESTIONS_LIMIT)
            ->get(['id', 'name'])
            ->map(fn (ActivitySeries $series) => ['id' => $series->id, 'name' => $series->name])
            ->values()
            ->all();
    }
}
