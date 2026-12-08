<?php

declare(strict_types=1);

namespace App\Enums;

use App\Mail\BackupFailedMail;
use App\Notifications\ActivityCancelledNotification;
use App\Notifications\ActivityParticipantJoinedNotification;
use App\Notifications\ActivityParticipantLeftNotification;
use App\Notifications\ActivityPlacesLowNotification;
use App\Notifications\ActivityRemovedByHostNotification;
use App\Notifications\ActivityReopenedNotification;
use App\Notifications\AdminCustomEmailNotification;
use App\Notifications\DiscussionNotification;
use App\Notifications\EventCancelledNotification;
use App\Notifications\EventPlacesLowNotification;
use App\Notifications\EventReopenedNotification;
use App\Notifications\FeedbackRepliedNotification;
use App\Notifications\ProposalAcceptedNotification;
use App\Notifications\ProposalRejectedNotification;
use App\Notifications\ProposalSubmittedNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\Scheduled\DiscussionDigestNotification;
use App\Notifications\Scheduled\ScheduledPeriodicDigestNotification;
use App\Notifications\UserRequestReceivedNotification;
use App\Notifications\UserRequestResolvedNotification;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\VerifyPendingEmailNotification;
use App\Notifications\WaitlistPromotedNotification;
use Illuminate\Support\Str;

enum SentEmailKind: string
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
    case ScheduledDigest = 'scheduled_digest';
    case Discussions = 'discussions';
    case UserRequests = 'user_requests';
    case FeedbackReply = 'feedback_reply';
    case VerifyEmail = 'verify_email';
    case ResetPassword = 'reset_password';
    case VerifyPendingEmail = 'verify_pending_email';
    case BackupFailed = 'backup_failed';
    case AdminCustom = 'admin_custom';
    case Unknown = 'unknown';

    public function label(): string
    {
        return Str::of($this->value)->replace('_', ' ')->headline()->toString();
    }

    public static function fromPreferenceKey(NotificationPreferenceKey $key): self
    {
        return self::from($key->value);
    }

    public static function fromSourceClass(string $class): self
    {
        return match ($class) {
            WaitlistPromotedNotification::class => self::WaitlistPromoted,
            ActivityCancelledNotification::class => self::ActivityCancelled,
            ActivityReopenedNotification::class => self::ActivityReopened,
            EventCancelledNotification::class => self::EventCancelled,
            EventReopenedNotification::class => self::EventReopened,
            ProposalSubmittedNotification::class,
            ProposalAcceptedNotification::class,
            ProposalRejectedNotification::class => self::Proposals,
            ActivityRemovedByHostNotification::class => self::ActivityRemovedByHost,
            ActivityParticipantJoinedNotification::class => self::ActivityParticipantJoined,
            ActivityParticipantLeftNotification::class => self::ActivityParticipantLeft,
            ActivityPlacesLowNotification::class => self::ActivityPlacesLow,
            EventPlacesLowNotification::class => self::EventPlacesLow,
            UserRequestReceivedNotification::class,
            UserRequestResolvedNotification::class => self::UserRequests,
            DiscussionDigestNotification::class,
            DiscussionNotification::class => self::Discussions,
            FeedbackRepliedNotification::class => self::FeedbackReply,
            ScheduledPeriodicDigestNotification::class => self::ScheduledDigest,
            VerifyPendingEmailNotification::class => self::VerifyPendingEmail,
            VerifyEmailNotification::class => self::VerifyEmail,
            ResetPasswordNotification::class => self::ResetPassword,
            BackupFailedMail::class => self::BackupFailed,
            AdminCustomEmailNotification::class => self::AdminCustom,
            default => self::Unknown,
        };
    }
}
