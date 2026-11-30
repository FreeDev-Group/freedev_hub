# FreeDev Hub — Production Deployment

| | |
|---|---|
| URL | https://hub.freedev.dev (`/up` = health endpoint) |
| Server | 102.223.209.57 · Nginx · PHP 8.4-FPM · MySQL 8 · Supervisor · cron |
| Branches | `main` = development (CI only) · `release/v1.0` = production (CI + deploy) |
| App root | `/var/www/freedev-hub` |
| Deploy user | `freedev-deploy` (no sudo, key-only SSH) · web user `www-data` |

## 1. Architecture

```
/var/www/freedev-hub/
├── current -> releases/20261201093000-3f2a9c1b7d4e   # atomic symlink
├── repository/                                       # bare git repo; CI pushes the tested commit here
├── releases/<UTC timestamp>-<sha12>/                 # REVISION file = deployed commit
└── shared/
    ├── .env                 # 640 freedev-deploy:www-data — never in git
    ├── .backup.my.cnf       # 600 — MySQL credentials for backups
    ├── backup.conf          # 600 — retention / off-site settings
    ├── storage/             # uploads, logs, sessions cache; ACLs for both users
    └── backups/{daily,pre-deploy,manual}/<stamp>/   # 700
```

- Each release symlinks `storage` and `.env` from `shared/`; uploads and settings survive every deployment.
- Nginx uses `$realpath_root`, so the `current` switch is atomic and needs no PHP-FPM reload.
- Queue workers (Supervisor, `www-data`) restart via `artisan queue:restart` and start from the new `current`.
- Scheduler and daily backup: `/etc/cron.d/freedev-hub` (existing user crontabs are not touched).
- PHP runs in a dedicated FPM pool `freedev-hub` (`/run/php/freedev-hub.sock`, 12 MB uploads, errors logged, not displayed).

## 2. Pipeline (`.github/workflows/ci.yml`)

| Trigger | Pint · PHPUnit (SQLite + MySQL 8.4) · frontend build · audits | Deploy |
|---|---|---|
| Push / PR to `main`, any PR | ✔ | ✘ |
| Push to `release/v1.0` | ✔ | ✔ if every check passes **and** `PRODUCTION_DEPLOY_ENABLED=true` |
| Manual dispatch on `release/v1.0` | ✔ | ✔ (same conditions) |

Deploy job (`environment: production`, concurrency group `production-deploy`, never cancelled):

1. Checks out the exact CI-tested commit (`github.sha`) and configures SSH with strict host key checking.
2. `git push` of that commit to the server's bare `repository/` (no GitHub credentials needed on the server).
3. Runs `deploy/deploy.sh <sha>` **from that commit**, which:
   locks (`flock`) → extracts the release → links shared files → `composer install --no-dev` → `npm ci && npm run build` →
   `artisan optimize` → maintenance mode → **pre-deploy backup** (MySQL + storage) → `migrate --force` →
   reference seeders (`RolesAndPermissions`, `EvaluationTemplate`, `ResourceCategory`; never demo data) →
   atomic symlink switch → `up` → `queue:restart` → local HTTPS health check → prunes old releases (`KEEP_RELEASES`, default 5; current and previous always kept).
   If the health check fails, the code symlink is switched back to the previous release. **Migrations are never reversed automatically.**
4. Verifies `https://hub.freedev.dev/up` from GitHub and writes a deployment summary.

## 3. Initial server provisioning

### 3.1 Inspect first (changes nothing)

```bash
ssh <admin>@102.223.209.57
git clone https://github.com/FreeDev-Group/freedev_hub.git ~/freedev-hub-setup   # or scp the deploy/ folder and .env.production.example
cd ~/freedev-hub-setup && git checkout release/v1.0
sudo bash deploy/setup-server.sh --check
```

Review the inventory: PHP versions, existing Nginx `server_name`s, ports, Supervisor programs, MySQL/MariaDB.
If `php8.4` is not available from APT, add a PHP repository deliberately (e.g. `ppa:ondrej/php`) — the script will not do it.

### 3.2 DNS (Cloudflare)

