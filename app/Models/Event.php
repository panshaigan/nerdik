<?php

namespace App\Models;

use App\Enums\EventLogoSource;
use App\Models\Concerns\InteractsWithUploadedLogo;
use App\Models\Concerns\PrunesExpiredSoftDeletes;
use App\Traits\HasAutoSlug;
use App\Traits\HasEntityLinks;
use App\Traits\HasMetaColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;

class Event extends Model implements HasMedia
{
    use HasAutoSlug, HasEntityLinks, HasFactory, HasMetaColumns, InteractsWithUploadedLogo, PrunesExpiredSoftDeletes, SoftDeletes;

    #[\Override]
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected $fillable = [
        'name',
        'description',
        'organization_id',
        'event_series_id',
        'is_public',
        'created_by',
        'updated_by',
        'logo_path',
        'logo_source',
        'listing_media_id',
        'gallery_media_id',
        'slug',
        'starts_at',
        'ends_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_public' => 'boolean',
        'cancelled_at' => 'datetime',
        'logo_source' => EventLogoSource::class,
    ];

    private const string REQUEST_VISIBLE_MODEL_MEMO_KEY = 'nerdik.event_visible_model';

    private const string REQUEST_MAINTAINED_BY_MEMO_KEY = 'nerdik.event_maintained_by';

    public function isVisibleTo(?User $user): bool
    {
        return $this->is_public || ($user?->canModifyEntity($this) ?? false);
    }

    /**
     * Seed the request memo with an already-authorized event (e.g. route binding in mount).
     */
    public static function rememberVisible(self $event, ?User $user): void
    {
        $pairKey = $event->getKey().':'.($user?->getKey() ?? 'guest');
        /** @var array<string, self|null> $memo */
        $memo = request()->attributes->get(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, []);
        $memo[$pairKey] = $event;
        request()->attributes->set(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, $memo);
    }

    /**
     * Resolve an event that is visible to the user, memoized for the current HTTP request.
     *
     * Event-show Livewire shells and tabs often re-run the same visibleTo lookup during one
     * request; sharing the row avoids repeated managedByUser / maintainers exists work.
     */
    public static function findVisible(int $eventId, ?User $user): ?self
    {
        $pairKey = $eventId.':'.($user?->getKey() ?? 'guest');
        /** @var array<string, self|null> $memo */
        $memo = request()->attributes->get(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, []);
        if (array_key_exists($pairKey, $memo)) {
            return $memo[$pairKey];
        }

        $event = static::query()->visibleTo($user)->whereKey($eventId)->first();
        $memo[$pairKey] = $event;
        request()->attributes->set(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, $memo);

        return $event;
    }

    /**
     * @throws ModelNotFoundException
     */
    public static function findVisibleOrFail(int $eventId, ?User $user): self
    {
        $event = static::findVisible($eventId, $user);
        if ($event === null) {
            throw (new ModelNotFoundException)->setModel(static::class, [$eventId]);
        }

        return $event;
    }

