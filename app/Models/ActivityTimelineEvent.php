<?php

namespace App\Models;

use App\Enums\ActivityTimelineEventType;
use App\Enums\ActivityTimelineSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityTimelineEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'activity_id',
        'type',
        'source',
        'actor_user_id',
        'subject_user_id',
        'payload',
        'created_at',
    ];

    protected $casts = [
        'type' => ActivityTimelineEventType::class,
        'source' => ActivityTimelineSource::class,
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