1. `A  hub  102.223.209.57` — **DNS only (grey cloud)** while the certificate is first issued.
2. Optional afterwards: enable the proxy (orange) with SSL/TLS mode **Full (strict)**; then uncomment the Cloudflare
   `set_real_ip_from` block in `deploy/nginx.conf` with the current ranges from https://www.cloudflare.com/ips/.
   Renewals use HTTP-01 on port 80 (`/.well-known/acme-challenge/` is served before the HTTPS redirect).

### 3.3 Deployment SSH key (on your workstation, not the server)

```bash
ssh-keygen -t ed25519 -N '' -C 'github-actions@freedev-hub' -f freedev_hub_deploy
```

The public key goes to the server (`DEPLOY_PUBKEY`), the private key to the GitHub secret `PRODUCTION_SSH_KEY`.
Delete the local private key file once stored in GitHub.

### 3.4 Provision (root, idempotent)

```bash
sudo DEPLOY_PUBKEY="$(cat freedev_hub_deploy.pub)" LETSENCRYPT_EMAIL=<ops e-mail> \
     bash deploy/setup-server.sh
```

It installs only missing packages (never upgrades), then: creates `freedev-deploy` (locked password, key restricted
with `restrict`), the directory layout with ACLs, the bare repository, the MySQL database `freedev_hub` and user
`freedev_hub@localhost` (database-scoped privileges only, random password), `shared/.env` from
`.env.production.example` with a new `APP_KEY` and the DB password (**only if `.env` does not exist**), the backup
credentials, the PHP-FPM pool, the Let's Encrypt certificate (webroot), the Nginx vhost (tested with `nginx -t`,
graceful reload, previous config restored on failure), `/etc/cron.d/freedev-hub` and the Supervisor program.
It aborts if another vhost already serves `hub.freedev.dev`. It never changes the firewall: allow 22/80/443 if one is active.

Then review `shared/.env` (`APP_URL`, `MAIL_*`):

```bash
sudo -u freedev-deploy nano /var/www/freedev-hub/shared/.env
```

**Migrating an existing install:** copy its existing `APP_KEY` into `shared/.env` — never generate a new one
(stored secrets and 2FA data are encrypted with it). The database starts empty; existing SQLite data is not migrated.

### 3.5 GitHub configuration

Settings → Environments → **production**:

| Secret | Value |
|---|---|
| `PRODUCTION_SSH_HOST` | `102.223.209.57` |
| `PRODUCTION_SSH_USER` | `freedev-deploy` |
| `PRODUCTION_SSH_KEY` | content of `freedev_hub_deploy` (private key) |
| `PRODUCTION_SSH_KNOWN_HOSTS` | output of `ssh-keyscan -t ed25519 102.223.209.57`, **verified** against `sudo ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` on the server |

- Environment → Deployment branches: **Selected branches → `release/v1.0`**; optionally required reviewers.
- Settings → Variables → Actions: `PRODUCTION_DEPLOY_ENABLED` = `false` until §3.6 is done, then `true`.
- Settings → Branches → rule for `release/v1.0`: require a pull request, require status checks
  (`Laravel Pint`, `PHPUnit (sqlite)`, `PHPUnit (mysql)`, `Frontend build`, `Dependency audit`), block force pushes and deletion,
  restrict who can push.

### 3.6 First deployment and verification

1. Merge `main` into `release/v1.0` (PR) with `PRODUCTION_DEPLOY_ENABLED=false`; confirm all CI jobs pass, including **PHPUnit (mysql)**.
2. Set `PRODUCTION_DEPLOY_ENABLED=true`, then Actions → CI → **Run workflow** on `release/v1.0`.
3. Start the queue workers (they need `current`): `sudo bash deploy/setup-server.sh` (re-run is safe).
4. Create the first super administrator (no accounts are seeded in production; password prompted, 2FA required at first access):
   ```bash
   sudo -u freedev-deploy -i
   cd /var/www/freedev-hub/current && php8.4 artisan system:create-super-admin <email> --name="<name>"
   ```
   Then create organizational administrators from the UI.
5. Verify: `curl -I https://hub.freedev.dev` (HTTP→HTTPS 301, HSTS), log in, System → Health (database, queue, scheduler, backup),
   `sudo supervisorctl status 'freedev-hub-worker:*'`, `bash /var/www/freedev-hub/current/deploy/backup.sh manual`.

