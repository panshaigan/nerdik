<?php

declare(strict_types=1);

namespace App\Notifications\Scheduled;

use App\Contracts\ProvidesSentEmailContext;
use App\Enums\NotificationPreferenceKey;
use App\Enums\SentEmailKind;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DiscussionDigestNotification extends Notification implements ProvidesSentEmailContext, ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * @param  list<array{
     *     post_id: int,
     *     discussion_id: int,
     *     subject_label: string,
     *     actor_display: string,
     *     excerpt: string,
     *     url: string,
     *     emphasis: 'mention'|'reply'|'none',
     *     posted_at: string,
     * }>  $lines
     */
    public function __construct(
        private readonly array $lines,
        private readonly string $localDateLabel,
    ) {}

    public function sentEmailKind(): SentEmailKind
    {
        return SentEmailKind::Discussions;
    }

    public function sentEmailRelated(): ?Model
    {
        return null;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return ['mail'];
        }

        if (! $notifiable->wantsNotificationChannel(NotificationPreferenceKey::Discussions, 'email')) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->mailSubject())
            ->line(__('ui.discussions.digest_mail_intro'));

        foreach ($this->lines as $line) {
            if ($line['emphasis'] === 'mention') {
                $mail->line('');
                $mail->line('**'.__('ui.discussions.digest_mail_mentioned_you').'**');
                $mail->line(__('ui.discussions.digest_mail_post_line', [
                    'actor' => $line['actor_display'],
                    'subject' => $line['subject_label'],
                ]));
                $mail->line($line['excerpt']);
                $mail->line("[{$line['subject_label']}]({$line['url']})");
            }
        }

        foreach ($this->lines as $line) {
            if ($line['emphasis'] === 'reply') {
                $mail->line('');
                $mail->line(__('ui.discussions.digest_mail_reply_line', [
                    'actor' => $line['actor_display'],
                    'subject' => $line['subject_label'],
                ]));
                $mail->line($line['excerpt']);
                $mail->line("[{$line['subject_label']}]({$line['url']})");
            }
        }

        foreach ($this->groupedGeneralLines() as $group) {
            $mail->line('');
            $mail->line(__('ui.discussions.digest_mail_discussion_heading', [
                'subject' => $group['subject_label'],
                'count' => $group['total'],
            ]));

            foreach ($group['preview'] as $previewLine) {
                $mail->line('- '.__('ui.discussions.digest_mail_excerpt_bullet', [
                    'actor' => $previewLine['actor_display'],
                    'excerpt' => $previewLine['excerpt'],
                ]));
            }

            $remaining = $group['total'] - count($group['preview']);
            if ($remaining > 0) {
                $mail->line(__('ui.discussions.digest_mail_and_more', [
                    'count' => $remaining,
                    'subject' => $group['subject_label'],
                ]));
            }

            $mail->line("[{$group['subject_label']}]({$group['url']})");
        }

        return $mail;
    }

    private function mailSubject(): string
    {
        $mentionLines = array_values(array_filter(
            $this->lines,
            static fn (array $line): bool => $line['emphasis'] === 'mention'
        ));

        if ($mentionLines !== []) {
            $subjects = collect($mentionLines)->pluck('subject_label')->unique()->values();
            if ($subjects->count() === 1 && count($mentionLines) === 1) {
                return __('ui.discussions.mail_mention_subject', [
                    'actor' => $mentionLines[0]['actor_display'],
                    'subject' => $subjects->first(),
                ]);
            }

            return __('ui.discussions.digest_mail_subject_mentions', [
                'count' => count($mentionLines),
            ]);
        }

        return __('ui.discussions.digest_mail_subject_posts', [
            'count' => count($this->lines),
        ]);
    }

    /**
     * @return list<array{subject_label: string, url: string, total: int, preview: list<array{actor_display: string, excerpt: string}>}>
     */
    private function groupedGeneralLines(): array
    {
        $general = array_values(array_filter(
            $this->lines,
            static fn (array $line): bool => $line['emphasis'] === 'none'
        ));

        $groups = [];
        foreach ($general as $line) {
            $discussionId = $line['discussion_id'];
            if (! isset($groups[$discussionId])) {
                $groups[$discussionId] = [
                    'subject_label' => $line['subject_label'],
                    'url' => $line['url'],
                    'posts' => [],
                ];
            }

            $groups[$discussionId]['posts'][] = [
                'actor_display' => $line['actor_display'],
                'excerpt' => $line['excerpt'],
            ];
        }

        $result = [];
        foreach ($groups as $group) {
            $posts = $group['posts'];
            $result[] = [
                'subject_label' => $group['subject_label'],
                'url' => $group['url'],
                'total' => count($posts),
                'preview' => array_slice($posts, -3),
            ];
        }

        return $result;
    }
}
