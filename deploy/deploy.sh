#!/usr/bin/env bash
# FreeDev Hub — release-based production deployment (Debian 12, PHP 8.4, MariaDB 10.11).
#
# Runs on the server as the deployment user. CI pushes the tested commit to the server's bare
# repository, then runs this script from that same commit:
#   bash <(git --git-dir=/var/www/freedev-hub/repository show <sha>:deploy/deploy.sh) <sha>
#   bash <(git --git-dir=/var/www/freedev-hub/repository show <sha>:deploy/deploy.sh) --check
# --check verifies every prerequisite and changes nothing.
#
# Layout: $APP_ROOT/{current -> releases/<id>, repository (bare git), releases/, shared/{.env,storage,backups}}
# Never reverses migrations; on a failed health check only the code symlink is switched back.
set -Eeuo pipefail
umask 027

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
APP_URL_HOST="${APP_URL_HOST:-hub.freedev.dev}"
# Checked through local Nginx (bypasses DNS/Cloudflare): /up and the Livewire assets (deploy/healthcheck.sh).
HEALTH_CHECK_BASE="${HEALTH_CHECK_BASE:-https://$APP_URL_HOST}"
HEALTH_CHECK_URL="$HEALTH_CHECK_BASE/up"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
# PHP 8.4 is always called explicitly; the system default `php` is never used.
PHP_BIN="${PHP_BIN:-/usr/bin/php8.4}"
COMPOSER_BIN="${COMPOSER_BIN:-/usr/local/bin/composer-freedev}"
SUPERVISORCTL="${SUPERVISORCTL:-sudo -n /usr/bin/supervisorctl}"
WORKERS="freedev-hub-worker:*"
# FreeDev AI generations (dedicated queue). Optional: a missing AI worker only warns.
AI_WORKERS="freedev-hub-ai-worker:*"
REPO="$APP_ROOT/repository"
SHARED="$APP_ROOT/shared"
RELEASES="$APP_ROOT/releases"

