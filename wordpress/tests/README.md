# Проверки WordPress-пакета

## Проверено

На WordPress **6.8.3**, PHP **8.3**, SQLite (WordPress Playground):

- 29 PHP-assertions: импорт 10 страниц/68 фото, повторный импорт без потери правок и дубликатов, обязательные поля, согласия, образцы, e-mail-инъекции, длины/массивы, реквизиты, отказ/успех транспорта, смена получателя, очистка временных файлов.
- 55 браузерные/HTTP-проверки: все страницы `.html`, загрузка изображений, галереи, реальный multipart двух форм с вложениями, отказ транспорта без ложного успеха и потери данных, nonce, запрещённый файл, ограничение попыток, запрет анонимного редактирования, визуальное сохранение, порядок фото, смена получателя и даты таймера, ширины 390/768/1440, отсутствие JS-ошибок.
- 22 существующих регрессионных теста статического прототипа (`gallery`, `latest-revisions`, `site-integrity`) также прошли. Статические HTML/CSS/JS/ассеты миграция не меняет.
- Синтаксическая проверка всех сгенерированных JS через `node --check`, сборка Python и `git diff --check`.

**Почта в тестах перехватывается `pre_wp_mail`. Внешних писем тест не отправляет.** Проверяется вызов WordPress с нужным получателем и существующими вложениями, ответ при отказе и удаление файлов после отправки. Реальный SMTP, MySQL хостинга, воспроизведение внешних MP4, доступность внешних PDF и работа внешнего API карты в этой среде не подтверждены. Финальная проверка на целевом хостинге обязательна. Тестовая версия WP — не рекомендация устанавливать устаревший релиз: на хостинг ставьте актуальный стабильный WordPress и повторите приёмочные проверки.

## Воспроизведение локально

Нужны Node.js 22+, Python 3 и Chromium/Playwright. Исходники тестов **не входят** в установочные ZIP.

```sh
npm ci
npm install --prefix .cache/wp-runtime --no-audit --no-fund @wp-playground/cli
python3 scripts/build-wordpress.py
```

Подготовьте чистый распакованный WordPress в `.cache/wp-runtime/core/WordPress-6.8.3/` (официальное зеркало: `https://github.com/WordPress/WordPress/archive/refs/tags/6.8.3.zip`). Для среды со свободным доступом к wordpress.org можно использовать загрузку WordPress самим Playground вместо mount-before-install.

**Только в одноразовой локальной тестовой установке**, никогда не на публичном/боевом сайте:

1. Создайте каталог `wp-content/mu-plugins` внутри этого WordPress; скопируйте туда `mail-capture.php`.
2. Скопируйте `php-tests.php` в корень тестового WordPress как `rgp-tests.php`.
3. После первоначальной установки добавьте `define('RGP_TESTING', true);` в тестовый `wp-config.php` до загрузки `wp-settings.php`. Без этой константы тестовые эндпоинты/перехватчик отключены. Это не production-функция; эндпоинт намеренно позволяет менять тестовый пароль и перехват почты без авторизации.
4. Запустите (пути mount должны быть абсолютными):

```sh
node .cache/wp-runtime/node_modules/@wp-playground/cli/cli.js server \
  --wordpress-install-mode=install-from-existing-files-if-needed \
  --port=9400 --workers=2 \
  --mount-before-install="$PWD/.cache/wp-runtime/core/WordPress-6.8.3:/wordpress" \
  --mount="$PWD/dist/wordpress/rosglavpivo:/wordpress/wp-content/themes/rosglavpivo" \
  --mount="$PWD/dist/wordpress/rgp-site:/wordpress/wp-content/plugins/rgp-site" \
  --blueprint=wordpress/tests/blueprint.json
```

В отдельном терминале:

```sh
PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=/path/to/chromium node wordpress/tests/browser.mjs
```

Если Chromium установлен стандартно через Playwright, укажите его реальный путь через эту переменную. `WP_TEST_URL` по умолчанию `http://127.0.0.1:9400`. Тест рассчитан на чистую установку с 68 исходными фотографиями и пользователем `admin` (ID 1); **он сбрасывает пароль этого пользователя** и временно меняет тестовый получатель. Не запускайте на пользовательской БД! Импорт выполняется blueprint до старта HTTP-проверок. Для проверки с нуля удаляйте только одноразовую тестовую БД/uploads, не данные сайта.

После тестов остановите процесс, удалите одноразовую установку с тестовыми эндпоинтами. Не переносите её БД или файлы на хостинг. Развёртывание — из `rosglavpivo.zip` и `rgp-site.zip` на чистый WordPress по `../QUICKSTART.md`.
