# FreeDev Hub

Mentorship, competency tracking, project management and performance evaluation
platform for [FreeDev](https://freedev.dev/). Mentees progress from beginner to
professional autonomy through training, projects, mentor validations and
individual project evaluations.

Core principle: **Learn → Practice → Submit → Review → Validate → Progress.**
Only mentor-validated work and published evaluations count toward official
progression. GitHub activity is an indicator only and never validates work.

## Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.4, Laravel 13, Fortify 1 (headless auth, 2FA) |
| UI | Livewire 4, Flux UI 2 (free), Tailwind CSS 4, Alpine (via Livewire), Chart.js 4 |
| Authorization | Spatie Laravel Permission 8, Laravel policies |
| Database | MySQL 8 (production), SQLite (local development, tests) |
| Build | Vite 8 (Node ≥ 20) |
| Tests | PHPUnit 12, Laravel Pint |
| Integrations | GitHub App (REST API + signed webhooks) |

## Roles

- **Administrator** — users, cohorts, mentorships, skills, evaluation templates, platform analytics; monitoring of onboarding, development plans, meetings and engagement; cohort objectives and onboarding/assessment settings.
- **Mentor** — mentees, onboarding approval, initial assessments, development plans, mentorship meetings and reports, engagement follow-up, projects and tasks, training assignments, reviews, competency assessments, evaluations.
- **Mentee** — onboarding checklist, development plan and feedback, meetings and follow-up actions, assigned work, submissions with evidence, weekly reports, progress card.
- **Super administrator** — technical settings only (mail, integrations, features, resources, health, security, audit). 2FA mandatory.

## Local setup

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed     # demo data in local/testing only
npm install && npm run build   # or: npm run dev
composer run dev               # server, queue worker, logs and Vite
```

Demo accounts (password `password`): `admin@freedev.test`, `mentor@freedev.test`,
`mentee@freedev.test`, `superadmin@freedev.test` (2FA setup required for System).

Create the first real super administrator with
`php artisan system:create-super-admin you@example.org`.

## Tests and quality

```sh
php artisan test          # PHPUnit (SQLite in memory)
vendor/bin/pint --test    # code style
composer audit && npm audit --omit=dev
```

CI (`.github/workflows/ci.yml`) runs Pint, PHPUnit on SQLite and MySQL 8.4, the
frontend build and dependency audits on every push to `main` and every pull request.

## GitHub integration

Configured by a super administrator in **System → Integrations**; the platform
works without it.

1. Create a GitHub App with **read-only** repository permissions: Metadata,
   Contents, Issues, Pull requests. Subscribe to events: Push, Issues,
   Pull request, Pull request review (installation events are always sent).
2. Set the webhook URL to `https://<host>/github/webhook` with a webhook secret,
   and the user authorization callback URL to `https://<host>/github/callback`.
3. Enter the App ID, client ID/secret, webhook secret and private key in
   System → Integrations (stored encrypted), enable it and test the connection.
4. Install the App on the organization/repositories, then link repositories in
   a project's Settings tab. Users link their account in Settings → GitHub
   (verified through GitHub OAuth; no token is stored).

Synchronization runs on webhooks, on demand and hourly (`github:sync`) through
the queue. Requires a running queue worker and scheduler.

## Deployment

Production (https://hub.freedev.dev) is deployed by GitHub Actions from the
`release/v1.0` branch after every CI check passes: release directories with an
atomic `current` symlink, pre-deployment backups, rollback and retention.
See [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) and [`deploy/`](deploy).

## Documentation

- [`AGENTS.md`](AGENTS.md) — product specification and engineering rules.
- [`docs/PROGRESS.md`](docs/PROGRESS.md) — delivered phases and known issues.
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — architecture decision records.
- [`docs/AUDIT.md`](docs/AUDIT.md) — production-readiness audit and blockers.
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — server provisioning, CI/CD, backups, rollback.