log() { printf '[deploy %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
fail() { log "ERROR: $*"; exit 1; }
env_value() { grep -E "^$1=" "$SHARED/.env" | tail -1 | cut -d= -f2- | sed -E "s/^\"(.*)\"\$/\\1/; s/^'(.*)'\$/\\1/"; }

# Read-only APP_KEY check before any dependency is installed: 'base64:' prefix, strict base64 and the
# decoded length required by the cipher in config/app.php (AES-256-CBC = 32 bytes). The key is passed
# on stdin (never in argv or output) and is never generated, rotated or rewritten.
app_key_problem() {
    env_value APP_KEY | "$PHP_BIN" -r '
        $k = trim(stream_get_contents(STDIN));
        if ($k === "") { echo "APP_KEY is empty"; exit(1); }
        if (strncmp($k, "base64:", 7) !== 0) { echo "APP_KEY lacks the base64: prefix"; exit(1); }
        $d = base64_decode(substr($k, 7), true);
        if ($d === false) { echo "APP_KEY is not valid base64"; exit(1); }
        if (strlen($d) !== 32) { echo "APP_KEY decodes to ".strlen($d)." bytes; AES-256-CBC requires 32"; exit(1); }'
}

# Queue workers: graceful restart through the cache (every worker, the AI worker included, exits after its
# current job and Supervisor restarts it from the new `current`), then make sure Supervisor runs them
# (sudoers allows only status/start/stop/restart of these program groups, see deploy/sudoers).
ensure_workers() {
    "$PHP_BIN" artisan queue:restart --quiet
    local group label
    for group in "$WORKERS" "$AI_WORKERS"; do
        [[ "$group" == "$AI_WORKERS" ]] && label="AI queue worker" || label="queue workers"
        if ! $SUPERVISORCTL status "$group" >/dev/null 2>&1; then
            $SUPERVISORCTL start "$group" >/dev/null 2>&1 || true
            sleep 3
        fi
        if $SUPERVISORCTL status "$group" >/dev/null 2>&1; then
            log "$label running"
        else
            echo "::warning::$label not running: check 'supervisorctl status $group' and /etc/sudoers.d/freedev-hub (re-run deploy/setup-server.sh as root to install it)"
            log "WARNING: $label not running"
        fi
    done
}

preflight() {
    local errors=0
    ok() { printf '  [ok]   %s\n' "$*"; }
    ko() { printf '  [FAIL] %s\n' "$*"; errors=$((errors + 1)); }
    info() { printf '  [info] %s\n' "$*"; }

    log "preflight on $(hostname) as $(id -un)"
    [[ "$(id -u)" -ne 0 ]] && ok "not running as root" || ko "must not run as root"
    if [[ -x "$PHP_BIN" ]] && "$PHP_BIN" -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4 ? 0 : 1);'; then
        ok "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;') ($PHP_BIN)"
        local missing
        missing="$("$PHP_BIN" -r 'echo implode(" ", array_diff(["pdo_mysql","mbstring","xml","curl","zip","bcmath","intl","gd","openssl","tokenizer","fileinfo"], get_loaded_extensions()));')"
        [[ -z "$missing" ]] && ok "PHP extensions" || ko "missing PHP 8.4 extensions: $missing"
    else
        ko "PHP 8.4 not found at $PHP_BIN"
    fi
    [[ -x "$COMPOSER_BIN" ]] && "$PHP_BIN" "$COMPOSER_BIN" --version >/dev/null 2>&1 \
        && ok "Composer ($COMPOSER_BIN via PHP 8.4)" || ko "Composer not runnable: $PHP_BIN $COMPOSER_BIN"
    local node_major
    node_major="$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)"
    [[ -n "$node_major" && "$node_major" -ge 20 ]] && command -v npm >/dev/null \
        && ok "Node.js $(node -v), npm $(npm -v)" || ko "Node.js >= 20 and npm required in PATH"
    for cmd in git tar curl flock gzip sha256sum; do command -v "$cmd" >/dev/null || ko "missing command: $cmd"; done
    command -v mariadb-dump >/dev/null || command -v mysqldump >/dev/null && ok "dump client" || ko "mariadb-dump not installed"
    [[ -d "$REPO" ]] && git --git-dir="$REPO" rev-parse --is-bare-repository >/dev/null 2>&1 && ok "bare repository" || ko "$REPO is not a bare git repository"
    [[ -w "$RELEASES" ]] && ok "releases/ writable" || ko "$RELEASES missing or not writable"
    [[ -w "$SHARED/storage/logs" && -w "$SHARED/storage/framework/views" ]] && ok "shared/storage writable" || ko "shared/storage not writable by $(id -un)"
    [[ -w "$SHARED/backups" ]] && ok "shared/backups writable" || ko "$SHARED/backups missing or not writable"
    if [[ -r "$SHARED/.env" ]]; then
        ok "shared/.env readable"
        local key_problem
        key_problem="$(app_key_problem)" && ok "APP_KEY valid for AES-256-CBC" \
            || ko "$key_problem (restore the original key; never generate a new one for an existing install)"
        [[ "$(env_value APP_ENV)" == production ]] && ok "APP_ENV=production" || ko "APP_ENV must be production"
        [[ "$(env_value APP_DEBUG)" == false ]] && ok "APP_DEBUG=false" || ko "APP_DEBUG must be false"
        [[ "$(env_value DB_CONNECTION)" == mysql ]] && ok "DB_CONNECTION=mysql" || ko "DB_CONNECTION must be mysql"
        for k in SESSION_DRIVER QUEUE_CONNECTION CACHE_STORE; do
            [[ "$(env_value "$k")" == database ]] && ok "$k=database" || ko "$k must be database"
        done
        [[ "$(stat -c %a "$SHARED/.env")" =~ ^[0-7][04]0$ ]] && ok ".env not world-readable" || ko ".env permissions too open ($(stat -c %a "$SHARED/.env"))"
    else
        ko "$SHARED/.env missing or unreadable"
    fi
    if [[ -r "$SHARED/.backup.my.cnf" ]]; then
        local cli; cli="$(command -v mariadb || command -v mysql || true)"
        [[ -n "$cli" ]] && "$cli" --defaults-extra-file="$SHARED/.backup.my.cnf" -NBe 'SELECT 1' "$(env_value DB_DATABASE)" >/dev/null 2>&1 \
            && ok "database reachable with backup credentials" || ko "cannot connect to $(env_value DB_DATABASE) with shared/.backup.my.cnf"
    else
        ko "$SHARED/.backup.my.cnf missing"
    fi
    sudo -n -l /usr/bin/supervisorctl status "$WORKERS" >/dev/null 2>&1 \
        && ok "restricted sudo for queue workers" || ko "sudoers rule missing (deploy/sudoers -> /etc/sudoers.d/freedev-hub)"
    $SUPERVISORCTL status "$WORKERS" >/dev/null 2>&1 && ok "queue workers running" || info "queue workers not running (started by the first deployment)"
    # FreeDev AI worker: optional until deploy/setup-server.sh installed it (the module is off by default).
    if sudo -n -l /usr/bin/supervisorctl status "$AI_WORKERS" >/dev/null 2>&1; then
        $SUPERVISORCTL status "$AI_WORKERS" >/dev/null 2>&1 && ok "AI queue worker running" || info "AI queue worker not running (started by the next deployment)"
    else
        info "AI queue worker not installed: re-run deploy/setup-server.sh as root before enabling FreeDev AI"
    fi
    if curl -fsS -o /dev/null --max-time 10 --resolve "$APP_URL_HOST:443:127.0.0.1" "$HEALTH_CHECK_URL"; then
        ok "local HTTPS health check (/up)"
        # Livewire endpoints of the live release (hashed from APP_KEY; stale after a key change without re-caching).
        if [[ -f "$APP_ROOT/current/deploy/healthcheck.sh" ]]; then
            HEALTH_RESOLVE=127.0.0.1 bash "$APP_ROOT/current/deploy/healthcheck.sh" "$HEALTH_CHECK_BASE" >/dev/null 2>&1 \
                && ok "live release: Livewire script and update endpoints" \
                || ko "live release: Livewire endpoints broken (stale route cache after an APP_KEY/APP_DEBUG change: redeploy, or in current/ run artisan config:cache and route:cache; see docs/DEPLOYMENT.md)"
        else
            info "live release predates deploy/healthcheck.sh; Livewire endpoints not checked"
        fi
    elif curl -sS -o /dev/null --max-time 10 --resolve "$APP_URL_HOST:443:127.0.0.1" "https://$APP_URL_HOST/" 2>/dev/null; then
        info "TLS/Nginx answer locally; application not deployed yet or unhealthy"
    else
        ko "no valid HTTPS answer from local Nginx for $APP_URL_HOST (vhost or certificate)"
    fi
    info "free disk: $(df -h "$APP_ROOT" | awk 'NR==2 {print $4}')"
    info "current release: $(basename "$(readlink -e "$APP_ROOT/current" 2>/dev/null || echo none)")"

    ((errors == 0)) || fail "preflight found $errors problem(s)"
    log "preflight passed"
}

