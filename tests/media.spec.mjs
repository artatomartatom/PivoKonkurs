import { test, expect } from '@playwright/test';

const base = 'https://pivo-kon.test.artatom.ru/assets/';
const reports = [
  ['«Честер Паб» (г. Орёл)', 'chester_pab_oryol_mp4.mp4'],
  ['Пивовар Виталий Болтинов (г. Тула)', 'pivovar_boltinov_tula_mp4.mp4'],
  ['Агрофирма ФАТ (РСО — Алания)', 'agrofirma_fat_rso-alaniia_mp4.mp4'],
  ['Антариум (Мурманск)', 'antarium_murmansk_mp4.mp4'],
  ['БрауМастер (Архангельская обл.)', 'braumaster_arhangelsk_mp4.mp4'],
  ['Брювер и Татищев (Самарская обл.)', 'briuver_i_tatishchev_samar_mp4.mp4'],
  ['Густав-Густав (Хабаровск) — интервью', 'gustav-gustav_habarovsk_intervyu_mp4.mp4'],
  ['Густав-Густав (Хабаровск) — репортаж', 'gustav-gustav_habarovsk_reportazh_mp4.mp4'],
  ['Суздальский пивовар (Владимирская обл.)', 'suzdalskiy_pivovar_vladimir_mp4.mp4'],
];

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
});

test('медиа: девять видеорепортажей с точными URL и без предварительного скачивания', async ({ page }) => {
  const mediaRequests = [];
  await page.route(base + '**', route => { mediaRequests.push(route.request().url()); return route.abort(); });
  await page.goto('/gallery.html');
  await expect(page.locator('#video-reports video')).toHaveCount(9);
  await expect(page.locator('[src*="chester_pub_brewery_pobeditel_r_2020"], [href*="chester_pub_brewery_pobeditel_r_2020"]')).toHaveCount(0);
  for (const [title, file] of reports) {
    const video = page.locator('video[aria-label="' + title + '"]');
    await expect(video).toHaveAttribute('src', base + file);
    await expect(video).toHaveAttribute('controls', '');
    await expect(video).toHaveAttribute('preload', 'none');
    await expect(video).not.toHaveAttribute('autoplay');
    await expect(video.locator('..').getByRole('link')).toHaveAttribute('href', base + file);
  }
  expect(mediaRequests).toEqual([]);
});

test('медиа: ошибка загрузки видна, ссылка остаётся доступна, соседнее видео при запуске останавливается', async ({ page }) => {
  await page.route(base + '**', route => route.abort());
  await page.goto('/winners.html');
  const player = page.locator('.media-player').first();
  await expect(player.getByRole('status')).toBeHidden();
  await player.locator('video').dispatchEvent('error');
  await expect(player.getByRole('status')).toContainText('Не удалось загрузить видео');
  await expect(player.getByRole('link')).toBeVisible();
  await player.locator('video').dispatchEvent('loadeddata');
  await expect(player.getByRole('status')).toBeHidden();
  // A synthetic event tests our handler only; it does not claim remote MP4 decoding works.
  expect(await page.locator('video').evaluateAll(videos => {
    let paused = 0;
    videos[1].pause = () => { paused++; };
    videos[0].dispatchEvent(new Event('play'));
    return paused;
  })).toBe(1);
});

test('медиа: четыре статьи от новых к старым и общий PDF открываются и скачиваются, приложения КМ-2 в правой колонке', async ({ page }) => {
  await page.goto('/gallery.html');
  await expect(page.locator('#winner-articles h3')).toHaveText([
    'Статьи о победителях 2025', 'Статьи о победителях 2019',
    'Статьи о победителях 2018', 'Статьи о победителях 2017',
  ]);
  for (const year of [2025, 2019, 2018, 2017]) {
    const filename = year === 2025 ? '2025_statya_o_pobeditelyah_pdf.pdf' : year + '_stati_pdf.pdf';
    const open = page.getByRole('link', { name: 'Открыть PDF: Статьи о победителях ' + year, exact: true });
    await expect(open).toHaveAttribute('href', 'assets/docs/' + filename);
    const [download] = await Promise.all([
      page.waitForEvent('download'), page.getByRole('link', { name: 'Скачать PDF: Статьи о победителях ' + year, exact: true }).click(),
    ]);
    expect(download.suggestedFilename()).toBe(filename);
  }
  for (const file of ['index', 'faq', 'awards', 'registration']) {
    await page.goto('/' + file + '.html');
    const column = page.locator('.docs__col').last();
    await expect(column.locator('#doc-commission-protocol-2')).toContainText('15.12.2026');
    await expect(column.locator('#doc-russian-fields')).toContainText('Золото российских полей');
    const combined = page.locator('.docs-combined');
    await expect(combined.getByRole('link', { name: 'Открыть PDF ↗' })).toHaveAttribute('href', 'assets/docs/2027_vse_dokumenti_glavnoe_pivo_rossii_pdf.pdf');
    const [download] = await Promise.all([page.waitForEvent('download'), combined.getByRole('link', { name: 'Скачать PDF ↓' }).click()]);
    expect(download.suggestedFilename()).toBe('2027_vse_dokumenti_glavnoe_pivo_rossii_pdf.pdf');
  }
});

test('медиа: предоставленное фото задач и подписи четырёх наград на всех трёх страницах', async ({ page }) => {
  await page.goto('/about.html');
  await expect(page.locator('.about-tasks__intro img')).toHaveAttribute('src', 'assets/img/o_konkurse_zadachi_bg_jpg.jpg');
  const texts = [
    'максимальное количество баллов среди всех категорий',
    'не менее трёх золотых медалей',
    'наивысший балл по оценке жюри этапа «Выбор потребителя»',
    'главного пивовара или технолога компании',
  ];
  for (const file of ['index', 'about', 'awards']) {
    await page.goto('/' + file + '.html');
    const cards = page.locator('.award');
    await expect(cards).toHaveCount(4);
    for (let i = 0; i < texts.length; i++) await expect(cards.nth(i).locator('p')).toContainText(texts[i]);
  }
});

for (const width of [320, 390, 768, 1440]) {
  test(`медиа: видео и PDF-карточки без переполнения на ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    for (const file of ['gallery', 'winners']) {
      await page.goto('/' + file + '.html');
      for (const card of await page.locator('.media-player, .media-card').all()) {
        const box = await card.boundingBox();
        expect(box.x).toBeGreaterThanOrEqual(0);
        expect(box.x + box.width).toBeLessThanOrEqual(width + 1);
      }
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
    }
  });
}
