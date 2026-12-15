<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\DiscussionNotificationReason;
use App\Enums\NotificationPreferenceKey;
use App\Models\ActivityProposal;
use App\Models\DiscussionPost;
use App\Models\User;
use App\Notifications\Concerns\BroadcastsWithDatabasePayload;
use App\Notifications\Concerns\RespectsNotificationPreferences;
use App\Notifications\Concerns\SendsWebPushFromDatabasePayload;
use App\Services\Notifications\NotificationDispatchThrottle;
use App\Support\Discussions\DiscussionSubjectUrl;
use App\Support\RichText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DiscussionNotification extends Notification implements ShouldQueue, ShouldQueueAfterCommit
{
    use BroadcastsWithDatabasePayload;
    use Queueable;
    use RespectsNotificationPreferences;
    use SendsWebPushFromDatabasePayload;

    public function __construct(
        public DiscussionPost $post,
        public User $actor,
        public DiscussionNotificationReason $reason,
    ) {}

    protected function notificationPreferenceKey(): NotificationPreferenceKey
    {
        return NotificationPreferenceKey::Discussions;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['database', 'broadcast'];
        }

        if (app(NotificationDispatchThrottle::class)->shouldSuppress($this, $notifiable)) {
            return [];
        }

        $channels = $this->notificationPreferenceKey()->channelsFor($notifiable);

        return array_values(array_filter(
            $channels,
            static fn (string $channel): bool => $channel !== 'mail'
        ));
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->post->loadMissing(['discussion.discussable', 'user']);
        $subject = $this->discussionSubjectLabel();
        $excerpt = RichText::excerpt($this->post->body, 240, 'discussion');

        return (new MailMessage)
            ->subject($this->mailSubject($subject))
            ->line($this->mailIntro())
            ->line($excerpt)
            ->action(__('ui.discussions.open_discussion'), $this->markedReadActionUrl($notifiable, url($this->postUrl())));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->post->loadMissing(['discussion.discussable', 'user']);

        return [
            'type' => 'discussion',
            'reason' => $this->reason->value,
            'post_id' => $this->post->id,
            'discussion_id' => $this->post->discussion_id,
            'actor_id' => $this->actor->id,
            'actor_display' => $this->actor->displayName(),
            'subject_label' => $this->discussionSubjectLabel(),
            'excerpt' => RichText::excerpt($this->post->body, 200, 'discussion'),
            'url' => $this->postUrl(),
            'toast_title' => $this->toastTitle(),
            'toast_description' => $this->discussionSubjectLabel(),
        ];
    }

    private function postUrl(): string
    {
        return DiscussionSubjectUrl::forPost($this->post);
    }

    private function discussionSubjectLabel(): string
    {
        $subject = $this->post->discussion->discussable;

        if ($subject instanceof ActivityProposal) {
            return $subject->displaySubjectName();
        }

        return $subject !== null && isset($subject->name)
            ? (string) $subject->name
            : (string) __('ui.discussions.unknown_subject');
    }

    private function mailSubject(string $subjectLabel): string
    {
        return match ($this->reason) {
            DiscussionNotificationReason::Reply => __('ui.discussions.mail_reply_subject', [
                'actor' => $this->actor->displayName(),
                'subject' => $subjectLabel,
            ]),
            DiscussionNotificationReason::Mention => __('ui.discussions.mail_mention_subject', [
                'actor' => $this->actor->displayName(),
                'subject' => $subjectLabel,
            ]),
            DiscussionNotificationReason::NewPost => __('ui.discussions.mail_new_post_subject', [
                'actor' => $this->actor->displayName(),
                'subject' => $subjectLabel,
            ]),
        };
    }

    private function mailIntro(): string
    {
        return match ($this->reason) {
            DiscussionNotificationReason::Reply => __('ui.discussions.mail_reply_intro', [
                'actor' => $this->actor->displayName(),
            ]),
            DiscussionNotificationReason::Mention => __('ui.discussions.mail_mention_intro', [
                'actor' => $this->actor->displayName(),
            ]),
            DiscussionNotificationReason::NewPost => __('ui.discussions.mail_new_post_intro', [
                'actor' => $this->actor->displayName(),
            ]),
        };
    }

    private function toastTitle(): string
    {
        return match ($this->reason) {
            DiscussionNotificationReason::Reply => __('ui.discussions.toast_reply', [
                'actor' => $this->actor->displayName(),
            ]),
            DiscussionNotificationReason::Mention => __('ui.discussions.toast_mention', [
                'actor' => $this->actor->displayName(),
            ]),
            DiscussionNotificationReason::NewPost => __('ui.discussions.toast_new_post', [
                'actor' => $this->actor->displayName(),
            ]),
        };
    }
}
