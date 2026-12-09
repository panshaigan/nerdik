const subscribedDiscussionIds = new Set();

function teardownDiscussionEchoChannels() {
    if (!window.Echo || typeof window.Echo.leave !== 'function') {
        subscribedDiscussionIds.clear();

        return;
    }

    for (const discussionId of subscribedDiscussionIds) {
        window.Echo.leave(`discussion.${discussionId}`);
    }

    subscribedDiscussionIds.clear();
}

function subscribeDiscussionEchoChannels() {
    if (typeof window.Livewire === 'undefined' || !window.Echo) {
        return;
    }

    if (!document.body?.dataset?.userId) {
        teardownDiscussionEchoChannels();

        return;
    }

    const elements = document.querySelectorAll('[data-discussion-id]');
    const activeIds = new Set();

    elements.forEach((element) => {
        const rawId = element.dataset.discussionId;
        if (rawId === undefined || rawId === '' || Number.isNaN(Number(rawId))) {
            return;
        }

        activeIds.add(String(rawId));
    });

    for (const discussionId of subscribedDiscussionIds) {
        if (!activeIds.has(discussionId)) {
            window.Echo.leave(`discussion.${discussionId}`);
            subscribedDiscussionIds.delete(discussionId);
        }
    }

    for (const discussionId of activeIds) {
        if (subscribedDiscussionIds.has(discussionId)) {
            continue;
        }

        subscribedDiscussionIds.add(discussionId);

        window.Echo.private(`discussion.${discussionId}`).listen('.discussion.posts.changed', (payload) => {
            const rawDiscussionId = payload?.discussionId;
            const action = payload?.action;

            if (
                rawDiscussionId === undefined
                || rawDiscussionId === null
                || Number.isNaN(Number(rawDiscussionId))
                || typeof action !== 'string'
                || action === ''
            ) {
                return;
            }

            window.Livewire.dispatch('discussion-posts-changed', {
                discussionId: Number(rawDiscussionId),
                action,
                forceLastPage: false,
            });
        });
    }
}

document.addEventListener('livewire:init', subscribeDiscussionEchoChannels);
document.addEventListener('livewire:initialized', subscribeDiscussionEchoChannels);
document.addEventListener('DOMContentLoaded', subscribeDiscussionEchoChannels);
document.addEventListener('livewire:navigated', () => {
    teardownDiscussionEchoChannels();
    subscribeDiscussionEchoChannels();
});

document.addEventListener('livewire:commit', () => {
    subscribeDiscussionEchoChannels();
});

window.addEventListener('discussion-echo-resubscribe', () => {
    subscribeDiscussionEchoChannels();
});

export { subscribeDiscussionEchoChannels, teardownDiscussionEchoChannels };