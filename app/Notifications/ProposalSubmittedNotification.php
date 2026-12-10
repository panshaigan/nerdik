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

class ProposalSubmittedNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use BroadcastsWithDatabasePayload;
    use Queueable;
    use RespectsNotificationPreferences;
    use SendsWebPushFromDatabasePayload;

    /**
     * Discriminator echoed in broadcasts for JS listeners ({@see lw_event_refresh} is not overwritten by Laravel merges).
     */
    public const string LIVEWIRE_REFRESH_PROPOSAL_SUBMITTED_FOR_EVENT = 'proposal_submitted_for_event';

    public function __construct(
        public ActivityProposal $proposal
    ) {}

    protected function notificationPreferenceKey(): NotificationPreferenceKey
    {
        return NotificationPreferenceKey::Proposals;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $event = $this->proposal->event;
        $proposer = $this->proposal->creator;
        $subjectName = $this->proposal->displaySubjectName();

        $mail = (new MailMessage)
            ->subject(__('ui.notifications.proposal_submitted_subject', ['event' => $event->name]))
            ->line($this->proposal->isPlayerKind()
                ? __('ui.notifications.player_proposal_submitted_line_1')
                : __('ui.notifications.proposal_submitted_line_1'));

        if ($this->proposal->isPlayerKind()) {
            $mail->line(__('ui.notifications.game_label', ['name' => $subjectName]));
        } else {
            $mail->line(__('ui.notifications.activity_label', ['name' => $subjectName]));
        }

        return $mail
            ->line(__('ui.notifications.proposal_submitted_line_2', ['name' => $proposer?->displayName() ?? __('ui.common.unknown_user')]))
            ->action(__('ui.notifications.review_proposal'), $this->markedReadActionUrl($notifiable, route('events.show', [
                'event' => $event,
                'tab' => $this->proposal->organizerReviewTab(),
            ])));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $event = $this->proposal->event;

        $subjectName = $this->proposal->displaySubjectName();

        return [
            'type' => 'proposal_submitted',
            'proposal_id' => $this->proposal->id,
            'lw_event_refresh' => self::LIVEWIRE_REFRESH_PROPOSAL_SUBMITTED_FOR_EVENT,
            'event_id' => $this->proposal->event_id ?? $event?->getKey(),
            'activity_name' => $subjectName,
            'event_name' => $event->name ?? null,
            'url' => route('events.show', ['event' => $event, 'tab' => $this->proposal->organizerReviewTab()], false),
            'toast_title' => $this->proposal->isPlayerKind()
                ? __('ui.notifications.player_proposal_submitted_list')
                : __('ui.notifications.proposal_submitted_list'),
            'toast_description' => $this->proposal->isPlayerKind()
                ? __('ui.notifications.game_label', ['name' => $subjectName])
                : __('ui.notifications.activity_label', ['name' => $subjectName]),
        ];
    }
}
