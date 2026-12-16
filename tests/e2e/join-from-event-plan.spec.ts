import { expect, test } from '@playwright/test';
import { login, waitForLivewireIdle } from './support/app';
import { loadFixtures } from './support/fixtures';

test('player joins an activity from the event plan preview', async ({ page }) => {
    const fixtures = loadFixtures();

    await login(page, fixtures.player.email, fixtures.player.password);
    await page.goto(`${fixtures.event.path}?tab=plan`);
    await waitForLivewireIdle(page);

    const slots = page.locator('[data-ui="event-show-slots"]');
    await expect(slots).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('[data-ui="event-show-activity-preview-modal"]')).toBeAttached();

    const card = slots.locator('[data-ui="event-show-slot"]').filter({
        has: page.locator('[data-ui="event-show-slot-title-link"]', { hasText: fixtures.activity.name }),
    });
    await expect(card).toBeAttached({ timeout: 20_000 });

    const preview = card.locator('[data-ui="event-show-slot-open-activity-preview"]');

    if (!await preview.isVisible()) {
        const collapse = card.locator('xpath=ancestor::*[contains(@class,"collapse")][1]');
        await collapse.locator('.collapse-title').click();
    }

    await preview.click();
    await expect(page.locator('[data-ui="event-activity-preview-modal"]')).toBeVisible();

    const actions = page.locator('[data-ui="event-activity-preview-actions"]');
    const joinButton = actions.getByRole('button', { name: 'Join' });
    if (await joinButton.isVisible()) {
        await joinButton.click();
    } else {
        await actions.getByRole('button', { name: 'Leave' }).click();
        await waitForLivewireIdle(page);
        await joinButton.click();
    }
    await waitForLivewireIdle(page);

    await expect(actions.getByRole('button', { name: 'Leave' })).toBeVisible();
});
