import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

const pages = ['index', 'about', 'jury', 'registration', 'winners', 'awards', 'gallery', 'faq', 'legal', 'policy'];
const posters = JSON.parse(await readFile('assets/img/video-posters/manifest.json', 'utf8'));

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});

for (const [width, height] of [[320, 568], [360, 602], [390, 844], [568, 320], [710, 272], [767, 900]]) {
  test(`мобильный подвал ${width}×${height}: крупный бренд, текст ≥15px, ссылки ≥36px`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/about.html');
    await page.evaluate(() => document.fonts.ready);
    await expect(page.locator('.footer .logo__mark')).toHaveCSS('width', '72px');
    await expect(page.locator('.footer .logo__name')).toHaveCSS('font-size', '30px');
    await expect(page.locator('.footer .logo__label')).toHaveCSS('font-size', '15px');
    expect(await page.locator('.footer__phone').evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(26);
    for (const link of await page.locator('.footer a').all()) {
      const box = await link.boundingBox();
      expect(box.height).toBeGreaterThanOrEqual(36);
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(width + 1);
    }
    const undersized = await page.locator('.footer *').evaluateAll(elements => elements.filter(el => {
      if (el.matches('svg, svg *')) return false;
      return [...el.childNodes].some(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim()) && parseFloat(getComputedStyle(el).fontSize) < 15;
    }).map(el => el.className));
    expect(undersized).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  });
}

test('мобильный телефон: во всех десяти разделах все номера ≥22px, копирование и звонок сохранены', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  for (const file of pages) {
    await page.goto('/' + file + '.html');
    for (const link of await page.locator('a[href^="tel:"]').all()) {
      expect(await link.evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeGreaterThanOrEqual(22);
      await expect(link).toHaveAttribute('href', 'tel:88002017226');
      await expect(link.locator('..').locator('[data-copy="8 800 201-72-26"]')).toHaveCount(1);
    }
    await expect(page.locator('.header__phone-num')).toHaveCSS('font-size', '22px');
  }
});

test('десктоп: прежние размеры подвала и телефона не изменены', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/about.html');
  await expect(page.locator('.footer .logo__mark')).toHaveCSS('width', '54px');
  await expect(page.locator('.footer .logo__name')).toHaveCSS('font-size', '19px');
  await expect(page.locator('.footer__phone')).toHaveCSS('font-size', '20px');
  await expect(page.locator('.cta__phone')).toHaveCSS('font-size', '20px');
});

test('превью: все 13 видео имеют отдельные локальные обложки, не требуют загрузки MP4', async ({ page, request }) => {
  expect(posters).toHaveLength(13);
  expect(new Set(posters.map(p => p.poster)).size).toBe(13);
  const requests = [];
  await page.route('https://pivo-kon.test.artatom.ru/assets/**', route => { requests.push(route.request().url()); return route.abort(); });
  let count = 0;
  for (const file of ['winners', 'gallery']) {
    await page.goto('/' + file + '.html');
    for (const video of await page.locator('video').all()) {
      const src = await video.getAttribute('src');
      const item = posters.find(p => p.video === src);
      expect(item).toBeTruthy();
      await expect(video).toHaveAttribute('poster', item.poster);
      await expect(video).toHaveAttribute('aria-label', item.title);
      await expect(video).toHaveAttribute('preload', 'none');
      const response = await request.get('/' + item.poster);
      expect(response.ok()).toBeTruthy();
      expect(response.headers()['content-type']).toBe('image/svg+xml');
      expect(await response.text()).toContain('не кадр из видеозаписи');
      expect(await video.evaluate(el => new Promise(resolve => {
        const image = new Image();
        image.onload = () => resolve(image.naturalWidth === 960 && image.naturalHeight === 540);
        image.onerror = () => resolve(false);
        image.src = el.poster;
      }))).toBe(true);
      count++;

    }
  }
  expect(count).toBe(13);
  expect(requests).toEqual([]);
});


test('превью без JavaScript: обложки заданы прямо в HTML, управление и ссылка доступны', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  try {
    const page = await context.newPage();
    for (const file of ['winners', 'gallery']) {
      await page.goto('/' + file + '.html');
      for (const video of await page.locator('video').all()) {
        await expect(video).toHaveAttribute('poster', /^assets\/img\/video-posters\/.+\.svg$/);
        await expect(video).toHaveAttribute('controls', '');
        await expect(video.locator('..').getByRole('link')).toHaveAttribute('href', await video.getAttribute('src'));
      }
    }
  } finally { await context.close(); }
});

test('галерея: новые сжатые оригиналы и миниатюры используют обновлённые размеры и версию кэша', async ({ page }) => {
  const manifest = JSON.parse(await readFile('assets/img/gallery/manifest.json', 'utf8'));
  let total = 0;
  for (const item of manifest.filter(item => item.number <= 19)) total += (await readFile('assets/img/gallery/' + item.file)).length;
  expect(total).toBeLessThan(6_000_000);
  await page.goto('/gallery.html');
  for (const item of manifest) {
    const row = page.locator('#photo-' + item.number);
    await expect(row).toHaveAttribute('href', 'assets/img/gallery/' + item.file + '?v=2');
    await expect(row.locator('img')).toHaveAttribute('src', 'assets/img/gallery/' + item.thumbnail + '?v=2');
    await expect(row.locator('img')).toHaveAttribute('width', String(item.thumbnailWidth));
    await expect(row.locator('img')).toHaveAttribute('height', String(item.thumbnailHeight));
  }
});
