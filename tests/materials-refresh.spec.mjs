import { test, expect } from '@playwright/test';
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => { localStorage.setItem('rgp_cookie_ok', '1'); sessionStorage.setItem('rgp_deadline_closed_v1', '1'); });
});
test('материалы: номера обычным начертанием, Оргкомитет с большой буквы, новая презентация', async ({ page }) => {
  for (const route of ['index', 'faq', 'awards', 'registration']) {
    await page.goto('/' + route + '.html');
    await expect(page.locator('.doc__number')).toHaveCount(3);
    for (const number of await page.locator('.doc__number').all()) await expect(number).toHaveCSS('font-weight', '400');
  }
  await page.goto('/faq.html');
  for (const id of ['samples', 'results', 'label']) {
    const text = await page.locator('#question-' + id + ' .faq-answer').textContent();
    expect(text).toContain('Оргкомитет'); expect(text).not.toContain('оргкомитет');
  }
  await page.goto('/about.html');
  const card = page.locator('.about-media-card').nth(2);
  await expect(card.locator('h3')).toHaveText('Маркетинговые преимущества участия в конкурсе');
  await expect(card.locator('p')).toHaveText('От награды к продажам');
  await expect(card.getByRole('link', { name: 'Открыть ↗', exact: true })).toHaveAttribute('href', 'assets/docs/prezentatciya_marketing_rosglavpivo_pdf.pdf');
  await expect(card.getByRole('link', { name: 'Скачать ↓', exact: true })).toHaveAttribute('download', '');
});
test('главная: объёмная кнопка галереи использует общий эффект пузырьков и открывает галерею', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await page.goto('/');
  const button = page.locator('.gallery__more');
  await expect(button.locator('.btn__bg .bubbles i')).toHaveCount(7);
  await expect(button).not.toHaveCSS('box-shadow', 'none');
  await button.hover();
  await expect(button.locator('.bubbles')).toHaveCSS('opacity', '1');
  await button.click();
  await expect(page).toHaveURL(/gallery\.html$/);
});
for (const width of [390, 1440]) {
  test(`шапки: более чёткая медаль и адаптивность ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    for (const route of ['about', 'jury', 'registration', 'winners', 'awards', 'gallery', 'faq', 'legal', 'policy']) {
      await page.goto('/' + route + '.html');
      const medal = await page.locator('.page-head').evaluate(el => {
        const style = getComputedStyle(el, '::after');
        return { image: style.backgroundImage, opacity: Number(style.opacity) };
      });
      expect(medal.image).toContain('medal-slide.png');
      expect(medal.opacity).toBeGreaterThanOrEqual(.18);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
    }
  });
}
