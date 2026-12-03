#!/bin/bash
# Deploy on the server (cPanel): runs after every `git pull`.
# Usage:  bash deploy.sh            (PHP=/usr/local/bin/ea-php83 bash deploy.sh — if `php` is older than 8.3)
set -e
cd "$(dirname "$0")"

PHP="${PHP:-php}"
if ! "$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
  # non-interactive shells on cPanel/CloudLinux often get an old default `php`
  for c in /usr/local/php84/bin/php /usr/local/php83/bin/php /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php \
           /usr/local/bin/ea-php84 /usr/local/bin/ea-php83 \
           /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php \
           /usr/local/bin/php84 /usr/local/bin/php83 /usr/bin/php84 /usr/bin/php83; do
    [ -x "$c" ] && "$c" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null && PHP="$c" && break
  done
fi
if ! "$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then
  echo "!! PHP 8.3+ не знайдено. Запустіть так: PHP=/шлях/до/php84 bash deploy.sh"; exit 1
fi
echo "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# Own composer.phar (system `composer` may be bound to an old PHP)
COMPOSER="$HOME/composer.phar"
if [ ! -f "$COMPOSER" ]; then
  curl -sS https://getcomposer.org/installer | "$PHP" -- --install-dir="$HOME" --filename=composer.phar
fi

if [ ! -f .env ]; then
  echo "!! .env не знайдено. Скопіюйте .env.example → .env, заповніть і запустіть: $PHP artisan key:generate"
  exit 1
fi

"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

# First deploy: generate APP_KEY if it's empty
if ! grep -qE '^APP_KEY=.+' .env; then
  "$PHP" artisan key:generate --force
fi

"$PHP" artisan down --retry=15 || true
trap '"$PHP" artisan up' EXIT
"$PHP" artisan optimize:clear   # drop cached config so fresh .env values are used
"$PHP" artisan migrate --force
[ -L public/storage ] || "$PHP" artisan storage:link
mkdir -p public/uploads
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan queue:restart

echo "✓ Deploy done: $(git log -1 --format='%h %s' 2>/dev/null)"
