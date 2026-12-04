<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRequestResolutionOutcome;
use App\Enums\UserRequestStatus;
use App\Enums\UserRequestType;
use App\Services\UserRequests\UserRequestHandlerRegistry;
use Database\Factories\UserRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\ValidationException;

class UserRequest extends Model
{
    /** @use HasFactory<UserRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'status',
        'requester_id',
        'recipient_id',
        'subject_type',
        'subject_id',
        'message',
        'payload',
        'responded_at',
        'responded_by_id',
        'expires_at',
        'resolution_outcome',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => UserRequestType::class,
            'status' => UserRequestStatus::class,
            'resolution_outcome' => UserRequestResolutionOutcome::class,
            'payload' => 'array',
            'responded_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', UserRequestStatus::Pending);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInvolving(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $inner) use ($user): void {
            $inner->where('requester_id', $user->id)
                ->orWhere('recipient_id', $user->id);

            if ($user->is_admin) {
                $inner->orWhere(function (Builder $adminQuery): void {
                    $adminQuery
                        ->whereIn('type', UserRequestType::adminQueueTypeValues())
                        ->whereNull('recipient_id');
                });
            }

            $inner->orWhere(function (Builder $startChangeQuery) use ($user): void {
                $this->applyActivityStartChangeManagedByScope($startChangeQuery, $user);
            });
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePendingIncomingFor(Builder $query, User $user): Builder
    {
        return $query
            ->pending()
            ->where(function (Builder $inner) use ($user): void {
                $inner->where('recipient_id', $user->id);

                if ($user->is_admin) {
                    $inner->orWhere(function (Builder $adminQuery): void {
                        $adminQuery
                            ->whereIn('type', UserRequestType::adminQueueTypeValues())
                            ->whereNull('recipient_id');
                    });
                }

                $inner->orWhere(function (Builder $startChangeQuery) use ($user): void {
                    $this->applyActivityStartChangeManagedByScope($startChangeQuery, $user);
                });
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeExpiredBefore(Builder $query, \DateTimeInterface $moment): Builder
    {
        return $query
            ->pending()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $moment);
    }

    public function isPending(): bool
    {
        return $this->status === UserRequestStatus::Pending;
    }

    public function isIncomingFor(User $user): bool
    {
        if ($this->recipient_id === $user->id) {
            return true;
        }

        if ($user->is_admin
            && $this->type->isAdminQueue()
            && $this->recipient_id === null) {
            return true;
        }

        return $this->isActivityStartChangeIncomingFor($user);
    }

    public function isExpiredByTime(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function actorCanRespond(User $user): bool
    {
        if (! $this->isPending() || $this->isExpiredByTime()) {
            return false;
        }

        try {
            app(UserRequestHandlerRegistry::class)
                ->get($this->type)
                ->assertCanRespond($this, $user);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * @param  Builder<self>  $query
     */
    private function applyActivityStartChangeManagedByScope(Builder $query, User $user): void
    {
        $query->where('type', UserRequestType::ActivityStartChange)
            ->whereHasMorph('subject', [Activity::class], function (Builder $activityQuery) use ($user): void {
                $activityQuery->whereHas('slot.event', function (Builder $eventQuery) use ($user): void {
                    $eventQuery->managedByUser((int) $user->id);
                });
            });
    }

    private function isActivityStartChangeIncomingFor(User $user): bool
    {
        if ($this->type !== UserRequestType::ActivityStartChange) {
            return false;
        }

        if ((int) $this->recipient_id === (int) $user->id) {
            return true;
        }

        $this->loadMissing('subject');
        $subject = $this->subject;
        if (! $subject instanceof Activity) {
            return false;
        }

        $subject->loadMissing('slot.event');
        $event = $subject->slot?->event;

        return $event instanceof Event && $event->isMaintainedBy($user);
    }
}
