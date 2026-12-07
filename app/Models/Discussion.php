<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscussionAudience;
use Database\Factories\DiscussionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Discussion extends Model
{
    /** @use HasFactory<DiscussionFactory> */
    use HasFactory;

    public const DEFAULT_KEY = 'default';

    protected $fillable = [
        'discussable_type',
        'discussable_id',
        'key',
        'read_audience',
        'write_audience',
        'locked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'read_audience' => DiscussionAudience::class,
            'write_audience' => DiscussionAudience::class,
            'locked_at' => 'datetime',
        ];
    }

    public function discussable(): MorphTo
    {
        return $this->morphTo();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(DiscussionPost::class)->orderBy('id');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
