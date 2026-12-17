import { test, expect } from '@playwright/test';
import { readFile, readdir } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';

const manifest = JSON.parse(await readFile('assets/docs/manifest.json', 'utf8'));
const documents = [...manifest.contest, ...manifest.winners, manifest.policy, manifest.combined, ...manifest.articles, ...manifest.presentations];

test('PDF: все 29 оригиналов соответствуют размеру и SHA-256 в манифесте', async ({ request }) => {
  expect(manifest.contest).toHaveLength(12);
  expect(documents).toHaveLength(29);
  expect(manifest.articles.map(d => d.year)).toEqual([2025, 2019, 2018, 2017]);
  expect(manifest.winners.map(d => d.year)).toEqual([2026, 2025, 2024, 2023, 2021, 2020, 2019, 2018, 2017]);
  expect((await readdir('assets/docs')).filter(f => f.endsWith('.pdf')).sort()).toEqual(documents.map(d => d.file).sort());
  for (const item of documents) {
    const content = await readFile('assets/docs/' + item.file);
    expect(content.length).toBe(item.bytes);
    expect(createHash('sha256').update(content).digest('hex')).toBe(item.sha256);
    expect(content.subarray(0, 5).toString()).toBe('%PDF-');
    const response = await request.get('/assets/docs/' + item.file);
    expect(response.ok()).toBeTruthy();
    expect(await response.body()).toEqual(content);
  }
});

test('ZIP: ровно двенадцать конкурсных PDF, оригинальные байты и воспроизводимая сборка', async ({ request }) => {
  execFileSync('python3', ['-c', `
import hashlib, json, pathlib, zipfile
root = pathlib.Path('assets/docs')
items = json.loads((root / 'manifest.json').read_text())['contest']
with zipfile.ZipFile(root / 'contest-2027.zip') as archive:
    assert archive.namelist() == [item['file'] for item in items]
    assert archive.testzip() is None
    for item in items:
        assert hashlib.sha256(archive.read(item['file'])).hexdigest() == item['sha256']
`]);
  const original = await readFile('assets/docs/contest-2027.zip');
  execFileSync('python3', ['scripts/build-document-archive.py']);
  expect(await readFile('assets/docs/contest-2027.zip')).toEqual(original);
  const response = await request.get('/assets/docs/contest-2027.zip');
  expect(response.headers()['content-type']).toBe('application/zip');
  expect(await response.body()).toEqual(original);
});

test('каталоги: одинаковые документы, названия и реальные размеры на четырёх страницах', async ({ page }) => {
  await page.addInitScript(() => {
    localStorage.setItem('rgp_cookie_ok', '1');
    sessionStorage.setItem('rgp_deadline_closed_v1', '1');
  });
  for (const file of ['index', 'faq', 'awards', 'registration']) {
    await page.goto('/' + file + '.html');
    for (const item of manifest.contest) {
      const row = page.locator('#' + item.id);
      const open = row.locator('a.doc');
      await expect(open).toHaveAttribute('href', 'assets/docs/' + item.file);
      await expect(open).toHaveAttribute('target', '_blank');
      await expect(open.locator('.doc__name')).toContainText(item.title);
      await expect(open.locator('.doc__meta').first()).toContainText(`${Math.ceil(item.bytes / 1024)}\u00a0КБ · ${item.pages} стр.`);
      await expect(row.locator('a[download]')).toHaveAttribute('href', 'assets/docs/' + item.file);
    }
    await expect(page.locator('#doc-evaluation')).toContainText('Порядок (формат) оценки');
    await expect(page.locator('#doc-council-protocol')).toContainText('29.07.2026');
    await expect(page.locator('#doc-commission-members')).toContainText('пока не опубликован');
  }
});

test('PDF: открытие и загрузка доступны без JavaScript', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  try {
    await page.goto('/faq.html');
    const row = page.locator('#doc-regulation');
    await expect(row.locator('a.doc')).toHaveAttribute('target', '_blank');
    const [download] = await Promise.all([page.waitForEvent('download'), row.locator('a[download]').click()]);
    expect(download.suggestedFilename()).toBe(manifest.contest.find(d => d.id === 'doc-regulation').file);
  } finally {
    await context.close();
  }
});
