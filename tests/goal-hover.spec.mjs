import { test, expect } from '@playwright/test';

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('rgp_cookie_ok', '1'));
});

test('цели: каждая карточка плавно поднимается как награды и возвращается обратно', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await page.goto('/about.html');
  const lift = await page.evaluate(() => -.8 * parseFloat(getComputedStyle(document.documentElement).fontSize));
  for (const card of await page.locator('.about-goal').all()) {
    await card.hover();
    await expect.poll(() => card.evaluate(el => new DOMMatrix(getComputedStyle(el).transform).m42)).toBeCloseTo(lift, 1);
    await expect(card).not.toHaveCSS('box-shadow', 'none');
    await expect(card).toHaveCSS('transition-duration', '0.4s, 0.4s');
    await page.mouse.move(0, 0);
    await expect(card).toHaveCSS('transform', 'none');
    await expect(card).toHaveCSS('box-shadow', 'none');
  }
});

test('цели: настройка уменьшенного движения отключает подъём', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/about.html');
  const card = page.locator('.about-goal').first();
  await card.hover();
  await expect(card).toHaveCSS('transform', 'none');
  await expect(card).toHaveCSS('box-shadow', 'none');
  await expect(card).toHaveCSS('transition-duration', '0s');
});

test('цели: на сенсорном экране нет залипающего эффекта наведения', async ({ browser }) => {
  const context = await browser.newContext({ hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 }, reducedMotion: 'no-preference' });
  const page = await context.newPage();
  await page.addInitScript(() => localStorage.setItem('rgp_cookie_ok', '1'));
  await page.goto('/about.html');
  const card = page.locator('.about-goal').first();
  await card.tap();
  await expect(card).toHaveCSS('transform', 'none');
  await expect(card).toHaveCSS('box-shadow', 'none');
  await context.close();
});
