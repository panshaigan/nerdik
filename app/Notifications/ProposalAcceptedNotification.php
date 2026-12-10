<?php

namespace App\Notifications;

use App\Enums\NotificationPreferenceKey;
use App\Models\Activity;
use App\Models\ActivityProposal;
use App\Notifications\Concerns\AttachesCalendarIcs;
use App\Notifications\Concerns\BroadcastsWithDatabasePayload;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPushFromDatabasePayload;
use App\Support\Calendar\CalendarLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProposalAcceptedNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use AttachesCalendarIcs;
    use BroadcastsWithDatabasePayload;
    use Queueable;
    use RespectsNotificationPreferences;
    use SendsWebPushFromDatabasePayload;

    public function __construct(
        public ActivityProposal $proposal,
        public bool $autoEnrolled = true,
    ) {}

    protected function notificationPreferenceKey(): NotificationPreferenceKey
    {
        return NotificationPreferenceKey::Proposals;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->proposal->loadMissing(['activity.slot', 'event', 'tag.translations']);
        $activity = $this->proposal->activity;
        $eventName = $this->proposal->event->name ?? __('ui.proposals.event');
        $subjectName = $this->proposal->displaySubjectName();

        $message = (new MailMessage)
            ->subject(__('ui.notifications.proposal_accepted_subject', ['activity' => $subjectName]));

        if ($this->isPlayerOverlapSkipped()) {
            $message
                ->line(__('ui.notifications.player_proposal_accepted_overlap_line_1'))
                ->line(__('ui.notifications.player_proposal_accepted_overlap_line_2'));
        } else {
            $message->line($this->proposal->isPlayerKind()
                ? __('ui.notifications.player_proposal_accepted_line_1')
                : __('ui.notifications.proposal_accepted_line_1'));
        }

        if ($activity !== null) {
            $message->line(__('ui.notifications.activity_label', ['name' => $activity->name]));
        }

        if ($this->isPlayerOverlapSkipped() && $activity !== null) {
            return $message
                ->line(__('ui.notifications.event_label', ['name' => $eventName]))
                ->action(__('ui.notifications.view_activity'), $this->markedReadActionUrl($notifiable, route('activities.show', $activity)));
        }

        $message
            ->line(__('ui.notifications.event_label', ['name' => $eventName]))
            ->action(__('ui.notifications.view_event'), $this->markedReadActionUrl($notifiable, route('events.show', $this->proposal->event)));

        if ($activity !== null) {
            return $this->attachCalendarIcs($message, app(CalendarLinks::class)->forActivity($activity));
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $event = $this->proposal->event;

        $subjectName = $this->proposal->displaySubjectName();
        $activity = $this->proposal->activity;
        $activityName = $activity?->name ?? $subjectName;

        if ($this->isPlayerOverlapSkipped() && $activity instanceof Activity) {
            return [
                'type' => 'proposal_accepted',
                'proposal_id' => $this->proposal->id,
                'activity_name' => $activityName,
                'event_name' => $event->name ?? null,
                'event_id' => $this->proposal->event_id,
                'url' => route('activities.show', $activity, false),
                'toast_title' => __('ui.notifications.player_proposal_accepted_overlap_list'),
                'toast_description' => __('ui.notifications.player_proposal_accepted_overlap_toast'),
            ];
        }

        return [
            'type' => 'proposal_accepted',
            'proposal_id' => $this->proposal->id,
            'activity_name' => $activityName,
            'event_name' => $event->name ?? null,
            'event_id' => $this->proposal->event_id,
            'url' => route('events.show', ['event' => $event, 'tab' => 'plan'], false),
            'toast_title' => __('ui.notifications.proposal_accepted_toast'),
            'toast_description' => __('ui.notifications.activity_label', ['name' => $activityName]),
        ];
    }

    private function isPlayerOverlapSkipped(): bool
    {
        return ! $this->autoEnrolled && $this->proposal->isPlayerKind();
    }
}
