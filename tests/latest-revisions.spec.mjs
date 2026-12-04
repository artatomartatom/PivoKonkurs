import { test, expect } from '@playwright/test';

test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('rgp_cookie_ok', '1'));
});

for (const width of [360, 390, 768, 1024, 1440]) {
  test(`новые правки: компактная документация и золотистые карточки ${width}px`, async ({ page }) => {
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
    expect(backgrounds).toHaveLength(4);
    expect(new Set(backgrounds).size).toBe(1);
    expect(backgrounds[0]).toContain('rgb(249, 232, 184)');
    for (const background of backgrounds) expect(background).toContain('linear-gradient');
    for (const card of await page.locator('.about-goal').all()) {
      await expect(card.locator('h3')).toHaveCSS('color', 'rgb(41, 42, 45)');
      await expect(card.locator('h3')).toHaveCSS('font-weight', '700');
      await expect(card.locator('p')).toHaveCSS('color', 'rgb(65, 66, 71)');
      await expect(card.locator('p')).toHaveCSS('font-weight', '500');
    }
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

test('регистрация: звёздочки, пояснение и обязательность адреса, реквизитов и источника', async ({ page }) => {
  await page.goto('/registration.html');
  await expect(page.locator('#registration-form .section__sub')).toContainText('* — обязательные поля для заполнения');
  for (const name of ['address', 'requisites', 'source']) {
    await expect(page.locator(`label[for="entry-${name}"]`)).toContainText('*');
    await expect(page.locator(`#entry-${name}`)).toHaveAttribute('required', '');
    await expect(page.locator(`#entry-${name}`)).toHaveAttribute('aria-describedby', `error-${name}`);
  }
  await page.locator('[data-submit-registration]').click();
  await expect(page.locator('#error-address')).toHaveText('Заполните это поле.');
  await expect(page.locator('#error-requisites')).toHaveText('Выберите файл реквизитов предприятия.');
  await expect(page.locator('#error-source')).toHaveText('Выберите значение из списка.');
  for (const name of ['address', 'requisites', 'source']) {
    await expect(page.locator(`[data-errors-list] a[href="#entry-${name}"]`)).toBeVisible();
    await expect(page.locator(`#entry-${name}`)).toHaveAttribute('aria-invalid', 'true');
  }
  await page.locator('[data-errors-list] a[href="#entry-source"]').click();
  await expect(page.locator('#entry-source')).toBeFocused();
  await page.locator('#entry-source').selectOption({ label: 'Иное' });
  await page.locator('#entry-address').fill('Москва, ул. Примерная, 1');
  await page.locator('#entry-requisites').setInputFiles({ name: 'requisites.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-test') });
  for (const name of ['address', 'requisites', 'source']) {
    await expect(page.locator(`#error-${name}`)).toBeHidden();
    await expect(page.locator(`#entry-${name}`)).not.toHaveAttribute('aria-invalid');
  }
  await page.locator('#entry-requisites').setInputFiles([]);
  await expect(page.locator('#error-requisites')).toBeVisible();
  await page.locator('#entry-source').selectOption('');
  await expect(page.locator('#error-source')).toBeVisible();
  await page.locator('#entry-address').fill('   ');
  await expect(page.locator('#error-address')).toBeVisible();
});
