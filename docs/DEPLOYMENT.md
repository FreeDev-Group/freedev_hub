# FreeDev Hub — Production Deployment

| | |
|---|---|
| URL | https://hub.freedev.dev (`/up` = health endpoint) |
| Server | 102.223.209.57 · Debian 12 |
| Stack | Nginx 1.22.1 · PHP 8.4 (`/usr/bin/php8.4`, FPM `/run/php/php8.4-fpm.sock`) · MariaDB 10.11 (Laravel `mysql` connection) · Node.js 22 · Supervisor · cron |
| Composer | `/usr/bin/php8.4 /usr/local/bin/composer-freedev` (always with PHP 8.4) |
| Branches | `main` = development (CI only) · `release/v1.0` = production (CI + deploy) |
| App root | `/var/www/freedev-hub` · env: `shared/.env` |
| Users | `freedev-deploy` (deployments; no password; sudo limited to its queue workers) · `www-data` (PHP-FPM, workers, scheduler) |

PHP 8.4 is always called by its full path. The system default `php`, other PHP-FPM pools, other Nginx sites
and existing crontabs are never changed.

## 1. Architecture

```
/var/www/freedev-hub/
├── current -> releases/20261201093000-3f2a9c1b7d4e   # atomic symlink switch
├── repository/                                       # bare git repo; CI pushes the tested commit here
├── releases/<UTC timestamp>-<sha12>/                 # REVISION file = deployed commit
└── shared/
    ├── .env                 # 640 freedev-deploy:www-data — never in git, APP_KEY preserved
    ├── .backup.my.cnf       # 600 — MariaDB client credentials for backups (from .env)
    ├── backup.conf          # 600 — retention / off-site settings
    ├── storage/             # uploads, logs, cache; ACLs for www-data and freedev-deploy
    └── backups/{daily,pre-deploy,manual}/<stamp>/   # 700
```

- Releases symlink `storage` and `.env` from `shared/`: uploads and settings survive every deployment.
- Nginx uses `$realpath_root`, so switching `current` is atomic and needs no PHP-FPM reload.
- Nginx 1.22: HTTP/2 is enabled with `listen 443 ssl http2` (the `http2 on;` directive requires 1.25.1+).
- PHP limits for this app only (12 MB uploads, 26 MB POST, errors logged not displayed) come from
  `public/.user.ini`, read by the shared `php8.4-fpm` pool per directory; no pool is modified.
- Queue workers: Supervisor program `freedev-hub-worker` (2 × `www-data`). Deployments run `queue:restart`
  and `sudo -n supervisorctl start freedev-hub-worker:*`; `/etc/sudoers.d/freedev-hub` allows only
  `status|start|stop|restart freedev-hub-worker:*` (literal argument, no wildcard).
- FreeDev AI worker: Supervisor program `freedev-hub-ai-worker` (1 × `www-data`, same file
  `/etc/supervisor/conf.d/freedev-hub-worker.conf`) processes only the `ai` queue connection, so slow local-model
  generations never delay e-mails. `queue:restart` restarts it too (after its current answer, `stopwaitsecs=700`);
  the sudoers file allows the same four commands for `freedev-hub-ai-worker:*`. It is optional for deployments
  (warning only) and idle while the module is off. Ollama (`127.0.0.1:11434`, installed separately) is never
  modified by these scripts. See [AI.md](AI.md).
- Scheduler (every minute, `www-data`) and daily backup (02:30, `freedev-deploy`): `/etc/cron.d/freedev-hub`.

## 2. Pipeline (`.github/workflows/ci.yml`)

| Trigger | Pint · PHPUnit (SQLite, MySQL 8.4, **MariaDB 10.11**) · frontend build · browser E2E · audits | Production job |
|---|---|---|
| Push / PR to `main`, any PR | ✔ | ✘ |
| Push to `release/v1.0` | ✔ | deploy, only if all checks pass **and** `PRODUCTION_DEPLOY_ENABLED=true` |
| Run workflow on `release/v1.0`, action `preflight` | ✔ | read-only server verification (works while deployment is disabled) |
| Run workflow on `release/v1.0`, action `deploy` | ✔ | deploy (same conditions as a push) |

