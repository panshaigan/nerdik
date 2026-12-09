import { expect, test } from '@playwright/test';
import { login, logout, submitDiscussionPost, uniqueLabel, waitForLivewireIdle } from './support/app';
import { loadFixtures } from './support/fixtures';

test('organizer and host exchange posts in proposal private discussion', async ({ page }) => {
    const fixtures = loadFixtures();
    const proposal = fixtures.discussion_proposal;
    const organizerPost = uniqueLabel('E2E proposal discussion organizer');
    const hostReply = uniqueLabel('E2E proposal discussion host');

    await login(page, fixtures.organizer.email, fixtures.organizer.password);
    await page.goto(`${fixtures.event.path}?tab=proposals`);
    await waitForLivewireIdle(page);

    const proposalRow = page
        .locator('[data-ui="event-show-pending-proposals"] li')
        .filter({ hasText: proposal.activity_name });
    await expect(proposalRow).toBeVisible({ timeout: 30_000 });
    await proposalRow.locator('[data-ui="event-show-proposal-discussion"]').click();
    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="proposal-discussion-sheet"]')).toHaveAttribute(
        'data-proposal-discussion-sheet-open',
        '1',
    );
    await expect(page.locator(`[data-proposal-discussion-open="${proposal.proposal_id}"]`)).toBeVisible({
        timeout: 20_000,
    });
    await expect(page.locator('[data-ui="discussion-panel"]')).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('[data-ui="discussion-composer"]')).toBeVisible({ timeout: 20_000 });

    await submitDiscussionPost(page, `<p>${organizerPost}</p>`);
    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="discussion-post-body"]').filter({ hasText: organizerPost })).toBeVisible({
        timeout: 20_000,
    });

    await logout(page);
    await login(page, fixtures.player.email, fixtures.player.password);
    await page.goto('/activity-proposals');
    await waitForLivewireIdle(page);

    const myProposalRow = page.locator('[data-ui="my-proposals-index"] tr').filter({ hasText: proposal.activity_name });
    await expect(myProposalRow).toBeVisible({ timeout: 20_000 });
    await myProposalRow.locator('[data-ui="my-proposal-open-discussion"]').click();
    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="proposal-discussion-sheet"]')).toHaveAttribute(
        'data-proposal-discussion-sheet-open',
        '1',
    );
    await expect(page.locator('[data-ui="discussion-post-body"]').filter({ hasText: organizerPost })).toBeVisible({
        timeout: 20_000,
    });

    await submitDiscussionPost(page, `<p>${hostReply}</p>`);
    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="discussion-post-body"]').filter({ hasText: organizerPost })).toBeVisible({
        timeout: 20_000,
    });
    await expect(page.locator('[data-ui="discussion-post-body"]').filter({ hasText: hostReply })).toBeVisible({
        timeout: 20_000,
    });
});