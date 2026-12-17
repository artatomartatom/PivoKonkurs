#!/usr/bin/env python3
"""Build installable theme/plugin ZIPs; static source remains an independent prototype."""
from pathlib import Path
import re, json, shutil, zipfile, hashlib
ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'dist/wordpress'
THEME = OUT / 'rosglavpivo'
PLUGIN = OUT / 'rgp-site'
if OUT.exists(): shutil.rmtree(OUT)
OUT.mkdir(parents=True)
shutil.copytree(ROOT / 'wordpress/theme', THEME)
shutil.copytree(ROOT / 'wordpress/plugin', PLUGIN)
for folder in ['assets', 'css', 'js']:
    shutil.copytree(ROOT / folder, THEME / folder)
shutil.copyfile(ROOT / 'site.webmanifest', THEME / 'site.webmanifest')
seed = {'pages': [], 'header': (ROOT/'header.html').read_text(), 'footer': (ROOT/'footer.html').read_text()}
for slug in ['index','about','jury','registration','winners','awards','gallery','faq','legal','policy']:
    source = (ROOT / (slug+'.html')).read_text()
    body = re.search(r'<body[^>]*>(.*?)</body>', source, re.S)[1]
    body = re.sub(r'<(?:header|footer) id="(?:header|footer)\.html"></(?:header|footer)>', lambda m: '[rgp_header]' if 'header' in m[0] else '[rgp_footer]', body)
    body = re.sub(r'<script\b[^>]*>.*?</script>', '', body, flags=re.S)
    if slug == 'registration':
        body = re.sub(r'<p class="registration-demo" id="demo-notice">.*?</p>', '<p class="registration-demo" id="demo-notice">Заявка поступит в оргкомитет. Номера образцов и счёт оформляются после проверки заявки.</p>', body, flags=re.S)
        body = re.sub(r'<noscript>.*?</noscript>', '', body, flags=re.S)
        body = body.replace(' disabled data-submit-registration', ' data-submit-registration')
        body = body.replace('Демонстрация интерфейса.<br>Без отправки данных.', 'Заявка направляется в оргкомитет.')
        body = re.sub(r'Демонстрация интерфейса\s*<br>Без отправки данных\.', 'Заявка направляется в оргкомитет.', body)
        body = body.replace('Для реального участия обратитесь в оргкомитет:', 'Контакты оргкомитета:')
        body = body.replace('Демонстрационный режим', 'Заявка принята почтовым сервисом').replace('Анкета заполнена', 'Заявка передана').replace('Поля прошли проверку. <b>Данные никуда не отправлены, счёт на e-mail не выставлен.</b>', 'Заявка передана почтовому сервису. Оргкомитет проверит данные и свяжется с вами. Счёт автоматически не выставляется.')
    if slug == 'index':
        body = body.replace('<input type="checkbox" required checked>', '<input type="checkbox" name="privacy" value="1" required>')
        body = body.replace('name="files"', 'name="files[]"')
        body = body.replace('data-map data-map-lat=', 'data-map data-map-title="РОСБИОТЕХ" data-map-address="Москва, ул. Врубеля, 12" data-map-lat=')
        body = re.sub(r'<div class="captcha">.*?(?=\s*<button class="btn btn--primary form__submit")', '', body, flags=re.S)
        body = body.replace('Спасибо! Заявка отправлена — мы свяжемся с\u00a0вами в\u00a0течение рабочего дня.', 'Спасибо! Заявка передана почтовому сервису. Оргкомитет свяжется с вами после проверки.')
        body = re.sub(r'(<p class="form__note">).*?(</p>)', r'\1Заявка будет направлена в оргкомитет. Счёт автоматически не выставляется.\2', body, flags=re.S)
    if slug == 'gallery':
        body = re.sub(r'(<div class="gallery-full-grid" data-photo-grid>).*?(\s*</div>\s*<div class="gallery-end")', r'\1[rgp_gallery]\2', body, flags=re.S)
    if slug == 'policy':
        body = body.replace('Анкета регистрации работает в демонстрационном режиме и не отправляет данные на сервер. Подключение обработки заявок и необязательных сервисов требует отдельной проверки согласий и условий обработки.', 'Заявки передаются на сервер сайта и направляются в оргкомитет по электронной почте. Вложения удаляются из временного каталога после попытки отправки. Заявки не сохраняются в базе сайта. Согласия и основания обработки необходимо проверить перед публичным запуском.')
    seed['pages'].append(dict(slug=slug, title=re.search(r'<title>(.*?)</title>', source, re.S)[1], description=re.search(r'<meta name="description" content="([^"]*)"', source)[1], body_class=(re.search(r'<body class="([^"]*)"',source)[1] if re.search(r'<body class="([^"]*)"',source) else ''), content=body, styles=re.findall(r'<link rel="stylesheet" href="([^?\"]+)',source), scripts=[s for s in re.findall(r'<script src="([^?\"]+)',source) if not s.endswith('include.js')]))
