import { test, expect } from '@playwright/test';

test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('rgp_cookie_ok', '1'));
});
const ids = ['general', 'definitions', 'operator-rights', 'subject-rights', 'data', 'principles', 'purposes', 'grounds', 'conditions', 'processing', 'operations', 'transfer', 'confidentiality'];
const titles = ['Общие положения', 'Понятия, используемые в политике', 'Права и обязанности оператора', 'Права и обязанности субъектов персональных данных', 'Перечень персональных данных пользователя, которые обрабатывает оператор', 'Принципы обработки персональных данных', 'Цели обработки персональных данных', 'Правовые основания обработки персональных данных', 'Условия обработки персональных данных', 'Порядок сбора, хранения, передачи и других видов обработки персональных данных', 'Перечень действий, производимых оператором с персональными данными пользователей', 'Трансграничная передача персональных данных', 'Конфиденциальность персональных данных'];

test('политика: 13 разделов PDF, полный текст организатора и локальные ресурсы', async ({ page }) => {
  const errors = [], missing = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('response', r => { if (r.status() >= 400 && r.url().startsWith('http://127.0.0.1:3000')) missing.push(r.url()); });
  await page.goto('/policy.html');
  await expect(page).toHaveTitle(/^Политика обработки персональных данных/);
  await expect(page.locator('h1')).toHaveText('Политика обработки персональных данных');
  await expect(page.locator('.policy-chapter h2')).toHaveText(titles.map((t, i) => `${i + 1}. ${t}`));
  await expect(page.locator('.policy-toc a')).toHaveText(titles.map((t, i) => `${i + 1}. ${t}`));
  await expect(page.locator('.policy-draft')).toHaveCount(0);
  await expect(page.locator('#general')).toContainText('ОГРН 1117600000022, ИНН 7608015236');
  await expect(page.locator('#general')).toContainText('Трудовая');
  await expect(page.locator('#processing')).toContainText('info@barley-malt.ru');
  await expect(page.locator('#cookie')).toContainText('sessionStorage');
  await expect(page.locator('#confidentiality')).toContainText('Назарова');
  expect(await page.locator('a[href^="#"]').evaluateAll(links => links.filter(l => !document.getElementById(l.hash.slice(1))).map(l => l.hash))).toEqual([]);
  for (const image of await page.locator('img').all()) await image.evaluate(i => { i.loading = 'eager'; });
  await page.waitForFunction(() => [...document.images].every(i => i.complete));
  expect(await page.locator('img').evaluateAll(images => images.filter(i => !i.naturalWidth).map(i => i.src))).toEqual([]);
  expect(errors).toEqual([]); expect(missing).toEqual([]);
});

test('политика: оглавление ведёт ко всем 13 пунктам и передаёт фокус', async ({ page }) => {
  await page.goto('/policy.html');
  for (const id of ids) {
    await page.locator(`.policy-toc a[href="#${id}"]`).click();
    await expect(page).toHaveURL(new RegExp('#' + id + '$'));
    await expect(page.locator('#' + id)).toBeFocused();
    await expect(page.locator('#title-' + id)).toBeInViewport();
    const rect = await page.locator('#' + id).boundingBox();
    const header = await page.locator('#siteHeader').boundingBox();
    expect(rect.y).toBeGreaterThanOrEqual(header.height);
  }
});

test('политика: исходный PDF клиента открывается и скачивается', async ({ page, request }) => {
  await page.goto('/policy.html');
  const response = await request.get('/assets/docs/policy_pdf.pdf');
  expect(response.ok()).toBeTruthy();
  expect(response.headers()['content-type']).toBe('application/pdf');
  expect((await response.body()).subarray(0, 5).toString()).toBe('%PDF-');
  await expect(page.getByRole('link', { name: 'Открыть PDF ↗' })).toHaveAttribute('target', '_blank');
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('link', { name: 'Скачать PDF ↓' }).click(),
  ]);
  expect(download.suggestedFilename()).toBe('policy_pdf.pdf');
});

for (const width of [360, 390, 768, 1024, 1440]) {
  test(`политика: адаптивность ${width}px, оглавление и длинный текст`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/policy.html');
    await page.evaluate(() => document.fonts.ready);
    const crumbs = await page.locator('.crumbs').boundingBox();
    const header = await page.locator('#siteHeader').boundingBox();
    expect(crumbs.y).toBeGreaterThanOrEqual(header.y + header.height);
    for (const id of ids) {
      await page.locator('#' + id).scrollIntoViewIfNeeded();
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
    }
    await expect(page.locator('.policy-download')).toBeVisible();
  });
}

test('политика: ссылки согласия и подвала, короткий маршрут и якорь cookie', async ({ page }) => {
  await page.goto('/registration.html');
  await expect(page.locator('a[href="policy.html"]').first()).toHaveAttribute('target', '_blank');
  await page.goto('/legal.html');
  await page.locator('.footer__nav').getByRole('link', { name: 'Политика обработки персональных данных' }).click();
  await expect(page).toHaveURL(/policy\.html$/);
  await page.goto('/policy#cookie');
  await expect(page.locator('#cookie')).toBeFocused();
  await expect(page.locator('#title-cookie')).toBeInViewport();
  const tg = new URL(await page.locator('[data-share-telegram]').getAttribute('href'));
  expect(tg.searchParams.get('url')).toBe('http://127.0.0.1:3000/policy');
});

test('политика: весь текст, оглавление и PDF доступны без JavaScript', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto('http://127.0.0.1:3000/policy.html');
  await expect(page.locator('.policy-chapter')).toHaveCount(13);
  await page.locator('.policy-toc a[href="#general"]').click();
  await expect(page).toHaveURL(/#general$/);
  await expect(page.locator('#title-general')).toBeInViewport();
  await expect(page.getByRole('link', { name: 'Скачать PDF ↓' })).toHaveAttribute('download', '');
  await context.close();
});
