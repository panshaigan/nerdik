<?php

namespace App\Notifications;

use App\Enums\NotificationPreferenceKey;
use App\Models\ActivityProposal;
use App\Notifications\Concerns\BroadcastsWithDatabasePayload;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPushFromDatabasePayload;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProposalRejectedNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use BroadcastsWithDatabasePayload;
    use Queueable;
    use RespectsNotificationPreferences;
    use SendsWebPushFromDatabasePayload;

    public function __construct(
        public ActivityProposal $proposal
    ) {}

    protected function notificationPreferenceKey(): NotificationPreferenceKey
    {
        return NotificationPreferenceKey::Proposals;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $activity = $this->proposal->activity;
        $eventName = $this->proposal->event->name ?? __('ui.proposals.event');

        return (new MailMessage)
            ->subject(__('ui.notifications.proposal_rejected_subject', ['activity' => $activity->name]))
            ->line(__('ui.notifications.proposal_rejected_line_1'))
            ->line(__('ui.notifications.activity_label', ['name' => $activity->name]))
            ->line(__('ui.notifications.event_label', ['name' => $eventName]))
            ->line(__('ui.notifications.proposal_rejected_line_2'))
            ->action(__('ui.notifications.view_activity'), route('activities.show', $activity));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'proposal_rejected',
            'proposal_id' => $this->proposal->id,
            'activity_name' => $this->proposal->activity->name,
            'event_name' => $this->proposal->event->name ?? null,
            'url' => route('activities.show', $this->proposal->activity, false),
            'toast_title' => __('Proposal rejected'),
            'toast_description' => __('ui.notifications.activity_label', ['name' => $this->proposal->activity->name]),
        ];
    }
}
