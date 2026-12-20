#!/usr/bin/env bash
# Starts an isolated, production-like FreeDev Hub for the Playwright end-to-end tests (playwright.config.js).
# - Own SQLite database (database/e2e.sqlite) and a random APP_KEY for this run: .env and dev data are untouched.
# - APP_DEBUG=false and a route cache (written to storage/framework/testing/, not bootstrap/cache/) so the
#   minified Livewire script and the APP_KEY-hashed /livewire-<hash>/ endpoints resolve exactly as in production.
# - FreeDev AI: enabled against a fake Ollama (tests/e2e/fake-ollama.php), answered by a real worker on the
#   dedicated `ai` queue, like production.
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
OLLAMA_PORT="${E2E_OLLAMA_PORT:-8767}"
export AI_ENABLED=true AI_BASE_URL="http://127.0.0.1:$OLLAMA_PORT" AI_QUEUE_CONNECTION=ai

rm -f "$DB_DATABASE" "$APP_ROUTES_CACHE"
touch "$DB_DATABASE"
php artisan migrate --force --no-interaction --quiet
php artisan db:seed --class=RolesAndPermissionsSeeder --force --no-interaction --quiet
php artisan db:seed --class=MentorshipReferenceSeeder --force --no-interaction --quiet
php artisan tinker --execute '
    $user = App\Models\User::forceCreate(["name" => "E2E Root", "email" => "root@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $user->syncRoles([App\Enums\Role::SuperAdmin->value]);
    $mentee = App\Models\User::forceCreate(["name" => "E2E Mentee", "email" => "mentee@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $mentee->syncRoles([App\Enums\Role::Mentee->value]);
    $mentor = App\Models\User::forceCreate(["name" => "E2E Mentor", "email" => "mentor@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $mentor->syncRoles([App\Enums\Role::Mentor->value]);
    $admin = App\Models\User::forceCreate(["name" => "E2E Admin", "email" => "admin@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $admin->syncRoles([App\Enums\Role::Admin->value]);
    // Dedicated pair for mentorship meetings (meetings.spec.js), so other specs keep an unassigned mentor.
    $coach = App\Models\User::forceCreate(["name" => "E2E Coach", "email" => "coach@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $coach->syncRoles([App\Enums\Role::Mentor->value]);
    $learner = App\Models\User::forceCreate(["name" => "E2E Learner", "email" => "learner@e2e.test", "password" => "e2e-password-123", "locale" => "en", "is_active" => true, "activated_at" => now()]);
    $learner->syncRoles([App\Enums\Role::Mentee->value]);
    App\Models\Mentorship::create(["mentor_id" => $coach->id, "mentee_id" => $learner->id, "started_at" => now()]);'

php artisan route:cache --quiet
php artisan system:verify-livewire

# Fake Ollama and the AI queue worker live as long as this script.
trap 'kill $(jobs -p) 2>/dev/null || true' EXIT
php -S "127.0.0.1:$OLLAMA_PORT" tests/e2e/fake-ollama.php >/dev/null 2>&1 &
php artisan queue:work ai --queue=ai --sleep=1 --tries=1 --quiet &

cd public
php -S "127.0.0.1:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
