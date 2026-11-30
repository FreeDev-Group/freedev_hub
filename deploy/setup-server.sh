#!/usr/bin/env bash
# FreeDev Hub — idempotent server provisioning (Ubuntu/Debian, run as root).
#
#   sudo bash deploy/setup-server.sh --check        # inventory only, changes nothing
#   sudo DEPLOY_PUBKEY="ssh-ed25519 AAAA... github-actions" \
#        LETSENCRYPT_EMAIL=ops@freedev.dev bash deploy/setup-server.sh
#
# Reuses installed services, installs only missing packages, never upgrades or restarts
# unrelated services (Nginx and PHP-FPM are reloaded gracefully after a config test),
# never overwrites an existing shared/.env, APP_KEY or MySQL user password.
# Re-run after the first deployment to start the queue workers.
set -Eeuo pipefail

APP_ROOT="${APP_ROOT:-/var/www/freedev-hub}"
DOMAIN="${DOMAIN:-hub.freedev.dev}"
DEPLOY_USER="${DEPLOY_USER:-freedev-deploy}"
WEB_USER="${WEB_USER:-www-data}"
PHP_VERSION="${PHP_VERSION:-8.4}"
DB_NAME="${DB_NAME:-freedev_hub}"
DB_USER="${DB_USER:-freedev_hub}"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SHARED="$APP_ROOT/shared"

