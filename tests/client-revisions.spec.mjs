import { test, expect } from '@playwright/test';
import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});

test('правки: слайдер меняется через 30 секунд и навсегда останавливает авто после ручного перехода', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await page.clock.install({ time: new Date('2026-11-27T12:00:00Z') });
  await page.goto('/');
  const slider = page.locator('[data-slider]');
  await expect(slider).toHaveAttribute('data-active', '0');
  await page.clock.pauseAt(new Date('2026-11-27T12:00:01Z'));
  // Возобновляем отсчёт от нового интервала через уход курсора со слайдера.
  await slider.dispatchEvent('mouseenter');
  await slider.dispatchEvent('mouseleave');
  await page.clock.fastForward(29999);
  await expect(slider).toHaveAttribute('data-active', '0');
  await page.clock.fastForward(2);
  await expect(slider).toHaveAttribute('data-active', '1');
  await slider.locator('[data-next]').click();
  await expect(slider).toHaveAttribute('data-active', '2');
  await page.mouse.move(0, 0);
  await page.clock.fastForward(90000);
  await expect(slider).toHaveAttribute('data-active', '2');
  await slider.locator('[data-dots] button').first().click();
  await expect(slider).toHaveAttribute('data-active', '0');
  await page.mouse.move(0, 0);
  await page.clock.fastForward(60000);
  await expect(slider).toHaveAttribute('data-active', '0');
});

test('правки: напоминание о регистрации появляется даже после старого постоянного закрытия', async ({ page }) => {
  await page.clock.install({ time: new Date('2026-11-27T12:00:00Z') });
  await page.addInitScript(() => {
    sessionStorage.removeItem('rgp_deadline_closed_v1');
    localStorage.setItem('rgp_deadline_closed_v1', '1');
  });
  await page.goto('/');
  await page.clock.fastForward(1300);
  const popup = page.locator('[data-deadline-popup]');
  await expect(popup).toHaveAttribute('aria-hidden', 'false');
  expect(Number(await popup.locator('[data-pop-days]').textContent())).toBeGreaterThan(0);
  await popup.locator('button[data-pop-close]').click();
  await expect(popup).toHaveAttribute('aria-hidden', 'true');
  expect(await page.evaluate(() => sessionStorage.getItem('rgp_deadline_closed_v1'))).toBe('1');
});

test('правки: баннер РАТК, убранные номера, документация и руководство жюри', async ({ page }) => {
  for (const file of ['index', 'about']) {
    await page.goto('/' + file + '.html');
    await expect(page.locator('.commission__num, #commission .video')).toHaveCount(0);
    await expect(page.locator('.ratk-banner')).toHaveAttribute('href', 'https://fsrar.gov.ru/konkurs_glavnoe_pivo_rossii_2027');
    await expect(page.locator('.ratk-banner img')).toHaveAttribute('src', 'assets/img/org-ratk.svg');
  }
  await expect(page.locator('.about-protocol a')).toHaveText('Конкурсная документация');
  await expect(page.locator('.about-protocol a')).toHaveAttribute('href', 'faq.html#materials');
  await expect(page.locator('.about-goal__num')).toHaveCount(0);
  expect(await page.locator('.about-task-list li').first().evaluate(e => getComputedStyle(e, '::before').content)).toBe('none');
  await expect(page.locator('.commission__actions button')).toHaveText('Скачать');
  await page.goto('/jury.html');
  await expect(page.locator('#directory-title')).toHaveText('Руководство');
  await page.getByRole('button', { name: 'Состав жюри', exact: true }).click();
  await expect(page.getByRole('dialog')).toContainText('пока не опубликован');
  await page.keyboard.press('Escape');
  await expect(page.getByRole('button', { name: 'Состав жюри', exact: true })).toBeFocused();
});

test('правки: компания, обязательный ЭДО, реквизиты и шесть источников регистрации', async ({ page }) => {
  await page.goto('/registration.html');
  await expect(page.locator('#entry-inn')).toHaveCount(0);
  await expect(page.locator('#entry-edo')).toHaveAttribute('required', '');
  await expect(page.locator('#entry-address')).toBeAttached();
  await expect(page.locator('.step__num')).toHaveText(['Шаг 1', 'Шаг 2', 'Шаг 3']);
  await expect(page.locator('.step').nth(1)).toContainText('Вашей');
  await expect(page.locator('#entry-source option')).toHaveText(['Выберите источник', 'Раздел РОСГЛАВПИВО / сайт Росалкогольтабакконтроля', 'Новостная рассылка / сайт конкурса', 'Новостная рассылка / сайт Профибир', 'Новостная рассылка / сайт BeviTec', 'Электронная почта / приглашение организаторов', 'Друзья, знакомые', 'Иное']);
  await page.locator('#entry-source').selectOption({ label: 'Иное' });
  await expect(page.locator('.registration-summary')).not.toContainText('Количество образцов');
  await expect(page.locator('.registration-summary')).not.toContainText('Предварительный сбор');
  await expect(page.locator('.registration-summary')).toContainText('Регистрационный сбор за один образец');
  await expect(page.locator('.registration-total')).toHaveText('25 000 рублей');
  const file = page.locator('#entry-requisites');
  for (const ext of ['jpg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt', 'zip', 'xls']) {
    await file.setInputFiles({ name: 'requisites.' + ext, mimeType: 'application/octet-stream', buffer: Buffer.from('test') });
    expect(await file.evaluate(e => e.files[0].name)).toBe('requisites.' + ext);
  }
  await file.setInputFiles({ name: 'requisites.exe', mimeType: 'application/octet-stream', buffer: Buffer.from('test') });
  await page.locator('[data-submit-registration]').click();
  await expect(page.locator('#error-requisites')).toContainText('Допустимые форматы');
  await file.setInputFiles({ name: 'requisites.pdf', mimeType: 'application/pdf', buffer: Buffer.from('test') });
  await expect(page.locator('#error-requisites')).toBeHidden();
});

test('правки: удалены строки «Поделиться», галерея имеет три раздела, контактная форма без количества образцов', async ({ page }) => {
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  for (const name of ['about', 'jury', 'registration', 'winners', 'awards', 'gallery']) {
    await page.goto('/' + name + '.html');
    await expect(page.locator('[data-share-telegram], [data-share-vk]')).toHaveCount(0);
  }
  await expect(page.locator('#video-reports h2')).toHaveText('Видеорепортажи');
  await expect(page.locator('#winner-articles h2')).toHaveText('Статьи о победителях');
  await expect(page.locator('#gallery-title')).toHaveText('Фотогалерея конкурса');
  await expect(page.locator('[data-photo]')).toHaveCount(19);
  await page.goto('/');
  await expect(page.locator('#regForm select[name="samples"]')).toHaveCount(0);
  expect(errors).toEqual([]);
});

test('правки: исходный PDF политики сохранён без изменений, доступен в правовом каталоге', async ({ page, request }) => {
  const source = await readFile('assets/docs/policy_pdf.pdf');
  await page.goto('/legal.html');
  await expect(page.locator('#privacy a[href="policy.html"]')).toBeVisible();
  const response = await request.get('/assets/docs/policy_pdf.pdf');
  expect(response.headers()['content-type']).toBe('application/pdf');
  const hash = buffer => createHash('sha256').update(buffer).digest('hex');
  expect(hash(await response.body())).toBe(hash(source));
  await page.goto('/policy.html');
  await expect(page.locator('.policy-chapter')).toHaveCount(13);
  await expect(page.locator('#general')).toContainText('152020');
  await expect(page.locator('.policy-draft')).toHaveCount(0);
});
