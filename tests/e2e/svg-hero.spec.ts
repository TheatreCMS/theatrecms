import { test, expect, type Page } from '@playwright/test';

/**
 * THE-111: an SVG uploaded through the image picker is sanitized, shows as its own admin
 * thumbnail (SVGs get no image sizes, so the original is used), and renders as a page's hero
 * banner. Runs as the admin saved by auth.setup.ts. Each run creates its own page and SVG and
 * deletes both.
 */
const SVG = Buffer.from(
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40" onload="alert(1)">'
    + '<script>alert(2)</script>'
    + '<rect width="120" height="40" fill="#7c3aed"/></svg>',
);

test.describe('SVG hero image', () => {
  test('an uploaded SVG is sanitized and renders in the admin and as a page hero', async ({ page }, testInfo) => {
    const run = `${testInfo.project.name}-${Date.now()}`;
    const title = `E2E SVG hero ${run}`;
    const filename = `e2e-svg-hero-${run}.svg`;
    let mediaId = '';
    let pageEditUrl = '';

    try {
      await page.goto('/admin/pages/create');
      await page.locator('#title').fill(title);
      await page.locator('#status').selectOption('published');
      await page.getByRole('button', { name: 'Create Page' }).click();
      await expect(page).toHaveURL(/\/admin\/pages\/edit\/\d+$/);
      pageEditUrl = new URL(page.url()).pathname;

      // Upload the SVG from the hero field's picker; the response swaps the preview and id in.
      await page.locator('#hero-image-field').getByRole('button', { name: /Choose Image/ }).click();
      await page.locator('#image-picker-upload').setInputFiles({
        name: filename,
        mimeType: 'image/svg+xml',
        buffer: SVG,
      });
      await page.locator('#image-picker-modal').getByRole('button', { name: 'Upload', exact: true }).click();
      const preview = page.locator('#hero-image-preview img');
      await expect(preview).toHaveAttribute('src', /\.svg$/);
      mediaId = await page.locator('#heroImageId').inputValue();
      const svgUrl = (await preview.getAttribute('src')) ?? '';
      await page.locator('#image-picker-modal').evaluate((dialog: HTMLDialogElement) => dialog.close());

      // The stored file is sanitized, and is served as an image.
      const served = await page.evaluate(async (url) => {
        const response = await fetch(url);
        return { ok: response.ok, type: response.headers.get('content-type') ?? '', body: await response.text() };
      }, svgUrl);
      expect(served.ok).toBe(true);
      expect(served.type).toContain('image/svg+xml');
      const markup = served.body;
      expect(markup).toContain('<rect');
      expect(markup.toLowerCase()).not.toContain('script');
      expect(markup.toLowerCase()).not.toContain('onload');

      // The success alert removes itself after five seconds, so wait on the save response.
      const saved = page.waitForResponse((response) => response.request().method() === 'POST');
      await page.getByRole('button', { name: 'Save', exact: true }).click();
      expect((await saved).ok()).toBe(true);
      await expect(page.locator('#flash-messages [data-alert-type="success"]')).toBeAttached();

      // Admin: the library thumbnail is the original SVG, and it loads.
      await page.goto(`/admin/media?q=${encodeURIComponent(filename.replace(/\.svg$/, ''))}`);
      const thumbnail = page.locator(`img[src="${svgUrl}"]`).first();
      await expect(thumbnail).toBeVisible();
      expect(await naturalWidth(page, thumbnail)).toBeGreaterThan(0);

      // Frontend: the page's hero banner uses the SVG as its background, and the image loads.
      await page.goto(pageEditUrl);
      const slug = await page.locator('#slug').inputValue();
      await page.goto(`/${slug}`);
      const hero = page.locator('section.page-hero');
      await expect(hero).toBeVisible();
      // The template CSS-escapes the URL, so check what the browser resolved it to.
      const background = await hero.evaluate((element) => getComputedStyle(element).backgroundImage);
      expect(background).toContain(new URL(svgUrl, page.url()).href);
      const loaded = await page.evaluate(async (url) => {
        const image = new Image();
        image.src = url;
        await image.decode();
        return image.naturalWidth;
      }, svgUrl);
      expect(loaded).toBeGreaterThan(0);
    } finally {
      // The page first, so the media isn't in use when it's deleted.
      // Requests go through the browser: Playwright's own request context can't reach a DDEV site.
      const urls = [
        pageEditUrl !== '' ? `/admin/pages/${pageEditUrl.split('/').pop()}` : '',
        mediaId !== '' ? `/admin/media/${mediaId}` : '',
      ].filter((url) => url !== '');
      for (const url of urls) {
        await page.evaluate(
          (target) => fetch(target, { method: 'DELETE', headers: { 'HX-Request': 'true' } }),
          url,
        );
      }
    }
  });
});

async function naturalWidth(page: Page, image: ReturnType<Page['locator']>): Promise<number> {
  await expect.poll(() => image.evaluate((img: HTMLImageElement) => img.complete)).toBe(true);

  return image.evaluate((img: HTMLImageElement) => img.naturalWidth);
}