Production job (`environment: production`, concurrency `production-deploy`, never cancelled):

1. Checks out the exact CI-tested commit and configures SSH with `StrictHostKeyChecking yes` and the pinned
   `PRODUCTION_SSH_KNOWN_HOSTS`.
2. Pushes the commit to the server's bare `repository/` (no GitHub credentials on the server).
3. **Preflight** — `deploy.sh --check` from that commit: PHP 8.4 + extensions, Composer, Node, writable
   directories, `.env` values (`APP_KEY` = `base64:` + strict base64 decoding to 32 bytes for AES-256-CBC, `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=mysql`,
   database sessions/queue/cache, permissions), MariaDB login, restricted sudo, local HTTPS. Any failure stops the job.
4. **Deploy** — `deploy.sh <sha>`: lock (`flock`) → extract release → link shared files →
   `php8.4 composer-freedev install --no-dev` → **`artisan system:verify-encryption`** → `npm ci && npm run build` → `artisan optimize` →
   **`artisan system:verify-livewire`** →
   maintenance mode → pre-deploy backup → `migrate --force` → reference seeders only
   (`RolesAndPermissions`, `EvaluationTemplate`, `ResourceCategory`) → atomic switch → `up` →
   queue workers → local health check (`deploy/healthcheck.sh`) → prune releases (`KEEP_RELEASES=5`; current and previous always kept).
   A failed health check switches the code back to the previous release. **Migrations are never reversed automatically.**
   `system:verify-encryption` validates `APP_KEY` (and `APP_PREVIOUS_KEYS`) against `config('app.cipher')`, resolves
   Laravel's encrypter and round-trips a value; if it fails, the release is discarded before maintenance mode,
   backup, migrations and activation, and the live release keeps serving.
   `system:verify-livewire` checks that the Livewire script and update endpoints the pages will reference
   (`/livewire-<hash>/…`, hash derived from `APP_KEY`) are matched by the cached routes; otherwise the release is
   discarded before downtime.
5. Runs `deploy/healthcheck.sh https://hub.freedev.dev` from GitHub (through Cloudflare) and writes a summary.

**Health check** (`deploy/healthcheck.sh <base-url>`, read-only, used by deploy, preflight and CI): `/up` = 200,
`/login` = 200 and references the Livewire script, that script = 200 JavaScript, and its update endpoint is routed
(an anonymous POST must be rejected by CSRF with 419, never 404/405/5xx). `/up` alone stays green when Livewire is
broken. Preflight also runs it against the live release (`HEALTH_RESOLVE=127.0.0.1` = through local Nginx).

**Browser E2E** (`npm run test:e2e`, job `Browser end-to-end (2FA enrollment and login)`): Playwright/Chromium
against an isolated production-like server (`tests/e2e/serve.sh`: own SQLite database, random `APP_KEY`,
`APP_DEBUG=false`, cached routes). Covers password confirmation, QR code/setup key, invalid and valid TOTP codes,
recovery codes, access to System Administration, then sign-in with a TOTP code and with a single-use recovery code.
It also covers FreeDev AI (`tests/e2e/ai-chat.spec.js`): the server starts a fake Ollama (`tests/e2e/fake-ollama.php`)
and a real `ai` queue worker; no model is needed in CI.
Locally: `npm run build && npx playwright install chromium && npm run test:e2e`.

## 3. Remaining server preparation (root)

The server already has PHP 8.4, Composer, Node 22, MariaDB with `freedev_hub`, Supervisor, the deploy user,
`shared/.env`, DNS and the GitHub secrets. The script below **verifies** these and completes the rest; it is
idempotent and never overwrites `shared/.env`, `APP_KEY`, the database or its user.

### 3.1 Get the scripts and inspect (changes nothing)

```bash
git clone --branch release/v1.0 https://github.com/FreeDev-Group/freedev_hub.git /root/freedev-hub-setup
cd /root/freedev-hub-setup
bash deploy/setup-server.sh --check
```

