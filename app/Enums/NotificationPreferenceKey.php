<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\User;
use App\Models\UserProfile;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Notification preference keys stored in {@see UserProfile::$notification_preferences}.
 */
enum NotificationPreferenceKey: string
{
    case Proposals = 'proposals';
    case WaitlistPromoted = 'waitlist_promoted';
    case ActivityParticipantJoined = 'activity_participant_joined';
    case ActivityParticipantLeft = 'activity_participant_left';
    case ActivityRemovedByHost = 'activity_removed_by_host';
    case ActivityPlacesLow = 'activity_places_low';
    case ActivityCancelled = 'activity_cancelled';
    case ActivityReopened = 'activity_reopened';
    case EventCancelled = 'event_cancelled';
    case EventReopened = 'event_reopened';
    case EventPlacesLow = 'event_places_low';
    case ScheduledOrganizerUnansweredProposals = 'scheduled_organizer_unanswered_proposals';
    case ScheduledInterestedEnrollmentWindow = 'scheduled_interested_enrollment_window';
    case ScheduledDashboardFeed = 'scheduled_dashboard_feed';
    case ScheduledParticipantCancellationDeadline = 'scheduled_participant_cancellation_deadline';
    case ScheduledOrganizerLowParticipation = 'scheduled_organizer_low_participation';
    case ScheduledHostLowParticipation = 'scheduled_host_low_participation';
    case ScheduledHostMarkAbsences = 'scheduled_host_mark_absences';
    case ScheduledSeriesNextEdition = 'scheduled_series_next_edition';
    case UserRequests = 'user_requests';
    case Discussions = 'discussions';

    /**
     * @return array<string, array{in_app: bool, email: bool, push: bool, every_join?: bool}>
     */
    public static function defaultMatrix(): array
    {
        $matrix = [];
        foreach (self::cases() as $case) {
            $matrix[$case->value] = [
                'in_app' => true,
                'email' => true,
                'push' => false,
            ];
        }

        $matrix[self::ActivityParticipantJoined->value] = [
            'in_app' => true,
            'email' => false,
            'push' => false,
            'every_join' => false,
        ];

        return $matrix;
    }

    public function wantsEveryJoinNotification(User $user): bool
    {
        if ($this !== self::ActivityParticipantJoined) {
            return true;
        }

        $prefs = $user->resolvedNotificationPreferences()[self::ActivityParticipantJoined->value];

        return (bool) ($prefs['every_join'] ?? false);
    }

    public static function tryFromScheduledCategory(string $category): ?self
    {
        return match ($category) {
            'organizer_unanswered_proposals' => self::ScheduledOrganizerUnansweredProposals,
            'interested_enrollment_window' => self::ScheduledInterestedEnrollmentWindow,
            'dashboard_feed' => self::ScheduledDashboardFeed,
            'participant_cancellation_deadline' => self::ScheduledParticipantCancellationDeadline,
            'organizer_low_participation' => self::ScheduledOrganizerLowParticipation,
            'host_low_participation' => self::ScheduledHostLowParticipation,
            'host_upcoming_mark_absences' => self::ScheduledHostMarkAbsences,
            'host_mark_absences' => self::ScheduledHostMarkAbsences,
            'host_propose_next_edition' => self::ScheduledSeriesNextEdition,
            'participant_follow_next_edition' => self::ScheduledSeriesNextEdition,
            default => null,
        };
    }

    /**
     * Grouped preference keys as shown on the profile screen.
     *
     * @return list<array{group_key: string, keys: list<self>}>
     */
    public static function uiSections(): array
    {
        return [
            [
                'group_key' => 'activity_group',
                'keys' => [
                    self::Proposals,
                    self::WaitlistPromoted,
                    self::ActivityParticipantJoined,
                    self::ActivityParticipantLeft,
                    self::ActivityRemovedByHost,
                    self::ActivityPlacesLow,
                ],
            ],
            [
                'group_key' => 'event_group',
                'keys' => [
                    self::ActivityCancelled,
                    self::ActivityReopened,
                    self::EventCancelled,
                    self::EventReopened,
                    self::EventPlacesLow,
                ],
            ],
            [
                'group_key' => 'requests_group',
                'keys' => [
                    self::UserRequests,
                ],
            ],
            [
                'group_key' => 'discussions_group',
                'keys' => [
                    self::Discussions,
                ],
            ],
            [
                'group_key' => 'scheduled_group',
                'keys' => [
                    self::ScheduledOrganizerUnansweredProposals,
                    self::ScheduledInterestedEnrollmentWindow,
                    self::ScheduledDashboardFeed,
                    self::ScheduledParticipantCancellationDeadline,
                    self::ScheduledOrganizerLowParticipation,
                    self::ScheduledHostLowParticipation,
                    self::ScheduledHostMarkAbsences,
                    self::ScheduledSeriesNextEdition,
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function channelsFor(User $user): array
    {
        $channels = [];
        if ($user->wantsNotificationChannel($this, 'in_app')) {
            $channels[] = 'database';
            $channels[] = 'broadcast';
        }
        if ($user->wantsNotificationChannel($this, 'email')) {
            $channels[] = 'mail';
        }
        if ($user->wantsNotificationChannel($this, 'push')) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }
}
