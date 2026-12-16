<?php

namespace App\Models;

use App\Enums\ActivityLogoSource;
use App\Enums\ActivityProposalStatus;
use App\Enums\ParticipationMode;
use App\Models\Concerns\InteractsWithUploadedLogo;
use App\Models\Concerns\PrunesExpiredSoftDeletes;
use App\Traits\HasAutoSlug;
use App\Traits\HasEntityLinks;
use App\Traits\HasMetaColumns;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\MediaLibrary\HasMedia;

class Activity extends Model implements HasMedia
{
    use HasAutoSlug, HasEntityLinks, HasFactory, HasMetaColumns, InteractsWithUploadedLogo, PrunesExpiredSoftDeletes, SoftDeletes;

    public const HOSTING_MODE_DRAFT = 1;

    public const HOSTING_MODE_SELF_HOSTED = 2;

    public const HOSTING_MODE_PROPOSED_TO_EVENT = 3;

    public const HOSTING_MODE_SCHEDULED_ON_EVENT = 4;

    private const string REQUEST_VISIBLE_MODEL_MEMO_KEY = 'nerdik.activity_visible_model';

    #[\Override]
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isVisibleTo(?User $user): bool
    {
        return static::findVisible((int) $this->getKey(), $user) !== null;
    }

    /**
     * Seed the request memo with an already-authorized activity (e.g. route binding in mount).
     */
    public static function rememberVisible(self $activity, ?User $user): void
    {
        $pairKey = $activity->getKey().':'.($user?->getKey() ?? 'guest');
        /** @var array<string, self|null> $memo */
        $memo = request()->attributes->get(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, []);
        $memo[$pairKey] = $activity;
        request()->attributes->set(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, $memo);
    }

    /**
     * Resolve an activity that is visible to the user, memoized for the current HTTP request.
     *
     * Activity-show Livewire shells re-run the same visibleTo lookup during one request;
     * sharing the row avoids repeated attachedToPublicEvent / managedByUser exists work.
     */
    public static function findVisible(int $activityId, ?User $user): ?self
    {
        $pairKey = $activityId.':'.($user?->getKey() ?? 'guest');
        /** @var array<string, self|null> $memo */
        $memo = request()->attributes->get(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, []);
        if (array_key_exists($pairKey, $memo)) {
            return $memo[$pairKey];
        }

        $activity = static::query()->visibleTo($user)->whereKey($activityId)->first();
        $memo[$pairKey] = $activity;
        request()->attributes->set(self::REQUEST_VISIBLE_MODEL_MEMO_KEY, $memo);

        return $activity;
    }

    /**
     * @throws ModelNotFoundException
     */
    public static function findVisibleOrFail(int $activityId, ?User $user): self
    {
        $activity = static::findVisible($activityId, $user);
        if ($activity === null) {
            throw (new ModelNotFoundException)->setModel(static::class, [$activityId]);
        }

        return $activity;
    }

