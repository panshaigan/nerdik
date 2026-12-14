<?php

namespace App\Livewire\Events;

use App\Actions\Events\DeleteUploadedEventLogo;
use App\Actions\Media\AttachEntityLogoCrop;
use App\Actions\Media\StoreUserGalleryImage;
use App\Enums\EventLogoSource;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Organization;
use App\Models\Place;
use App\Models\User;
use App\Services\EventActivitySignupService;
use App\Services\EventEmptySlotCloneService;
use App\Services\Events\EventMaintainerService;
use App\Services\LocationResolver;
use App\Support\Events\EventDefaultImageCatalog;
use App\Support\Events\EventEditionDateBumper;
use App\Support\Events\EventEditionNameSuggester;
use App\Support\Media\MediaPictureSources;
use App\Support\Media\UserGalleryCatalog;
use App\Support\Performance\PersistenceTiming;
use App\Support\RichText;
use App\Support\Ui\ManageFormBackUrl;
use App\Traits\AuthorizesOwnership;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;
use Mary\Traits\Toast;

class ManageEventForm extends Component
{
    use AuthorizesOwnership;
    use Toast;
    use WithFileUploads;

    private const NAME_SUGGESTIONS_LIMIT = 40;

    private const ORGANIZATION_SUGGESTIONS_LIMIT = 500;

    private const EVENT_SERIES_SUGGESTIONS_LIMIT = 500;

    /** @var list<string> */
    private const FORM_TAB_ORDER = ['main-details', 'image', 'location', 'enrollment-windows'];

    public ?int $editingEventId = null;

    public string $name = '';

    public string $description = '';

    public ?int $organization_id = null;

    public string $organization_name = '';

    public ?int $event_series_id = null;

    public string $event_series_name = '';

    public bool $is_public = true;

    public string $starts_at = '';

    public string $ends_at = '';

    public string $isCancelled = '';

    /** @var list<int> */
    public array $place_ids = [];

    /**
     * @var list<array<string, mixed>>
     */
    public array $new_places = [];

    public ?string $slug = null;

    public string $tab = 'main-details';

    /**
     * Enrollment windows for this event (local datetime-local strings + optional caps/mode).
     *
     * @var list<array{
     *   starts_at: string,
     *   ends_at: string,
     *   max_activities_per_user: int|string|null,
     *   max_allowed_participants_per_activity: int|string|null,
     *   accumulative_activities: bool
     * }>
     */
    public array $enrollment_windows = [];

    /** When set, creating the event will clone empty slots from this source (owner-only; re-checked on save). */
    public ?int $duplicateSlotsFromEventId = null;

    public string $lastSearchTerm = '';

    /** @var list<array{id: int, name: string, display_name: string, avatar: string}> */
    public array $userOptions = [];

    /** @var array{id: int, name: string, display_name: string, avatar: string}|null */
    public ?array $selectedMaintainerOption = null;

    public ?string $logo_source = null;

    public ?int $listing_media_id = null;

    public ?int $gallery_media_id = null;

    /** @var mixed */
    public $croppedLogo = null;

    /** @var mixed */
    public $sourceImage = null;

    protected array $queryString = [
        'tab' => ['except' => 'main-details'],
    ];

    public function mount(?Event $event = null): void
    {
        if ($event?->exists) {
            $this->authorizeCreatedBy($event);
            $this->hydrateFormFromEvent($event, forEdit: true);
        } elseif (($dupSlug = $this->duplicateEventQuerySlug()) !== null) {
            $source = Event::query()->where('slug', $dupSlug)->first();
            if ($source !== null) {
                $this->authorizeCreatedBy($source);
                $this->hydrateFormFromEvent($source, forEdit: false, forDuplicate: true);
                $this->duplicateSlotsFromEventId = $source->id;
            }
        }

        if ($this->enrollment_windows === []) {
            $this->enrollment_windows = [$this->defaultEnrollmentWindowRow()];
        }

        $this->tab = $this->normalizeFormTab($this->tab);

        ManageFormBackUrl::captureFromRequest();
    }

    public function updatedTab(string $value): void
    {
        $normalized = $this->normalizeFormTab($value);

        if ($normalized !== $value) {
            $this->tab = $normalized;

            return;
        }

        // Tab panels stay mounted (Alpine x-show). Re-morphing on every ?tab= sync reloads
        // wire:ignore map chrome and causes a visible double-load when opening Location.
        $this->skipRender();
    }

    public function updatedPlaceIds(): void
    {
        // Map JS debounces live $set of place_ids. Re-morphing reloads wire:ignore Leaflet.
        $this->skipRender();
    }

    public function updatedNewPlaces(): void
    {
        // Map JS debounces live $set of new_places. Re-morphing reloads wire:ignore Leaflet.
        $this->skipRender();
    }

