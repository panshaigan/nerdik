<?php

namespace App\Models;

use App\Enums\ActivityProposalKind;
use App\Enums\ActivityProposalStatus;
use App\Models\Concerns\PrunesExpiredSoftDeletes;
use App\Traits\HasMetaColumns;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActivityProposal extends Model
{
    use HasFactory, HasMetaColumns, PrunesExpiredSoftDeletes, SoftDeletes;

    protected $fillable = [
        'activity_id',
        'event_id',
        'kind',
        'tag_id',
        'created_by',
        'updated_by',
        'preferred_start_time',
        'status',
        'ignored_at',
        'accepted_slot_id',
    ];

    protected $casts = [
        'kind' => ActivityProposalKind::class,
        'status' => ActivityProposalStatus::class,
        'preferred_start_time' => 'datetime',
        'ignored_at' => 'datetime',
    ];

    protected $attributes = [
        'kind' => 'host',
    ];

    public function scopePendingReview(Builder $query): Builder
    {
        return $query
            ->where('status', ActivityProposalStatus::Pending)
            ->whereNull('ignored_at');
    }

    public function scopeIgnoredByOrganizer(Builder $query): Builder
    {
        return $query
            ->where('status', ActivityProposalStatus::Pending)
            ->whereNotNull('ignored_at');
    }

    public function scopeHost(Builder $query): Builder
    {
        return $query->where('kind', ActivityProposalKind::Host);
    }

    public function scopePlayer(Builder $query): Builder
    {
        return $query->where('kind', ActivityProposalKind::Player);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function isPlayerKind(): bool
    {
        return $this->kind === ActivityProposalKind::Player;
    }

    public function isHostKind(): bool
    {
        return $this->kind === ActivityProposalKind::Host;
    }

    public function isVisibleTo(?User $user): bool
    {
        return static::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    /** @param Builder<ActivityProposal> $query */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->is_admin) {
            return;
        }

        if ($user === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $userId = (int) $user->id;

        $query->where(function (Builder $visibility) use ($userId): void {
            $visibility->where('activity_proposals.created_by', $userId)
                ->orWhereHas('event', fn (Builder $event) => $event->managedByUser($userId));
        });
    }

    public function displaySubjectName(?string $locale = null): string
    {
        if ($this->isPlayerKind()) {
            $this->loadMissing('tag.translations');

            return $this->tag?->displayLabel($locale) ?? (string) __('ui.player_proposals.game_request');
        }

        $this->loadMissing('activity');

        return $this->activity?->name ?? (string) __('ui.activities.propose_noun_fallback');
    }

    public function organizerReviewTab(): string
    {
        return $this->isPlayerKind() ? 'player-proposals' : 'proposals';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acceptedSlot(): BelongsTo
    {
        return $this->belongsTo(Slot::class, 'accepted_slot_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(ActivityProposalSlot::class);
    }

    /** Slots the proposer targeted (for accept: pick one of these or any free slot in the instance). */
    public function proposedSlots(): BelongsToMany
    {
        return $this->belongsToMany(Slot::class, 'activity_proposal_slot', 'activity_proposal_id', 'slot_id');
    }
}