log() { printf '\n==> %s\n' "$*"; }
warn() { printf 'WARNING: %s\n' "$*" >&2; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

inspect() {
    log "Server inventory"
    . /etc/os-release && echo "OS: $PRETTY_NAME"
    echo "PHP versions: $(ls /etc/php 2>/dev/null | tr '\n' ' ' || echo none)  (cli: $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo none))"
    echo "Composer: $(composer --version 2>/dev/null | head -1 || echo none)"
    echo "Node: $(node -v 2>/dev/null || echo none)  npm: $(npm -v 2>/dev/null || echo none)"
    echo "MySQL: $(mysql --version 2>/dev/null || echo none)  service: $(systemctl is-active mysql mariadb 2>/dev/null | paste -sd/)"
    echo "Nginx: $(nginx -v 2>&1 || echo none)  service: $(systemctl is-active nginx 2>/dev/null || true)"
    echo "Supervisor: $(supervisord -v 2>/dev/null || echo none)"
    echo "Certbot: $(certbot --version 2>/dev/null || echo none)"
    echo "Enabled Nginx sites:"; grep -rhoE 'server_name[^;]+' /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | sort -u | sed 's/^/  /' || true
    echo "Listening ports:"; ss -ltnH 2>/dev/null | awk '{print "  "$4}' | sort -u
    echo "Supervisor programs:"; supervisorctl status 2>/dev/null | sed 's/^/  /' || true
    echo "Firewall: $(ufw status 2>/dev/null | head -1 || echo 'ufw not installed')"
    echo "Disk: $(df -h / | awk 'NR==2 {print $4" free of "$2}')"
    echo "App root: $([[ -d $APP_ROOT ]] && ls -1 "$APP_ROOT" | paste -sd' ' || echo 'absent')"
}

[[ "${1:-}" == "--check" ]] && { inspect; exit 0; }
[[ "$(id -u)" -eq 0 ]] || die "run as root"
[[ -f "$SRC/deploy/nginx.conf" && -f "$SRC/.env.production.example" ]] || die "run from a checkout of the repository"
inspect

# --- Packages (only missing ones; nothing is upgraded) ---------------------------------
log "Packages"
pkgs=(nginx git unzip curl acl rsync gnupg supervisor certbot cron
      "php$PHP_VERSION-fpm" "php$PHP_VERSION-cli" "php$PHP_VERSION-mysql" "php$PHP_VERSION-mbstring"
      "php$PHP_VERSION-xml" "php$PHP_VERSION-curl" "php$PHP_VERSION-zip" "php$PHP_VERSION-bcmath"
      "php$PHP_VERSION-intl" "php$PHP_VERSION-gd")
if ! command -v mysqld >/dev/null && ! command -v mariadbd >/dev/null; then pkgs+=(mysql-server); fi
missing=()
for p in "${pkgs[@]}"; do dpkg -s "$p" >/dev/null 2>&1 || missing+=("$p"); done
if ((${#missing[@]})); then
    apt-get update -qq
    apt-cache show "php$PHP_VERSION-fpm" >/dev/null 2>&1 \
        || die "php$PHP_VERSION is not available from APT. Add a trusted PHP repository (e.g. ppa:ondrej/php) deliberately, then re-run."
    DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends "${missing[@]}"
else
    echo "all required packages present"
fi
PHP_BIN="/usr/bin/php$PHP_VERSION"

node_major="$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || true)"
if [[ -z "$node_major" ]]; then
    log "Node.js 22 (NodeSource)"
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    DEBIAN_FRONTEND=noninteractive apt-get install -y nodejs
elif ((node_major < 20)); then
    die "Node.js $node_major is installed but >= 20 is required; upgrading it may affect other sites — upgrade deliberately."
fi

if ! command -v composer >/dev/null; then
    log "Composer"
    tmp="$(mktemp -d)"
    curl -fsSL https://getcomposer.org/installer -o "$tmp/installer.php"
    [[ "$(curl -fsSL https://composer.github.io/installer.sig)" == "$("$PHP_BIN" -r "echo hash_file('sha384', '$tmp/installer.php');")" ]] \
        || die "Composer installer signature mismatch"
    "$PHP_BIN" "$tmp/installer.php" --quiet --install-dir=/usr/local/bin --filename=composer
    rm -rf "$tmp"
fi

# --- Deployment user ------------------------------------------------------------------
log "Deployment user $DEPLOY_USER"
id "$DEPLOY_USER" >/dev/null 2>&1 || useradd --create-home --shell /bin/bash "$DEPLOY_USER"
passwd -l "$DEPLOY_USER" >/dev/null   # key-only login, no sudo rights
home="$(getent passwd "$DEPLOY_USER" | cut -d: -f6)"
install -d -o "$DEPLOY_USER" -g "$DEPLOY_USER" -m 700 "$home/.ssh"
touch "$home/.ssh/authorized_keys"
if [[ -n "${DEPLOY_PUBKEY:-}" ]]; then
    key="$(echo "$DEPLOY_PUBKEY" | awk '{print $1" "$2}')"
    [[ "$key" =~ ^ssh-(ed25519|rsa)\ [A-Za-z0-9+/=]+$ ]] || die "DEPLOY_PUBKEY is not a public key"
    grep -qF "$key" "$home/.ssh/authorized_keys" || echo "restrict $DEPLOY_PUBKEY" >> "$home/.ssh/authorized_keys"
fi
chown "$DEPLOY_USER:$DEPLOY_USER" "$home/.ssh/authorized_keys" && chmod 600 "$home/.ssh/authorized_keys"
[[ -s "$home/.ssh/authorized_keys" ]] || warn "no deploy key installed yet (set DEPLOY_PUBKEY)"

# --- Directory layout and permissions ------------------------------------------------
log "Directories in $APP_ROOT"
install -d -o "$DEPLOY_USER" -g "$WEB_USER" -m 2750 "$APP_ROOT" "$APP_ROOT/releases" "$SHARED"
install -d -o "$DEPLOY_USER" -g "$DEPLOY_USER" -m 700 "$SHARED/backups"
for d in app/private app/public framework/cache/data framework/sessions framework/views framework/testing logs; do
    install -d -o "$DEPLOY_USER" -g "$WEB_USER" -m 2770 "$SHARED/storage/$d"
done
# Both the web user (PHP-FPM, workers, scheduler) and the deployment user (artisan during deploys) write storage.
setfacl -R -m "u:$WEB_USER:rwX,u:$DEPLOY_USER:rwX" "$SHARED/storage"
setfacl -R -d -m "u:$WEB_USER:rwX,u:$DEPLOY_USER:rwX,g::rwX,o::-" "$SHARED/storage"
[[ -d "$APP_ROOT/repository" ]] || sudo -u "$DEPLOY_USER" git init --quiet --bare "$APP_ROOT/repository"

# --- MySQL database and restricted user ----------------------------------------------
log "MySQL database $DB_NAME"
mysql -NBe 'SELECT 1' >/dev/null 2>&1 || die "cannot connect to MySQL as root via socket; configure /root/.my.cnf and re-run"
mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
db_password=""
if [[ "$(mysql -NBe "SELECT COUNT(*) FROM mysql.user WHERE user='$DB_USER' AND host='localhost'")" == "0" ]]; then
    db_password="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 32)"
    mysql -e "CREATE USER '$DB_USER'@'localhost' IDENTIFIED BY '$db_password'"
    echo "created MySQL user $DB_USER@localhost"
fi
mysql -e "GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE TEMPORARY TABLES, LOCK TABLES, TRIGGER, SHOW VIEW, CREATE VIEW, EXECUTE ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'"

# --- shared/.env (created once; never overwritten) -----------------------------------
if [[ ! -f "$SHARED/.env" ]]; then
    log "Creating shared/.env"
    [[ -n "$db_password" ]] || die "MySQL user $DB_USER already exists but shared/.env is missing: create shared/.env manually with its password"
    app_key="base64:$(openssl rand -base64 32)"
    sed -e "s#^APP_KEY=.*#APP_KEY=$app_key#" -e "s#^DB_PASSWORD=.*#DB_PASSWORD=$db_password#" \
        "$SRC/.env.production.example" > "$SHARED/.env"
elif [[ -n "$db_password" ]]; then
    warn "shared/.env exists but $DB_USER was just created: set DB_PASSWORD in $SHARED/.env to the value in $SHARED/.backup.my.cnf"
fi
chown "$DEPLOY_USER:$WEB_USER" "$SHARED/.env" && chmod 640 "$SHARED/.env"

if [[ ! -f "$SHARED/.backup.my.cnf" ]]; then
    pw="${db_password:-$(grep -E '^DB_PASSWORD=' "$SHARED/.env" | cut -d= -f2- | tr -d '"')}"
    printf '[client]\nuser=%s\npassword="%s"\nhost=localhost\n' "$DB_USER" "$pw" > "$SHARED/.backup.my.cnf"
fi
chown "$DEPLOY_USER:$DEPLOY_USER" "$SHARED/.backup.my.cnf" && chmod 600 "$SHARED/.backup.my.cnf"
if [[ ! -f "$SHARED/backup.conf" ]]; then
    printf '# Read by deploy/backup.sh\nBACKUP_RETENTION_DAYS=14\nBACKUP_PREDEPLOY_KEEP=10\nBACKUP_OFFSITE_TARGET=""\nBACKUP_GPG_RECIPIENT=""\n' > "$SHARED/backup.conf"
    chown "$DEPLOY_USER:$DEPLOY_USER" "$SHARED/backup.conf" && chmod 600 "$SHARED/backup.conf"
fi

# --- PHP-FPM pool (dedicated; other pools untouched) ---------------------------------
log "PHP-FPM pool"
pool="/etc/php/$PHP_VERSION/fpm/pool.d/freedev-hub.conf"
cat > "$pool.new" <<EOF
[freedev-hub]
user = $WEB_USER
group = $WEB_USER
listen = /run/php/freedev-hub.sock
listen.owner = $WEB_USER
listen.group = $WEB_USER
listen.mode = 0660
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
pm.max_requests = 500
php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_value[memory_limit] = 256M
php_admin_value[upload_max_filesize] = 12M
php_admin_value[post_max_size] = 26M
EOF
if ! cmp -s "$pool.new" "$pool"; then
    [[ -f "$pool" ]] && cp "$pool" "$pool.bak"
    mv "$pool.new" "$pool"
    if "php-fpm$PHP_VERSION" -t >/dev/null 2>&1; then
        systemctl reload "php$PHP_VERSION-fpm"
    else
        [[ -f "$pool.bak" ]] && mv "$pool.bak" "$pool" || rm -f "$pool"
        die "PHP-FPM configuration test failed; pool not changed"
    fi
else
    rm -f "$pool.new"
fi

# --- Nginx and Let's Encrypt ---------------------------------------------------------
log "Nginx virtual host and TLS for $DOMAIN"
site=/etc/nginx/sites-available/freedev-hub
conflict="$(grep -rlE "server_name[^;]*\b$DOMAIN\b" /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | xargs -r readlink -f | grep -vx "$site" || true)"
[[ -z "$conflict" ]] || die "$DOMAIN is already served by: $conflict"
install -d -m 755 /var/www/letsencrypt

apply_site() {   # $1 = config file; tested before reload, previous config restored on failure
    [[ -f "$site" ]] && cp "$site" "$site.bak"
    cp "$1" "$site"
    ln -sfn "$site" /etc/nginx/sites-enabled/freedev-hub
    if nginx -t >/dev/null 2>&1; then
        systemctl reload nginx
    else
        if [[ -f "$site.bak" ]]; then mv "$site.bak" "$site"; else rm -f "$site" /etc/nginx/sites-enabled/freedev-hub; fi
        nginx -t || true
        die "Nginx configuration test failed; previous configuration kept"
    fi
}

if [[ ! -f "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" ]]; then
    [[ -n "${LETSENCRYPT_EMAIL:-}" ]] || die "set LETSENCRYPT_EMAIL to request the certificate"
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
if [[ -e "$APP_ROOT/current" ]]; then
    supervisorctl reread >/dev/null
    supervisorctl update freedev-hub-worker
    supervisorctl status 'freedev-hub-worker:*' || true
else
    echo "queue workers not started yet: re-run this script after the first deployment"
fi

log "Done"
echo "Deploy user: $DEPLOY_USER   App root: $APP_ROOT   Env: $SHARED/.env (review MAIL_* and APP_URL)"
echo "Firewall: allow 22, 80 and 443 if a firewall is active (not changed by this script)."
