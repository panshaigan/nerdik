<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Discussions\DiscussionCensor;
use Database\Factories\DiscussionBlockedTermFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DiscussionBlockedTerm extends Model
{
    /** @use HasFactory<DiscussionBlockedTermFactory> */
    use HasFactory;

    protected $fillable = [
        'word',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => DiscussionCensor::flush());
        static::deleted(fn () => DiscussionCensor::flush());
    }

    /**
     * @return Attribute<string, string>
     */
    protected function word(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => Str::lower(trim($value)),
        );
    }
}