    public function updatedLastSearchTerm(EventMaintainerService $maintainers): void
    {
        $this->searchMaintainerCandidates($maintainers);
    }

    public function searchMaintainerCandidates(EventMaintainerService $maintainers): void
    {
        $event = $this->editingEventModel();
        $actor = auth()->user();
        if ($event === null || $actor === null || ! $actor->canManageEventMaintainers($event)) {
            $this->userOptions = [];

            return;
        }

        $this->userOptions = $maintainers->searchCandidates($event, $actor, $this->lastSearchTerm);
    }

    public function selectMaintainerCandidate(int $userId, EventMaintainerService $maintainers): void
    {
        $this->rememberMaintainerCandidate($userId);
        $this->persistSelectedMaintainer($maintainers);
    }

    public function clearMaintainerCandidate(): void
    {
        $this->selectedMaintainerOption = null;
        $this->lastSearchTerm = '';
        $this->userOptions = [];
    }

    public function addMaintainer(EventMaintainerService $maintainers): void
    {
        $this->persistSelectedMaintainer($maintainers);
    }

    public function removeMaintainer(int $userId, EventMaintainerService $maintainers): void
    {
        $event = $this->editingEventModel();
        $actor = auth()->user();
        $maintainer = User::query()->find($userId);
        if ($event === null || $actor === null || $maintainer === null) {
            return;
        }

        try {
            $maintainers->removeMaintainer($event, $actor, $maintainer);
        } catch (ValidationException $e) {
            $this->addError('maintainer', $e->validator->errors()->first('maintainer'));

            return;
        }

        $this->success(__('ui.events.maintainers.removed'));
    }

    protected function rememberMaintainerCandidate(int $userId): void
    {
        $option = collect($this->userOptions)->firstWhere('id', $userId);
        if ($option === null) {
            $user = User::query()->find($userId);
            if ($user === null) {
                return;
            }

            $option = [
                'id' => $user->id,
                'name' => $user->nickname,
                'display_name' => $user->displayName(),
                'avatar' => $user->avatarUrl(),
            ];
        }

        $this->selectedMaintainerOption = $option;
        $this->lastSearchTerm = '';
        $this->userOptions = [];
    }

    protected function persistSelectedMaintainer(EventMaintainerService $maintainers): void
    {
        $event = $this->editingEventModel();
        $actor = auth()->user();
        if ($event === null || $actor === null || $this->selectedMaintainerOption === null) {
            return;
        }

        $candidate = User::query()->find($this->selectedMaintainerOption['id']);
        if ($candidate === null) {
            return;
        }

        try {
            $maintainers->addMaintainer($event, $actor, $candidate);
        } catch (ValidationException $e) {
            $this->addError('maintainer', $e->validator->errors()->first('maintainer'));

            return;
        }

        $this->clearMaintainerCandidate();
        $this->success(__('ui.events.maintainers.added'));
    }

    protected function editingEventModel(): ?Event
    {
        if ($this->editingEventId === null) {
            return null;
        }

        return Event::query()->with(['creator', 'maintainers'])->find($this->editingEventId);
    }

    public function updatedEndsAt(string $value): void
    {
        $eventEnd = trim($value);
        if ($eventEnd === '') {
            return;
        }

        foreach ($this->enrollment_windows as $i => $row) {
            $this->enrollment_windows[$i]['ends_at'] = $eventEnd;
        }
    }

