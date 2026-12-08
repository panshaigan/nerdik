<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ActivityProposalKind;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityProposal>
 */
final class ActivityProposalFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = ActivityProposal::class;

    /**
     * Define the model's default state.
     */
    #[\Override]
    public function definition(): array
    {
        return [
            'activity_id' => Activity::factory(),
            'event_id' => Event::factory(),
            'kind' => ActivityProposalKind::Host,
            'status' => 'pending',
            'created_by' => User::factory(),
        ];
    }

    public function player(): self
    {
        return $this->state(fn (array $attributes) => [
            'kind' => ActivityProposalKind::Player,
            'activity_id' => null,
            'tag_id' => $attributes['tag_id'] ?? null,
        ]);
    }

    public function alignWithActivity(Activity $activity): self
    {
        if ($activity->hosting_mode === Activity::HOSTING_MODE_PROPOSED_TO_EVENT) {
            return $this;
        }

        if ($activity->hosting_mode === Activity::HOSTING_MODE_SCHEDULED_ON_EVENT) {

            return $this->afterCreating(function (ActivityProposal $proposal) use ($activity) {
                $fittingSlots = $proposal->event->slots
                    ->filter(fn ($slot) => $slot->activity_id === null)
                    ->filter(fn ($slot) => $slot->fitsProposalActivity($activity));

                $slot = $fittingSlots->first();

                if ($slot === null) {
                    return;
                }

                $proposal->update([
                    'accepted_slot_id' => $slot->id,
                ]);
                $slot->update([
                    'activity_id' => $proposal->activity->id,
                ]);
            });
        }

        return $this->state(fn (array $attributes) => [
            'status' => 'accepted',
        ]);
    }
}
