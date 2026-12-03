#!/bin/bash
# Deploy on the server (cPanel): runs after every `git pull`.
# Usage:  bash deploy.sh            (PHP=/usr/local/bin/ea-php83 bash deploy.sh — if `php` is older than 8.3)
set -e
cd "$(dirname "$0")"

PHP="${PHP:-php}"
if ! "$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'; then
  for c in /usr/local/bin/ea-php84 /usr/local/bin/ea-php83 /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php; do
    [ -x "$c" ] && PHP="$c" && break
  done
fi
echo "PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# Composer: system, cPanel's, or a local composer.phar (downloaded once)
if command -v composer >/dev/null 2>&1; then COMPOSER="$(command -v composer)"
elif [ -x /opt/cpanel/composer/bin/composer ]; then COMPOSER=/opt/cpanel/composer/bin/composer
else
  [ -f "$HOME/composer.phar" ] || curl -sS https://getcomposer.org/installer | "$PHP" -- --install-dir="$HOME"
  COMPOSER="$HOME/composer.phar"
fi

if [ ! -f .env ]; then
  echo "!! .env не знайдено. Скопіюйте .env.example → .env, заповніть і запустіть: $PHP artisan key:generate"
  exit 1
fi

"$PHP" artisan down --retry=15 || true
trap '"$PHP" artisan up' EXIT

"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
"$PHP" artisan migrate --force
[ -L public/storage ] || "$PHP" artisan storage:link
mkdir -p public/uploads
"$PHP" artisan optimize:clear
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache
"$PHP" artisan queue:restart

echo "✓ Deploy done: $(git log -1 --format='%h %s' 2>/dev/null)"
