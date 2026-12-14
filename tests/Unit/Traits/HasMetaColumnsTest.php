<?php

declare(strict_types=1);

namespace Tests\Unit\Traits;

use App\Models\Event;
use App\Models\EventEnrollmentWindow;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HasMetaColumnsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function creating_sets_created_by_and_reuses_cached_column_listing(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Warm the per-table column cache used by HasMetaColumns.
        Event::factory()->create([
            'created_by' => null,
            'name' => 'Warm Meta Columns Event',
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $event = Event::factory()->create([
            'created_by' => null,
            'name' => 'Cached Meta Columns Event',
        ]);

        $schemaQueries = collect(DB::getQueryLog())
            ->filter(static function (array $query): bool {
                $sql = strtolower($query['query']);

                return str_contains($sql, 'information_schema')
                    || str_contains($sql, 'pg_attribute')
                    || str_contains($sql, 'pg_catalog');
            })
            ->count();

        $this->assertSame($user->id, (int) $event->created_by);
        $this->assertSame(0, $schemaQueries);
    }

    #[Test]
    public function enrollment_window_create_does_not_require_deleted_by_column(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $event = Event::factory()->create(['created_by' => $user->id]);

        $window = EventEnrollmentWindow::query()->create([
            'event_id' => $event->id,
            'name' => 'Early bird',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);

        $this->assertSame($user->id, (int) $window->created_by);
        $this->assertFalse(array_key_exists('deleted_by', $window->getAttributes()));
    }
}
