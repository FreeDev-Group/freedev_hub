#!/usr/bin/env bash
# FreeDev Hub — idempotent server preparation (Debian 12, PHP 8.4, MariaDB 10.11, Nginx 1.22). Run as root.
#
#   sudo bash deploy/setup-server.sh --check        # inventory only, changes nothing
#   sudo [DEPLOY_PUBKEY="ssh-ed25519 AAAA... github-actions"] [LETSENCRYPT_EMAIL=ops@freedev.dev] \
#        [NGINX_SITE=freedev-hub] bash deploy/setup-server.sh
#
# Reuses what is installed: never upgrades packages, never changes the default `php`
# (update-alternatives), never edits other PHP-FPM pools, Nginx sites or crontabs.
# Keeps an existing shared/.env, APP_KEY, database and database user untouched.
# Nginx and Supervisor changes are tested and applied with graceful reloads.
set -Eeuo pipefail

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
DOMAIN="${DOMAIN:-hub.freedev.dev}"
DEPLOY_USER="${DEPLOY_USER:-freedev-deploy}"
WEB_USER="${WEB_USER:-www-data}"
PHP_BIN=/usr/bin/php8.4
PHP_FPM_SOCKET=/run/php/php8.4-fpm.sock
COMPOSER_BIN=/usr/local/bin/composer-freedev
NGINX_SITE="${NGINX_SITE:-freedev-hub}"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SHARED="$APP_ROOT/shared"