Check the output: `PHP 8.4`, FPM socket present, Composer found, the sites already serving `hub.freedev.dev`,
the certificate, and `shared/.env` ownership.

### 3.2 Complete the setup

```bash
cd /root/freedev-hub-setup
# DEPLOY_PUBKEY: public half of PRODUCTION_SSH_KEY, if not yet in ~freedev-deploy/.ssh/authorized_keys.
# LETSENCRYPT_EMAIL: only needed if no certificate exists yet.
# NGINX_SITE: name of an existing site file for hub.freedev.dev to replace (a dated backup is kept).
DEPLOY_PUBKEY="ssh-ed25519 AAAA... github-actions@freedev-hub" \
LETSENCRYPT_EMAIL=<ops e-mail> \
bash deploy/setup-server.sh
```

It performs, in order (equivalent manual commands in §3.4):

1. Verifies PHP 8.4 CLI/FPM, `composer-freedev`, Node ≥ 20, MariaDB client; installs only missing packages
   (`acl`, `rsync`, `gnupg`, `certbot`, PHP 8.4 extensions…), never upgrades.
2. Deploy user: locked password, key added with `restrict`; installs `/etc/sudoers.d/freedev-hub` after `visudo -cf`.
3. Layout, ownership and ACLs; initialises the bare `repository/`.
4. Sets `.env` to `640 freedev-deploy:www-data`, requires an existing `APP_KEY`, writes `.backup.my.cnf` from the
   `.env` database values, tests the MariaDB login and warns if the user has global/grant privileges.
5. Certificate (webroot) if missing; installs `deploy/nginx.conf`, runs `nginx -t`, reloads gracefully,
   restores the previous file on failure. Aborts if another site already serves the domain (use `NGINX_SITE`).
6. Installs `/etc/cron.d/freedev-hub` and the Supervisor program (workers start with the first deployment).

Then run the preflight as the deploy user (must end with `preflight passed`, except the HTTPS line which
reports *info* until the first release exists):

```bash
sudo -u freedev-deploy bash -s -- --check < deploy/deploy.sh
```

### 3.3 Restrict the database user (if the script warned)

```bash
mariadb -e "SHOW GRANTS FOR 'freedev_hub'@'localhost'"
mariadb -e "REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'freedev_hub'@'localhost';
  GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, CREATE TEMPORARY TABLES,
        LOCK TABLES, TRIGGER, SHOW VIEW, CREATE VIEW, EXECUTE ON freedev_hub.* TO 'freedev_hub'@'localhost';"
```

Use the user/host that matches `DB_USERNAME`/`DB_HOST` in `shared/.env`.

### 3.4 Manual equivalent (if you prefer not to run the script)

```bash
R=/root/freedev-hub-setup; A=/var/www/freedev-hub
passwd -l freedev-deploy
echo "restrict ssh-ed25519 AAAA... github-actions@freedev-hub" >> ~freedev-deploy/.ssh/authorized_keys
visudo -cf $R/deploy/sudoers && install -m 440 -o root -g root $R/deploy/sudoers /etc/sudoers.d/freedev-hub
apt-get install -y --no-install-recommends acl rsync gnupg certbot
install -d -o freedev-deploy -g www-data -m 2750 $A $A/releases $A/shared
install -d -o freedev-deploy -g freedev-deploy -m 700 $A/shared/backups
for d in app/private app/public framework/cache/data framework/sessions framework/views logs; do
  install -d -o freedev-deploy -g www-data -m 2770 $A/shared/storage/$d; done
setfacl -R -m u:www-data:rwX,u:freedev-deploy:rwX $A/shared/storage
setfacl -R -d -m u:www-data:rwX,u:freedev-deploy:rwX,g::rwX,o::- $A/shared/storage
[ -d $A/repository ] || sudo -u freedev-deploy git init --bare $A/repository
chown freedev-deploy:www-data $A/shared/.env && chmod 640 $A/shared/.env
# Backup credentials (values from shared/.env):
install -m 600 -o freedev-deploy -g freedev-deploy /dev/null $A/shared/.backup.my.cnf
printf '[client]\nuser="freedev_hub"\npassword="<DB_PASSWORD>"\nhost="127.0.0.1"\nport=3306\n' > $A/shared/.backup.my.cnf
# TLS (only if /etc/letsencrypt/live/hub.freedev.dev is missing; needs port 80 reachable):
mkdir -p /var/www/letsencrypt
certbot certonly --webroot -w /var/www/letsencrypt -d hub.freedev.dev --email <ops e-mail> \
  --agree-tos --non-interactive --deploy-hook "systemctl reload nginx"
install -m 644 $R/deploy/nginx.conf /etc/nginx/sites-available/freedev-hub
ln -sfn /etc/nginx/sites-available/freedev-hub /etc/nginx/sites-enabled/freedev-hub
nginx -t && systemctl reload nginx
install -m 644 $R/deploy/crontab /etc/cron.d/freedev-hub
install -m 644 $R/deploy/supervisor-worker.conf /etc/supervisor/conf.d/freedev-hub-worker.conf
supervisorctl reread && supervisorctl update freedev-hub-worker freedev-hub-ai-worker
```

