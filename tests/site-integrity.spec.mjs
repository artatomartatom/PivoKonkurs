import { test, expect } from '@playwright/test';
import { readFile, readdir, stat } from 'node:fs/promises';
import { extname, resolve } from 'node:path';

const root = resolve('.');
const htmlFiles = (await readdir(root)).filter(name => name.endsWith('.html'));
const fragments = ['header.html', 'footer.html'];
const source = Object.fromEntries(await Promise.all(htmlFiles.map(async name => [name, await readFile(name, 'utf8')])));
const issues = [];

async function checkReference(owner, reference, checkHash = false) {
  if (!reference || /^(?:https?:|mailto:|tel:|data:|javascript:|\/\/)/i.test(reference)) return;
  const url = new URL(reference.replaceAll('&amp;', '&'), 'https://site.test/' + owner);
  let file = decodeURIComponent(url.pathname).slice(1) || 'index.html';
  if (!extname(file)) file += '.html';
  const path = resolve(root, file);
  if (!path.startsWith(root + '/')) { issues.push(`${owner}: outside site: ${reference}`); return; }
  try {
    if (!(await stat(path)).isFile()) throw new Error('Not a file');
  } catch {
    issues.push(`${owner}: missing ${reference}`); return;
  }
  if (checkHash && url.hash && extname(file) === '.html') {
    // The two shared fragments are inserted into each complete HTML page at runtime.
    const content = source[file] + fragments.map(name => source[name]).join('\n');
    const ids = [...content.matchAll(/\bid\s*=\s*["']([^"']+)["']/g)].map(match => match[1]);
    if (!ids.includes(decodeURIComponent(url.hash.slice(1)))) issues.push(`${owner}: missing anchor ${reference}`);
  }
}

test('целостность сайта: все локальные ссылки, якоря, изображения, CSS, JS и шрифты существуют', async () => {
  for (const [file, content] of Object.entries(source)) {
    for (const match of content.matchAll(/\b(href|src)\s*=\s*["']([^"']+)["']/g)) {
      await checkReference(file, match[2], match[1] === 'href');
    }
  }
  for (const name of (await readdir('css')).filter(name => name.endsWith('.css'))) {
    const file = 'css/' + name;
    for (const match of (await readFile(file, 'utf8')).matchAll(/url\(\s*["']?([^\s"')]+)["']?\s*\)/g)) await checkReference(file, match[1]);
  }
  for (const icon of JSON.parse(await readFile('site.webmanifest', 'utf8')).icons) await checkReference('site.webmanifest', icon.src);
  expect(issues).toEqual([]);
});

test('целостность сайта: все CSS и JS файлы подключены, нет старых страниц-дублей и стартовой заглушки', async () => {
  const allHtml = Object.values(source).join('\n');
  for (const dir of ['css', 'js']) {
    for (const name of await readdir(dir)) {
      if (!['.css', '.js'].includes(extname(name))) continue;
      expect(allHtml, `Not connected: ${dir}/${name}`).toContain(`${dir}/${name}`);
    }
  }
  const removed = ['fee.html', 'materials.html', 'categories.html', 'contacts.html', 'dates.html', 'index.js'];
  for (const file of removed) {
    expect(htmlFiles).not.toContain(file);
    expect(allHtml).not.toContain(`"${file}"`);
  }
  expect(JSON.parse(await readFile('package.json', 'utf8'))).not.toHaveProperty('main');
});
