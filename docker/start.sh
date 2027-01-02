#!/bin/sh
set -eu

# An empty Compose value must not hide the key in Laravel's environment file.
[ -n "${APP_KEY:-}" ] || unset APP_KEY

environment_file=storage/app/.env
if [ -f .env ] && [ ! -L .env ]; then
    # Desenvolvimento (make dev): o .env é o arquivo do host montado no container e não pode virar symlink.
    if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=.' .env; then
        php artisan key:generate --force --no-interaction
    fi
elif [ ! -s "$environment_file" ]; then
    key=$(php artisan key:generate --show --no-ansi)
    (
        umask 077
        printf 'APP_KEY=%s\n' "$key" > "$environment_file.tmp"
        mv "$environment_file.tmp" "$environment_file"
    )
fi
if [ ! -f .env ] || [ -L .env ]; then
    ln -sfn "$environment_file" .env
fi

php artisan migrate --force --no-interaction
php artisan permissions:sync --no-interaction
php artisan banks:sync --if-empty --no-interaction
php artisan audit:check --no-interaction
exec "$@"
