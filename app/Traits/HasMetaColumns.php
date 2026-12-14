<?php

namespace App\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Sets created_by, updated_by from the authenticated user.
 * When using with SoftDeletes, sets deleted_by on soft delete.
 * All datetime columns are stored in UTC (config app.timezone).
 */
trait HasMetaColumns
{
    /** @var array<string, array<string, true>> */
    private static array $metaColumnPresence = [];

    public static function bootHasMetaColumns(): void
    {
        static::creating(function (Model $model): void {
            if (auth()->check() && empty($model->created_by) && self::metaTableHasColumn($model, 'created_by')) {
                $model->created_by = auth()->id();
            }
        });

        static::updating(function (Model $model): void {
            if (auth()->check() && self::metaTableHasColumn($model, 'updated_by')) {
                $model->updated_by = auth()->id();
            }
            // When SoftDeletes runs delete(), it does an update with deleted_at set
            if (auth()->check() && self::metaTableHasColumn($model, 'deleted_by') && $model->isDirty('deleted_at')) {
                $model->deleted_by = auth()->id();
            }
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deleter()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    private static function metaTableHasColumn(Model $model, string $column): bool
    {
        $table = $model->getTable();

        if (! isset(self::$metaColumnPresence[$table])) {
            self::$metaColumnPresence[$table] = array_fill_keys(
                Schema::getColumnListing($table),
                true,
            );
        }

        return isset(self::$metaColumnPresence[$table][$column]);
    }
}
