<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\Activity;
use App\Services\ActivityExternalFormAcknowledgementService;
use App\Support\Activities\ActivityExternalFormUrl;

trait WithExternalFormPrompt
{
    public bool $externalFormModalOpen = false;

    public ?int $externalFormActivityId = null;

    public string $externalFormIframeSrc = '';

    public string $externalFormOpenInTabUrl = '';

    public bool $deferParticipantsInfoModalAfterExternalForm = false;

    protected function activityHasExternalFormUrl(Activity $activity): bool
    {
        return filled(ActivityExternalFormUrl::normalizeStored($activity->external_form_url));
    }

    protected function openExternalFormSheetForActivity(Activity $activity, bool $deferParticipantsInfoModal = false): void
    {
        $stored = ActivityExternalFormUrl::normalizeStored($activity->external_form_url);
        if ($stored === null) {
            return;
        }

        $this->externalFormActivityId = (int) $activity->id;
        $this->externalFormOpenInTabUrl = $stored;
        $this->externalFormIframeSrc = ActivityExternalFormUrl::embedUrl($stored);
        $this->deferParticipantsInfoModalAfterExternalForm = $deferParticipantsInfoModal;
        $this->externalFormModalOpen = true;
    }

    public function reopenExternalFormSheet(): void
    {
        $activityId = $this->resolveExternalFormActivityId();
        if ($activityId === null) {
            return;
        }

        $activity = Activity::query()->visibleTo(auth()->user())->whereKey($activityId)->first();
        if ($activity === null || ! $this->activityHasExternalFormUrl($activity)) {
            return;
        }

        $this->openExternalFormSheetForActivity($activity, deferParticipantsInfoModal: false);
    }

    public function acknowledgeExternalFormSubmitted(ActivityExternalFormAcknowledgementService $acknowledgement): void
    {
        $activity = $this->resolveExternalFormActivityOrFail();
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $acknowledgement->acknowledgeForUser($activity, $user);
        $this->closeExternalFormSheet(openDeferredParticipantsInfo: true);
    }

    public function closeExternalFormSheetWithoutAcknowledgement(): void
    {
        $this->closeExternalFormSheet(openDeferredParticipantsInfo: true);
    }

    public function updatedExternalFormModalOpen(bool $value): void
    {
        if (! $value) {
            $this->closeExternalFormSheet(openDeferredParticipantsInfo: true);
        }
    }

    protected function closeExternalFormSheet(bool $openDeferredParticipantsInfo): void
    {
        $activityId = $this->externalFormActivityId;
        $shouldOpenParticipantsInfo = $openDeferredParticipantsInfo && $this->deferParticipantsInfoModalAfterExternalForm;

        $this->externalFormModalOpen = false;
        $this->externalFormActivityId = null;
        $this->externalFormIframeSrc = '';
        $this->externalFormOpenInTabUrl = '';
        $this->deferParticipantsInfoModalAfterExternalForm = false;

        if (! $shouldOpenParticipantsInfo || $activityId === null) {
            return;
        }

        $activity = Activity::query()->whereKey($activityId)->first();
        if ($activity === null) {
            return;
        }

        if (method_exists($this, 'openParticipantsInfoModalAfterJoin')) {
            $this->openParticipantsInfoModalAfterJoin($activity);
        }
    }

    protected function afterEnrollmentOpenExternalFormIfNeeded(Activity $activity, bool $wasDirectJoin): void
    {
        if (! $this->activityHasExternalFormUrl($activity)) {
            if ($wasDirectJoin && method_exists($this, 'openParticipantsInfoModalAfterJoin')) {
                $this->openParticipantsInfoModalAfterJoin($activity);
            }

            return;
        }

        $deferParticipantsInfo = $wasDirectJoin
            && filled(rich_text_excerpt($activity->participants_only_description));

        $this->openExternalFormSheetForActivity($activity, deferParticipantsInfoModal: $deferParticipantsInfo);

        if ($deferParticipantsInfo) {
            return;
        }

        if ($wasDirectJoin && method_exists($this, 'openParticipantsInfoModalAfterJoin')) {
            $this->openParticipantsInfoModalAfterJoin($activity);
        }
    }

    protected function resolveExternalFormActivityId(): ?int
    {
        if ($this->externalFormActivityId !== null) {
            return $this->externalFormActivityId;
        }

        if (property_exists($this, 'activityId') && $this->activityId !== null) {
            return (int) $this->activityId;
        }

        if (property_exists($this, 'previewActivityId') && $this->previewActivityId !== null) {
            return (int) $this->previewActivityId;
        }

        return null;
    }

    protected function resolveExternalFormActivityOrFail(): Activity
    {
        $activityId = $this->resolveExternalFormActivityId();
        abort_unless($activityId !== null, 404);

        return Activity::query()->visibleTo(auth()->user())->whereKey($activityId)->firstOrFail();
    }
}
