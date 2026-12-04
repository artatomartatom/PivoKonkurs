import { test, expect } from '@playwright/test';

test('римская X: SVG-маска масштабируется со шрифтом и наследует цвет текста', async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
  for (const route of ['/', '/about.html', '/jury.html', '/registration.html']) {
    await page.goto(route);
    const marks = page.locator('.X');
    expect(await marks.count()).toBeGreaterThan(0);
    for (const mark of await marks.all()) {
      const style = await mark.evaluate(element => {
        const css = getComputedStyle(element);
        return { mask: css.maskImage, color: css.color, background: css.backgroundColor,
          height: parseFloat(css.height), width: parseFloat(css.width), font: parseFloat(css.fontSize), text: element.textContent };
      });
      expect(style.mask).toContain('data:image/svg+xml');
      expect(style.mask).toContain('http://www.w3.org/2000/svg');
      expect(style.background).toBe(style.color);
      expect(style.height).toBeCloseTo(style.font * 1.3, 1);
      expect(style.width / style.height).toBeCloseTo(10 / 21, 2);
      expect(style.text).toMatch(/^[XХ]$/);
    }
  }
  const mark = page.locator('.X').first();
  await mark.evaluate(element => { element.style.fontSize = '32px'; element.style.color = 'rgb(120, 80, 30)'; });
  expect(await mark.evaluate(element => parseFloat(getComputedStyle(element).height))).toBeCloseTo(32 * 1.3, 1);
  await expect(mark).toHaveCSS('background-color', 'rgb(120, 80, 30)');
});
