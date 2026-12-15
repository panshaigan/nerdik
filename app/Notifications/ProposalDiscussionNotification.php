<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\DiscussionNotificationReason;
use App\Enums\NotificationPreferenceKey;
use App\Models\ActivityProposal;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Notifications\Concerns\BroadcastsWithDatabasePayload;
use App\Notifications\Concerns\SendsWebPushFromDatabasePayload;
use App\Support\Discussions\DiscussionSubjectUrl;
use App\Support\RichText;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Instant in-app (and optional push) alerts for private host proposal conversations.
 * Not queued; not gated on the discussions digest preference for in-app delivery.
 */
class ProposalDiscussionNotification extends Notification
{
    use BroadcastsWithDatabasePayload;
    use SendsWebPushFromDatabasePayload;

    public function __construct(
        public DiscussionPost $post,
        public User $actor,
        public DiscussionNotificationReason $reason,
    ) {}

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return (new BroadcastMessage($this->broadcastPayload($notifiable)))
            ->onConnection('sync');
    }

    public function broadcastType(): string
    {
        return 'proposal_discussion';
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['database', 'broadcast'];
        }

        $channels = ['database', 'broadcast'];

        if (
            $notifiable->wantsNotificationChannel(NotificationPreferenceKey::Discussions, 'push')
            || $notifiable->wantsNotificationChannel(NotificationPreferenceKey::Proposals, 'push')
        ) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->post->loadMissing(['discussion.discussable', 'user']);
        $subjectLabel = $this->discussionSubjectLabel();
        $subject = $this->post->discussion->discussable;

        return [
            'type' => 'proposal_discussion',
            'reason' => $this->reason->value,
            'proposal_id' => $subject instanceof ActivityProposal
                ? (int) $subject->getKey()
                : null,
            'post_id' => $this->post->id,
            'discussion_id' => $this->post->discussion_id,
            'actor_id' => $this->actor->id,
            'actor_display' => $this->actor->displayName(),
            'subject_label' => $subjectLabel,
            'excerpt' => RichText::excerpt($this->post->body, 200, 'discussion'),
            'url' => $this->postUrl(),
            'toast_title' => $this->toastTitle(),
            'toast_description' => $subjectLabel,
        ];
    }

    private function postUrl(): string
    {
        return DiscussionSubjectUrl::forPost($this->post);
    }

    private function discussionSubjectLabel(): string
    {
        $subject = $this->post->discussion->discussable;

        return $subject !== null && method_exists($subject, 'displaySubjectName')
            ? $subject->displaySubjectName()
            : (string) __('ui.discussions.unknown_subject');
    }

    private function toastTitle(): string
    {
        return match ($this->reason) {
            DiscussionNotificationReason::Mention => __('ui.discussions.toast_mention', [
                'actor' => $this->actor->displayName(),
            ]),
            DiscussionNotificationReason::Reply,
            DiscussionNotificationReason::NewPost => __('ui.proposals.discussion_message_toast', [
                'actor' => $this->actor->displayName(),
            ]),
        };
    }
}
