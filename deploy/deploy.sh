#!/usr/bin/env bash
# FreeDev Hub — release-based production deployment.
#
# Runs on the server as the deployment user. CI pushes the tested commit to the server's bare
# repository, then runs this script from that same commit:
#   bash <(git --git-dir=/var/www/freedev-hub/repository show <sha>:deploy/deploy.sh) <sha>
# Manual run: the same command (the commit must already be in the repository).
#
# Layout: $APP_ROOT/{current -> releases/<id>, repository (bare git), releases/, shared/{.env,storage,backups}}
# Never reverses migrations; on a failed health check only the code symlink is switched back.
set -Eeuo pipefail
umask 027

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
APP_URL_HOST="${APP_URL_HOST:-hub.freedev.dev}"
# Checked through local Nginx (bypasses DNS/Cloudflare).
HEALTH_CHECK_URL="${HEALTH_CHECK_URL:-https://$APP_URL_HOST/up}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
PHP_BIN="${PHP_BIN:-$(command -v php8.4 || command -v php)}"
REPO="$APP_ROOT/repository"
SHARED="$APP_ROOT/shared"
RELEASES="$APP_ROOT/releases"

SHA="${1:-}"
log() { printf '[deploy %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
fail() { log "ERROR: $*"; exit 1; }

[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || fail "usage: deploy.sh <full 40-character commit sha>"
[[ "$(id -u)" -ne 0 ]] || fail "do not run as root"
[[ -f "$SHARED/.env" ]] || fail "$SHARED/.env is missing (see docs/DEPLOYMENT.md)"
# Never generate or replace the APP_KEY: it encrypts stored secrets and sessions.
grep -Eq '^APP_KEY=base64:.+' "$SHARED/.env" || fail "APP_KEY is not set in shared/.env"
git --git-dir="$REPO" cat-file -e "$SHA^{commit}" 2>/dev/null || fail "commit $SHA is not in $REPO"

# One deployment (or rollback) at a time.
exec 9>"$APP_ROOT/.deploy.lock"
flock -n 9 || fail "another deployment or rollback is running"

RELEASE_ID="$(date -u +%Y%m%d%H%M%S)-${SHA:0:12}"
RELEASE="$RELEASES/$RELEASE_ID"
PREVIOUS="$(readlink -e "$APP_ROOT/current" 2>/dev/null || true)"
MAINTENANCE=0

cleanup_failed() {
    local code=$?
    if [[ $code -ne 0 ]]; then
        # The maintenance flag lives in shared storage: lift it so the previous code keeps serving.
        [[ $MAINTENANCE -eq 1 ]] && (cd "$RELEASE" && "$PHP_BIN" artisan up >/dev/null 2>&1 || true)
        [[ "$(readlink -e "$APP_ROOT/current" 2>/dev/null)" != "$RELEASE" ]] && rm -rf "$RELEASE"
        log "deployment FAILED (exit $code); live release: $(readlink -e "$APP_ROOT/current" 2>/dev/null || echo none)"
    fi
}
trap cleanup_failed EXIT

log "preparing release $RELEASE_ID"
mkdir -p "$RELEASE"
git --git-dir="$REPO" archive "$SHA" | tar -x -C "$RELEASE"
echo "$SHA" > "$RELEASE/REVISION"

# Persistent state lives in shared/.
rm -rf "$RELEASE/storage"
ln -s "$SHARED/storage" "$RELEASE/storage"
ln -s "$SHARED/.env" "$RELEASE/.env"

cd "$RELEASE"
log "installing PHP dependencies"
COMPOSER_BIN="$(command -v composer)" || fail "composer not found"
"$PHP_BIN" "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress --quiet

log "building frontend assets"
npm ci --include=dev --no-audit --no-fund --silent
npm run build --silent
rm -rf node_modules

# Config/route/view/event caches are per release; build them before downtime.
"$PHP_BIN" artisan optimize --quiet
"$PHP_BIN" artisan storage:link --force --quiet >/dev/null 2>&1 || true

log "maintenance mode and pre-deployment backup"
"$PHP_BIN" artisan down --retry=15 --quiet
MAINTENANCE=1
PHP_BIN="$PHP_BIN" bash "$RELEASE/deploy/backup.sh" pre-deploy

log "migrations and reference data"
"$PHP_BIN" artisan migrate --force --no-interaction
# Reference data only (idempotent); demo seeders are never run in production.
for seeder in RolesAndPermissionsSeeder EvaluationTemplateSeeder ResourceCategorySeeder; do
    "$PHP_BIN" artisan db:seed --class="$seeder" --force --no-interaction --quiet
done

log "activating release"
ln -sfn "$RELEASE" "$APP_ROOT/current.next"
mv -Tf "$APP_ROOT/current.next" "$APP_ROOT/current"
"$PHP_BIN" artisan up --quiet
MAINTENANCE=0
"$PHP_BIN" artisan queue:restart --quiet

log "local health check"
healthy=0
for _ in 1 2 3 4 5 6; do
    if curl -fsS -o /dev/null --max-time 10 --resolve "$APP_URL_HOST:443:127.0.0.1" "$HEALTH_CHECK_URL"; then
        healthy=1; break
    fi
    sleep 5
done

if [[ $healthy -ne 1 ]]; then
    if [[ -n "$PREVIOUS" && -d "$PREVIOUS" ]]; then
        log "health check failed; switching code back to $(basename "$PREVIOUS") (database migrations are NOT reversed)"
        ln -sfn "$PREVIOUS" "$APP_ROOT/current.next"
        mv -Tf "$APP_ROOT/current.next" "$APP_ROOT/current"
        (cd "$PREVIOUS" && "$PHP_BIN" artisan queue:restart --quiet || true)
    fi
    fail "health check failed for release $RELEASE_ID"
fi

log "pruning releases (keeping $KEEP_RELEASES)"
CURRENT="$(readlink -e "$APP_ROOT/current")"
ls -1d "$RELEASES"/*/ 2>/dev/null | sed 's#/$##' | sort -r | tail -n +"$((KEEP_RELEASES + 1))" | while read -r old; do
    [[ "$old" == "$CURRENT" || "$old" == "$PREVIOUS" ]] || rm -rf "$old"
done

log "deployed $SHA as release $RELEASE_ID"