    private function normalizeFormTab(?string $value): string
    {
        if (! in_array($value, self::FORM_TAB_ORDER, true)) {
            return 'main-details';
        }
        if ($value === 'enrollment-windows' && ! $this->eventDatesReadyForEnrollmentWindows()) {
            return 'main-details';
        }

        return $value;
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

    private function validationAttributeTab(string $attribute): string
    {
        $root = str_contains($attribute, '.') ? explode('.', $attribute, 2)[0] : $attribute;

        return match ($root) {
            'name', 'organization_id', 'organization_name', 'event_series_id', 'event_series_name',
            'description', 'is_public',
            'starts_at', 'ends_at' => 'main-details',
            'logo_source', 'listing_media_id', 'gallery_media_id', 'croppedLogo', 'sourceImage' => 'image',
            'place_ids', 'new_places' => 'location',
            'enrollment_windows' => 'enrollment-windows',
            default => 'main-details',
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

    protected function eventDatesReadyForEnrollmentWindows(): bool
    {
        return trim($this->starts_at) !== '' && trim($this->ends_at) !== '';
    }

    protected function canAddAnotherEnrollmentWindow(): bool
    {
        if (! $this->eventDatesReadyForEnrollmentWindows()) {
            return false;
        }

        $first = $this->enrollment_windows[0] ?? null;
        if (! is_array($first)) {
            return false;
        }

        $firstStarts = trim((string) ($first['starts_at'] ?? ''));
        $firstEnds = trim((string) ($first['ends_at'] ?? ''));
        if ($firstStarts === '' || $firstEnds === '') {
            return false;
        }

        $firstEndUtc = parse_datetime_to_utc($firstEnds);
        $eventEndUtc = parse_datetime_to_utc($this->ends_at);

        return $firstEndUtc !== null
            && $eventEndUtc !== null
            && $firstEndUtc->lt($eventEndUtc);
    }

    protected function enrollmentWindowDefaultStartLocal(?string $baseLocal = null): string
    {
        $tz = $this->userTimezone();
        $base = $baseLocal !== null
            ? parse_datetime_to_utc($baseLocal)?->setTimezone($tz)
            : null;

        $start = ($base ?? Carbon::now($tz))
            ->copy()
            ->addDay()
            ->setTime(12, 0, 0);

        return $start->format(datetime_local_input_format());
    }

    protected function userTimezone(): string
    {
        return display_timezone();
    }

    private function duplicateEventQuerySlug(): ?string
    {
        $raw = request()->query('duplicate');
        if (! is_string($raw)) {
            return null;
        }
        $trim = trim($raw);

        return $trim === '' ? null : $trim;
    }

    private function hydrateFormFromEvent(Event $event, bool $forEdit, bool $forDuplicate = false): void
    {
        $event->load(['places', 'organization', 'eventSeries', 'enrollmentWindows']);
        if ($forEdit) {
            $this->editingEventId = $event->id;
        }
        $name = (string) $event->name;
        if ($forDuplicate) {
            $suggested = app(EventEditionNameSuggester::class)->suggest($name);
            if ($suggested !== null) {
                $name = $suggested;
            } else {
                $suffix = __('ui.events.duplicate_name_suffix');
                $maxBase = max(0, 255 - mb_strlen($suffix));
                $name = mb_substr($name, 0, $maxBase).$suffix;
            }
            $this->slug = null;
        } else {
            $this->slug = $event->slug;
        }
        $this->name = $name;
        $this->isCancelled = $event->isCancelled();
        $this->description = (string) ($event->description ?? '');
        $this->organization_id = $event->organization_id;
        $this->organization_name = (string) (optional($event->organization)->name ?? '');
        $this->event_series_id = $event->event_series_id;
        $this->event_series_name = (string) (optional($event->eventSeries)->name ?? '');
        $this->is_public = (bool) $event->is_public;
        $this->place_ids = $event->places
            ->filter(fn (Place $p) => $p->type === 'venue')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        $this->new_places = [];
        $this->hydrateLogoFieldsFromEvent($event);

        $dateSource = $forDuplicate
            ? $this->latestSeriesEventForDuplicateDates($event)
            : $event;

        if ($forDuplicate) {
            $dateSource->loadMissing('enrollmentWindows');
            $dateBumper = app(EventEditionDateBumper::class);
            $this->starts_at = $dateSource->starts_at
                ? $dateBumper->formatForDatetimeLocal($dateSource->starts_at)
                : '';
            $this->ends_at = $dateSource->ends_at
                ? $dateBumper->formatForDatetimeLocal($dateSource->ends_at)
                : '';
            $this->enrollment_windows = $dateSource->enrollmentWindows
                ->map(fn ($p) => [
                    'name' => (string) $p->name,
                    'starts_at' => $dateBumper->formatForDatetimeLocal($p->starts_at),
                    'ends_at' => $dateBumper->formatForDatetimeLocal($p->ends_at),
                    'max_activities_per_user' => $p->max_activities_per_user,
                    'max_allowed_participants_per_activity' => $p->max_allowed_participants_per_activity,
                    'accumulative_activities' => (bool) $p->accumulative_activities,
                ])
                ->values()
                ->all();
        } else {
            $this->starts_at = $event->starts_at ? format_datetime_local_input($event->starts_at) : '';
            $this->ends_at = $event->ends_at ? format_datetime_local_input($event->ends_at) : '';
            $this->enrollment_windows = $event->enrollmentWindows
                ->map(fn ($p) => [
                    'name' => (string) $p->name,
                    'starts_at' => format_datetime_local_input($p->starts_at),
                    'ends_at' => format_datetime_local_input($p->ends_at),
                    'max_activities_per_user' => $p->max_activities_per_user,
                    'max_allowed_participants_per_activity' => $p->max_allowed_participants_per_activity,
                    'accumulative_activities' => (bool) $p->accumulative_activities,
                ])
                ->values()
                ->all();
        }
    }

    /**
     * Date/window source for duplicate: latest edition in the series when linked, else the source event.
     */
    private function latestSeriesEventForDuplicateDates(Event $event): Event
    {
        if ($event->event_series_id === null) {
            return $event;
        }

        $latest = Event::query()
            ->where('event_series_id', $event->event_series_id)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();

        return $latest ?? $event;
    }

    private function hydrateLogoFieldsFromEvent(Event $event): void
    {
        $rawLogoSource = $event->logo_source;
        if ($rawLogoSource instanceof EventLogoSource) {
            $this->logo_source = $rawLogoSource->value;
        } elseif (is_string($rawLogoSource) && $rawLogoSource !== '') {
            $this->logo_source = $rawLogoSource;
        } else {
            $this->logo_source = null;
        }

        $this->listing_media_id = $event->listing_media_id !== null
            ? (int) $event->listing_media_id
            : null;

        $this->gallery_media_id = $event->gallery_media_id !== null
            ? (int) $event->gallery_media_id
            : null;
    }

    /**
     * @return list<array{media_id: int, sources: MediaPictureSources}>
     */
    public function getAvailableDefaultImagesProperty(): array
    {
        return app(EventDefaultImageCatalog::class)->all();
    }

    /**
     * @return list<array{media_id: int, sources: MediaPictureSources}>
     */
    public function getAvailableGalleryImagesProperty(): array
    {
        $user = Auth::user();

        return $user !== null ? app(UserGalleryCatalog::class)->forUser($user) : [];
    }

    public function updatedLogoSource(?string $value): void
    {
        if ($value !== EventLogoSource::Default->value) {
            $this->listing_media_id = null;
        }

        if ($value !== EventLogoSource::Gallery->value) {
            // Keep gallery_media_id when switching to upload so a failed upload can fall back;
            // clear when leaving gallery for default or unset.
            if ($value !== EventLogoSource::Upload->value) {
                $this->gallery_media_id = null;
            }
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
        if ($this->editingEventId === null) {
            return false;
        }

        $event = Event::query()->find($this->editingEventId);
        if ($event === null) {
            return false;
        }

        $source = $event->logo_source;
        $isUpload = $source === EventLogoSource::Upload
            || (is_string($source) && $source === EventLogoSource::Upload->value);

        return $isUpload && ($event->getFirstMedia('logo') !== null || filled($event->logo_path));
    }

    /**
     * @return array{
     *   name: string,
     *   starts_at: string,
     *   ends_at: string,
     *   max_activities_per_user: int|string|null,
     *   max_allowed_participants_per_activity: int|string|null,
     *   accumulative_activities: bool
     * }
     */
    protected function defaultEnrollmentWindowRow(): array
    {
        $starts = $this->enrollmentWindowDefaultStartLocal();
        $ends = $this->ends_at !== '' && $this->ends_at !== null
            ? $this->ends_at
            : '';

        return [
            'name' => __('ui.events.enrollment_window_default_name', ['index' => 1]),
            'starts_at' => $starts,
            'ends_at' => $ends,
            'max_activities_per_user' => null,
            'max_allowed_participants_per_activity' => null,
            'accumulative_activities' => false,
        ];
    }

    public function addEnrollmentWindow(): void
    {
        if (! $this->canAddAnotherEnrollmentWindow()) {
            return;
        }

        $previous = end($this->enrollment_windows);
        $previousEnd = is_array($previous) ? trim((string) ($previous['ends_at'] ?? '')) : '';

        $this->enrollment_windows[] = [
            'name' => __('ui.events.enrollment_window_default_name', ['index' => count($this->enrollment_windows) + 1]),
            'starts_at' => $this->enrollmentWindowDefaultStartLocal($previousEnd !== '' ? $previousEnd : null),
            'ends_at' => $this->ends_at,
            'max_activities_per_user' => null,
            'max_allowed_participants_per_activity' => null,
            'accumulative_activities' => false,
        ];
    }

    public function removeEnrollmentWindow(int $index): void
    {
        unset($this->enrollment_windows[$index]);
        $this->enrollment_windows = array_values($this->enrollment_windows);
        if ($this->enrollment_windows === []) {
            $this->enrollment_windows = [$this->defaultEnrollmentWindowRow()];
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    #[\Override]
    protected function prepareForValidation($attributes)
    {
        if ($this->organization_id === '' || $this->organization_id === 0) {
            $this->organization_id = null;
        } elseif ($this->organization_id !== null) {
            $this->organization_id = (int) $this->organization_id;
        }

        if ($this->event_series_id === '' || $this->event_series_id === 0) {
            $this->event_series_id = null;
        } elseif ($this->event_series_id !== null) {
            $this->event_series_id = (int) $this->event_series_id;
        }

        foreach (array_keys($attributes) as $key) {
            if (property_exists($this, $key)) {
                $attributes[$key] = $this->{$key};
            }
        }

        foreach ($this->enrollment_windows as $i => $row) {
            $m = $row['max_activities_per_user'] ?? null;
            if ($m === '' || $m === null) {
                $this->enrollment_windows[$i]['max_activities_per_user'] = null;
            }
            $perActivity = $row['max_allowed_participants_per_activity'] ?? null;
            if ($perActivity === '' || $perActivity === null) {
                $this->enrollment_windows[$i]['max_allowed_participants_per_activity'] = null;
            }
            $this->enrollment_windows[$i]['accumulative_activities'] = (bool) ($row['accumulative_activities'] ?? false);
        }

        return $attributes;
    }

    public function save(
        LocationResolver $locationResolver,
        EventActivitySignupService $signupService,
        EventEmptySlotCloneService $slotCloneService,
        PersistenceTiming $timing,
        EventMaintainerService $maintainers,
    ): mixed {
        $operation = $this->editingEventId === null ? 'event.create' : 'event.update';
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

            $validated['description'] = $this->normalizeDesc($validated['description'] ?? null);
            $timing->checkpoint('rich_text_sanitization');
            $validated['is_public'] = (bool) ($validated['is_public'] ?? true);
            $validated['starts_at'] = parse_datetime_to_utc($validated['starts_at'])?->toDateTimeString();
            $validated['ends_at'] = parse_datetime_to_utc($validated['ends_at'])?->toDateTimeString();
            $timing->checkpoint('normalization');

            $orgName = isset($validated['organization_name']) ? trim((string) $validated['organization_name']) : '';
            $validated['organization_id'] = $this->resolveOrganizationIdFromRequest(
                $validated['organization_id'] ?? null,
                $orgName !== '' ? $orgName : null
            );
            unset($validated['organization_name']);

            $seriesName = isset($validated['event_series_name']) ? trim((string) $validated['event_series_name']) : '';
            $validated['event_series_id'] = $this->resolveEventSeriesIdFromRequest(
                $validated['event_series_id'] ?? null,
                $seriesName !== '' ? $seriesName : null
            );
            unset($validated['event_series_name']);
            $timing->checkpoint('relations');

            $placeIds = $this->place_ids;
            unset($validated['place_ids'], $validated['new_places']);

            unset($validated['slug'], $validated['logo_source'], $validated['listing_media_id'], $validated['gallery_media_id'], $validated['croppedLogo'], $validated['sourceImage']);

            if ($this->editingEventId !== null) {
                $event = Event::query()->findOrFail($this->editingEventId);
                $this->authorizeCreatedBy($event);
                $timing->checkpoint('authorization');
                $event->update($validated);
                $timing->checkpoint('model');
                $this->syncEventPlaces($event, $placeIds, $this->new_places, $locationResolver);
                $timing->checkpoint('places');
                $event->refresh();
                $this->syncEnrollmentWindows($event, $signupService);
                $timing->checkpoint('enrollment_windows');
                $this->applyEventLogoFromForm($event, $timing);
                $this->persistSelectedMaintainer($maintainers);
                session()->flash('status', __('Event updated.'));

                $response = redirect()->route('events.show', $event);
                $timing->checkpoint('redirect');

                return $response;
            }

            abort_unless(Auth::user()?->canCreateEvents(), 403, __('ui.events.only_event_organizers_can_create'));

            $duplicateSource = $this->duplicateSlotsFromEventId !== null
                ? Event::query()->find($this->duplicateSlotsFromEventId)
                : null;
            $validated['created_by'] = $this->ownerIdForNewEvent();
            $timing->checkpoint('authorization');

            $event = Event::create($validated);
            $timing->checkpoint('model');
            $this->syncEventPlaces($event, $placeIds, $this->new_places, $locationResolver);
            $timing->checkpoint('places');
            $event->refresh();
            $this->syncEnrollmentWindows($event, $signupService);
            $timing->checkpoint('enrollment_windows');
            $this->applyEventLogoFromForm($event, $timing);

            if ($duplicateSource !== null && Auth::user()?->canModifyEntity($duplicateSource)) {
                $slotCloneService->cloneEmptySlots($duplicateSource, $event);
            }
            $timing->checkpoint('slots');

            $this->duplicateSlotsFromEventId = null;

            session()->flash('status', __('Event created.'));

            $response = redirect()->route('search.index');
            $timing->checkpoint('redirect');

            return $response;
        } catch (ValidationException $exception) {
            $this->focusTabForValidationErrors($exception);

            throw $exception;
        } finally {
            $timing->recordIfSlow();
        }
    }

    protected function syncEnrollmentWindows(Event $event, EventActivitySignupService $signupService): void
    {
        $normalized = $signupService->validateAndNormalizePeriodRowsForEvent(
            $event,
            $this->enrollment_windows,
            Carbon::now('UTC')
        );

        $event->enrollmentWindows()->delete();
        foreach ($normalized as $row) {
            $event->enrollmentWindows()->create([
                'name' => $row['name'],
                'starts_at' => $row['starts_at']->toDateTimeString(),
                'ends_at' => $row['ends_at']->toDateTimeString(),
                'max_activities_per_user' => $row['max_activities_per_user'],
                'max_allowed_participants_per_activity' => $row['max_allowed_participants_per_activity'],
                'accumulative_activities' => $row['accumulative_activities'],
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'organization_id' => ['nullable', 'integer', Rule::exists(Organization::class, 'id')->withoutTrashed()],
            'organization_name' => ['nullable', 'string', 'max:255'],
            'event_series_id' => ['nullable', 'integer', Rule::exists(EventSeries::class, 'id')->withoutTrashed()],
            'event_series_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_public' => ['nullable', 'boolean'],
            'enrollment_windows.*.name' => ['required', 'string', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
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
            'logo_source' => ['nullable', 'string', Rule::in(array_map(static fn (EventLogoSource $s) => $s->value, EventLogoSource::cases()))],
            'listing_media_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $this->logo_source === EventLogoSource::Default->value),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->logo_source !== EventLogoSource::Default->value) {
                        return;
                    }
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! app(EventDefaultImageCatalog::class)->mediaIsAvailable((int) $value)) {
                        $fail(__('ui.events.image_invalid_listing_media'));
                    }
                },
            ],
            'gallery_media_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $this->logo_source === EventLogoSource::Gallery->value),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->logo_source !== EventLogoSource::Gallery->value) {
                        return;
                    }
                    if ($value === null || $value === '') {
                        return;
                    }
                    $user = Auth::user();
                    $currentlyAttachedId = $this->editingEventId !== null
                        ? Event::query()->whereKey($this->editingEventId)->value('gallery_media_id')
                        : null;
                    $currentlyAttachedId = $currentlyAttachedId !== null ? (int) $currentlyAttachedId : null;
                    if ($user === null || ! app(UserGalleryCatalog::class)->isAllowedGalleryMediaId(
                        (int) $value,
                        $user,
                        $currentlyAttachedId,
                    )) {
                        $fail(__('ui.events.image_invalid_gallery_media'));
                    }
                },
            ],
            'croppedLogo' => [
                Rule::requiredIf(fn (): bool => $this->logo_source === EventLogoSource::Upload->value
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
        ];
    }

    private function applyEventLogoFromForm(Event $event, PersistenceTiming $timing): void
    {
        $source = EventLogoSource::tryFrom((string) ($this->logo_source ?? ''));
        $user = Auth::user();

        if ($source === EventLogoSource::Default) {
            app(DeleteUploadedEventLogo::class)($event);
            $event->logo_source = EventLogoSource::Default;
            $event->listing_media_id = $this->listing_media_id;
            $event->gallery_media_id = null;
            $event->logo_path = null;
        } elseif ($source === EventLogoSource::Gallery) {
            $previousGalleryMediaId = $event->gallery_media_id !== null
                ? (int) $event->gallery_media_id
                : null;
            $selectedGalleryMediaId = $this->gallery_media_id !== null
                ? (int) $this->gallery_media_id
                : null;

            $event->logo_source = EventLogoSource::Gallery;
            $event->listing_media_id = null;
            $event->gallery_media_id = $selectedGalleryMediaId;
            $event->logo_path = null;

            if ($this->croppedLogo !== null) {
                app(DeleteUploadedEventLogo::class)($event);
                app(AttachEntityLogoCrop::class)($event, $this->croppedLogo, 1280, 720, $timing);
            } elseif ($selectedGalleryMediaId !== $previousGalleryMediaId) {
                app(DeleteUploadedEventLogo::class)($event);
            }
        } elseif ($source === EventLogoSource::Upload) {
            if ($this->croppedLogo !== null && $user !== null) {
                app(DeleteUploadedEventLogo::class)($event);
                $media = app(StoreUserGalleryImage::class)(
                    $user,
                    $this->croppedLogo,
                    1280,
                    720,
                    $this->sourceImage,
                    $timing,
                );
                $event->logo_source = EventLogoSource::Gallery;
                $event->listing_media_id = null;
                $event->gallery_media_id = (int) $media->id;
                $event->logo_path = null;
            } else {
                // Preserve legacy entity-owned upload when editing without a new crop.
                $event->logo_source = EventLogoSource::Upload;
                $event->listing_media_id = null;
                $event->gallery_media_id = null;
            }
        } else {
            app(DeleteUploadedEventLogo::class)($event);
            $event->logo_source = null;
            $event->listing_media_id = null;
            $event->gallery_media_id = null;
            $event->logo_path = null;
        }

        $event->save();
        $timing->checkpoint('image_state');
        $this->reset('croppedLogo', 'sourceImage');
    }

    protected function normalizeDesc(?string $html): ?string
    {
        return RichText::sanitize($html);
    }

    /**
     * @param  list<int>  $placeIds
     * @param  list<array<string, mixed>>  $newPlacesInput
     */
    protected function syncEventPlaces(Event $event, array $placeIds, array $newPlacesInput, LocationResolver $locationResolver): void
    {
        $placeIds = array_values(array_unique(array_map('intval', $placeIds)));
        $placeIds = Place::query()
            ->whereIn('id', $placeIds)
            ->venues()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($newPlacesInput as $row) {
            if (! is_array($row)) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $lat = $row['latitude'] ?? null;
            $lng = $row['longitude'] ?? null;
            if ($lat === null || $lat === '' || $lng === null || $lng === '') {
                continue;
            }
            $resolved = $locationResolver->resolvePlaceRow($row);
            $address = trim((string) ($row['address'] ?? ''));

            $newPlace = Place::create([
                'name' => $name,
                'address' => $address !== '' ? $address : null,
                'type' => 'venue',
                'city_id' => $resolved['city_id'],
                'country_id' => $resolved['country_id'],
                'latitude' => (float) $lat,
                'longitude' => (float) $lng,
                'is_online' => false,
            ]);
            $placeIds[] = $newPlace->id;
        }

        $event->places()->sync(array_values(array_unique($placeIds)));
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

    protected function resolveEventSeriesIdFromRequest(mixed $eventSeriesId, ?string $eventSeriesName): ?int
    {
        $id = $eventSeriesId;
        if ($id === null || $id === '') {
            $id = null;
        } else {
            $id = (int) $id;
        }

        $userId = $this->editingEventId === null ? $this->ownerIdForNewEvent() : Auth::id();
        if ($id !== null && $userId !== null) {
            $owned = EventSeries::query()
                ->whereKey($id)
                ->where('created_by', $userId)
                ->exists();
            if ($owned) {
                return $id;
            }
        }

        $name = trim((string) $eventSeriesName);
        if ($name === '' || $userId === null) {
            return null;
        }

        return $this->findOrCreateEventSeriesForUser($name)->id;
    }

    /**
     * Admins duplicating someone else's event create it on behalf of the source creator.
     */
    private function ownerIdForNewEvent(): ?int
    {
        $userId = Auth::id();
        if ($this->duplicateSlotsFromEventId === null || Auth::user()?->is_admin !== true) {
            return $userId;
        }

        $sourceCreatorId = Event::query()->whereKey($this->duplicateSlotsFromEventId)->value('created_by');

        return $sourceCreatorId !== null ? (int) $sourceCreatorId : $userId;
    }

    protected function findOrCreateEventSeriesForUser(string $name): EventSeries
    {
        $userId = $this->editingEventId === null ? $this->ownerIdForNewEvent() : Auth::id();
        $existing = EventSeries::query()
            ->where('created_by', $userId)
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return EventSeries::create([
            'name' => $name,
            'created_by' => $userId,
        ]);
    }

    /**
     * @return list<string>
     */
    protected function nameSuggestionsForCurrentUser(?int $exceptEventId = null): array
    {
        $query = Event::query()
            ->where('created_by', Auth::id());

        if ($exceptEventId !== null) {
            $query->where('id', '!=', $exceptEventId);
        }

        return $query
            ->whereNotNull('name')
            ->orderBy('starts_at', 'desc')
            ->limit(self::NAME_SUGGESTIONS_LIMIT)
            ->pluck('name')
            ->filter(fn ($name) => is_string($name) && trim($name) !== '')
            ->map(fn ($name) => trim($name))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * All non-soft-deleted organizations (for autocomplete), bounded for payload size.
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

    /**
     * Creator-scoped event series suggestions for autocomplete.
     *
     * @return list<array{id: int, name: string}>
     */
    protected function eventSeriesSuggestionsForCurrentUser(): array
    {
        $userId = Auth::id();
        if ($userId === null) {
            return [];
        }

        return EventSeries::query()
            ->where('created_by', $userId)
            ->orderBy('name')
            ->limit(self::EVENT_SERIES_SUGGESTIONS_LIMIT)
            ->get(['id', 'name'])
            ->map(fn (EventSeries $series) => ['id' => $series->id, 'name' => $series->name])
            ->values()
            ->all();
    }

    public function render()
    {
        $editingEvent = $this->editingEventId !== null
            ? Event::query()->with(['creator', 'maintainers'])->find($this->editingEventId)
            : null;

        $places = Place::with(['city.translations', 'country.translations'])
            ->venues()
            ->orderBy('name')
            ->get();

        $placesUnified = $places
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

        $initialNewPlaces = [];
        foreach ($this->new_places as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lat = $row['latitude'] ?? null;
            $lng = $row['longitude'] ?? null;
            if ($lat === null || $lat === '' || $lng === null || $lng === '') {
                continue;
            }
            $initialNewPlaces[] = [
                'lat' => (float) $lat,
                'lng' => (float) $lng,
                'name' => (string) ($row['name'] ?? ''),
                'address' => (string) ($row['address'] ?? ''),
                'city' => (string) ($row['city'] ?? ''),
                'country' => (string) ($row['country'] ?? ''),
                'city_id' => isset($row['city_id']) && $row['city_id'] !== '' ? (int) $row['city_id'] : null,
                'country_id' => isset($row['country_id']) && $row['country_id'] !== '' ? (int) $row['country_id'] : null,
            ];
        }

        $eventPlacesConfig = [
            'places' => $placesUnified,
            'initialSelectedIds' => $this->place_ids,
            'initialNewPlaces' => $initialNewPlaces,
            'searchUrl' => route('geocode.search'),
            'reverseUrl' => route('geocode.reverse'),
            'openSuggestionsOnFocus' => true,
            'emptyQuerySuggestions' => 'saved_places_only',
            'limitRemoteToViewport' => true,
            'debounceLivewireMs' => 450,
            'strings' => [
                'yourPlaces' => __('Your places'),
                'mapSearch' => __('Map search'),
                'noResults' => __('No results'),
                'newVenuesHeading' => __('New venues (created when you save)'),
                'newVenueNumber' => __('Venue'),
                'removeVenue' => __('Remove'),
                'addedThisForm' => __('Added on this form'),
            ],
        ];

        $exceptId = $this->editingEventId;

        $logoPreviewUrl = null;
        $cropSourceImageUrl = null;
        $galleryCropSourceUrl = null;
        $galleryCropPreviewUrl = null;
        $catalog = app(UserGalleryCatalog::class);

        if ($this->logo_source === EventLogoSource::Gallery->value && $this->gallery_media_id !== null) {
            $user = Auth::user();
            $galleryMedia = $user !== null
                ? $catalog->findForUser((int) $this->gallery_media_id, $user)
                : null;

            if ($galleryMedia !== null) {
                $galleryCropSourceUrl = $catalog->sourceUrl($galleryMedia);
                $galleryCropPreviewUrl = $catalog->previewUrl($galleryMedia);
            }

            if ($editingEvent !== null && $editingEvent->logo_source === EventLogoSource::Gallery) {
                $logoMedia = $editingEvent->getFirstMedia('logo');
                if ($logoMedia !== null
                    && (int) $editingEvent->gallery_media_id === (int) $this->gallery_media_id
                ) {
                    $logoPreviewUrl = MediaPictureSources::fromMediaWithPreset($logoMedia, 'listing_card')->webpSrc();
                }
            }

            if ($logoPreviewUrl === null) {
                $logoPreviewUrl = $galleryCropPreviewUrl;
            }
        } elseif ($editingEvent !== null && $editingEvent->logo_source === EventLogoSource::Upload) {
            $logoMedia = $editingEvent->getFirstMedia('logo');
            if ($logoMedia !== null) {
                $logoPreviewUrl = MediaPictureSources::fromMediaWithPreset($logoMedia, 'listing_card')->webpSrc();
            }
            $cropSourceImageUrl = $editingEvent->cropSourceImageUrl();
        }

        if ($this->croppedLogo !== null) {
            $logoPreviewUrl = $this->croppedLogo->temporaryUrl();
        }

        return view('livewire.events.manage-event-form', [
            'logoPreviewUrl' => $logoPreviewUrl,
            'cropSourceImageUrl' => $cropSourceImageUrl,
            'galleryCropSourceUrl' => $galleryCropSourceUrl,
            'galleryCropPreviewUrl' => $logoPreviewUrl,
            'backUrl' => ManageFormBackUrl::resolve(
                $editingEvent !== null ? route('events.show', $editingEvent) : null,
            ),
            'nameSuggestions' => $this->nameSuggestionsForCurrentUser($exceptId),
            'organizationSuggestions' => $this->organizationSuggestionsForCurrentUser(),
            'eventSeriesSuggestions' => $this->eventSeriesSuggestionsForCurrentUser(),
            'eventPlacesConfig' => $eventPlacesConfig,
            'enforceFutureDates' => $this->editingEventId === null,
            'submitLabel' => $this->editingEventId !== null ? __('Update') : __('Create'),
            'cancelUrl' => $this->editingEventId !== null
                ? route('events.show', Event::query()->findOrFail($this->editingEventId))
                : route('search.index'),
            'eventSignupPeriodMax' => $this->ends_at !== '' ? $this->ends_at : null,
            'enrollmentWindowsTabDisabled' => ! $this->eventDatesReadyForEnrollmentWindows(),
            'canAddEnrollmentWindow' => $this->canAddAnotherEnrollmentWindow(),
            'editingEvent' => $editingEvent,
            'creator' => $editingEvent?->creator,
        ]);
    }
}
