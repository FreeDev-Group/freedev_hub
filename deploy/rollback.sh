#!/usr/bin/env bash
# FreeDev Hub — controlled code rollback.
#
# Usage: rollback.sh [--list] [release-id]   (run as the deployment user)
#   no argument: activate the release deployed before the current one.
# Switches the `current` symlink atomically, rebuilds the target release's caches from the
# current shared/.env and restarts queue workers.
# Database migrations are NEVER reversed automatically. If the target release cannot work
# with the current schema, restore the matching pre-deploy backup (docs/DEPLOYMENT.md).
set -Eeuo pipefail
umask 027

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
APP_URL_HOST="${APP_URL_HOST:-hub.freedev.dev}"
# Checked through local Nginx (bypasses DNS/Cloudflare).
HEALTH_CHECK_URL="${HEALTH_CHECK_URL:-https://$APP_URL_HOST/up}"
PHP_BIN="${PHP_BIN:-/usr/bin/php8.4}"   # always PHP 8.4, never the system default
SUPERVISORCTL="${SUPERVISORCTL:-sudo -n /usr/bin/supervisorctl}"
RELEASES="$APP_ROOT/releases"
CURRENT="$(readlink -e "$APP_ROOT/current" 2>/dev/null || true)"

log() { printf '[rollback] %s\n' "$*"; }
fail() { log "ERROR: $*"; exit 1; }
[[ "$(id -u)" -ne 0 ]] || fail "do not run as root"
[[ -x "$PHP_BIN" ]] || fail "PHP 8.4 not found at $PHP_BIN"

if [[ "${1:-}" == "--list" ]]; then
    for r in $(ls -1 "$RELEASES" | sort -r); do
        marker=" "; [[ "$RELEASES/$r" == "$CURRENT" ]] && marker="*"
        printf '%s %s  %s\n' "$marker" "$r" "$(cat "$RELEASES/$r/REVISION" 2>/dev/null)"
    done
    exit 0
fi

if [[ -n "${1:-}" ]]; then
    [[ "$1" =~ ^[0-9]{14}-[0-9a-f]{12}$ ]] || fail "invalid release id: $1"
    TARGET="$RELEASES/$1"
else
    TARGET="$(ls -1d "$RELEASES"/*/ | sed 's#/$##' | sort -r | awk -v c="$CURRENT" 'f {print; exit} $0 == c {f=1}')"
fi
[[ -n "$TARGET" && -d "$TARGET" && -f "$TARGET/vendor/autoload.php" ]] || fail "no valid target release (see --list)"
[[ "$TARGET" != "$CURRENT" ]] || fail "$(basename "$TARGET") is already active"

exec 9>"$APP_ROOT/.deploy.lock"
flock -n 9 || fail "a deployment or rollback is running"

log "current: $(basename "${CURRENT:-none}") -> target: $(basename "$TARGET") ($(cat "$TARGET/REVISION" 2>/dev/null))"
cd "$TARGET"
"$PHP_BIN" artisan optimize --quiet
ln -sfn "$TARGET" "$APP_ROOT/current.next"
mv -Tf "$APP_ROOT/current.next" "$APP_ROOT/current"
"$PHP_BIN" artisan queue:restart --quiet
$SUPERVISORCTL status 'freedev-hub-worker:*' >/dev/null 2>&1 || $SUPERVISORCTL start 'freedev-hub-worker:*' >/dev/null 2>&1 || log "WARNING: queue workers are not running"
$SUPERVISORCTL status 'freedev-hub-ai-worker:*' >/dev/null 2>&1 || $SUPERVISORCTL start 'freedev-hub-ai-worker:*' >/dev/null 2>&1 || log "WARNING: AI queue worker is not running"

if curl -fsS -o /dev/null --max-time 10 --retry 5 --retry-delay 3 --resolve "$APP_URL_HOST:443:127.0.0.1" "$HEALTH_CHECK_URL"; then
    log "rolled back to $(basename "$TARGET"); health check OK"
else
    fail "rolled back to $(basename "$TARGET") but the health check FAILED — investigate (storage/logs) or restore a backup"
fi
log "reminder: migrations were not reversed"
