import { test, expect } from '@playwright/test';

const pages = ['index', 'about', 'jury', 'registration', 'winners', 'awards', 'gallery', 'faq', 'legal', 'policy'];
const viewports = [[320,568], [360,602], [390,844], [568,320], [710,272], [844,390], [768,1024], [1024,666], [1024,1366], [1279,800], [1280,800], [1920,1080], [2560,1440], [2560,900]];
function expectedScale(w, h) {
  if (w >= 1280) return w <= 1920 ? 10 : Math.min(w / 192, h / 108);
  if (w > h) return w >= 1024 ? Math.min(w * .778626 / 102.4, h * .778626 / 66.6) : Math.min(w * .608696 / 71, h * .608696 / 27.2);
  return w >= 768 ? Math.min(w * .778626 / 76.8, h * .778626 / 92.2) : Math.min(w * .608696 / 36, h * .608696 / 60.2);
}

// Inspect actual computed sizes, not just CSS source. Hidden UI is included so that
// menus, closed accordion answers and dialogs cannot escape the minimum size rule.
async function auditText(page) {
  return page.evaluate(() => {
    const issues = [];
    for (const el of document.querySelectorAll('body *')) {
      if (el.matches('script,style,svg,svg *')) continue;
      const text = [...el.childNodes].some(n => n.nodeType === Node.TEXT_NODE && n.textContent.trim());
      const control = el.matches('input,select,textarea,option,button');
      const font = parseFloat(getComputedStyle(el).fontSize);
      if ((text || control) && font < 10.99) issues.push(`${el.tagName}.${el.className}: ${font}px`);
      for (const pseudo of ['::before', '::after', ...(el.matches('input,textarea') ? ['::placeholder'] : []), ...(el.matches('input[type="file"]') ? ['::file-selector-button'] : [])]) {
        const css = getComputedStyle(el, pseudo);
        if ((css.content && !['none','normal','""',"''"].includes(css.content) || pseudo.includes('placeholder') || pseudo.includes('file-selector')) && parseFloat(css.fontSize) < 10.99) issues.push(`${el.tagName}.${el.className}${pseudo}: ${css.fontSize}`);
      }
    }
    return issues;
  });
}

test.use({ reducedMotion: 'reduce' });
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => { localStorage.setItem('rgp_cookie_ok', '1'); sessionStorage.setItem('rgp_deadline_closed_v1', '1'); });
});

for (const [width, height] of viewports) {
  test(`масштаб ${width}×${height}: формула, текст ≥11px, отступ и отсутствие горизонтальной прокрутки`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    for (const route of pages) {
      await page.goto('/' + route + '.html');
      await page.evaluate(() => document.fonts.ready);
      const root = await page.locator('html').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
      expect(root, route).toBeCloseTo(expectedScale(width, height), 3);
      expect(await auditText(page), route).toEqual([]);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), route).toBeTruthy();
      const offsets = await page.evaluate(() => {
        const header = document.getElementById('siteHeader');
        const head = document.querySelector('.page-head, .hero');
        const css = getComputedStyle(head);
        return { header: header.offsetHeight, body: parseFloat(getComputedStyle(document.body).paddingTop), section: parseFloat(css.paddingTop), content: head.getBoundingClientRect().top + parseFloat(css.paddingTop) };
      });
      expect(offsets.content, route).toBeGreaterThanOrEqual(offsets.header);
      if (width < 1280) {
        expect(offsets.body, route).toBeGreaterThanOrEqual(offsets.header - 1);
        expect(offsets.section, route).toBeLessThanOrEqual(root * 4.4 + 1);
      } else expect(offsets.body, route).toBe(0);
    }
  });
}

test('масштаб: поворот экрана, меню, ошибки, динамический образец и диалог сохраняют минимум 11px', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 602 });
  await page.goto('/registration.html');
  await page.getByRole('button', { name: 'Меню', exact: true }).click();
  await expect(page.locator('#mainNav')).toBeVisible();
  expect(await auditText(page)).toEqual([]);
  await page.getByRole('button', { name: 'Меню', exact: true }).click();
  await page.locator('[data-add-sample]').click();
  await page.locator('[data-submit-registration]').click();
  await expect(page.locator('[data-form-errors]')).toBeVisible();
  expect(await auditText(page)).toEqual([]);
  await page.setViewportSize({ width: 844, height: 390 });
  await expect.poll(() => page.locator('html').evaluate(el => parseFloat(getComputedStyle(el).fontSize))).toBeCloseTo(expectedScale(844, 390), 3);
  expect(await auditText(page)).toEqual([]);
  await page.goto('/jury.html');
  await page.locator('[data-jury-composition]').click();
  await expect(page.getByRole('dialog')).toBeVisible();
  expect(await auditText(page)).toEqual([]);
});

test('масштаб: текст не зависит от JavaScript, печать политики без мобильного отступа', async ({ browser, page }) => {
  const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 320, height: 568 } });
  const staticPage = await context.newPage();
  await staticPage.goto('/registration.html');
  expect(await auditText(staticPage)).toEqual([]);
  await context.close();
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/policy.html');
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('body')).toHaveCSS('padding-top', '0px');
  await expect(page.locator('#siteHeader')).toBeHidden();
  expect(await auditText(page)).toEqual([]);
});


test('масштаб: меню и напоминание доступны в низком горизонтальном окне', async ({ page }) => {
  await page.setViewportSize({ width: 710, height: 272 });
  await page.goto('/index.html');
  await page.getByRole('button', { name: 'Меню', exact: true }).click();
  const header = page.locator('#siteHeader');
  expect(await header.evaluate(el => el.getBoundingClientRect().bottom)).toBeLessThanOrEqual(273);
  await page.locator('#mainNav').getByRole('link', { name: 'Галерея', exact: true }).click();
  await expect(page).toHaveURL(/gallery\.html$/);
  await page.goto('/index.html');
  await page.locator('[data-deadline-popup]').evaluate(el => { el.classList.add('is-open'); el.setAttribute('aria-hidden', 'false'); });
  const box = page.locator('.dpop__box');
  expect(await box.evaluate(el => el.getBoundingClientRect().top)).toBeGreaterThanOrEqual(0);
  expect(await box.evaluate(el => el.getBoundingClientRect().bottom)).toBeLessThanOrEqual(272);
  expect(await auditText(page)).toEqual([]);
  await page.locator('[data-pop-cta]').click();
  await expect(page).toHaveURL(/registration\.html#registration-form$/);
});
