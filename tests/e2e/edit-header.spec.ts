import { test, expect } from '@playwright/test';

/**
 * The sticky edit header (admin/partials/_edit_header.html.twig) tracks unsaved changes. A
 * save whose response replaces a field (here the term slug, normalised by the server and
 * swapped back out-of-band) must count the new value as saved. Runs as the admin saved by
 * auth.setup.ts. Each run creates its own uniquely named term and deletes it.
 */
test.describe('Edit header', () => {
  test('a field the server normalises on save is not left "Unsaved changes"', async ({ page }, testInfo) => {
    const termName = `E2E header term ${testInfo.project.name} ${Date.now()}`;
    const basePath = '/admin/taxonomies/post_category';
    let termId = '';

    try {
      await page.goto(basePath);
      await page.locator('#term-name').fill(termName);
      await page.getByRole('button', { name: 'Add category' }).click();
      const termLink = page.locator('#termListContainer a', { hasText: termName }).first();
      await expect(termLink).toBeVisible();
      termId = ((await termLink.getAttribute('href')) ?? '').split('/').pop() ?? '';

      await page.goto(`${basePath}/edit/${termId}`);
      const status = page.locator('[data-edit-status]');
      await page.locator('#term-slug').fill(`My Header Term ${Date.now()}`);
      await expect(status).toHaveText('Unsaved changes');

      const saved = page.waitForResponse((response) => response.request().method() === 'POST');
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      expect((await saved).ok()).toBe(true);

      await expect(page.locator('#term-slug')).toHaveValue(/^my-header-term-\d+$/);
      await expect(status).toHaveText('Saved');
      await expect(status).not.toHaveText('Unsaved changes');
    } finally {
      if (termId !== '') {
        await page.evaluate(
          (url) => fetch(url, { method: 'DELETE', headers: { 'HX-Request': 'true' } }),
          `${basePath}/${termId}`,
        );
      }
    }
  });
});