    /** @param Builder<Event> $query */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->is_admin) {
            return;
        }

        $query->where(function (Builder $visibility) use ($user): void {
            $visibility->where('events.is_public', true);
            if ($user !== null) {
                $visibility->orWhere(fn (Builder $managed) => $managed->managedByUser($user->id));
            }
        });
    }

    /**
     * Owner or assigned maintainer (not admins — use {@see User::canModifyEntity} for auth).
     *
     * @param  Builder<Event>  $query
     */
    public function scopeManagedByUser(Builder $query, int $userId): void
    {
        $query->where(function (Builder $managed) use ($userId): void {
            $managed->where('events.created_by', $userId)
                ->orWhereHas('maintainers', fn (Builder $maintainers) => $maintainers->where('users.id', $userId));
        });
    }

    public function isMaintainedBy(User $user): bool
    {
        if ((int) $this->created_by === (int) $user->id) {
            return true;
        }

        if (! $this->exists) {
            return false;
        }

        if ($this->relationLoaded('maintainers')) {
            return $this->maintainers->contains(
                static fn (User $maintainer): bool => (int) $maintainer->getKey() === (int) $user->getKey()
            );
        }

        $pairKey = $this->getKey().':'.$user->getKey();
        /** @var array<string, bool> $memo */
        $memo = request()->attributes->get(self::REQUEST_MAINTAINED_BY_MEMO_KEY, []);
        if (array_key_exists($pairKey, $memo)) {
            return $memo[$pairKey];
        }

        $result = $this->maintainers()->whereKey($user->getKey())->exists();
        $memo[$pairKey] = $result;
        request()->attributes->set(self::REQUEST_MAINTAINED_BY_MEMO_KEY, $memo);

        return $result;
    }

    /**
     * Prefetch maintainer membership for many events in one query (listing cards).
     *
     * @param  list<int|string>  $eventIds
     */
    public static function primeMaintainedBy(User $user, array $eventIds): void
    {
        $normalized = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $eventIds),
            static fn (int $id): bool => $id > 0,
        )));
        if ($normalized === []) {
            return;
        }

        $userId = (int) $user->getKey();
        /** @var array<string, bool> $memo */
        $memo = request()->attributes->get(self::REQUEST_MAINTAINED_BY_MEMO_KEY, []);
        $missing = [];
        foreach ($normalized as $eventId) {
            $pairKey = $eventId.':'.$userId;
            if (! array_key_exists($pairKey, $memo)) {
                $missing[] = $eventId;
            }
        }
        if ($missing === []) {
            return;
        }

        $maintainedIds = DB::table('event_maintainers')
            ->where('user_id', $userId)
            ->whereIn('event_id', $missing)
            ->pluck('event_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $maintainedSet = array_fill_keys($maintainedIds, true);

        foreach ($missing as $eventId) {
            $memo[$eventId.':'.$userId] = isset($maintainedSet[$eventId]);
        }

        request()->attributes->set(self::REQUEST_MAINTAINED_BY_MEMO_KEY, $memo);
    }

    public function maintainers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_maintainers')
            ->withPivot('created_by')
            ->withTimestamps();
    }

    public function listingMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'listing_media_id');
    }

    public function galleryMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'gallery_media_id');
    }

    /**
     * @return array<string|int, mixed>
     */
    public static function listingCardEagerLoad(): array
    {
        return [
            'listingMedia',
            'galleryMedia',
            'creator.profile',
            'organization',
            'eventSeries',
            'media' => fn ($query) => $query->where('collection_name', 'logo'),
            'places.country.translations',
            'places.city.translations',
            // Slot activity-type badges use EventListingActivityTypeSlugs (batched), not slots.* graphs.
            'enrollmentWindows',
        ];
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /**
     * Wall-clock end used for browse and series past/current filtering.
     */
    public function hasEnded(?Carbon $now = null): bool
    {
        $now ??= now();
        $end = $this->ends_at ?? $this->starts_at;
        if ($end === null) {
            return false;
        }

        return Carbon::parse($end)->lt($now);
    }

    /** @param  Builder<Event>  $query */
    public function scopeNotEnded(Builder $query): void
    {
        $query->whereRaw('COALESCE(events.ends_at, events.starts_at) >= ?', [now()]);
    }

    /** @param  Builder<Event>  $query */
    public function scopeEnded(Builder $query): void
    {
        $query->whereRaw('COALESCE(events.ends_at, events.starts_at) < ?', [now()]);
    }

    /**
     * Whether “propose an activity” CTAs may be shown for this event.
     */
    public function allowsActivityProposalUi(?Carbon $now = null): bool
    {
        $now ??= now();

        if ($this->isCancelled()) {
            return false;
        }

        if ($this->starts_at !== null && ! $now->lt($this->starts_at)) {
            return false;
        }

        return true;
    }

    /**
     * True when any event slot is bound to an activity.
     */
    public function hasScheduledSlotActivities(): bool
    {
        return $this->slots()->whereNotNull('activity_id')->exists();
    }

    /**
     * True when any slot activity has roster pressure (participants or waitlist).
     * Used to force cancel instead of hard delete for organisers.
     */
    public function hasSignupPressure(): bool
    {
        $activityIds = $this->slots()
            ->whereNotNull('activity_id')
            ->pluck('activity_id')
            ->unique()
            ->filter()
            ->values()
            ->all();

        if ($activityIds === []) {
            return false;
        }

        $hasParticipants = ActivityUser::query()
            ->whereIn('activity_id', $activityIds)
            ->whereNull('deleted_at')
            ->exists();

        if ($hasParticipants) {
            return true;
        }

        return ActivityWaitlistEntry::query()
            ->whereIn('activity_id', $activityIds)
            ->exists();
    }

    /**
     * When the event is not cancelled: hard delete must not be used — cancel first —
     * if anything is scheduled on slots or there is signup/waitlist pressure.
     */
    public function organiserHardDeleteBlockedWhileActive(): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        return $this->hasScheduledSlotActivities() || $this->hasSignupPressure();
    }

    /** Use explicit cancel when deleting would wrongly skip notifying stakeholders about a non-empty programme. */
    public function qualifiesForExplicitOrganiserCancellation(): bool
    {
        return $this->hasScheduledSlotActivities() || $this->hasSignupPressure();
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function eventSeries(): BelongsTo
    {
        return $this->belongsTo(EventSeries::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(Slot::class);
    }

    /**
     * Previous edition in the same series by starts_at (then id), including cancelled.
     */
    public function previousInSeries(): ?self
    {
        if ($this->event_series_id === null) {
            return null;
        }

        return self::query()
            ->where('event_series_id', $this->event_series_id)
            ->where(function ($query): void {
                $query->where('starts_at', '<', $this->starts_at)
                    ->orWhere(function ($q): void {
                        $q->where('starts_at', $this->starts_at)
                            ->where('id', '<', $this->id);
                    });
            })
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Next edition in the same series by starts_at (then id), including cancelled.
     */
    public function nextInSeries(): ?self
    {
        if ($this->event_series_id === null) {
            return null;
        }

        return self::query()
            ->where('event_series_id', $this->event_series_id)
            ->where(function ($query): void {
                $query->where('starts_at', '>', $this->starts_at)
                    ->orWhere(function ($q): void {
                        $q->where('starts_at', $this->starts_at)
                            ->where('id', '>', $this->id);
                    });
            })
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(ActivityProposal::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function interestedUsers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'interest', 'user_interests');
    }

    public function places(): BelongsToMany
    {
        return $this->belongsToMany(Place::class, 'event_place');
    }

    public function enrollmentWindows(): HasMany
    {
        return $this->hasMany(EventEnrollmentWindow::class)->orderBy('starts_at');
    }

    public function eventEnrollmentWindows(): HasMany
    {
        return $this->hasMany(EventEnrollmentWindow::class)->orderBy('starts_at');
    }

    /**
     * Human-friendly owner/host label:
     * - if an organization is attached, show organization name
     * - otherwise show the creator user's canonical display name (nickname)
     */
    public function hostDisplayName(): string
    {
        if ($this->organization) {
            return $this->organization->name;
        }

        if ($this->creator) {
            return $this->creator->displayName();
        }

        return '';
    }

    public function compactDateAttribute(): string
    {
        return format_date_range_compact($this->starts_at, $this->ends_at);
    }

    public function compactPlaceSummary(): string
    {
        $venues = $this->uniqueVenues();

        if ($venues->isEmpty()) {
            return '';
        }

        $venueNames = $venues
            ->map(fn ($place) => trim((string) $place->name))
            ->filter()
            ->values();

        $cityNames = $venues
            ->map(fn ($place) => $place->city?->name(app()->getLocale()))
            ->filter()
            ->unique()
            ->values();

        if ($cityNames->count() === 1 && $venueNames->count() > 1) {
            $cityName = (string) $cityNames->first();

            return $cityName !== ''
                ? sprintf('%s (%s)', $venueNames->implode(', '), $cityName)
                : $venueNames->implode(', ');
        }

        return $venues
            ->map(fn (Place $place): string => $place->compactVenueSummary())
            ->filter()
            ->implode(', ');
    }

    /**
     * Distinct venue places used for compact location labels and search links.
     *
     * @return Collection<int, Place>
     */
    public function uniqueVenues(): Collection
    {
        $this->loadMissing('places.city.translations');

        return $this->places
            ->filter(fn ($place) => $place !== null && $place->type === Place::TYPE_VENUE && filled($place->name))
            ->unique('id')
            ->values();
    }
}