if [[ "${1:-}" == "--check" ]]; then preflight; exit 0; fi

SHA="${1:-}"
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || fail "usage: deploy.sh <full 40-character commit sha> | --check"
[[ "$(id -u)" -ne 0 ]] || fail "do not run as root"
[[ -x "$PHP_BIN" ]] && "$PHP_BIN" -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4 ? 0 : 1);' || fail "PHP 8.4 required at $PHP_BIN"
[[ -x "$COMPOSER_BIN" ]] || fail "Composer not found at $COMPOSER_BIN"
[[ -f "$SHARED/.env" ]] || fail "$SHARED/.env is missing (see docs/DEPLOYMENT.md)"
# Never generate or replace the APP_KEY: it encrypts stored secrets and sessions.
KEY_PROBLEM="$(app_key_problem)" || fail "invalid APP_KEY in shared/.env: $KEY_PROBLEM"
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
log "installing PHP dependencies (PHP $("$PHP_BIN" -r 'echo PHP_VERSION;'))"
"$PHP_BIN" "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress --quiet

# Gate before downtime, migrations and activation: Laravel must accept the key and resolve its encrypter.
log "verifying encryption key"
"$PHP_BIN" artisan system:verify-encryption --no-interaction || fail "encryption validation failed; release not activated"

log "building frontend assets"
npm ci --include=dev --no-audit --no-fund --silent
npm run build --silent
rm -rf node_modules

# Config/route/view/event caches are per release; build them before downtime.
"$PHP_BIN" artisan optimize --quiet
# Livewire 4 endpoints are hashed from APP_KEY: the cached routes must match the key pages will render.
"$PHP_BIN" artisan system:verify-livewire --no-interaction || fail "Livewire endpoints do not match the route cache; release not activated"
"$PHP_BIN" artisan storage:link --force --quiet >/dev/null 2>&1 || true

log "maintenance mode and pre-deployment backup"
"$PHP_BIN" artisan down --retry=15 --quiet
MAINTENANCE=1
bash "$RELEASE/deploy/backup.sh" pre-deploy

log "migrations and reference data"
"$PHP_BIN" artisan migrate --force --no-interaction
# Reference data only (idempotent); demo seeders are never run in production.
for seeder in RolesAndPermissionsSeeder EvaluationTemplateSeeder ResourceCategorySeeder MentorshipReferenceSeeder; do
    "$PHP_BIN" artisan db:seed --class="$seeder" --force --no-interaction --quiet
done

log "activating release"
ln -sfn "$RELEASE" "$APP_ROOT/current.next"
mv -Tf "$APP_ROOT/current.next" "$APP_ROOT/current"
"$PHP_BIN" artisan up --quiet
MAINTENANCE=0
ensure_workers

log "local health check (/up and Livewire assets)"
healthy=0
for attempt in 1 2 3 4 5 6; do
    if HEALTH_RESOLVE=127.0.0.1 bash "$RELEASE/deploy/healthcheck.sh" "$HEALTH_CHECK_BASE" > "$RELEASE/storage/logs/.healthcheck" 2>&1; then
        healthy=1; break
    fi
    [[ $attempt -eq 6 ]] && cat "$RELEASE/storage/logs/.healthcheck"
    sleep 5
done
rm -f "$RELEASE/storage/logs/.healthcheck"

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
