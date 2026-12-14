import { test, expect } from '@playwright/test';
test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});
for (const width of [320, 390, 768, 1023, 1440]) {
  test(`цены и документы ${width}px: неразрывные суммы, целые слова и место под иконку`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    for (const route of ['index', 'registration', 'faq', 'awards']) {
      await page.goto('/' + route + '.html');
      await page.evaluate(() => document.fonts.ready);
      for (const price of await page.locator('.table--fee b, .table--fee s, .registration-total').all()) {
        expect(await price.textContent()).toMatch(/^\d{2}\u00a0000\u00a0(?:₽|рублей)$/);
        expect(await price.evaluate(el => { const r = document.createRange(); r.selectNodeContents(el); return r.getClientRects().length; })).toBe(1);
      }
      for (const badge of await page.locator('.table--fee .status').all()) {
        await expect(badge).toHaveCSS('overflow-wrap', 'normal');
        await expect(badge).toHaveCSS('hyphens', 'none');
        expect(await badge.evaluate(el => {
          const node = el.firstChild;
          return [...node.textContent.matchAll(/\S+/g)].every(match => {
            const range = document.createRange();
            range.setStart(node, match.index); range.setEnd(node, match.index + match[0].length);
            return range.getClientRects().length === 1;
          });
        })).toBeTruthy();
      }
      if (width <= 1023) {
        for (const doc of await page.locator('.doc').all()) {
          const icon = await doc.locator('.doc__ico').boundingBox();
          const body = await doc.locator('.doc__body').boundingBox();
          expect(body.x).toBeGreaterThanOrEqual(icon.x + icon.width);
        }
      }
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
    }
  });
}
