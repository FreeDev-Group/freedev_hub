#!/usr/bin/env bash
# FreeDev Hub — deployment steps, run from the release directory.
set -euo pipefail

composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci && npm run build

php artisan down --retry=30 || true
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=EvaluationTemplateSeeder --force
php artisan db:seed --class=ResourceCategorySeeder --force
php artisan storage:link || true
php artisan optimize
php artisan queue:restart
php artisan up