For the first certificate behind Cloudflare, keep the record **DNS only** (grey cloud) or make sure
`http://hub.freedev.dev/.well-known/acme-challenge/` reaches the server; afterwards use SSL mode **Full (strict)**.

## 4. GitHub configuration and go-live

Environment **production** (secrets already configured: `PRODUCTION_SSH_HOST`, `PRODUCTION_SSH_USER=freedev-deploy`,
`PRODUCTION_SSH_KEY`, `PRODUCTION_SSH_KNOWN_HOSTS`). Check that `PRODUCTION_SSH_KNOWN_HOSTS` matches the server key:
`ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` on the server vs. `ssh-keygen -lf <(echo "$KNOWN_HOSTS")` locally.

1. Environment → Deployment branches: **selected branches → `release/v1.0`**; optionally required reviewers.
2. Variables → `PRODUCTION_DEPLOY_ENABLED=false` (absent = disabled).
3. Branch protection for `release/v1.0`: pull request required; required checks `Laravel Pint`, `PHPUnit (sqlite)`,
   `PHPUnit (mysql)`, `PHPUnit (mariadb)`, `Frontend build`, `Browser end-to-end (2FA enrollment and login)`, `Dependency audit`; no force push or deletion; restricted push.
4. Push `release/v1.0`; wait for all checks (deployment is skipped while disabled).
5. Actions → CI → **Run workflow** on `release/v1.0`, action **preflight** → must pass.
6. Set `PRODUCTION_DEPLOY_ENABLED=true`, then **Run workflow**, action **deploy** (or push to `release/v1.0`).
7. Create the first super administrator (no accounts are seeded; password prompted; 2FA at first access):
   ```bash
   sudo -u freedev-deploy -i
   cd /var/www/freedev-hub/current && /usr/bin/php8.4 artisan system:create-super-admin <email> --name="<name>"
   ```
8. Verify: `curl -I http://hub.freedev.dev` (301 → HTTPS), `curl -I https://hub.freedev.dev` (HSTS, HTTP/2),
   `bash current/deploy/healthcheck.sh https://hub.freedev.dev`, login, 2FA enrollment, System → Health (database, queue, scheduler, backup), `sudo supervisorctl status 'freedev-hub-worker:*' 'freedev-hub-ai-worker:*'`.
