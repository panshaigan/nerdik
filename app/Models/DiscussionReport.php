<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiscussionReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscussionReport extends Model
{
    /** @use HasFactory<DiscussionReportFactory> */
    use HasFactory;

    protected $fillable = [
        'post_id',
        'reporter_id',
        'note',
    ];

    public function post(): BelongsTo
    {
        return $this->belongsTo(DiscussionPost::class, 'post_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