    /** @param Builder<Activity> $query */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->is_admin) {
            return;
        }

        $query->where(function (Builder $visibility) use ($user): void {
            $visibility->where(fn (Builder $public) => $public->attachedToPublicEvent());

            if ($user !== null) {
                $visibility->orWhere('activities.created_by', $user->id)
                    ->orWhereHas('slot.event', fn (Builder $event) => $event->managedByUser($user->id))
                    ->orWhereHas('proposals', fn (Builder $proposal) => $proposal
                        ->where('status', ActivityProposalStatus::Pending)
                        ->whereHas('event', fn (Builder $event) => $event->managedByUser($user->id)));
            }
        });
    }

    protected $fillable = [
        'name',
        'description',
        'participants_only_description',
        'activity_type_id',
        'activity_series_id',
        'organization_id',
        'hosting_mode',
        'place_id',
        'starts_at',
        'ends_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'cancelled_with_event_id',
        'min_participants',
        'max_participants',
        'minimum_age',
        'maximum_age',
        'price',
        'is_host_passive',
        'created_by',
        'updated_by',
        'participation_mode',
        'lottery_resolved_at',
        'cancellation_deadline_in_hours',
        'lottery_draw_in_hours',
        'logo_path',
        'logo_source',
        'tag_media_id',
        'gallery_media_id',
        'duration_in_minutes',
        'allows_observers',
        'collect_familiarity',
        'external_form_url',
        'host_late_minutes',
        'slug',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'hosting_mode' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'participation_mode' => ParticipationMode::class,
        'lottery_resolved_at' => 'datetime',
        'allows_observers' => 'boolean',
        'collect_familiarity' => 'boolean',
        'is_host_passive' => 'boolean',
        'host_late_minutes' => 'integer',
        'logo_source' => ActivityLogoSource::class,
    ];

    public function tagMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'tag_media_id');
    }

    public function galleryMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'gallery_media_id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(ActivityProposal::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ActivityUser::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'activity_user');
    }

    public function interestedUsers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'interest', 'user_interests');
    }

    public function waitlist(): HasMany
    {
        return $this->hasMany(ActivityWaitlistEntry::class)->orderBy('position');
    }

    public function lotteryDraws(): HasMany
    {
        return $this->hasMany(ActivityLotteryDraw::class);
    }

    public function timelineEvents(): HasMany
    {
        return $this->hasMany(ActivityTimelineEvent::class)->orderByDesc('created_at');
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable', 'taggables');
    }

    public function suggestedBringExtras(): MorphMany
    {
        return $this->morphMany(SuggestedBringItem::class, 'bringable')->orderBy('sort_order');
    }

    public function providedSuggestedBringItems(): BelongsToMany
    {
        return $this->belongsToMany(
            SuggestedBringItem::class,
            'activity_suggested_bring_provisions',
            'activity_id',
            'suggested_bring_item_id',
        );
    }

    public function dismissedSuggestedBringItems(): BelongsToMany
    {
        return $this->belongsToMany(
            SuggestedBringItem::class,
            'activity_suggested_bring_dismissals',
            'activity_id',
            'suggested_bring_item_id',
        );
    }

    public function slot(): HasOne
    {
        return $this->hasOne(Slot::class);
    }

    public function activityType(): BelongsTo
    {
        return $this->belongsTo(ActivityType::class);
    }

    /**
     * @return array<string|int, mixed>
     */
    public static function listingCardEagerLoad(): array
    {
        return [
            'tagMedia',
            'galleryMedia',
            'creator.profile',
            'organization',
            'activityType.media',
            'activitySeries',
            'media' => fn ($query) => $query->where('collection_name', 'logo'),
            'tags' => fn ($query) => $query
                ->with(['translations', 'tagCategory.translations', 'media'])
                ->orderBy('taggables.id'),
            'slot.event',
            'slot.place.city.translations',
            'slot.place.parent',
            'place.city.translations',
            'place.parent',
        ];
    }

    public function activitySeries(): BelongsTo
    {
        return $this->belongsTo(ActivitySeries::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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

    /**
     * SQL expression for the wall-clock start used when ordering series sessions
     * (slot start when scheduled on an event, otherwise self-hosted starts_at).
     */
    public static function scheduleStartsAtSql(): string
    {
        return 'COALESCE((SELECT slots.starts_at FROM slots WHERE slots.activity_id = activities.id AND slots.deleted_at IS NULL LIMIT 1), activities.starts_at)';
    }

    public static function scheduleEndsAtSql(): string
    {
        return 'COALESCE((SELECT COALESCE(slots.ends_at, slots.starts_at) FROM slots WHERE slots.activity_id = activities.id AND slots.deleted_at IS NULL LIMIT 1), COALESCE(activities.ends_at, activities.starts_at))';
    }

    public function scheduleStartsAt(): ?Carbon
    {
        $this->loadMissing('slot');

        $startsAt = $this->slot?->starts_at ?? $this->starts_at;

        return $startsAt !== null ? Carbon::parse($startsAt) : null;
    }

    public function scheduleEndsAt(): ?Carbon
    {
        $this->loadMissing('slot');

        $endsAt = $this->slot?->ends_at ?? $this->ends_at;
        if ($endsAt !== null) {
            return Carbon::parse($endsAt);
        }

        return $this->scheduleStartsAt();
    }

    /**
     * Wall-clock end used for browse and series past/current filtering.
     */
    public function hasEnded(?Carbon $now = null): bool
    {
        $now ??= now();
        $scheduleEnd = $this->scheduleEndsAt();
        if ($scheduleEnd === null) {
            return false;
        }

        return $scheduleEnd->lt($now);
    }

    /** @param  Builder<Activity>  $query */
    public function scopeNotEnded(Builder $query): void
    {
        $sql = self::scheduleEndsAtSql();
        $query->whereRaw("({$sql}) >= ?", [now()]);
    }

    /** @param  Builder<Activity>  $query */
    public function scopeEnded(Builder $query): void
    {
        $sql = self::scheduleEndsAtSql();
        $query->whereRaw("({$sql}) < ?", [now()]);
    }

    /**
     * Previous session in the same series by schedule start (then id), including cancelled.
     */
    public function previousInSeries(): ?self
    {
        if ($this->activity_series_id === null) {
            return null;
        }

        $currentStart = $this->scheduleStartsAt();
        if ($currentStart === null) {
            return null;
        }

        $startsAtSql = self::scheduleStartsAtSql();

        return self::query()
            ->where('activity_series_id', $this->activity_series_id)
            ->where(function ($query) use ($startsAtSql, $currentStart): void {
                $query->whereRaw("{$startsAtSql} < ?", [$currentStart])
                    ->orWhere(function ($q) use ($startsAtSql, $currentStart): void {
                        $q->whereRaw("{$startsAtSql} = ?", [$currentStart])
                            ->where('activities.id', '<', $this->id);
                    });
            })
            ->orderByRaw("{$startsAtSql} DESC")
            ->orderByDesc('activities.id')
            ->first();
    }

    /**
     * Next session in the same series by schedule start (then id), including cancelled.
     */
    public function nextInSeries(): ?self
    {
        if ($this->activity_series_id === null) {
            return null;
        }

        $currentStart = $this->scheduleStartsAt();
        if ($currentStart === null) {
            return null;
        }

        $startsAtSql = self::scheduleStartsAtSql();

        return self::query()
            ->where('activity_series_id', $this->activity_series_id)
            ->where(function ($query) use ($startsAtSql, $currentStart): void {
                $query->whereRaw("{$startsAtSql} > ?", [$currentStart])
                    ->orWhere(function ($q) use ($startsAtSql, $currentStart): void {
                        $q->whereRaw("{$startsAtSql} = ?", [$currentStart])
                            ->where('activities.id', '>', $this->id);
                    });
            })
            ->orderByRaw("{$startsAtSql} ASC")
            ->orderBy('activities.id')
            ->first();
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function cancelledWithEvent(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'cancelled_with_event_id');
    }

    /** @return list<int> */
    public static function hostingModes(): array
    {
        return [
            self::HOSTING_MODE_DRAFT,
            self::HOSTING_MODE_SELF_HOSTED,
            self::HOSTING_MODE_PROPOSED_TO_EVENT,
            self::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ];
    }

    /** @return array<int, string> */
    public static function hostingModeOptions(): array
    {
        return [
            self::HOSTING_MODE_DRAFT => __('ui.activities.hosting_modes.draft'),
            self::HOSTING_MODE_SELF_HOSTED => __('ui.activities.hosting_modes.self_hosted'),
            self::HOSTING_MODE_PROPOSED_TO_EVENT => __('ui.activities.hosting_modes.proposed_to_event'),
            self::HOSTING_MODE_SCHEDULED_ON_EVENT => __('ui.activities.hosting_modes.scheduled_on_event'),
        ];
    }

    public static function hostingModeLabel(int $mode): string
    {
        return self::hostingModeOptions()[$mode] ?? (string) $mode;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function cancellationDeadlineAt(): ?Carbon
    {
        if ($this->max_participants === null) {
            return null;
        }

        if ($this->cancellation_deadline_in_hours === null) {
            return null;
        }

        $this->loadMissing('slot');
        $activityStart = $this->slot?->starts_at ?? $this->starts_at;
        if ($activityStart === null) {
            return null;
        }

        return $activityStart->copy()->subHours((int) $this->cancellation_deadline_in_hours);
    }

    public function lotteryDrawAt(): ?Carbon
    {
        if ($this->lottery_draw_in_hours === null) {
            return null;
        }

        $this->loadMissing('slot');
        $activityStart = $this->slot?->starts_at ?? $this->starts_at;
        if ($activityStart === null) {
            return null;
        }

        return $activityStart->copy()->subHours((int) $this->lottery_draw_in_hours);
    }

    public function isJoinableMode(): bool
    {
        return in_array((int) $this->hosting_mode, [
            self::HOSTING_MODE_SELF_HOSTED,
            self::HOSTING_MODE_SCHEDULED_ON_EVENT,
        ], true);
    }

    public function participationMode(): ParticipationMode
    {
        return $this->participation_mode ?? ParticipationMode::Open;
    }

    public function isOpenParticipationMode(): bool
    {
        return $this->participationMode() === ParticipationMode::Open;
    }

    public function isHostApprovalMode(): bool
    {
        return $this->participationMode() === ParticipationMode::HostApproval;
    }

    public function isLotteryMode(): bool
    {
        return $this->participationMode() === ParticipationMode::Lottery;
    }

    public function isLotteryResolved(): bool
    {
        return $this->isLotteryMode() && $this->lottery_resolved_at !== null;
    }

    public function isLotteryPending(): bool
    {
        return $this->isLotteryMode() && $this->lottery_resolved_at === null;
    }

    public function isPubliclyShowable(): bool
    {
        return static::query()
            ->whereKey($this->getKey())
            ->attachedToPublicEvent()
            ->exists();
    }

    /**
     * Hard delete is allowed only for draft-ish activities without roster and not scheduled on an event.
     */
    public function allowsHardDeletion(): bool
    {
        if ($this->isCancelled()) {
            return false;
        }

        if ((int) $this->hosting_mode === self::HOSTING_MODE_SCHEDULED_ON_EVENT) {
            return false;
        }

        if ($this->participants()->whereNull('deleted_at')->exists()) {
            return false;
        }

        return ! $this->waitlist()->exists();
    }

    /**
     * Activities visible in browse:
     * - self-hosted activities
     * - activities scheduled on a public event slot.
     */
    public function scopeAttachedToPublicEvent(Builder $query, bool $slotMustNotHaveEnded = false): void
    {
        $query->whereNull('activities.cancelled_at')
            ->where(function (Builder $outer) use ($slotMustNotHaveEnded): void {
                $outer
                    ->where(function (Builder $selfHosted) use ($slotMustNotHaveEnded): void {
                        $selfHosted->where('activities.hosting_mode', self::HOSTING_MODE_SELF_HOSTED);
                        if ($slotMustNotHaveEnded) {
                            $selfHosted->whereRaw('COALESCE(activities.ends_at, activities.starts_at) >= ?', [now()]);
                        }
                    })
                    ->orWhere(function (Builder $scheduled) use ($slotMustNotHaveEnded): void {
                        $scheduled
                            ->where('activities.hosting_mode', self::HOSTING_MODE_SCHEDULED_ON_EVENT)
                            ->whereHas('slot', function (Builder $q) use ($slotMustNotHaveEnded): void {
                                $q->whereNotNull('event_id')
                                    ->whereHas('event', fn (Builder $e) => $e
                                        ->where('is_public', true)
                                        ->whereNull('cancelled_at'));
                                if ($slotMustNotHaveEnded) {
                                    $q->whereRaw('COALESCE(slots.ends_at, slots.starts_at) >= ?', [now()]);
                                }
                            });
                    });
            });
    }

    /**
     * Activities that still accept participants (no cap, or active roster below max_participants).
     */
    public function scopeWithAvailablePlaces(Builder $query): void
    {
        $query->where(function (Builder $outer): void {
            $outer->whereNull('activities.max_participants')
                ->orWhereRaw(
                    '(SELECT COUNT(*) FROM activity_user WHERE activity_user.activity_id = activities.id AND activity_user.is_absent = false) < activities.max_participants'
                );
        });
    }

    /**
     * Headcount that must fit in the physical slot ({@see Slot::$max_capacity}).
     *
     * `max_participants` is the number of players/attendees (the host does not count).
     * If the host is not passive, they occupy one additional seat in the room.
     *
     * When `max_participants` is null, the activity does not define an upper bound for this check.
     *
     * @return int|null Positive integer, or null if capacity cannot be derived from the activity.
     */
    public function physicalHeadcountForSlotCapacity(): ?int
    {
        if ($this->max_participants === null) {
            return null;
        }

        $n = (int) $this->max_participants;
        if (! $this->is_host_passive) {
            $n += 1;
        }

        return $n;
    }

    /**
     * End of the activity occurrence (slot or self-hosted), used for late-announce window.
     */
    public function occurrenceEndsAt(): ?Carbon
    {
        $this->loadMissing('slot');

        $endsAt = $this->slot?->ends_at ?? $this->ends_at;
        if ($endsAt !== null) {
            return Carbon::parse($endsAt);
        }

        $startsAt = $this->slot?->starts_at ?? $this->starts_at;
        if ($startsAt === null) {
            return null;
        }

        $duration = max(0, (int) ($this->duration_in_minutes ?? 0));

        return Carbon::parse($startsAt)->addMinutes($duration);
    }

    public function isLateAnnounceWindowOpen(): bool
    {
        $endsAt = $this->occurrenceEndsAt();

        if ($endsAt === null) {
            return false;
        }

        return $endsAt->clone()->utc()->gt(now('UTC'));
    }

    public function getDurationForHumansAttribute(): string
    {
        $hours = intdiv($this->duration_in_minutes, 60);
        $minutes = $this->duration_in_minutes % 60;

        return match (true) {
            $hours > 0 && $minutes > 0 => "{$hours}h {$minutes}min",
            $hours > 0 => "{$hours}h",
            default => "{$minutes}min",
        };
    }
}
