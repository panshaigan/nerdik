<?php

declare(strict_types=1);

namespace Tests\Feature\Discussions;

use App\Enums\DiscussionAudience;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use App\Services\Discussions\DiscussionProvisionerService;
use App\Services\Discussions\DiscussionSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DiscussionSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_write_everyone_with_read_context_rejected(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->expectException(ValidationException::class);

        try {
            app(DiscussionSettingsService::class)->updateAudiences(
                $discussion,
                $activity,
                $host,
                DiscussionAudience::Context,
                DiscussionAudience::Everyone,
            );
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('ui.discussions.write_cannot_exceed_read'),
                $exception->errors()['write_audience'][0] ?? null,
            );

            throw $exception;
        }
    }

    public function test_everyone_read_rejected_when_subject_cannot_offer_it(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->create([
            'created_by' => $host->id,
            'hosting_mode' => Activity::HOSTING_MODE_DRAFT,
        ]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->expectException(ValidationException::class);

        try {
            app(DiscussionSettingsService::class)->updateAudiences(
                $discussion,
                $activity,
                $host,
                DiscussionAudience::Everyone,
                DiscussionAudience::Everyone,
            );
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('ui.discussions.everyone_read_not_allowed'),
                $exception->errors()['read_audience'][0] ?? null,
            );

            throw $exception;
        }
    }

    public function test_context_read_rejected_for_event_subject(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($event);

        $this->expectException(ValidationException::class);

        try {
            app(DiscussionSettingsService::class)->updateAudiences(
                $discussion,
                $event,
                $owner,
                DiscussionAudience::Context,
                DiscussionAudience::Context,
            );
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('ui.discussions.context_not_available'),
                $exception->errors()['read_audience'][0] ?? null,
            );

            throw $exception;
        }
    }

    public function test_context_write_rejected_for_event_subject(): void
    {
        $owner = User::factory()->create();
        $event = Event::factory()->public()->create(['created_by' => $owner->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($event);

        $this->expectException(ValidationException::class);

        try {
            app(DiscussionSettingsService::class)->updateAudiences(
                $discussion,
                $event,
                $owner,
                DiscussionAudience::Everyone,
                DiscussionAudience::Context,
            );
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('ui.discussions.context_not_available'),
                $exception->errors()['write_audience'][0] ?? null,
            );

            throw $exception;
        }
    }

    public function test_non_owner_cannot_update_audiences_or_lock(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $settings = app(DiscussionSettingsService::class);

        $this->expectException(HttpException::class);
        $settings->updateAudiences(
            $discussion,
            $activity,
            $stranger,
            DiscussionAudience::Context,
            DiscussionAudience::Context,
        );
    }

    public function test_non_owner_cannot_set_locked(): void
    {
        $host = User::factory()->create();
        $stranger = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $this->expectException(HttpException::class);

        app(DiscussionSettingsService::class)->setLocked($discussion, $activity, $stranger, true);
    }

    public function test_owner_can_lock_and_unlock_discussion(): void
    {
        $host = User::factory()->create();
        $activity = Activity::factory()->selfHosted()->create(['created_by' => $host->id]);
        $discussion = app(DiscussionProvisionerService::class)->defaultFor($activity);

        $settings = app(DiscussionSettingsService::class);

        $locked = $settings->setLocked($discussion, $activity, $host, true);
        $this->assertNotNull($locked->fresh()->locked_at);

        $unlocked = $settings->setLocked($discussion->fresh(), $activity, $host, false);
        $this->assertNull($unlocked->fresh()->locked_at);
    }
}
