<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscussionMentionKind;
use Database\Factories\DiscussionMentionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscussionMention extends Model
{
    /** @use HasFactory<DiscussionMentionFactory> */
    use HasFactory;

    protected $fillable = [
        'post_id',
        'kind',
        'user_id',
        'audience_key',
        'target_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DiscussionMentionKind::class,
        ];
    }

    public static function targetKeyForUser(int $userId): string
    {
        return 'user:'.$userId;
    }

    public static function targetKeyForAudience(string $audienceKey): string
    {
        return 'audience:'.$audienceKey;
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(DiscussionPost::class, 'post_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
