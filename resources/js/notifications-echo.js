let subscribedToUserNotifications = false;

const proposalSubmittedBroadcastType =
    'App\\Notifications\\ProposalSubmittedNotification';

const livewireProposalRefreshKey = 'proposal_submitted_for_event';

function isProposalDiscussionPayload(payload) {
    const type = payload?.type;

    return type === 'proposal_discussion'
        || (typeof type === 'string' && type.includes('ProposalDiscussionNotification'));
}

function notificationRecordId(notification, payload) {
    const candidates = [notification?.id, payload?.id, payload?.notification_id];

    for (const value of candidates) {
        if (typeof value === 'string' && value.trim() !== '') {
            return value.trim();
        }
    }

    return null;
}

function notificationOpenHref(notificationId) {
    if (typeof notificationId !== 'string' || notificationId === '') {
        return null;
    }

    return `/notifications/${encodeURIComponent(notificationId)}/open`;
}

function notificationToastHref(payload) {
    const rawUrl = payload?.url;

    if (typeof rawUrl !== 'string' || rawUrl.trim() === '') {
        return null;
    }

    let path = rawUrl.trim();

    if (path.includes('://')) {
        try {
            const parsed = new URL(path);
            path = `${parsed.pathname}${parsed.search}${parsed.hash}`;
        } catch {
            return null;
        }
    }

    if (!path.startsWith('/')) {
        path = `/${path}`;
    }

    return path;
}

function parseEchoNotificationPayload(notification) {
    let payload = notification;

    if (typeof payload === 'string') {
        try {
            payload = JSON.parse(payload);
        } catch {
            return null;
        }
    }

    if (payload && typeof payload === 'object') {
        if (typeof payload.data === 'string') {
            try {
                payload = JSON.parse(payload.data);
            } catch {
                return payload;
            }
        } else if (payload.data && typeof payload.data === 'object') {
            payload = payload.data;
        }
    }

    return payload && typeof payload === 'object' ? payload : null;
}

export function subscribeToUserNotifications() {
    if (subscribedToUserNotifications || typeof window.Livewire === 'undefined' || !window.Echo) {
        return;
    }

    const userId = document.body?.dataset?.userId;
    if (!userId) {
        return;
    }

    subscribedToUserNotifications = true;

    window.Echo.private(`App.Models.User.${userId}`)
        .listen('.NotificationsCleared', () => {
            window.Livewire.dispatch('database-notifications-updated', {
                resetPagination: false,
            });
        })
        .notification((notification) => {
            const payload = parseEchoNotificationPayload(notification);

            const openProposalId = document.querySelector('[data-proposal-discussion-open]')?.getAttribute('data-proposal-discussion-open');
            if (
                isProposalDiscussionPayload(payload)
                && openProposalId
                && String(payload.proposal_id ?? '') === String(openProposalId)
            ) {
                return;
            }

            window.Livewire.dispatch('database-notifications-updated');

            if (
                payload?.type === 'user_request_received'
                || payload?.type === 'user_request_resolved'
            ) {
                window.Livewire.dispatch('user-requests-updated');
            }
            if (typeof window.toast === 'function') {
                const fallbackTitleByType = {
                    proposal_submitted: 'Proposal submitted',
                    proposal_accepted: 'Proposal accepted',
                    proposal_rejected: 'Proposal rejected',
                    waitlist_promoted: 'You got a place!',
                    activity_cancelled: 'Activity cancelled',
                    event_cancelled: 'Event cancelled',
                    activity_reopened: 'Activity reopened',
                    event_reopened: 'Event reopened',
                    scheduled_periodic_digest: 'Scheduled reminders',
                    user_request_received: 'New request',
                    user_request_resolved: 'Request updated',
                };

                const toastTitle = payload?.toast_title
                    || (typeof payload?.type === 'string' ? fallbackTitleByType[payload.type] : null)
                    || 'New notification';
                const toastDescription = payload?.toast_description
                    || payload?.activity_name
                    || payload?.event_name
                    || '';
                const notificationId = notificationRecordId(notification, payload);
                const toastHref = notificationOpenHref(notificationId) ?? notificationToastHref(payload);

                window.toast({
                    toast: {
                        type: 'info',
                        title: toastTitle,
                        description: toastDescription,
                        icon: '',
                        css: 'alert-info',
                        timeout: 4000,
                        noProgress: false,
                        href: toastHref,
                        notificationId: notificationId ?? '',
                    },
                });
            }

            const eventRaw = payload?.event_id;
            if (eventRaw === undefined || eventRaw === null || Number.isNaN(Number(eventRaw))) {
                return;
            }

            const shouldRefreshProposalUi =
                payload.lw_event_refresh === livewireProposalRefreshKey
                || payload.type === proposalSubmittedBroadcastType;

            if (!shouldRefreshProposalUi) {
                return;
            }

            window.Livewire.dispatch('event-proposal-submitted-broadcast', {
                eventId: Number(eventRaw),
            });
        });
}

// Livewire’s inline script can run before deferred Vite bundles, so `livewire:init` may
// fire before this module executes (same pattern as resources/js/maps-init.js).
document.addEventListener('livewire:init', subscribeToUserNotifications);
document.addEventListener('livewire:initialized', subscribeToUserNotifications);
document.addEventListener('DOMContentLoaded', subscribeToUserNotifications);
