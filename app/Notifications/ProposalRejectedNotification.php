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
        $eventName = $this->proposal->event->name ?? __('ui.proposals.event');
        $subjectName = $this->proposal->displaySubjectName();

        $mail = (new MailMessage)
            ->subject(__('ui.notifications.proposal_rejected_subject', ['activity' => $subjectName]))
            ->line(__('ui.notifications.proposal_rejected_line_1'));

        if ($this->proposal->isPlayerKind()) {
            $mail->line(__('ui.notifications.game_label', ['name' => $subjectName]));
        } else {
            $mail->line(__('ui.notifications.activity_label', ['name' => $subjectName]));
        }

        $mail
            ->line(__('ui.notifications.event_label', ['name' => $eventName]));

        if ($this->proposal->isHostKind() && $this->proposal->activity !== null) {
            return $mail
                ->line(__('ui.notifications.proposal_rejected_line_2'))
                ->action(__('ui.notifications.view_activity'), $this->markedReadActionUrl($notifiable, route('activities.show', $this->proposal->activity)));
        }

        return $mail->action(__('ui.notifications.view_event'), $this->markedReadActionUrl($notifiable, route('events.show', $this->proposal->event)));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $subjectName = $this->proposal->displaySubjectName();

        return [
            'type' => 'proposal_rejected',
            'proposal_id' => $this->proposal->id,
            'activity_name' => $subjectName,
            'event_name' => $this->proposal->event->name ?? null,
            'url' => $this->proposal->isPlayerKind()
                ? route('events.show', $this->proposal->event, false)
                : route('activities.show', $this->proposal->activity, false),
            'toast_title' => __('ui.notifications.proposal_rejected_toast'),
            'toast_description' => $this->proposal->isPlayerKind()
                ? __('ui.notifications.game_label', ['name' => $subjectName])
                : __('ui.notifications.activity_label', ['name' => $subjectName]),
        ];
    }
}