seed['photos'] = json.loads((ROOT/'assets/img/gallery/manifest.json').read_text())
# JavaScript only in the WordPress package: preserve static demo and its tests.
p=THEME/'js/main.js';s=p.read_text().replace("var FORM_ENDPOINT = '';", "var FORM_ENDPOINT = window.RGPForms.endpoint;")
s=s.replace("fetch(FORM_ENDPOINT, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } })", "window.RGPForms.submit(form)")
s=s.replace("if (!FORM_ENDPOINT) { done(); return; }", "if (!FORM_ENDPOINT) { showError('Сервис отправки недоступен.'); return; }")
s=s.replace(".catch(function () {\n          showError('Не удалось отправить заявку. Позвоните по телефону 8-800-2017-226 или напишите на info@росглавпиво.рф.');", ".catch(function (error) {\n          showError(error.message || 'Не удалось отправить заявку. Повторите позже.');")
s=s.replace("new Date('2026-12-31T23:59:59+03:00')", "new Date(window.RGPFormConfig.deadline)")
s=s.replace("hintContent: 'РОСБИОТЕХ', balloonContent: 'Москва, ул. Врубеля, 12'", "hintContent: box.getAttribute('data-map-title') || '', balloonContent: box.getAttribute('data-map-address') || ''")
s=s.replace("var API_KEY = '';", "var API_KEY = window.RGPFormConfig.mapKey;")
s=s.replace("var TOTAL = Number(lb.getAttribute('data-photo-count')) || 68;", "var TOTAL = (window.rgpGallery || []).length;")
s=s.replace("return 'assets/img/gallery/' + filename(i);", "return window.rgpGallery[i - 1].full;").replace("return 'assets/img/gallery/thumbs/' + filename(i);", "return window.rgpGallery[i - 1].thumb;")
s=s.replace("if (!lb) { console.warn", "if (!lb || !(window.rgpGallery || []).length) { console.warn")
p.write_text(s)
p=THEME/'js/registration.js';s=p.read_text();s=s.replace('    // Только демонстрация: нет fetch, localStorage, писем, номеров заявки или счёта.\n    form.hidden = true;\n    success.hidden = false;\n    focusAndScroll(success);', '''    window.RGPForms.submit(form).then(function () {
      form.hidden = true;
      success.hidden = false;
      focusAndScroll(success);
    }).catch(function (error) {
      errorBox.hidden = false;
      errorsList.textContent = '';
      var item = document.createElement('li'); item.textContent = error.message;
      errorsList.appendChild(item); focusAndScroll(errorBox);
    });''');p.write_text(s)
# Page activation scripts must recognize canonical WordPress URLs, not .html aliases.
for script in (THEME/'js').glob('*.js'):
    text=script.read_text()
    text=re.sub(r"link\.getAttribute\('href'\) === '([a-z]+)\.html'", lambda m: "new URL(link.href).pathname.replace(/\\/$/, '').endsWith('/"+m[1]+"')", text)
    text=text.replace('header.offsetHeight', '(header ? header.offsetHeight : 0)')
    text=text.replace("var form = document.getElementById('entryForm');", "var form = document.getElementById('entryForm'); if (!form) return;")
    text=re.sub(r"(var dialog = document\.querySelector\([^;]+;)(?! if)", r"\1 if (!dialog) return;", text)
    text=text.replace('if (slider) {', "if (slider && slider.querySelector('[data-slide]')) {")
    script.write_text(text)
# Fail closed if future static edits break a migration replacement.
by_slug = {page['slug']: page['content'] for page in seed['pages']}
assert len(by_slug) == 10
assert all('[rgp_header]' in html and '[rgp_footer]' in html for html in by_slug.values())
assert '[rgp_gallery]' in by_slug['gallery'] and 'class="gallery-shot"' not in by_slug['gallery']
assert 'name="privacy" value="1" required' in by_slug['index'] and 'class="captcha"' not in by_slug['index']
assert 'window.RGPForms.submit(form)' in (THEME/'js/main.js').read_text()
assert 'window.RGPForms.submit(form)' in (THEME/'js/registration.js').read_text()
assert 'if (!FORM_ENDPOINT) { done(); return; }' not in (THEME/'js/main.js').read_text()
assert not re.search('Демонстрационная форма|Данные никуда не отправлены|Без отправки данных', by_slug['registration'])
assert len(seed['photos']) == 68
(THEME/'seed.json').write_text(json.dumps(seed,ensure_ascii=False,indent=2)+'\n')
for folder in [THEME, PLUGIN]:
    with zipfile.ZipFile(OUT/(folder.name+'.zip'),'w',zipfile.ZIP_DEFLATED) as z:
        for file in sorted(folder.rglob('*')):
            if file.is_file(): z.write(file,file.relative_to(OUT))
for guide in ['DEPLOY.md', 'QUICKSTART.md']:
    shutil.copyfile(ROOT/'wordpress'/guide, OUT/guide)
files = [OUT/name for name in ['rosglavpivo.zip', 'rgp-site.zip', 'QUICKSTART.md', 'DEPLOY.md']]
checksums = OUT/'SHA256SUMS.txt'
checksums.write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest() + '  ' + p.name + '\n' for p in files))
with zipfile.ZipFile(OUT/'wordpress-package.zip', 'w', zipfile.ZIP_STORED) as bundle:
    for file in files + [checksums]:
        bundle.write(file, file.name)
print('Built:', ', '.join(str(p.relative_to(ROOT)) for p in OUT.glob('*.zip')))
