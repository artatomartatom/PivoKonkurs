import { test, expect } from '@playwright/test';

test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});

for (const [width, height] of [[320,568], [390,844], [725,723], [710,272], [844,390], [1440,900], [2560,1440]]) {
  test(`счётчик ${width}×${height}: без внутреннего скролла, все элементы доступны`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/');
    await page.evaluate(() => document.fonts.ready);
    const popup = page.locator('[data-deadline-popup]');
    await popup.evaluate(el => { el.classList.add('is-open'); el.setAttribute('aria-hidden', 'false'); });
    const box = page.locator('.dpop__box');
    const metrics = await box.evaluate(el => ({
      scroll: el.scrollHeight, client: el.clientHeight,
      overflow: getComputedStyle(el).overflowY,
      top: el.getBoundingClientRect().top, bottom: el.getBoundingClientRect().bottom,
    }));
    expect(metrics.overflow).not.toMatch(/auto|scroll/);
    expect(metrics.scroll).toBeLessThanOrEqual(metrics.client + 1);
    expect(metrics.top).toBeGreaterThanOrEqual(0);
    expect(metrics.bottom).toBeLessThanOrEqual(height);
    expect(await popup.evaluate(el => el.scrollHeight <= el.clientHeight + 1)).toBeTruthy();
    await expect(popup.locator('.dpop__title')).toBeInViewport();
    await expect(popup.locator('[data-pop-days]')).toBeInViewport();
    await expect(popup.locator('.dpop__date')).toBeInViewport();
    await expect(popup.locator('button[data-pop-close]')).toBeInViewport();
    await expect(popup.locator('[data-pop-cta]')).toBeInViewport();
    await popup.locator('button[data-pop-close]').click();
    await expect(popup).toHaveAttribute('aria-hidden', 'true');
    await popup.evaluate(el => { el.classList.add('is-open'); el.setAttribute('aria-hidden', 'false'); });
    await popup.locator('[data-pop-cta]').click();
    await expect(page).toHaveURL(/registration\.html#registration-form$/);
  });
}

test('шапка: медаль из слайдера подключена и загружается на главной и внутренних страницах', async ({ page }) => {
  for (const name of ['index', 'jury', 'registration', 'policy']) {
    await page.goto('/' + name + '.html');
    const image = page.locator('#siteHeader .logo__mark');
    await expect(image).toHaveAttribute('src', 'assets/img/medal-slide.png');
    expect(await image.evaluate(el => el.complete && el.naturalWidth === 350)).toBeTruthy();
  }
});
