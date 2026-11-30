# FreeDev Hub — Production-Readiness Audit

Date: 2026-11-27 (second pass, after Phase 09) · updated 2026-11-30 (deployment & CI/CD) · Scope: Phases 01–09, CI, deployment · Result: **ready to provision; not yet deployed** (see blockers)

## Verified

| Area | Evidence |
|---|---|
| Business rules (Phases 01–09) | 204 feature tests pass (1,066 assertions) on SQLite. |
| Mentor validation | GitHub code writes only `github_*` tables and repository sync metadata. Test: merged PR + approved GitHub review leave the task In progress, no submission, review or assessment created. Progress card and analytics do not read GitHub data. |
| GitHub security | Webhooks: HMAC-SHA256 (`X-Hub-Signature-256`, `hash_equals`) against the encrypted secret, 404 when disabled, duplicate deliveries rejected (`github_webhook_deliveries` unique id), header formats validated, throttled, outside the session/CSRF stack. API host fixed (no SSRF). Installation tokens cached encrypted (50 min); OAuth user token used once and discarded; single-use `state`. Sync errors stored as fixed sanitized messages. |
| Identity mapping | Only via GitHub OAuth (`/user` id + login); a GitHub id can belong to one user (unique + row lock). |
| Authorization | Every routed Livewire component checks a policy or role (script); project GitHub tab requires `ProjectPolicy::view`; manual sync requires `manage`; System actions keep 2FA + recent password confirmation. |
| UI actions | Script: every `wire:click`/`wire:submit`/`wire:init`/`wire:change` target exists on its component; no `href="#"`. Disabled integration hides Settings → GitHub and sync buttons. |
| Database integrity | New tables: FKs constrained (cascade from repository, null on sync-run history), unique `(repository_id, type, external_id)`, unique `github_id` and `user_id` on accounts, indexes on `occurred_at`, actor and `started_at`. Upserts make sync idempotent (tested). |
| Performance | Suite runs with `preventLazyLoading()`: no N+1. Statistics aggregated in SQL (`GROUP BY`), batched upserts (200 rows), pagination capped (10 pages, 50 PRs/run for reviews), incremental `since` windows. |
| Notifications / SMTP | Unchanged since the first audit pass; tests pass. |
| Dependencies | `composer audit`: no advisories. `npm audit --omit=dev`: 0 vulnerabilities. Pint clean. `npm run build` OK (Node 20). No new packages. |
| CI | `.github/workflows/ci.yml`: Pint, PHPUnit on SQLite **and MySQL 8.4**, frontend build, Composer/npm audits; actionlint clean. |
| Deployment (2026-11-30) | `deploy/*.sh` pass `bash -n` + ShellCheck. Simulated on a local release tree (SQLite, stubbed `mysqldump`/`npm`): first deploy, redeploy, unknown commit refused, concurrent deploy refused (`flock`), failed health check switches code back and removes the release, rollback + `--list`, retention keeps current and previous, maintenance mode cleared after failure, no demo accounts seeded (0 users, reference roles/templates present). |
| Backups (2026-11-30) | `backup.sh`: checksums verify, storage restore round-trip, pre-deploy retention, GPG-encrypted off-site copy decrypts, failure recorded and shown as *Failing* in System → Health (tested). |
| Deployment security | Deploy job only on `release/v1.0` (push/dispatch) after all checks, `production` environment secrets, `PRODUCTION_DEPLOY_ENABLED` gate, strict host key checking, no credentials in scripts/logs; deploy user without sudo, `restrict`ed key; DB user scoped to `freedev_hub`. |

## Production blockers

1. **Server not provisioned** — no authorized SSH access was available to the agent. Run `deploy/setup-server.sh` and configure GitHub (`docs/DEPLOYMENT.md` §3); keep `PRODUCTION_DEPLOY_ENABLED=false` until verified.
2. **MySQL not yet verified** — the CI MySQL job has not run yet; MySQL `mysqldump`/restore not exercised (no local MySQL credentials). Push `release/v1.0`, confirm `PHPUnit (mysql)`, then test a restore on the server (§5.3).
3. **GitHub integration not verified against live GitHub** — fully tested with HTTP fakes only. Before enabling: create the App (read-only Metadata, Contents, Issues, Pull requests), install it, check webhook delivery, OAuth linking and one manual sync.

## Resolved since the first pass

- Backups: `deploy/backup.sh` (daily cron, pre-deploy, retention, optional encrypted off-site) with status in System → Health.
- Production deployment pipeline, rollback and server provisioning (`docs/DEPLOYMENT.md`).
- Calendar range bug on SQLite (records due on the last day of the range were dropped).

- GitHub integration (Phase 09) implemented — see `docs/PROGRESS.md`.
- Deployment configuration added: `deploy/nginx.conf` (HTTPS, HSTS, `X-Frame-Options`, `nosniff`, referrer and permissions policies), `deploy/supervisor-worker.conf`, `deploy/crontab`, `deploy/deploy.sh`, `.env.production.example`.
- CI added; README replaced; agent/project docs no longer git-ignored.
- System → Health flags repositories whose last sync failed.

## Remaining issues (non-blocking)

- Frontend assets are built on the server (Bunny fonts are fetched at build time; outbound HTTPS required).
- Off-site backups are configured but disabled until a backup host and GPG key are provided.
- No Content-Security-Policy (Livewire/Alpine need a tuned policy); add after browser testing.
- Phase 09 pages and Phases 06–08 were not verified in a real browser; they render in feature tests and use the existing responsive components. No automated a11y checks.
- GitHub: milestones are not synchronized (platform milestones are authoritative, ADR-022); push-webhook commits without a matching sender/linked login stay unattributed until the hourly API reconciliation; a repository linked to several projects stores activity per project; unlinking a repository deletes its activity; OAuth user tokens are discarded but not revoked (they expire).
- `artisan down` also blocks webhooks (GitHub does not retry); hourly reconciliation recovers missed events.
- French validation messages (`lang/fr/validation.php`) missing.
- Search uses `LIKE '%term%'` (non-indexed); review-center mentee search does not escape `%`/`_`.
- Deadline-reminder de-duplication relies on in-app rows (e-mail-only users could get a duplicate on a double run).
- Mail delivery history records SMTP hand-off only; SMTP DNS-rebinding window (super admin only).
- No calendar events/meetings, bulk actions or platform-wide notification settings.
- Laravel Boost (required by `CLAUDE.md`) not installed: `boost:install` would overwrite the project's `AGENTS.md` specification. Install deliberately and merge the generated guidelines.
- Migration filenames are dated after today (2026-12-0x); ordering is correct, cosmetic only.