log() { printf '\n==> %s\n' "$*"; }
warn() { printf 'WARNING: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }
env_value() { grep -E "^$1=" "$SHARED/.env" | tail -1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/'; }
DB_CLI="$(command -v mariadb || command -v mysql || true)"

inspect() {
    log "Server inventory"
    . /etc/os-release && echo "OS: $PRETTY_NAME"
    echo "PHP: default cli $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo none); installed: $(ls /etc/php 2>/dev/null | tr '\n' ' ')"
    echo "PHP 8.4: $($PHP_BIN -r 'echo PHP_VERSION;' 2>/dev/null || echo MISSING)  FPM socket: $([[ -S $PHP_FPM_SOCKET ]] && echo present || echo MISSING)"
    echo "Composer: $($PHP_BIN $COMPOSER_BIN --version 2>/dev/null | head -1 || echo "MISSING ($COMPOSER_BIN)")"
    echo "Node: $(node -v 2>/dev/null || echo none)  npm: $(npm -v 2>/dev/null || echo none)"
    echo "Database: $($DB_CLI --version 2>/dev/null || echo none)  service: $(systemctl is-active mariadb 2>/dev/null || true)"
    echo "Nginx: $(nginx -v 2>&1 || echo none)  Supervisor: $(supervisord -v 2>/dev/null || echo none)  Certbot: $(certbot --version 2>/dev/null || echo none)"
    echo "Sites serving $DOMAIN:"; grep -rlE "server_name[^;]*\b$DOMAIN\b" /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | sed 's/^/  /' || true
    echo "Certificate: $([[ -f /etc/letsencrypt/live/$DOMAIN/fullchain.pem ]] && openssl x509 -enddate -noout -in "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" || echo none)"
    echo "Deploy user: $(id "$DEPLOY_USER" 2>/dev/null || echo absent)"
    echo "App root: $([[ -d $APP_ROOT ]] && ls -1A "$APP_ROOT" | paste -sd' ' || echo absent)"
    echo "shared/.env: $([[ -f $SHARED/.env ]] && stat -c '%U:%G %a' "$SHARED/.env" || echo absent)"
    echo "Supervisor programs:"; supervisorctl status 2>/dev/null | sed 's/^/  /' || true
    echo "Disk: $(df -h / | awk 'NR==2 {print $4" free of "$2}')"
}

[[ "${1:-}" == "--check" ]] && { inspect; exit 0; }
[[ "$(id -u)" -eq 0 ]] || die "run as root"
[[ -f "$SRC/deploy/nginx.conf" && -f "$SRC/deploy/sudoers" ]] || die "run from a checkout of the repository"
inspect

# --- Prerequisites (verified, not replaced) ------------------------------------------
log "Prerequisites"
[[ -x "$PHP_BIN" ]] || die "PHP 8.4 CLI not found at $PHP_BIN"
[[ -S "$PHP_FPM_SOCKET" ]] || die "PHP 8.4 FPM socket not found at $PHP_FPM_SOCKET"
"$PHP_BIN" "$COMPOSER_BIN" --version >/dev/null 2>&1 || die "Composer not runnable: $PHP_BIN $COMPOSER_BIN"
node_major="$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)"
[[ -n "$node_major" && "$node_major" -ge 20 ]] || die "Node.js >= 20 required (found: ${node_major:-none})"
[[ -n "$DB_CLI" ]] || die "MariaDB client not found"
missing=()
for p in git acl rsync gnupg supervisor certbot cron curl \
         php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-bcmath php8.4-intl php8.4-gd; do
    dpkg -s "$p" >/dev/null 2>&1 || missing+=("$p")
done
if ((${#missing[@]})); then
    echo "installing missing packages: ${missing[*]}"
    apt-get update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends "${missing[@]}"
else
    echo "all required packages present"
fi

# --- Deployment user ------------------------------------------------------------------
log "Deployment user $DEPLOY_USER"
id "$DEPLOY_USER" >/dev/null 2>&1 || useradd --create-home --shell /bin/bash "$DEPLOY_USER"
passwd -l "$DEPLOY_USER" >/dev/null   # key-only login
home="$(getent passwd "$DEPLOY_USER" | cut -d: -f6)"
install -d -o "$DEPLOY_USER" -g "$DEPLOY_USER" -m 700 "$home/.ssh"
touch "$home/.ssh/authorized_keys"
if [[ -n "${DEPLOY_PUBKEY:-}" ]]; then
    key="$(echo "$DEPLOY_PUBKEY" | awk '{print $1" "$2}')"
    [[ "$key" =~ ^ssh-(ed25519|rsa)\ [A-Za-z0-9+/=]+$ ]] || die "DEPLOY_PUBKEY is not a public key"
    grep -qF "$key" "$home/.ssh/authorized_keys" || echo "restrict $DEPLOY_PUBKEY" >> "$home/.ssh/authorized_keys"
fi
chown "$DEPLOY_USER:$DEPLOY_USER" "$home/.ssh/authorized_keys" && chmod 600 "$home/.ssh/authorized_keys"
[[ -s "$home/.ssh/authorized_keys" ]] || warn "no SSH key in $home/.ssh/authorized_keys (set DEPLOY_PUBKEY)"

# Only its own queue workers, nothing else (validated before install).
visudo -cf "$SRC/deploy/sudoers" >/dev/null || die "deploy/sudoers is invalid"
install -m 440 -o root -g root "$SRC/deploy/sudoers" /etc/sudoers.d/freedev-hub

# --- Directory layout and permissions ------------------------------------------------
log "Directories in $APP_ROOT"
install -d -o "$DEPLOY_USER" -g "$WEB_USER" -m 2750 "$APP_ROOT" "$APP_ROOT/releases" "$SHARED"
install -d -o "$DEPLOY_USER" -g "$DEPLOY_USER" -m 700 "$SHARED/backups"
for d in app/private app/public framework/cache/data framework/sessions framework/views framework/testing logs; do
    install -d -o "$DEPLOY_USER" -g "$WEB_USER" -m 2770 "$SHARED/storage/$d"
done
# PHP-FPM/workers/scheduler (www-data) and deployments (freedev-deploy) both write storage.
setfacl -R -m "u:$WEB_USER:rwX,u:$DEPLOY_USER:rwX" "$SHARED/storage"
setfacl -R -d -m "u:$WEB_USER:rwX,u:$DEPLOY_USER:rwX,g::rwX,o::-" "$SHARED/storage"
[[ -d "$APP_ROOT/repository" ]] || sudo -u "$DEPLOY_USER" git init --quiet --bare "$APP_ROOT/repository"
chown -R "$DEPLOY_USER:$DEPLOY_USER" "$APP_ROOT/repository"

# --- Environment and database credentials (existing values preserved) ----------------
log "Environment and database"
[[ -f "$SHARED/.env" ]] || die "$SHARED/.env is missing: create it from .env.production.example (docs/DEPLOYMENT.md §3)"
chown "$DEPLOY_USER:$WEB_USER" "$SHARED/.env" && chmod 640 "$SHARED/.env"
[[ "$(env_value APP_KEY)" == base64:* ]] || die "APP_KEY missing in shared/.env (copy the existing key; generate only for a brand-new install)"
db_name="$(env_value DB_DATABASE)"; db_user="$(env_value DB_USERNAME)"; db_pass="$(env_value DB_PASSWORD)"
db_host="$(env_value DB_HOST)"; db_port="$(env_value DB_PORT)"
[[ -n "$db_name" && -n "$db_user" && -n "$db_pass" ]] || die "DB_DATABASE, DB_USERNAME and DB_PASSWORD must be set in shared/.env"

cnf="$SHARED/.backup.my.cnf"
esc_pass="${db_pass//\\/\\\\}"; esc_pass="${esc_pass//\"/\\\"}"
printf '[client]\nuser="%s"\npassword="%s"\nhost="%s"\nport=%s\n' "$db_user" "$esc_pass" "${db_host:-127.0.0.1}" "${db_port:-3306}" > "$cnf.new"
chown "$DEPLOY_USER:$DEPLOY_USER" "$cnf.new" && chmod 600 "$cnf.new" && mv -f "$cnf.new" "$cnf"
sudo -u "$DEPLOY_USER" "$DB_CLI" --defaults-extra-file="$cnf" -NBe 'SELECT 1' "$db_name" >/dev/null \
    || die "cannot connect to $db_name as $db_user with the shared/.env credentials"
echo "database connection OK ($db_user -> $db_name)"
grants="$(sudo -u "$DEPLOY_USER" "$DB_CLI" --defaults-extra-file="$cnf" -NBe 'SHOW GRANTS' 2>/dev/null || true)"
if grep -qiE 'ON \*\.\*.*(ALL PRIVILEGES|SUPER)|WITH GRANT OPTION' <<< "$grants"; then
    warn "database user $db_user has global or grant privileges; restrict it to $db_name.* (docs/DEPLOYMENT.md §3.3)"
fi
if [[ ! -f "$SHARED/backup.conf" ]]; then
    printf '# Read by deploy/backup.sh\nBACKUP_RETENTION_DAYS=14\nBACKUP_PREDEPLOY_KEEP=10\nBACKUP_OFFSITE_TARGET=""\nBACKUP_GPG_RECIPIENT=""\n' > "$SHARED/backup.conf"
    chown "$DEPLOY_USER:$DEPLOY_USER" "$SHARED/backup.conf" && chmod 600 "$SHARED/backup.conf"
fi

# --- Nginx and Let's Encrypt ---------------------------------------------------------
log "Nginx virtual host and TLS for $DOMAIN"
site="/etc/nginx/sites-available/$NGINX_SITE"
conflict="$(grep -rlE "server_name[^;]*\b$DOMAIN\b" /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | xargs -r readlink -f | grep -vx "$site" || true)"
[[ -z "$conflict" ]] || die "$DOMAIN is already served by: $conflict — disable it or re-run with NGINX_SITE=<that site name> to replace it (a backup is kept)"
install -d -m 755 /var/www/letsencrypt

apply_site() {   # $1 = config file; tested before reload, previous config restored on failure
    [[ -f "$site" ]] && cp "$site" "$site.bak.$(date +%Y%m%d%H%M%S)"
    local previous; previous="$(ls -1t "$site".bak.* 2>/dev/null | head -1 || true)"
    cp "$1" "$site"
    ln -sfn "$site" "/etc/nginx/sites-enabled/$NGINX_SITE"
    if nginx -t >/dev/null 2>&1; then
        systemctl reload nginx
    else
        if [[ -n "$previous" ]]; then cp "$previous" "$site"; else rm -f "$site" "/etc/nginx/sites-enabled/$NGINX_SITE"; fi
        nginx -t || true
        die "Nginx configuration test failed; previous configuration kept"
    fi
}

if [[ ! -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    [[ -n "${LETSENCRYPT_EMAIL:-}" ]] || die "no certificate for $DOMAIN: set LETSENCRYPT_EMAIL to request one"
    tmp="$(mktemp)"
    printf 'server {\n    listen 80;\n    listen [::]:80;\n    server_name %s;\n    location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; }\n    location / { return 404; }\n}\n' "$DOMAIN" > "$tmp"
    apply_site "$tmp"; rm -f "$tmp"
    certbot certonly --webroot -w /var/www/letsencrypt -d "$DOMAIN" --email "$LETSENCRYPT_EMAIL" \
        --agree-tos --non-interactive --deploy-hook "systemctl reload nginx"
fi
apply_site "$SRC/deploy/nginx.conf"

# --- Scheduler, backups and queue workers --------------------------------------------
log "Cron (/etc/cron.d/freedev-hub) and Supervisor"
install -m 644 -o root -g root "$SRC/deploy/crontab" /etc/cron.d/freedev-hub
install -m 644 -o root -g root "$SRC/deploy/supervisor-worker.conf" /etc/supervisor/conf.d/freedev-hub-worker.conf
supervisorctl reread >/dev/null
# Queue workers and the FreeDev AI worker (dedicated `ai` queue); other Supervisor programs are untouched.
for program in freedev-hub-worker freedev-hub-ai-worker; do
    supervisorctl update "$program" >/dev/null 2>&1 || supervisorctl add "$program" >/dev/null 2>&1 || true
    # Before the first release the workers cannot start; deploy.sh starts them (restricted sudo).
    [[ -e "$APP_ROOT/current" ]] || supervisorctl stop "$program:*" >/dev/null 2>&1 || true
    supervisorctl status "$program:*" || true
done

log "Done — now run the preflight as $DEPLOY_USER:"
echo "  sudo -u $DEPLOY_USER bash -s -- --check < $SRC/deploy/deploy.sh"
