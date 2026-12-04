import { test, expect } from '@playwright/test';

test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('rgp_cookie_ok', '1'));
});

for (const width of [360, 390, 768, 1024, 1440]) {
  test(`новые правки: компактная документация и цветные карточки ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/about.html');
    await page.evaluate(() => document.fonts.ready);
    const button = page.locator('.about-protocol .btn');
    const partner = page.locator('.about-org--partner');
    const rect = await button.boundingBox();
    const card = await partner.boundingBox();
    expect(Math.abs(rect.width - card.width)).toBeLessThanOrEqual(1);
    const text = await button.locator('.btn__txt').boundingBox();
    expect(text.width).toBeLessThanOrEqual(rect.width + 1);
    await expect(button).toHaveAttribute('href', 'faq.html#materials');
    const backgrounds = await page.locator('.about-goal').evaluateAll(cards => cards.map(card => getComputedStyle(card).backgroundImage));
    expect(new Set(backgrounds).size).toBe(4);
    for (const background of backgrounds) expect(background).toContain('linear-gradient');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  });
}

test('новые правки: только четыре поля компании в нужном порядке, адрес и ЭДО доступны с клавиатуры', async ({ page }) => {
  await page.goto('/registration.html');
  const company = page.locator('.registration-fieldset').first();
  expect(await company.locator('input').evaluateAll(inputs => inputs.map(input => input.id))).toEqual([
    'entry-company', 'entry-address', 'entry-edo', 'entry-requisites',
  ]);
  await expect(page.locator('#entry-city, #entry-postcode, #entry-country, #error-city, #error-postcode, #error-country')).toHaveCount(0);
  await expect(page.locator('#entry-edo')).toHaveAttribute('required', '');
  await expect(page.locator('#entry-requisites')).toHaveAttribute('accept', '.jpg,.jpeg,.png,.gif,.pdf,.doc,.docx,.txt,.zip,.xls');
  await page.locator('#entry-company').fill('Пивоварня');
  await page.keyboard.press('Tab');
  await expect(page.locator('#entry-address')).toBeFocused();
  await page.keyboard.type('Москва, ул. Примерная, 1');
  await page.keyboard.press('Tab');
  await expect(page.locator('#entry-edo')).toBeFocused();
  await page.keyboard.type('Диадок / test-id');
  await page.keyboard.press('Tab');
  await expect(page.locator('#entry-requisites')).toBeFocused();
});
