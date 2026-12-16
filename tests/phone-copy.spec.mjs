import { test, expect } from '@playwright/test';

const phone = '8 800 201-72-26';
const pages = ['index', 'about', 'jury', 'registration', 'winners', 'awards', 'gallery', 'faq', 'legal', 'policy'];
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});

async function mockClipboard(page, reject = false) {
  await page.addInitScript(({ reject }) => {
    window.copiedValues = [];
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: {
      writeText: async value => {
        if (reject) throw new Error('Permission denied');
        window.copiedValues.push(value);
      },
    } });
  }, { reject });
}

test('телефон: во всех разделах ссылка звонит, отдельная кнопка копирует, дубликатов нет', async ({ page }) => {
  for (const file of pages) {
    await page.goto('/' + file + '.html');
    const links = page.locator('a[href="tel:88002017226"]');
    expect(await links.count()).toBeGreaterThanOrEqual(2);
    for (const link of await links.all()) {
      const parent = link.locator('..');
      await expect(parent.locator('button[data-copy="8 800 201-72-26"]')).toHaveCount(1);
      await expect(link.locator('button')).toHaveCount(0);
    }
    await expect(page.locator('[data-copy="8 800 201-72-26"]')).toHaveCount(await links.count());
    await expect(page.locator('.phone-copy[hidden]')).toHaveCount(0);
  }
});

test('телефон: копирование мышью и Enter, сообщение об успехе, ссылка tel не перехвачена', async ({ page }) => {
  await mockClipboard(page);
  await page.goto('/index.html');
  const button = page.locator('.footer__contacts .phone-copy');
  await button.click();
  await expect(page.locator('.copy-status')).toHaveText('Номер скопирован');
  expect(await page.evaluate(() => window.copiedValues)).toEqual([phone]);
  await expect(button).toBeFocused();
  await button.press('Enter');
  expect(await page.evaluate(() => window.copiedValues)).toEqual([phone, phone]);
  // Record the link's default action without opening an external telephone application in CI.
  const link = page.locator('.footer__phone');
  await link.evaluate(el => el.addEventListener('click', event => {
    window.phoneDefaultPrevented = event.defaultPrevented;
    event.preventDefault();
  }));
  await link.click();
  expect(await page.evaluate(() => window.phoneDefaultPrevented)).toBe(false);
  await expect(link).toHaveAttribute('href', 'tel:88002017226');
});

test('телефон: реальный буфер обмена в Chromium', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write']);
  await page.goto('/about.html');
  await page.locator('.footer__contacts .phone-copy').click();
  await expect(page.locator('.copy-status')).toHaveText('Номер скопирован');
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(phone);
});

test('телефон: отказ Clipboard API включает запасной способ и возвращает фокус', async ({ page }) => {
  await mockClipboard(page, true);
  await page.addInitScript(() => {
    document.execCommand = command => {
      window.legacyCopy = { command, value: document.activeElement.value };
      return true;
    };
  });
  await page.goto('/about.html');
  const button = page.locator('.footer__contacts .phone-copy');
  await button.click();
  expect(await page.evaluate(() => window.legacyCopy)).toEqual({ command: 'copy', value: phone });
  await expect(page.locator('.copy-status')).toHaveText('Номер скопирован');
  await expect(button).toBeFocused();
  await expect(page.locator('textarea')).toHaveCount(0);
});

test('телефон: без Clipboard API доступен запасной способ', async ({ page }) => {
  await page.addInitScript(() => {
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: undefined });
    document.execCommand = () => true;
  });
  await page.goto('/about.html');
  await page.locator('.footer__contacts .phone-copy').click();
  await expect(page.locator('.copy-status')).toHaveText('Номер скопирован');
});

test('телефон: при полном запрете копирования предлагается ручной способ без ложного успеха', async ({ page }) => {
  await mockClipboard(page, true);
  await page.addInitScript(() => { document.execCommand = () => false; });
  await page.goto('/about.html');
  const prompt = page.waitForEvent('dialog');
  const click = page.locator('.footer__contacts .phone-copy').click();
  const dialog = await prompt;
  expect(dialog.type()).toBe('prompt');
  expect(dialog.defaultValue()).toBe(phone);
  await dialog.dismiss();
  await click;
  await expect(page.locator('.copy-status')).toContainText('Автоматическое копирование недоступно');
  await expect(page.locator('.phone-copy.is-copied')).toHaveCount(0);
});

test('контакты: прежнее копирование телефона, почты и адреса работает и повторные клики сбрасывают таймер', async ({ page }) => {
  await mockClipboard(page);
  await page.clock.install();
  await page.goto('/index.html');
  for (const value of [phone, 'info@росглавпиво.рф', 'Москва, ул. Врубеля, 12']) {
    const button = page.locator('.copy[data-copy="' + value + '"]');
    await button.click();
    await expect(button).toHaveText('Скопировано');
    await page.clock.runFor(1000);
    await button.click();
    await page.clock.runFor(1000);
    await expect(button).toHaveText('Скопировано');
    await page.clock.runFor(900);
    await expect(button).toHaveText('Копировать');
  }
  expect(await page.evaluate(() => window.copiedValues)).toEqual([phone, phone, 'info@росглавпиво.рф', 'info@росглавпиво.рф', 'Москва, ул. Врубеля, 12', 'Москва, ул. Врубеля, 12']);
});

test('телефон: без JavaScript кнопки копирования скрыты, ссылка звонка сохранена', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  try {
    const page = await context.newPage();
    await page.goto('/about.html');
    await expect(page.locator('.cta__phone')).toHaveAttribute('href', 'tel:88002017226');
    await expect(page.locator('.cta__actions .phone-copy')).toBeHidden();
  } finally { await context.close(); }
});

for (const width of [320, 390, 1024, 1440]) {
  test(`телефон: адаптивность ${width}px и отсутствие наложений`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await mockClipboard(page);
    for (const file of pages) {
      await page.goto('/' + file + '.html');
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
      for (const group of await page.locator('.phone-copy-group:visible').all()) {
        const button = group.locator('button');
        const box = await button.boundingBox();
        const link = await group.locator('a').boundingBox();
        expect(box.width).toBeGreaterThanOrEqual(32);
        expect(box.x).toBeGreaterThanOrEqual(0);
        expect(box.x + box.width).toBeLessThanOrEqual(width + 1);
        expect(box.x >= link.x + link.width - 1 || box.y >= link.y + link.height - 1).toBeTruthy();
      }
    }
  });
}