9. FreeDev AI (optional, off by default): System → Artificial Intelligence → Test AI connection, then Enable
   ([AI.md §7](AI.md#7-operations)). `/up` and System → Health never depend on Ollama.

## 5. Operations (as `freedev-deploy`)

```bash
sudo -u freedev-deploy -i && cd /var/www/freedev-hub
bash <(git --git-dir=repository show <sha>:deploy/deploy.sh) --check      # preflight
bash <(git --git-dir=repository show <sha>:deploy/deploy.sh) <sha>        # manual deploy of a pushed commit
bash current/deploy/rollback.sh --list                                    # releases (* = active)
bash current/deploy/rollback.sh [<release-id>]                            # default: previous release
bash current/deploy/healthcheck.sh https://hub.freedev.dev                # /up + Livewire assets
(cd current && /usr/bin/php8.4 artisan system:verify-livewire)            # cached routes vs. Livewire endpoints
sudo -n /usr/bin/supervisorctl status 'freedev-hub-worker:*'
sudo -n /usr/bin/supervisorctl status 'freedev-hub-ai-worker:*'
tail -f shared/storage/logs/laravel-$(date +%F).log shared/storage/logs/worker.log shared/storage/logs/ai-worker.log
```

Rollback rebuilds the target's caches from the current `.env`, switches `current`, restarts workers and checks
health. It does **not** reverse migrations; if the older code cannot use the newer schema, restore that
deployment's pre-deploy backup (§6.3).

## 6. Backup & recovery

### 6.1 Schedule and retention (`shared/backup.conf`)

| Backup | When | Retention |
|---|---|---|
| `daily` | 02:30, `/etc/cron.d/freedev-hub` | `BACKUP_RETENTION_DAYS=14` |
| `pre-deploy` | every deployment, in maintenance mode, before migrations | `BACKUP_PREDEPLOY_KEEP=10` |
| `manual` | `bash current/deploy/backup.sh manual` | `BACKUP_RETENTION_DAYS` |

Each backup: `database.sql.gz` (`mariadb-dump --single-transaction --quick --triggers --no-tablespaces`,
utf8mb4), `storage.tar.gz` (`storage/app`: uploads, evidence, attachments), `SHA256SUMS`. Status is written to
`shared/storage/app/backup-status.json` and shown in System → Health (warning after 26 h, failing on error).
Log: `shared/backups/backup.log`.

### 6.2 Off-site copies (optional, recommended)

```bash
BACKUP_OFFSITE_TARGET=backup@backup-host:/srv/backups/freedev-hub   # rsync over SSH, strict host keys
BACKUP_GPG_RECIPIENT=ops@freedev.dev                                # encrypt before upload
```

As `freedev-deploy`: create an SSH key for the backup host, add the host to `~/.ssh/known_hosts`,
`gpg --import` the recipient's **public** key (private key kept off the server).

### 6.3 Restore (MariaDB)

```bash
sudo -u freedev-deploy -i && cd /var/www/freedev-hub
B=shared/backups/pre-deploy/<stamp>              # or daily/<stamp>; off-site copies: gpg --decrypt first
(cd $B && sha256sum -c SHA256SUMS)               # 1. integrity
bash current/deploy/backup.sh manual             # 2. safety copy of the current state
/usr/bin/php8.4 current/artisan down             # 3. maintenance mode
/usr/bin/php8.4 current/artisan db:wipe --force  # 4. drop all tables (incl. ones added by later migrations)
gunzip -c $B/database.sql.gz | mariadb --defaults-extra-file=shared/.backup.my.cnf freedev_hub
tar -C shared/storage -xzf $B/storage.tar.gz     # 5. uploads
bash current/deploy/rollback.sh <release-id>     # 6. only if the backup predates the current schema
/usr/bin/php8.4 current/artisan up && /usr/bin/php8.4 current/artisan queue:restart
```

Restore test without touching production (root, quarterly):

```bash
mariadb -e "CREATE DATABASE freedev_hub_restore_test"
gunzip -c /var/www/freedev-hub/shared/backups/daily/<stamp>/database.sql.gz | mariadb freedev_hub_restore_test
mariadb -e "SELECT COUNT(*) FROM freedev_hub_restore_test.users; SELECT COUNT(*) FROM freedev_hub_restore_test.migrations"
mariadb -e "DROP DATABASE freedev_hub_restore_test"
```

## 7. Security notes

- No credentials in the repository, scripts or logs: `.env`, `.backup.my.cnf` and `backup.conf` exist only on the
  server; GitHub secrets are masked; SSH uses a pinned host key (`StrictHostKeyChecking yes`).
- `freedev-deploy`: key-only (`restrict`: no forwarding/PTY), no password, sudo limited to its own Supervisor
  group. The database user is limited to `freedev_hub.*`.
- `deploy.sh` refuses to run as root, without PHP 8.4 at `/usr/bin/php8.4`, with a missing or invalid `APP_KEY`
  (wrong prefix, invalid base64, wrong decoded length, encrypter not resolvable), or on a commit absent from the
  server repository. It never generates, rotates, prints or writes `APP_KEY` and never edits `shared/.env`.
- **Invalid `APP_KEY`** (deploy fails with `invalid APP_KEY` or `encryption validation failed`): restore the original
  key in `shared/.env` (password manager / backup). Run `php artisan key:generate --show` and paste the value by hand
  only for a brand-new install with no encrypted data: a new key invalidates sessions, two-factor secrets and
  encrypted settings. Check it with `php8.4 artisan system:verify-encryption` in `current/`, then redeploy.
- **After any `APP_KEY` or `APP_DEBUG` change in `shared/.env`, redeploy** (or rebuild the caches below). Livewire 4
  serves its script and actions under `/livewire-<hash>/`, with the hash derived from `APP_KEY`; a route cache built
  under the previous key keeps the old paths while pages load the new ones, so the script and every action return
  404 and buttons (e.g. "Enable two-factor authentication") silently do nothing, while `/up` stays green.
  Symptom: `healthcheck.sh` reports the Livewire script 404. Fix without redeploying:
  ```bash
  sudo -u freedev-deploy -i && cd /var/www/freedev-hub/current
  /usr/bin/php8.4 artisan config:cache && /usr/bin/php8.4 artisan route:cache
  /usr/bin/php8.4 artisan system:verify-livewire
  # as root, only if OPcache does not revalidate files (opcache.validate_timestamps=0): systemctl reload php8.4-fpm
  bash deploy/healthcheck.sh https://hub.freedev.dev
  ```
  (`optimize:clear` would also flush the database cache store: not needed.) Users then sign in again, since the
  sessions encrypted with the old key are invalid. A two-factor setup started under the old key cannot be decrypted:
  the settings page says so and "Enable two-factor authentication" issues a new secret. A **confirmed** 2FA secret
  encrypted with an old key can only be recovered by restoring that key (add it to `APP_PREVIOUS_KEYS`).
- **Emails** use absolute URLs built from `APP_URL` (must be `https://hub.freedev.dev`) for links and the logo
  (`public/images/email/logo.png`, or the logo uploaded in System → General). The SMTP/Postfix/OpenDKIM setup is
  unchanged; preview templates in System → Mail before sending a test email.
- **FreeDev AI**: Ollama must stay bound to `127.0.0.1` and port 11434 must never be opened in the firewall or
  proxied by Nginx; Laravel is its only client. The endpoint is set only by `AI_BASE_URL` and must match
  `AI_ALLOWED_HOSTS`. Existing servers: re-run `deploy/setup-server.sh` as root once to install the AI worker and
  its sudoers rule (other programs, sites and data are untouched), then deploy. Keep `AI_ENABLED=false` until
  the connection test succeeds; `AI_QUEUE_RETRY_AFTER` (900) must stay above `AI_TIMEOUT` + 60.
- **Account invitations** are sent by the queue workers (`freedev-hub-worker`), so workers must be running and
  System → Mail must point to a real SMTP server: with the `log` mailer every invitation is marked "Email delivery
  failed" (never "sent"). Workers re-read the mail settings before each invitation. Failed invitations appear in
  Users (status filter) and System → Mail → Delivery history; resend from the Users list once SMTP works.
- Nginx routes `/livewire-<hash>/…` to `index.php` through an explicit regex location placed before any other regex
  location (`deploy/nginx.conf`), so a later static-asset rule cannot shadow these dynamic endpoints.
- `APP_DEBUG=false`, `LOG_LEVEL=warning`, daily logs (14 days), `display_errors` off, encrypted secure session
  cookies, HSTS and security headers; `.user.ini` and other dotfiles are not served.
