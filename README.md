# Spiti.estate (колишній learnician.com) — каталог новобудов (Laravel 13 + MySQL)

Каталог нерухомості Кіпру й Казахстану (EN/UK/RU). Скрапер сам знаходить нові об'єкти на сайтах забудовників, оновлює ціни й статуси та знімає з продажу те, що зникло.

## Що всередині

| Частина | Де |
|---|---|
| Публічний сайт (старі URL збережено: `/cyprus/en/property/512-…`, `/cyprus/uk/city/pafos-ukr`, `/cyprus/en/properties/developers/477-property-gallery`) | `routes/web.php`, `app/Http/Controllers`, `resources/views` |
| Адмінка `/admin` (вхід `/login`) | `app/Http/Controllers/Admin`, `resources/views/admin` |
| Скрапер | `app/Scraping`, `app/Jobs`, `routes/console.php` |
| Схема БД | `database/migrations` |
| Довідники (країни, міста зі старими slug, типи, 19 забудовників, сторінки) | `database/seeders/DatabaseSeeder.php` |

## Встановлення на cPanel

Потрібно: PHP **8.3+** (cPanel → *Select PHP Version*; розширення `pdo_mysql`, `mbstring`, `intl`, `dom`, `curl`, `zip`, `fileinfo`), MySQL 5.7+/MariaDB 10.3+.

1. **База даних.** cPanel → *MySQL Databases*: створіть базу й користувача, дайте йому ALL PRIVILEGES.
2. **Файли.** Завантажте архів у домашню теку (не в `public_html`) і розпакуйте. Вийде `/home/USER/learnician`.
3. **Корінь сайту.** cPanel → *Domains* → learnician.com → *Document Root* = `learnician/public`.
   Якщо корінь змінити не можна: скопіюйте вміст `learnician/public/` у `public_html/`, а в `public_html/index.php` замініть `__DIR__.'/../` на `__DIR__.'/../learnician/` (два місця).
4. **Налаштування.** Скопіюйте `.env.example` → `.env` і заповніть `DB_*`, `MAIL_*`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `LEADS_NOTIFY_EMAIL`.
5. **Ініціалізація.** cPanel → *Terminal* (або SSH):
   ```bash
   cd ~/learnician
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   chmod -R 775 storage bootstrap/cache
   ```
   Терміналу немає? Напишіть, і я додам одноразову сторінку `/install`.
6. **Cron.** cPanel → *Cron Jobs* → *Once Per Minute*:
   ```
   cd /home/USER/learnician && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
   ```
   Шлях до PHP 8.3 на вашому хостингу може відрізнятися (наприклад, `/opt/cpanel/ea-php83/root/usr/bin/php`).
   Цей один рядок запускає все: раз на годину ставить у чергу джерела, яким настав час, а щохвилини ~55 с обробляє чергу (supervisor не потрібен).

`vendor/` уже в архіві, тож Composer на хостингу не потрібен. Якщо Composer є: `composer install --no-dev -o`.

## Домен

Основний домен — `APP_URL` (https://spiti.estate). Старі домени з `LEGACY_HOSTS` (learnician.com, www, new) і `www.spiti.estate`
відповідають 301 на ту саму сторінку основного домену (middleware `CanonicalHost`), тож посилання й позиції в Google переходять постранично.
Назва в заголовках/логотипі/листах — `APP_BRAND`. Абсолютні посилання на старий домен у текстах: `php artisan content:replace-domain [--dry-run]`.

## Деплой через git (рекомендовано)

Репозиторій на GitHub (приватний) → сервер клонує його в `~/learnician` → після кожного `git pull` запускається `deploy.sh`
(composer install, міграції, кеші, перезапуск черги; сайт на ці секунди в режимі обслуговування).

- `public/build` комітиться: перед комітом змін у CSS/JS виконайте `npm run build` локально (Node на хостингу не потрібен).
- `vendor/` і `.env` у git не потрапляють; `deploy.sh` сам ставить залежності Composer.
- Оновлення сайту: локально `git push`, на сервері `cd ~/learnician && git pull && bash deploy.sh`
  (або cPanel → *Git Version Control* → *Manage* → *Pull or Deploy* → *Update from Remote*, потім *Deploy HEAD Commit*; лог — `storage/logs/deploy.log`).

## AI-рерайт описів (Gemini)

Описи об'єктів і проєктів, які приходять від забудовників, переписуються в унікальний текст усіма мовами ринку
(Кіпр: en/uk/ru/he) моделлю `gemini-2.5-flash-lite` — один запит на об'єкт, ≈ $0.001.
Оригінал лишається в `description` (його оновлює скрапер), рерайт — у `description_ai`, і саме він показується на сайті.
Коли оригінал змінюється, об'єкт переписується знову; поставте «Locked» у формі об'єкта, щоб зберегти ручні правки.
Юніти проєкту з тим самим описом показують рерайт проєкту (без окремих запитів).

- `.env`: `GEMINI_API_KEY=…` (aistudio.google.com/apikey), `AI_REWRITE_AUTO=true` — щогодини до `AI_REWRITE_BATCH` об'єктів.
- Адмінка → **AI descriptions**: статистика, вартість за 30 днів, «Run now», «Try one listing».
- Усі об'єкти одного забудовника/агенції: адмінка → AI descriptions → «Rewrite all listings of a developer» (у фоні через cron, ~5 об'єктів/хв; «also redo» — переписати й уже переписані).
- Консоль: `php artisan descriptions:rewrite [--type=project] [--limit=20] [--id=project:12] [--developer=745-olias-homes --force] [--dry-run]`.