## 4. Operations

```bash
sudo -u freedev-deploy -i                     # all commands below as the deploy user
cd /var/www/freedev-hub

# Manual deploy of a commit already pushed to repository/ (normally done by CI)
bash <(git --git-dir=repository show <sha>:deploy/deploy.sh) <sha>

# Rollback (code only)
bash current/deploy/rollback.sh --list
bash current/deploy/rollback.sh               # previous release
bash current/deploy/rollback.sh 20261201093000-3f2a9c1b7d4e

# Logs
tail -f shared/storage/logs/laravel-$(date +%F).log shared/storage/logs/worker.log
```

Rollback rebuilds the target's caches from the current `.env`, switches `current`, restarts workers and checks health.
It does **not** reverse migrations. If the older code is incompatible with the new schema, restore the
pre-deploy backup taken by that deployment (§5.3) — this also discards data written since.

## 5. Backup & recovery

### 5.1 What, when, where

| Backup | When | Retention (`shared/backup.conf`) |
|---|---|---|
| `daily` | 02:30 via `/etc/cron.d/freedev-hub` | `BACKUP_RETENTION_DAYS=14` |
| `pre-deploy` | every deployment, in maintenance mode, before migrations | `BACKUP_PREDEPLOY_KEEP=10` |
| `manual` | `backup.sh manual` | `BACKUP_RETENTION_DAYS` |

Each backup holds `database.sql.gz` (`mysqldump --single-transaction`, routines, triggers), `storage.tar.gz`
(`storage/app`: uploads, evidence, attachments) and `SHA256SUMS`. Status is written to
`shared/storage/app/backup-status.json` and shown in **System → Health** (warning after 26 h, failing on error).
Log: `shared/backups/backup.log`.

### 5.2 Off-site copies

In `shared/backup.conf`:

```bash
BACKUP_OFFSITE_TARGET=backup@backup-host:/srv/backups/freedev-hub   # rsync over SSH, strict host keys
BACKUP_GPG_RECIPIENT=ops@freedev.dev                                # encrypt before upload (recommended)
```

As `freedev-deploy`: create an SSH key for the backup host, add the host to `~/.ssh/known_hosts`, and
`gpg --import` the recipient's **public** key. Keep the private key off the server.
Off-site retention is managed on the backup host.

### 5.3 Restore (tested procedure)

```bash
sudo -u freedev-deploy -i && cd /var/www/freedev-hub
B=shared/backups/pre-deploy/<stamp>          # or daily/<stamp>; decrypt off-site copies with gpg --decrypt first
(cd $B && sha256sum -c SHA256SUMS)           # 1. verify integrity
bash current/deploy/backup.sh manual         # 2. safety copy of the current state
php8.4 current/artisan down                  # 3. maintenance mode
php8.4 current/artisan db:wipe --force       # 4. drop all tables (incl. ones added by later migrations)
gunzip -c $B/database.sql.gz | mysql --defaults-extra-file=shared/.backup.my.cnf freedev_hub
tar -C shared/storage -xzf $B/storage.tar.gz # 5. restore uploads (overwrites storage/app files)
bash current/deploy/rollback.sh <release matching the backup>   # 6. only if the schema predates the current code
php8.4 current/artisan up && php8.4 current/artisan queue:restart
```

Test the restore on a staging database at least quarterly (`mysql -e 'CREATE DATABASE freedev_hub_restore_test'`
as root, import, `SELECT COUNT(*) FROM users`, drop it).

## 6. Security notes

- No credentials in the repository, scripts or logs: `.env`, `.backup.my.cnf` and `backup.conf` exist only on the server; GitHub secrets are masked.
- `freedev-deploy` has no sudo and no password; its key is `restrict`ed (no forwarding/PTY). The MySQL user has privileges on `freedev_hub` only.
- `APP_DEBUG=false`, `LOG_LEVEL=warning`, daily logs (14 days), `display_errors` off, encrypted secure session cookies, HSTS and security headers.
- `deploy.sh` refuses to run as root, without `APP_KEY`, or on a commit absent from the server repository.
