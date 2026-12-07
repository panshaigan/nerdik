<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiscussionPostFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DiscussionPost extends Model
{
    /** @use HasFactory<DiscussionPostFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'discussion_id',
        'user_id',
        'body',
        'reply_to_id',
        'edited_at',
        'hidden_at',
        'hidden_by_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by_id');
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(DiscussionMention::class, 'post_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DiscussionReport::class, 'post_id');
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function isVisibleInThread(): bool
    {
        return ! $this->isHidden() && $this->deleted_at === null;
    }
}
