#!/usr/bin/env bash
# Starts an isolated, production-like FreeDev Hub for the Playwright end-to-end tests (playwright.config.js).
# - Own SQLite database (database/e2e.sqlite) and a random APP_KEY for this run: .env and dev data are untouched.
# - APP_DEBUG=false and a route cache (written to storage/framework/testing/, not bootstrap/cache/) so the
#   minified Livewire script and the APP_KEY-hashed /livewire-<hash>/ endpoints resolve exactly as in production.
# Requires built frontend assets (npm run build).
set -Eeuo pipefail
cd "$(dirname "$0")/../.."

PORT="${E2E_PORT:-8766}"
mkdir -p storage/framework/testing
export APP_ENV=e2e APP_DEBUG=false APP_URL="http://127.0.0.1:$PORT"
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
export DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/e2e.sqlite" DB_URL=
export SESSION_DRIVER=database SESSION_DOMAIN= SESSION_SECURE_COOKIE=false CACHE_STORE=database
export QUEUE_CONNECTION=sync MAIL_MAILER=array BROADCAST_CONNECTION=null
export APP_ROUTES_CACHE=storage/framework/testing/e2e-routes.php

rm -f "$DB_DATABASE" "$APP_ROUTES_CACHE"
touch "$DB_DATABASE"
php artisan migrate --force --no-interaction --quiet
php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction --quiet
php artisan tinker --execute '
    $user = App\Models\User::forceCreate(["name" => "E2E Root", "email" => "root@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $user->syncRoles([App\Enums\Role::SuperAdmin->value]);'

php artisan route:cache --quiet
php artisan system:verify-livewire

cd public
exec php -S "127.0.0.1:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
