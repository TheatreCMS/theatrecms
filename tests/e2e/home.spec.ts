import { test, expect } from '@playwright/test';

test.describe('Public routes', () => {
  test('home page renders the site name and layout', async ({ page }) => {
    const response = await page.goto('/');
    expect(response?.status()).toBe(200);

    // The site name comes from config.yaml, so compare the title with the header rather than a
    // fixed string: the home page is titled with the site name, and the header links it home.
    const siteName = (await page.title()).trim();
    expect(siteName).not.toBe('');
    await expect(page.locator('header a[href="/"]').first()).toHaveText(siteName);

    await expect(page.locator('main')).toBeVisible();
    await expect(page.locator('footer')).toBeVisible();
  });
});
