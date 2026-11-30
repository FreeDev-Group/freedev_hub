#!/usr/bin/env bash
# FreeDev Hub — MariaDB/MySQL + persistent storage backup.
#
# Usage: backup.sh [daily|pre-deploy|manual]   (run as the deployment user, never root)
# Output: $APP_ROOT/shared/backups/<type>/<timestamp>/{database.sql.gz,storage.tar.gz,SHA256SUMS}
#
# Credentials: $APP_ROOT/shared/.backup.my.cnf (mode 600, MySQL option file; never in this script).
# Optional settings: $APP_ROOT/shared/backup.conf (see docs/DEPLOYMENT.md), e.g.
#   BACKUP_RETENTION_DAYS=14          # daily/manual backups
#   BACKUP_PREDEPLOY_KEEP=10          # pre-deployment backups kept
#   BACKUP_OFFSITE_TARGET=user@backup-host:/srv/backups/freedev-hub   # rsync over SSH
#   BACKUP_GPG_RECIPIENT=ops@freedev.dev                              # encrypt off-site copies
# Writes shared/storage/app/backup-status.json, read by System → Health.
set -Eeuo pipefail
umask 077

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
SHARED="$APP_ROOT/shared"
TYPE="${1:-manual}"
DB_NAME="${DB_NAME:-$(grep -E '^DB_DATABASE=' "$SHARED/.env" 2>/dev/null | tail -1 | cut -d= -f2- | tr -d '"')}"
DB_NAME="${DB_NAME:-freedev_hub}"
BACKUP_RETENTION_DAYS=14
BACKUP_PREDEPLOY_KEEP=10
BACKUP_OFFSITE_TARGET=""
BACKUP_GPG_RECIPIENT=""
# shellcheck source=/dev/null
[[ -f "$SHARED/backup.conf" ]] && source "$SHARED/backup.conf"

MYCNF="$SHARED/.backup.my.cnf"
STATUS_FILE="$SHARED/storage/app/backup-status.json"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
DEST="$SHARED/backups/$TYPE/$STAMP"

log() { printf '[backup %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
write_status() {
    local tmp
    tmp="$(mktemp "$STATUS_FILE.XXXXXX")"
    printf '{"status":"%s","type":"%s","finished_at":"%s","path":"%s"}\n' \
        "$1" "$TYPE" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$TYPE/$STAMP" > "$tmp"
    chmod 0664 "$tmp" && mv -f "$tmp" "$STATUS_FILE"
}
on_exit() {
    local code=$?
    if [[ $code -ne 0 ]]; then
        rm -rf "$DEST"
        write_status failed 2>/dev/null || true
        log "backup FAILED (exit $code)"
    fi
}

[[ "$TYPE" =~ ^(daily|pre-deploy|manual)$ ]] || { echo "usage: backup.sh [daily|pre-deploy|manual]" >&2; exit 2; }
[[ "$(id -u)" -ne 0 ]] || { echo "do not run as root" >&2; exit 2; }
[[ -r "$MYCNF" ]] || { echo "missing $MYCNF" >&2; exit 2; }

exec 8>"$SHARED/backups/.backup.lock"
flock -w 900 8 || { echo "another backup is still running" >&2; exit 1; }
trap on_exit EXIT

mkdir -p "$DEST"
log "database $DB_NAME"
# MariaDB 10.11: mariadb-dump (mysqldump fallback). No stored routines are used, so --routines
# (which needs global privileges on MariaDB) is not required; triggers are included.
DUMP_BIN="$(command -v mariadb-dump || command -v mysqldump)" || { echo "mariadb-dump not found" >&2; exit 2; }
dump_opts=(--defaults-extra-file="$MYCNF" --single-transaction --quick --triggers --no-tablespaces --default-character-set=utf8mb4)
"$DUMP_BIN" --help 2>/dev/null | grep -q -- '--set-gtid-purged' && dump_opts+=(--set-gtid-purged=OFF)
"$DUMP_BIN" "${dump_opts[@]}" "$DB_NAME" | gzip -6 > "$DEST/database.sql.gz"
gzip -t "$DEST/database.sql.gz"

log "persistent storage (storage/app)"
tar -C "$SHARED/storage" --exclude='app/backup-status.json*' -czf "$DEST/storage.tar.gz" app
(cd "$DEST" && sha256sum database.sql.gz storage.tar.gz > SHA256SUMS)

if [[ -n "$BACKUP_OFFSITE_TARGET" ]]; then
    log "off-site copy"
    upload="$DEST"
    if [[ -n "$BACKUP_GPG_RECIPIENT" ]]; then
        upload="$(mktemp -d)/$STAMP"
        mkdir -p "$upload"
        for f in database.sql.gz storage.tar.gz SHA256SUMS; do
            gpg --batch --yes --trust-model always --recipient "$BACKUP_GPG_RECIPIENT" --output "$upload/$f.gpg" --encrypt "$DEST/$f"
        done
    else
        log "WARNING: off-site copy is not encrypted (set BACKUP_GPG_RECIPIENT)"
    fi
    rsync -a --partial -e "ssh -o BatchMode=yes -o StrictHostKeyChecking=yes" "$upload" "$BACKUP_OFFSITE_TARGET/$TYPE/"
    if [[ "$upload" != "$DEST" ]]; then rm -rf "$(dirname "$upload")"; fi
fi

log "retention"
find "$SHARED/backups/daily" "$SHARED/backups/manual" -mindepth 1 -maxdepth 1 -type d -mtime +"$BACKUP_RETENTION_DAYS" -exec rm -rf {} + 2>/dev/null || true
if [[ -d "$SHARED/backups/pre-deploy" ]]; then
    ls -1d "$SHARED/backups/pre-deploy"/*/ 2>/dev/null | sort -r | tail -n +"$((BACKUP_PREDEPLOY_KEEP + 1))" | xargs -r rm -rf
fi

write_status ok
log "done: $DEST ($(du -sh "$DEST" | cut -f1))"
