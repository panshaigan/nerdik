import { expect, test } from '@playwright/test';
import { login, waitForLivewireIdle } from './support/app';
import { loadFixtures } from './support/fixtures';

const postBody = 'E2E Playwright discussion post';

test('organizer posts on the activity discussion tab', async ({ page }) => {
    const fixtures = loadFixtures();

    await login(page, fixtures.organizer.email, fixtures.organizer.password);
    await page.goto(`${fixtures.activity.path}?tab=discussion`);
    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="discussion-panel"]')).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('[data-ui="discussion-composer"]')).toBeVisible({ timeout: 20_000 });

    await page.evaluate(async (body) => {
        const host = document.querySelector('[data-ui="discussion-panel"]')?.closest('[wire\\:id]');
        const wireId = host?.getAttribute('wire:id');
        if (!wireId || typeof window.Livewire === 'undefined') {
            throw new Error('Discussion panel Livewire host not found');
        }

        await window.Livewire.find(wireId)?.call('submitPost', body);
    }, `<p>${postBody}</p>`);

    await waitForLivewireIdle(page);

    await expect(page.locator('[data-ui="discussion-post-body"]').filter({ hasText: postBody })).toBeVisible({
        timeout: 20_000,
    });
});