## Як працює скрапер

```
cron → scrape:due → StartScrapeRun ─ Discovery (sitemap / сторінки-списки / список URL)
                                   └ ScrapeUrls × N (по 5 URL, пауза 1.5 с між запитами, robots.txt)
                                        └ Extractor: правила з адмінки → JSON-LD → OpenGraph → «Мітка: значення»
                                   └ FinishScrapeRun: що не знайдено N прогонів поспіль → «знято з продажу»
```

- **Нове** → *Адмінка → Moderation → New listings*. Місто, тип і проєкт визначаються автоматично (за назвою/адресою й аліасами міст). Можна виправити, після чого натиснути *Approve & next*. Є масове схвалення.
- **Зміни** (ціна, статус, фото, опис) застосовуються автоматично й пишуться в *Change log*. Якщо для джерела вимкнути *Apply updates automatically*, зміни чекатимуть у вкладці *Changes to review*.
- **Зникло з сайту** `missing_threshold` разів поспіль (типово 3) → об'єкт видаляється з каталогу, а його старі URL (усіма мовами) віддають **301 на сторінку забудовника**. Те саме відбувається при видаленні вручну в адмінці. Якщо об'єкт повернеться на сайт забудовника, він знову з'явиться в модерації.
- **Захист від збоїв:** якщо прогін знайшов менше половини URL від попереднього або >30% помилок (сайт упав чи змінив верстку), нічого не знімається з продажу, а прогін позначається `partial`.

### Підключення нового забудовника

*Адмінка → Sources → New* (або *+ add* біля забудовника):
1. Base URL і Discovery. Найпростіше — sitemap з фільтром `include` (regex по URL сторінок об'єктів).
2. Натисніть **Test**: побачите знайдені URL і дані з першої сторінки. Нічого не зберігається.
3. Якщо якесь поле не визначилося, додайте правило в *Extraction* (шпаргалка праворуч у формі). Наприклад: `{"price": ".price", "bedrooms": {"label": "Bedrooms"}}`.
4. Увімкніть *Active*.

Для 7 забудовників, у яких відомий сайт, джерела вже створено, але вимкнено. Їх треба перевірити кнопкою Test і ввімкнути.

### Команди

```bash
php artisan scrape:run 7          # прогнати джерело #7 одразу, з виводом прогресу
php artisan scrape:run 7 --queue  # поставити в чергу
php artisan scrape:due            # поставити в чергу всі, яким настав час
php artisan test                  # тести (скрапер, URL, модерація)
```

## Імпорт блогу зі старого сайту

```bash
php artisan blog:import-old --dry-run          # показати, що буде імпортовано
php artisan blog:import-old                    # імпортувати всі блоги (CY en/uk/ru, KZ ru)
php artisan blog:import-old --update           # повторно оновити вже імпортовані пости
php artisan blog:import-old --exclude="/nude|deepnude|undress/i"   # пропустити пости за slug/назвою
```
Запускати, **поки старий сайт ще працює** (команда читає живий learnician.com). URL постів не змінюються
(`/cyprus/en/blog/{slug}`), дата береться з «Published On», картинки завантажуються в `public/uploads/blog/`,
внутрішні посилання стають відносними. У постах-калькуляторах (з полями вводу) скрипти зберігаються, в інших — вирізаються.

## Редиректи (Адмінка → SEO → Redirects)

- **Redirects** — ручні правила: точний шлях, розділ (`/old/*` → `/new/$1`) або regex. Коди 301/302/307/308, лічильник переходів, масовий імпорт списком, експорт у CSV, перевірка «куди веде URL».
- **404 log** — усі адреси, які віддали 404 (з кількістю й звідки прийшли). Кнопка «Redirect…» створює правило одним кліком, після чого запис зникає з логу. Це головний інструмент після переїзду зі старого сайту.
- **Deleted listings** — автоматичні 301 для видалених об'єктів/проєктів (ведуть на забудовника). Ручне правило для тієї самої адреси має пріоритет.

Правила перевіряються до маршрутизації, тому працюють і для адрес, яких на новому сайті немає. Адмінка (`/admin`, `/login`) ніколи не перенаправляється.

## Розробка локально

```bash
cp .env.example .env   # APP_ENV=local, APP_DEBUG=true, свої DB_*
composer install && npm install
php artisan key:generate && php artisan migrate --seed
php artisan db:seed --class=DemoSeeder   # демо-об'єкти
npm run build && php artisan serve
```
CSS/JS зібрано в `public/build`. Після зміни шаблонів чи стилів виконайте `npm run build` і завантажте `public/build`.
