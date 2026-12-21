
# FreeDev Hub — Development Progress

## Current Status

Phase: 10 (production deployment adapted to the provisioned server)
Status: Not yet deployed — remaining root steps (docs/DEPLOYMENT.md §3), first CI run on `release/v1.0` and preflight pending; deployment disabled

## Roadmap

- [x] Phase 01 — Foundation & Design System
- [x] Phase 02 — Mentorship Management
- [x] Phase 03 — Skills & Training
- [x] Phase 04 — Projects & Tasks
- [x] Phase 05 — Review & Validation
- [x] Phase 06 — Performance Evaluation
- [x] Phase 07 — Progress Cards & Dashboards
- [x] Phase 08 — Super Administrator & System Administration
- [x] Phase 09 — GitHub Integration (verified with HTTP fakes; live check pending)
- [ ] Phase 10 — Production Readiness (CI/CD, deployment and backups implemented; server provisioning and live verification pending)
- [x] Phase 11 — Advanced Mentorship Management (tested on SQLite; MySQL/MariaDB via CI; not deployed)
- [x] Phase 14 — Communication and Collaboration (branch `feature/phase-14-communication`; tested on SQLite; MySQL/MariaDB via CI; not merged or deployed)

## Completed Work

### Phase 01

Stack: Laravel 13, Livewire 4, Flux UI 2 (free), Tailwind 4, Spatie Permission 8, Fortify 1 (headless auth).

- Authentication (Fortify): login, logout, forgot/reset password, login rate limiting.
  Public registration disabled. Deactivated users (`users.is_active`) cannot log in
  and are signed out of active sessions (`EnsureUserIsActive`).
- Roles & permissions: `App\Enums\Role` (admin, mentor, mentee) and
  `App\Enums\Permission`; role → permission mapping in `Role::permissions()`,
  synced by the idempotent `RolesAndPermissionsSeeder`. `role` / `permission`
  middleware aliases registered.
- Role-based dashboard (`DashboardController`): admin overview with real user
  statistics and recent users; mentor and mentee dashboards with empty states;
  guidance page for users without a role.
- Role-based navigation (`App\Support\Navigation`): items appear only when their
  route exists and the user holds the required permission.
- Application layout: collapsible sticky sidebar, mobile header + drawer,
  user menu, skip link, light/dark/system appearance.
- Design system (`resources/css/app.css`): slate neutral scale, #2563EB accent,
  status colors, Inter (self-hosted via Vite fonts), focus-visible rings.
- Reusable components (`resources/views/components/ui`): `page-header`,
  `panel`, `stat`, `empty-state`, `badge` (enum-driven), `table` (+ `th`/`td`),
  `confirm-dialog`, `action-message`; plus `app-logo`, `settings-layout`.
- Settings (Livewire): profile (name, email, language), password, appearance.
  Business logic in `App\Actions\Settings\*`.
- Localization: English default, French (`lang/fr.json`, `lang/fr/auth.php`,
  `lang/fr/passwords.php`), per-user locale applied by `SetLocale`.
- Seeders: roles/permissions (all environments); demo users (local/testing only,
  password `password`): admin@freedev.test, mentor@freedev.test, mentee@freedev.test.
- Tests: 30 feature tests (auth, password reset, deactivation, registration
  disabled, rate limiting, role permissions, dashboards, navigation filtering,
  settings, locale).

### Phase 02

- User management (admin, `admin/users`): searchable/filterable paginated list
  (name/email, role, cohort, status), create/edit (single role per user, cohort,
  language), deactivate/reactivate with confirmation. New accounts receive a
  set-password link (random initial password). Guards: no self-deactivation, no
  removal of own admin role, no role change or deactivation while the user has
  an active mentorship. No hard deletion of users.
- Cohorts (admin, `admin/cohorts`): CRUD in modals, status enum
  (planned/active/completed/archived), date validation, deletion only when empty.
  Mentees belong to one current cohort (`users.cohort_id`).
- Mentorships (admin, `admin/mentorships`): one active mentor per mentee,
  assign/reassign (previous assignment ended, never deleted), end with a
  required reason, active/history views, unassigned-mentee callout. Assignment
  runs in a transaction with a row lock on the mentee.
- Mentor workspace: `mentees` list (active mentees only, open goals, report
  status) and mentee profile (`mentees/{mentee}`) with development goals
  (create/edit, status, due date, overdue flag) and weekly report feedback.
  Former mentors lose access.
- Mentee workspace: `weekly-reports` — one report per ISO week, editable until
  reviewed, history with mentor feedback.
- Profile access (`UserPolicy::viewMenteeProfile`): the mentee, their active
  mentor, or an administrator. Goals/feedback only by the active mentor.
- Dashboards: mentor (assigned mentees, reports awaiting feedback), mentee
  (mentor, cohort, open goals). Navigation gained Users, Mentorships, Cohorts,
  Mentees, Weekly reports.
- Policies: `UserPolicy`, `CohortPolicy`, `MentorshipPolicy`,
  `DevelopmentGoalPolicy`, `WeeklyReportPolicy`. Business logic in
  `app/Actions/{Users,Cohorts,Mentorship}`.
- Reusable UI added: `x-ui.toolbar`, `x-ui.pagination`, shared
  `partials/weekly-report`, flash-to-toast support in the app layout.
- Demo data: 3 cohorts, reassignment history, goals and reports.
- Tests: 67 passing (37 new: user, cohort and mentorship management, profile
  access, goals, weekly reports, dashboards, navigation).

### Phase 03

- Skill framework (admin, `admin/skills`): categories and skills (unique per
  category), archive/restore, deletion only when unused / empty.
- Competency assessments (mentee profile → Competencies tab): active mentor
  records level 0–4 (`CompetencyLevel` enum) with required justification and
  optional evidence link. Append-only history; current level = latest
  assessment; per-skill history timeline. Archived skills cannot be assessed.
  Mentees and admins have read-only access.
- Training catalog (`training`): internal/external training (URL required for
  external, http/https only), estimated hours, linked skills, search and
  type/skill filters, archive/restore. Managed by admins and mentors
  (`trainings.manage`); visible to all roles (`trainings.view`).
- Learning paths (`training/paths`): ordered sequences of catalog training.
- Training assignments (mentee profile → Training tab): active mentor assigns
  a training or a whole path with optional due date; idempotent (already
  assigned training skipped), archived training skipped.
- Mentee "Assigned to me" view with Start (Assigned → In progress), overdue
  flags; mentee dashboard lists open training and links to the own profile.
- `WorkStatus` enum defines the full review workflow; submission/validation
  transitions are intentionally deferred to Phase 05 (UI states this).
- New permissions `trainings.manage`, `trainings.view` — re-run
  `RolesAndPermissionsSeeder` on deploy.
- Tests: 90 passing (23 new: skill catalog, assessments and history,
  training catalog, learning path ordering, assignments, start rules).

### Phase 04

- Projects (`projects`): cards with validated-task progress, blockers and
  members; search and status filter. Mentors create projects and become lead;
  members see their projects; admins monitor all projects read-only.
- Project page (`projects/{project}`): Board, List, Milestones, Settings tabs;
  search and assignee/milestone/priority filters shared by board and list.
- Kanban: native Livewire `wire:sort` drag and drop (no new dependency).
  Only Assigned ↔ In progress and reordering are allowed; review columns are
  locked and reached only through the Review Center (Phase 05). Disabled while
  filters are active. Verified with a real browser drag.
- Tasks (flyout panel): title, description, priority, due date, milestone,
  assignees (project mentees only), skills practised; start/move back,
  blocker reporting and resolution, comments, attachments. Leads edit and
  delete (not once a task entered review).
- Attachments: private `local` disk, 10 MB, whitelisted types, served only via
  authorized route (`attachments/{attachment}`); files removed on delete.
- Milestones: due dates, progress, complete/reopen; deleting keeps tasks.
- Settings (lead only): details/status/dates, members (lead mentors and
  mentees; at least one lead; members with open tasks cannot be removed),
  GitHub repository links (owner/repo or URL, normalized, deduplicated).
- Mentee dashboard lists open assigned tasks with blocked/overdue flags.
- Policies: `ProjectPolicy`, `TaskPolicy`, `TaskAttachmentPolicy`. New
  permissions `projects.view`, `projects.view-all` — re-run
  `RolesAndPermissionsSeeder` on deploy.
- Tests: 109 passing (19 new).

### Phase 05

- Workflow (tasks and training, via `Reviewable` contract):
  Assigned → In progress → Pending review → Validated;
  Pending review → Changes requested → (Resume) In progress → resubmit.
- Submissions (`submissions`, `submission_evidences`): assignee/mentee submits
  from In progress with a summary and at least one evidence item (http/https
  links and/or up to 5 private files, 10 MB, whitelisted types). Each attempt
  is kept; state checked under row lock (no double submission).
- Reviews (`reviews`, one per submission): reviewer, decision, feedback, date.
  Approval sets `validated_at` / `validated_by`; requesting changes requires
  feedback. Idempotent for a repeated identical decision; conflicting or
  stale (superseded) decisions are rejected.
- Authorization: tasks reviewed by project lead mentors, training by the
  mentee's active mentor; submitters never review their own work; mentees,
  admins and other mentors cannot review. Evidence files served only through
  an authorized route.
- Review Center (`reviews`): pending queue and "reviewed by me", type filter;
  review page with work context, evidence, previous submissions, approve
  (with confirmation dialog) / request changes.
- Workspaces: task panel shows submit/resume actions, change requests,
  validation banner and full submission history; mentee training list shows
  submit/resume and feedback; mentee profile training tab links to reviews;
  mentor dashboard lists pending reviews. Board review columns remain
  read-only. Validation does not change competency levels.
- Verified end to end in a real browser (mentee submits → mentor approves).
- Tests: 120 passing (11 new).

### Phase 06

- Evaluation templates (admin, `admin/evaluation-templates`): name, description,
  ordered criteria with whole-percent weights that must total 100% (validated
  server-side, live total in the form), unique criterion names. One default
  template; default cannot be archived or deleted; used templates can only be
  archived. `EvaluationTemplateSeeder` creates the standard 9-criteria template
  (all environments, idempotent).
- Project evaluations (`project_evaluations`, `project_evaluation_scores`): one
  per mentee and project (unique), started by a lead mentor once the project is
  Completed. Template name, criteria and weights are snapshotted at start, so
  later template edits never alter history. Draft saves partial scores (0–10)
  and comments; publishing requires every score plus strengths, areas for
  improvement and recommendations. Final score = Σ(score × weight) / 10, out of
  100, stored on publish with publisher and date. Published evaluations are
  final; publishing twice is a no-op.
- Pedagogical closure (project → Evaluations tab): allowed only for completed
  projects where every participating mentee has a published evaluation
  (`projects.closed_at` / `closed_by`). Closed projects keep the Completed
  status and their membership is frozen. Evaluated mentees cannot be removed.
- Access: lead mentors write; administrators read all; a mentee sees only
  their own published evaluation (project tab, dashboard, evaluation page).
- UI: project Evaluations tab (status, score, template picker, close with
  confirmation), evaluation page (live score preview, publish confirmation),
  mentor `evaluations` queue (to do / published / all), mentor dashboard
  "Pending project evaluations", mentee dashboard "Project evaluations".
- Policies: `EvaluationTemplatePolicy`, `ProjectEvaluationPolicy`,
  `ProjectPolicy::evaluate`. Actions in `app/Actions/Evaluations`.
- Demo data: completed "Portfolio generator" project with one published and
  one draft evaluation. French translations added.
- Tests: 134 passing (14 new).
- Not verified in a real browser this phase (feature tests render all new
  components). Local database not re-migrated: run `php artisan migrate`
  and `php artisan db:seed --class=EvaluationTemplateSeeder`.

### Phase 07

- Progress card (`progress` for the mentee's own card, `progress/{mentee}`;
  "My progress" in navigation, "Progress card" on mentee profiles): identity,
  mentor and cohort; stats (validated tasks/training, evaluated projects,
  average score); performance evolution chart; projects with published
  scores; current competency levels; validated tasks and training;
  development goals; mentor feedback (weekly reports, reviews, evaluation
  recommendations); achievement timeline. Access via
  `UserPolicy::viewMenteeProfile` (mentee, active mentor, administrators).
- `App\Services\MenteeProgress`: single source of official progression,
  built only from validated work, latest explicit assessments and published
  evaluations (drafts and pending submissions never count). Aggregated
  per-mentee summaries for lists (no N+1).
- `App\Services\PlatformAnalytics` / admin dashboard: mentees (without
  mentor), mentors (active mentorships), pending validations, pending
  evaluations; monthly average score chart; project completion by status;
  cohort progression table; skills distribution chart.
- Mentor dashboard: mentee progression rows (validated tasks, training
  ratio, latest score, blocked/overdue flags) linking to progress cards;
  overdue tasks and blockers in led projects; pending evaluations.
- Mentee dashboard: learning progress bars, recent validated achievements,
  "My progress" shortcut.
- Charts: Chart.js 4 (tree-shaken, `resources/js/charts.js`), reusable
  `<x-ui.chart>` Alpine component, re-renders on light/dark switch.
  Requires `npm install && npm run build` on deploy.
- French translations added.
- Tests: 145 passing (11 for this phase).
- Not verified in a real browser this phase (assets built; feature tests
  render all pages).
- Audit fixes (against AGENTS.md):
  - Authorization: published evaluations are now viewable by anyone allowed
    to see the mentee's progress card (mentee, active mentor, admin). The
    active mentor previously got 403 from score links when not project lead.
    Drafts stay restricted to lead mentors and admins.
  - Mentor dashboard progression figures were computed for a different set
    of mentees than the 8 listed (unordered subset); now uses the listed ones.
  - Admin breadcrumbs on the progress card linked to the mentor-only Mentees
    page (403); they now point to Mentorships. The evaluation page no longer
    links to a project the viewer cannot open.
  - Admin dashboard regained the Phase 01 user statistics (accounts and
    deactivated) in the recent users panel.
  - Progress card task/training lists state when they show only the latest 8.
  - Removed an N+1 query on training titles in mentor feedback; enum used
    instead of a status string in analytics.

### Phase 08

Delivered incrementally as 08a–08g; mentorship, validation and evaluation
rules are unchanged.

- 08a Role and workspace: fourth role `super_admin` (`Role::SuperAdmin`) with
  only technical permissions (`system.manage`, `resources.manage`,
  `resources.view`); no access to organizational administration. Admins can
  no longer assign the role or edit/deactivate super admin accounts (policy
  and actions). Dedicated "System" navigation group; `/dashboard` redirects
  super admins to the technical dashboard (`system/`). All `system/*` routes
  require `SystemSettingPolicy::manage`, confirmed 2FA
  (`two-factor.super-admin`) and a password confirmation younger than 15 min;
  sensitive Livewire actions re-check it (`ConfirmsPassword`).
  Bootstrap: `php artisan system:create-super-admin {email}`.
- 08b General settings (`system/general`): app name, logo (private disk,
  served by `branding.logo`), default language, timezone, set-password
  e-mails on account creation, link validity, maintenance mode (everyone but
  super admins gets a 503 page; sign-in stays available). Typed key/value
  store `SystemSettings` (`system_settings`), applied in memory at boot by
  `ConfigurationApplier`; `.env` is never written. "Revert last change"
  restores the previous value of each key.
- 08c Mail & SMTP (`system/mail`): host/port/encryption/username/password/
  sender; password encrypted at rest, masked, blank keeps it. Save tests the
  SMTP connection first; nothing is stored if it fails (previous config stays
  active). Connection test without saving, test e-mail, editable templates
  (password reset/invitation, test e-mail) applied via
  `ResetPassword::toMailUsing`, delivery history (`email_deliveries`, from
  `MessageSent` + failed tests). SSRF guard (`HostGuard`): public addresses
  only, whitelisted SMTP ports; private networks only when
  `SYSTEM_ALLOW_PRIVATE_NETWORK=true` (default true only for `APP_ENV=local`).
- 08d Integrations (`system/integrations`): GitHub App configuration (app id,
  client id/secret, webhook secret, PEM key validated with OpenSSL), secrets
  encrypted (`encrypted:array`) and masked, enable/disable (requires complete
  config), connection test (JWT against the fixed `api.github.com/app`),
  status and check history. Synchronization itself is Phase 09.
- 08e Resource Center: categories (7 defaults seeded in all environments),
  resources with URL or private file, icon (validated), access instructions,
  draft/published/archived, role and cohort visibility
  (`resource_visibilities`; each rule type restricts only when present).
  Management at `system/resources`; library at `resources` for every role,
  with search and category filter; files only through an authorized route.
- 08f Feature management (`system/features`): Resource Center, Weekly
  reports, Learning paths. Disabled modules are hidden (navigation, panels,
  buttons) and blocked server-side (routes → 404, actions → validation
  error); data is kept. Core workflows cannot be disabled.
- 08g System health and security: real checks (database, queue/failed jobs,
  scheduler heartbeat, disk, integrations, sanitized log errors of the last
  24 h, backups, version) — undeterminable states are "Unknown"; scheduled
  `system:heartbeat` (every minute) and `system:health-check` (every 5 min),
  results in `system_health_checks` (7-day history). Security page: super
  admins (invite, deactivate; the last active one is protected), active
  sessions (database driver; referenced by SHA-256 hash, never by id) with
  revoke, read-only role × permission matrix. Audit log (`audit_logs`,
  filterable): settings, mail, integrations, features, resources, super
  admin and session actions, user creation/role change/(de)activation,
  super admin sign-ins; secret-looking keys are always redacted.
- Two-factor authentication (Fortify): settings page for every user
  (QR code, confirmation, recovery codes), login challenge; mandatory and
  non-disablable for super admins.
- Demo: `superadmin@freedev.test` / `password` (2FA setup required on first
  access to System) and four public documentation links.
- French translations added. Tests: 172 passing (25 new in
  `tests/Feature/System`).
- Deploy: `php artisan migrate`, `db:seed --class=RolesAndPermissionsSeeder`,
  `db:seed --class=ResourceCategorySeeder`, create the first super admin,
  run the scheduler (`schedule:run` cron), keep the database session driver
  for session management, optionally set `APP_VERSION`.
- Not verified in a real browser this phase (all pages render in feature
  tests; assets rebuilt).

### Global UI/UX (AGENTS.md §6)

Business rules are unchanged; validation, review and evaluation workflows
only gained notification hooks.

- Application shell: sticky top bar (`partials/topbar`) next to the
  collapsible sidebar; mobile drawer, secondary entries grouped in a "More"
  menu below `md`. Profile menu shows the role, My progress, Notifications.
  Sidebar gained Inbox and Calendar (Calendar hidden when the role has no
  dated records, e.g. super admins).
- Global search / command palette (`livewire:global-search`, Ctrl/Cmd+K or
  the search button): debounced, categorized (people, cohorts, projects,
  tasks, training, competencies, published evaluations, resources) plus
  pages and quick actions; arrow keys + Enter, recent searches and visited
  results in localStorage, loading/empty states. `App\Services\Search\
  GlobalSearch` scopes each category like its page (mentors: active mentees
  and own projects; mentees: own projects/evaluations; super admins never
  appear in user results).
- Quick actions (`App\Support\QuickActions`): role- and permission-filtered
  ("New" menu and palette). Create links open the existing modals with
  `?new=1` (projects, cohorts, training, resources) only when authorized.
- Notification center: database notifications (new `notifications` table,
  `users.notification_preferences`). Events: task assigned (new assignees
  only), training assigned, work submitted (to reviewers), review decision
  (to submitter), evaluation published (to mentee), deadline reminders
  (`notifications:deadline-reminders`, daily 08:00, once per item). Bell
  with unread counter (60 s poll), mark one/all as read, links via
  `notifications/{id}/open` (owner only, same-host redirect), full page
  with unread/type filters, Settings → Notifications (in-app on by default,
  e-mail opt-in, queued through the configured SMTP). Messages are written
  in the recipient's language.
- Operational inbox (`inbox`, `App\Services\OperationalInbox`): live
  action items per role (see ADR-021); top bar count cached 60 s.
- Calendar (`calendar`): month / week / agenda, type filter, keyboard and
  mobile friendly; reads existing due dates only (ADR-021).
- Tables: reusable `WithSorting` concern + sortable `x-ui.table.th`
  (`aria-sort`, URL `sort`/`dir`, whitelisted columns) on Users, Cohorts,
  Mentorships, Mentees. Mentees list gained pagination, e-mail search,
  cohort filter and clear filters; Review Center gained mentee search,
  order and clear filters; Evaluations gained search.
- Project page deep links: `projects/{id}?task={taskId}` opens the task
  panel (used by notifications, search, inbox, calendar).
- Language selector (`POST locale`) and appearance selector in the top bar.
- Audit: script check that every `wire:click`/`wire:submit`/`wire:init`
  target exists on its component, every `route()` name is registered and
  no placeholder `href="#"` remains — no issues found.
- French translations added (125 strings).
- Verified in headless Chromium (mentor): login, Ctrl+K, search, arrow/Enter
  navigation, bell, inbox, calendar month/agenda, `?new=1` modal, 390 px
  mobile (no horizontal scroll), dark mode; no JS errors.
- Tests: 189 passing (17 new in `tests/Feature/Workspace`).
- Deploy: `php artisan migrate`, `npm run build`, keep the scheduler and a
  queue worker running (e-mail notifications are queued).

### Production-readiness audit (2026-11-27)

See `docs/AUDIT.md` for verified areas, blockers and remaining issues.

- Settings changes signal `queue:restart` so queued e-mails use the current
  SMTP configuration (workers load settings at boot).
- Notification redirects follow only same-host or strict relative URLs.
- Invalid board status / feature keys return 422 / 404 instead of 500.
- `TRUSTED_PROXIES` env (`config/app.trusted_proxies`) for load balancers.
- `Model::preventLazyLoading()` outside production (suite: no N+1 found).
- Fixed the flaky user search test (random e-mails matched the term).
- Tests: 192 passing (3 new), two consecutive full runs.

### Phase 09 — GitHub integration (2026-11-27)

Mentorship, validation and evaluation rules are unchanged: GitHub activity is
an indicator and is never read by progression, reviews or evaluations.

- GitHub App client (`App\Services\GitHub\GitHubClient`): JWT → installation
  token (cached encrypted 50 min), fixed `api.github.com` host, Link-header
  pagination with page caps, rate limits raised as `RateLimited` (job released
  until reset), sanitized error messages.
- Repository sync (`RepositorySynchronizer`, job `SyncGitHubRepository`, unique
  per repository): metadata (GitHub id, installation, default branch,
  visibility), commits, issues (PRs excluded), pull requests (merged state),
  submitted code reviews. Incremental since last success (1 h overlap; first
  run 90 days), idempotent upserts (`github_activities`, unique per repository,
  type and GitHub id). Triggers: repository linked, "Sync" in project
  Settings (lead), "Synchronize all" in System → Integrations, hourly
  `github:sync`, App installation webhooks.
- Webhooks (`POST github/webhook`, outside the web/session stack): signature
  check, 404 when disabled, ping, delivery-id de-duplication, queued
  processing (`ProcessGitHubWebhook`) of push, issues, pull_request,
  pull_request_review, installation and installation_repositories; repository
  names matched case-insensitively; unlinked repositories ignored.
- Verified identity (Settings → GitHub, shown when OAuth is configured or an
  account is linked): GitHub OAuth with single-use state; only id + login kept;
  one GitHub account per user and vice versa; link/unlink audited.
- Statistics (`GitHubStats`, SQL aggregates): project "GitHub" tab (totals per
  type, contributors mapped to users with member flag, recent activity,
  sync state) for project viewers; progress card "GitHub activity" panel
  (own linked account, member projects only) and counts in Settings → GitHub.
- History and errors: `github_sync_runs` (scheduled/manual/linked/
  installation/webhook, counts, sanitized error) listed in System →
  Integrations with webhook and callback URLs; per-repository status and last
  error in project Settings; System → Health warns on failed repositories.
  Retention: deliveries 14 days, runs 90 days (pruned by `github:sync`).
- New tables: `github_accounts`, `github_activities`, `github_sync_runs`,
  `github_webhook_deliveries`; sync columns on `repositories`. Duplicate
  repository links are now detected case-insensitively.
- French translations added. Tests: 203 passing (11 new in `tests/Feature/GitHub`).
- Deploy: `php artisan migrate`; configure the GitHub App as in README;
  queue worker and scheduler required.

### CI, documentation and deployment (2026-11-27)

- GitHub Actions (`.github/workflows/ci.yml`): Pint, PHPUnit on SQLite and
  MySQL 8.4, `npm run build`, `composer audit` + `npm audit`.
- README replaced; AGENTS.md stack updated; `AGENTS.md`, `CLAUDE.md` and
  `docs/` are no longer git-ignored.
- `deploy/` templates (Nginx + security headers, Supervisor worker, crontab,
  deploy script) and `.env.production.example`.

### Production deployment & CI/CD (2026-11-30)

- Production branch `release/v1.0`; `docs/DEPLOYMENT.md` documents provisioning,
  DNS/SSL, MySQL, SSH keys, GitHub environment/secrets, operations and recovery.
- CI (`ci.yml`) also runs on `release/v1.0` and manual dispatch; a `deploy` job
  (environment `production`, concurrency `production-deploy`, gated by
  `PRODUCTION_DEPLOY_ENABLED`) pushes the tested commit over SSH (strict host
  keys) and verifies `https://hub.freedev.dev/up`. Superseded runs are no
  longer cancelled on the production branch.
- `deploy/deploy.sh`: release directories + atomic `current` symlink, `flock`
  lock, pre-deploy backup in maintenance mode, migrations, reference seeders
  only, local health check with automatic code switch-back, release retention.
- `deploy/rollback.sh` (code only, `--list`), `deploy/backup.sh` (mysqldump +
  `storage/app`, checksums, retention, optional GPG + rsync off-site),
  `deploy/setup-server.sh` (idempotent, `--check` inventory, dedicated
  PHP-FPM pool, Let's Encrypt webroot, `/etc/cron.d/freedev-hub`).
- System → Health reads the backup status written by `backup.sh`; the
  version falls back to the deployed commit (`REVISION`).
- Fixed: calendar ranges dropped records due on the range's last day on
  SQLite (date casts stored as `Y-m-d 00:00:00`); the calendar test failed on
  the last day of each month.
- Verified locally: scripts pass `bash -n`/ShellCheck, workflow passes
  actionlint; simulated deploy → redeploy → failed-health switch-back →
  rollback → retention, lock contention, backup/verify/restore (storage),
  encrypted off-site copy and failure reporting. 204 tests pass.

### Deployment adapted to the production server (2026-11-30)

- Target: Debian 12, Nginx 1.22.1, PHP 8.4 (`/usr/bin/php8.4`, existing
  `php8.4-fpm` socket), `composer-freedev`, Node 22, MariaDB 10.11 via the
  `mysql` connection. PHP 8.4 is always called by full path; default `php`,
  other pools, sites and crontabs are untouched.
- `deploy.sh --check`: read-only preflight (PHP/extensions, Composer, Node,
  permissions, `.env` values, MariaDB login, restricted sudo, local HTTPS);
  CI runs it before every deploy and on demand (`Run workflow` → `preflight`,
  available while `PRODUCTION_DEPLOY_ENABLED` is off).
- Queue workers managed through `/etc/sudoers.d/freedev-hub` (`deploy/sudoers`):
  only `status|start|stop|restart freedev-hub-worker:*`.
- Nginx: `listen 443 ssl http2` (1.22 syntax), existing FPM socket; per-app
  PHP limits in `public/.user.ini` instead of a dedicated pool.
- Backups use `mariadb-dump`/`mariadb` (no `--routines`), DB name from `.env`.
- `setup-server.sh` now verifies existing components, keeps `shared/.env` and
  the database user, derives backup credentials from `.env`, warns on broad
  DB grants, supports replacing an existing site file (`NGINX_SITE`).
- CI: PHPUnit also on MariaDB 10.11.
- Validated: `bash -n`, ShellCheck, actionlint, `visudo -cf`; local
  simulation of deploy (worker start via restricted command), rollback,
  preflight failure reporting and refusal of a non-8.4 PHP binary.

### Deployment encryption-key gate (2026-12-01)

- Cause: the first production deployment returned HTTP 500 because of an
  invalid `APP_KEY`; the previous checks only tested the `base64:` prefix.
- `deploy.sh` (preflight and deploy) now checks the prefix, strict base64 and
  the 32-byte decoded length; the key goes through stdin, never argv or logs.
- New read-only `system:verify-encryption` command (`EncryptionKeyValidator`):
  validates `APP_KEY`/`APP_PREVIOUS_KEYS` against `config('app.cipher')`,
  resolves the encrypter and round-trips a value. `deploy.sh` runs it after
  `composer install`, before maintenance mode, migrations and activation.
- APP_KEY is never generated, rotated, printed or overwritten automatically.
- Tests: `tests/Feature/System/EncryptionKeyValidationTest.php`.

### Two-factor activation in production (2026-12-02)

- Symptom: on https://hub.freedev.dev, "Enable two-factor authentication" did
  nothing for the super administrator, so System Administration stayed locked.
- Root cause: Livewire 4 serves its script and actions under
  `/livewire-<hash>/`, the hash being `sha256(APP_KEY . 'livewire-endpoint')`.
  The route cache was built before `APP_KEY` was corrected: pages referenced
  the new hash while the cached routes only matched the old one, so
  `livewire.min.js` and `/update` returned 404, Livewire never started and no
  button worked. `/up` stayed green. Reproduced locally (route cache built
  with one key, served with another) and in the browser test.
- `system:verify-livewire` (`LivewireEndpointValidator`, read-only): checks
  that the script and update endpoints the pages reference are routable.
  `deploy.sh` runs it after `artisan optimize`, before downtime.
- `deploy/healthcheck.sh`: `/up` + `/login` + Livewire script (200 JS) +
  update endpoint routed (419 without a session). Used by the deploy health
  check (rollback on failure), the preflight (live release) and CI.
- Nginx: explicit regex location for `/livewire-<hash>/` → `index.php`
  (defensive; the previous `location /` already routed it). Applies on the
  server after reinstalling the vhost (`setup-server.sh`).
- 2FA settings: the page requires a recent password confirmation (Fortify
  `confirmPassword`), so enrollment works on the first click and Fortify
  returns to `/settings/two-factor`; actions still re-check the timeout.
  The authentication code is validated (required, 6 digits, spaces removed)
  with clear messages. A pending setup encrypted under an older `APP_KEY` is
  reported and replaced on "Enable" (it used to cause a 500). After
  enrollment, recovery codes are shown with "Continue to System
  Administration". Super administrators still cannot disable 2FA.
- Tests: `tests/Feature/Settings/TwoFactorEnrollmentTest.php`,
  `tests/Feature/System/LivewireEndpointValidationTest.php` (PHPUnit), and
  `tests/e2e/two-factor.spec.js` (Playwright/Chromium, `npm run test:e2e`,
  CI job `e2e`): enrollment, invalid/valid TOTP, recovery codes, System
  Administration, then TOTP and single-use recovery-code sign-ins, all with
  cached routes and `APP_DEBUG=false`.
- Production fix: redeploy (new release caches are built with the current
  key), or `config:cache` + `route:cache` in `current/` (docs/DEPLOYMENT.md §7).

### User invitation and account activation (2026-12-02)

- Applies to administrator, mentor and mentee accounts created in Users.
  Super administrators keep their own provisioning (CLI or System → Security,
  set-password link) and mandatory 2FA; they do not manage organizational users.
- New accounts stay **pending** (`users.activated_at` null) until the person
  chooses a password from the invitation; no password is ever emailed. Pending
  accounts cannot sign in, and "Forgot password?" sends nothing for them.
- Tokens: dedicated `invitations` password broker (`user_invitation_tokens`,
  hashed, single-use, expiring), so password resets never replace or consume an
  invitation. Validity: `general.invitation_expiry_hours` (default 24, 1–168),
  System → General. Resending issues a new link and invalidates the previous one.
- Delivery: `SendUserInvitation` (database queue, after commit, 3 tries with
  60 s / 300 s backoff). The token is created at send time (never in the job
  payload or logs), the mail is sent in the recipient's locale, and success is
  recorded only when the SMTP server accepts it. Failures (sanitized, no
  credentials) set "Email delivery failed" and are written to the delivery
  history and audit log. A `log`/`array` mailer is reported as a failure, never
  as delivered; other messages sent through it are logged as "Not delivered".
- Workers re-read System → Mail settings before each invitation; the mail
  configuration is rebuilt only when it changed (and restored from `.env` when
  SMTP is disabled).
- Email: branded HTML + text (`App\Mail\UserInvitation`) with name, role,
  welcome text, activation button, expiry date and single-use notice. Text is
  editable per language in System → Mail (`user_invitation_en`, `_fr`).
- Activation page `/invitation/{token}` (guest, throttled): password +
  confirmation (Fortify password rules), then redirect to login.
- Users list: statuses Pending activation, Active, Invitation expired, Email
  delivery failed, Deactivated (filterable), invitation sent and activation
  dates, Send/Resend invitation (policy `invite`, 3 per user per 15 min).
- Migration `2026_12_05_000001`: additive; every existing account gets
  `activated_at = created_at`, so active users are unaffected.
- Tests: `tests/Feature/Admin/UserInvitationTest.php` (17) — all three roles,
  activation, expired/invalid/reused links, configurable validity, resend and
  rate limit, authorization, SMTP failure without secrets, log mailer, worker
  settings refresh, statuses, FR/EN emails, editable template, migration of
  existing accounts, unchanged super-admin provisioning.

### Email design system (2026-12-02)

- One design system for every transactional email: `App\Mail\Design\EmailContent`
  (fluent blocks: text, button, information card, status, security/expiry/info
  notice, fallback link, footer note) rendered by `mail.transactional` (HTML) and
  `mail.transactional-text` (plain text) with Blade components in
  `resources/views/components/email/` (layout, header, footer, button, card,
  status, notice, text). Email content lives in `TransactionalEmails`.
- Layout: 600 px centered container, tables + inline CSS, Outlook conditional
  container and VML button, hidden preheader, mobile media query as progressive
  enhancement, no scripts/external stylesheets, light color scheme. Logo: the
  uploaded platform logo, else `public/images/email/logo.png` (PNG of the app
  mark; SVG is not supported by mail clients); name always shown as text.
  Absolute URLs from APP_URL (HTTPS in production).
- Applied to: account invitations, password reset / set-password links
  (including super administrators), SMTP test email (now with a plain-text
  part), and all workflow notifications — task and training assignments, review
  requests, review decisions (status + feedback), published evaluations and
  deadline reminders — with information cards and status indicators. In-app
  notification data is unchanged. There is no project-assignment email: adding
  a project member does not notify anyone (task assignments do).
- Language: users implement `HasLocalePreference`, so notifications and
  mailables use the recipient's language. Editable templates now exist per
  language (EN/FR) for invitations, password reset and the SMTP test; the
  original `password_reset` / `test_email` keys stay the English versions, so
  existing customizations still apply. Security, expiry, card and footer blocks
  are added by code and cannot be removed by editing a template.
- System → Mail: preview of every template (saved or unsaved edits) and of the
  test email, desktop/mobile widths, plain-text version, sample data only
  (sandboxed iframe; nothing stored or sent; links use a `preview-only` token).
- Tests: `tests/Feature/Mail/EmailDesignSystemTest.php` (15): structure and
  client compatibility of every email type, HTTPS links/images, uploaded logo,
  EN/FR invitation, reset and review emails, multipart test email without
  credentials, mandatory notices in customized templates, legacy customizations,
  preview without side effects, access control, tokens absent from audit
  log/delivery history/application log.

### FreeDev AI assistant (2026-12-04)

Off by default (`AI_ENABLED=false`); mentorship, validation and evaluation rules are unchanged and the
assistant cannot read or change application data. Details: `docs/AI.md`, ADR-027.

- Provider layer: `AIProviderInterface`, `OllamaProvider` (Laravel HTTP client, NDJSON streaming from
  `/api/chat`, `think: false`, `num_predict`/`num_ctx`, stable error codes, host allowlist, no redirects),
  `AIProviderManager` (Groq/Gemini/OpenAI can be added without touching the chat), `AIChatService`,
  `AIUsageService`, `AISettings`, `AIPrompt` (pedagogical tutor prompt, user's language).
- Chat (`/ai`, sidebar "FreeDev AI", `ai.use` for administrators, mentors and mentees): conversation history,
  new/rename/delete/delete all (confirmation dialogs), suggested prompts, progressive rendering (1 s polling
  while pending), queue position and thinking indicators, stop, retry (last answer), copy answer, sanitized
  Markdown (`Support\Markdown`) with highlight.js and copy-code buttons, model picker, remaining daily quota,
  responsive (mobile history flyout), light/dark, French.
- Generation: `GenerateAiResponse` on the dedicated `ai` connection/queue (retry_after 900 s > max job 660 s),
  unique per message, cache-lock slots (1 by default), partial output saved every 0.5 s, cancellation at the
  next chunk, timeouts, conditional state transitions (no duplicate generation), context bounded by the
  context length (10 messages max), secrets redacted. `ai:maintenance` (every 5 min) fails stale answers and
  applies retention (conversations 90 days, usage 365 days).
- Limits: 4,000 characters, 6 requests/min, 20/day (failed requests not counted), one pending answer per user.
- Data: `ai_conversations`, `ai_messages`, `ai_usage_logs` (no content); owner-only `AiConversationPolicy`.
- System → Artificial Intelligence (`ai.manage`, super administrators, 2FA + recent password): enable/disable
  (Feature management `ai_assistant`, default from `AI_ENABLED`), provider, available/default models, timeout,
  context length, output tokens, daily limit, concurrency, retention, system prompt (audited, revertible);
  Test AI connection (version, installed models, default model check; not part of System → Health); usage
  (requests, successful/failed/stopped, average time, tokens, pending) per period. Endpoint is read-only.
- Deployment: Supervisor program `freedev-hub-ai-worker` (1 process) in `deploy/supervisor-worker.conf`,
  sudoers entries, `deploy.sh` (restart + warning if missing; preflight info), `rollback.sh`,
  `setup-server.sh`; `.env.example` / `.env.production.example` AI section. `/up` does not depend on Ollama.
- Dependency: `highlight.js` 11 (core + 23 languages). Fix: an invitation migration test rolled back "the last
  migration" and now targets its own file.
- Tests: `tests/Feature/AI` (55, HTTP fakes, no Ollama), `tests/e2e/ai-chat.spec.js` (3, real `ai` worker +
  `tests/e2e/fake-ollama.php`): streaming, XSS-safe rendering, code copy, stop/retry, mobile, dark mode.
- Not verified against the real production Ollama (no access from development).

### Audit JSON assertion compatibility (2026-12-07)

- AI administration audit test now asserts the two-entry size and strict `from`/`to` values
  independently, avoiding JSON object key-order assumptions across SQLite, MySQL 8.4 and MariaDB 10.11.
- Reviewed other audit JSON assertions; no additional order-dependent comparisons found.
- Validation: Pint passed; AI tests and the System settings/mail and resource/health/security tests
  passed on SQLite (70 tests, 389 assertions). MySQL/MariaDB execution remains for the existing CI
  matrix; the local Docker daemon is unavailable.

### AI chat footer cleanup (2026-12-07)

- Removed the disclaimer and daily request counter from the shared chat view in all locales,
  including their footer container and spacing. Existing light/dark styles and validation errors remain.
- Backend daily quotas, rate limiting and security are unchanged; updated the existing quota test
  to expect the counter to be hidden. Chat tests passed (17 tests, 124 assertions); Pint passed.

### Passkeys transitive dependency security patches (2026-12-07)

- Updated only `spomky-labs/cbor-php` 3.4.2 → 3.4.3, `spomky-labs/pki-framework` 1.6.3 → 1.6.4,
  and `web-auth/webauthn-lib` 5.3.17 → 5.3.18 in `composer.lock`. Existing Laravel, Livewire,
  Fortify and Passkeys versions/constraints, authentication settings and security audits are unchanged.
- Composer audit and npm production audit: no advisories/vulnerabilities. Composer validation/platform
  checks, Pint, frontend build, PHPUnit (308 tests, 2,037 assertions on SQLite), and all six existing
  Chromium end-to-end tests (including 2FA enrollment, TOTP and recovery-code login) passed.
- The prior GitHub CI run passed SQLite, MySQL 8.4, MariaDB 10.11 and browser tests; only Composer audit
  failed. A new CI run with this lockfile must pass before deployment; no deployment was performed.

### Mentor-created mentees and workflow notifications (2026-12-11)

Mentor validation, review and evaluation rules are unchanged; super administrator 2FA is untouched. ADR-029.

- Mentors: "Add mentee" on Mentees (and quick action, `?new=1`): full name, e-mail, preferred language,
  cohort (only planned/active cohorts the mentor belongs to or already mentors in; hidden otherwise).
  `CreateMentee` creates the account (role always mentee), the active mentorship to the acting mentor and the
  audit records in one transaction; the invitation (existing job, no password e-mailed) and notifications go
  out after commit. Existing e-mail addresses are refused with a referral to an administrator; 10 creations
  per mentor per hour. New permission `mentees.create` (mentor role only, synchronized by the reference seeder
  on deployment) and `MenteeAccountPolicy`; mentors still have no user, role or mentorship management.
- Mentees workspace: account column (pending, invited/sent, delivery failed, expired, active) with resend for
  own pending mentees (existing `ResendInvitation` limits). Inbox: "Invitations to resend" for mentors.
- Audit: `mentorships.assigned`, `mentorships.reassigned`, `mentorships.ended`, `mentees.created_by_mentor`.
- Notifications: `Recipients` resolver and extended `Notifier` (actor/inactive/duplicate exclusion, policy check
  per recipient, per-recipient link and language, after-commit, idempotent `notification_dispatches` keys).
  22 types in 5 categories: mentee created, invitation delivered/failed, account activated, mentor assigned or
  reassigned, mentorship ended; project created, membership added/removed, task assigned/unassigned, blocked/
  unblocked, comment, milestone completed, project closed; training assigned, weekly report submitted/reviewed,
  development goal assigned/achieved; work submitted, review decision, competency assessed, evaluation published
  (now also the active mentor); deadline reminder and overdue work (daily command, last 7 days, once per due date).
  Administrators get oversight events only; super administrators none.
- Notification center: action-required indicator, category label and filter, "Action required" filter and
  counter in the bell, ISO timestamps with relative text, mark one/all as read refreshes the bell, polling every
  30 s while visible. Preferences grouped by category per role; saving keeps other saved choices and lets new
  types follow defaults; invitation/activation/security e-mails remain independent.
- French translations for all new strings. Video documentation: new `mentees` (mentor guide) and `oversight`
  (administrator guide) chapters with EN/FR narration; not rendered locally (Piper voices and FFmpeg absent).
- Tests: `tests/Feature/Mentorship/MentorCreatesMenteeTest.php` (17), `tests/Feature/Workspace/
  WorkflowNotificationRecipientsTest.php` (19), `tests/e2e/mentor-mentees.spec.js` (2). One existing assertion
  on in-app data keys made order-independent. PHPUnit 344 tests on SQLite, Pint, frontend build, all 8
  Playwright tests passed. MySQL/MariaDB: run by the CI matrix (no local server).
- Composer audit reports 14 pre-existing advisories (laravel/framework, nesbot/carbon, guzzlehttp/guzzle);
  the lockfile is unchanged by this work, so CI's audit job will fail until they are updated.

### Framework, Carbon and Guzzle security patches (2026-12-11)

- Updated only `laravel/framework` v13.44.1 → v13.46.0, `nesbot/carbon` 3.15.1 → 3.15.2,
  `guzzlehttp/guzzle` 8.6.0 → 8.7.0 and its required `guzzlehttp/psr7` 3.6.0 → 3.6.1 in `composer.lock`
  (14 advisories: TrustProxies/X-Forwarded-Prefix, redirect, validation, Carbon and Guzzle issues).
  `composer.json` constraints are unchanged; Symfony and other packages were not upgraded.
- `composer audit --locked`: no advisories. PHPUnit (344 tests on SQLite), Pint, frontend build and all
  8 Playwright tests passed. MySQL/MariaDB remain for the CI matrix.

### Phase 11 — Advanced mentorship management (2026-12-20)

Existing validation, review, evaluation and progress rules are unchanged. ADR-030 to ADR-035.

- 11.1 Onboarding: configurable checklist (`onboarding_steps`; seeded defaults: account activation, profile
  incl. time zone, GitHub connection, initial assessment, FreeDev resources, development goals, initial training
  or learning path) closed by the mentor's approval (`ApproveOnboarding`, audited). Steps are automatic (platform
  check, recorded by `SyncOnboarding`), mentee-confirmed or mentor-confirmed. GitHub applies only when the mentor
  sets "Require GitHub" on the mentee's onboarding. Mentee profile tab "Onboarding", Mentoring → Onboarding page
  (mentor: own active mentees; admin: all, cohort filter). Existing mentees are backfilled as completed. Mentors are
  notified per required step and once when ready; mentees get reminders after 3 days, then weekly. Approval never
  creates competency assessments.
- 11.2 Initial assessment: configurable criteria (7 seeded) plus optional catalog skills; draft → published
  (final, audited), date, assessor, evidence URL, learning objectives, summary, recommendations; names snapshotted.
  Skill rows are added to `skill_assessments` (`initial_assessment_id`) on publication; comparison with the latest
  later assessment. Only the active mentor (`assessCompetencies`) may assess; mentees never see drafts.
- 11.3 Development plans: Draft/Active/On hold/Completed/Archived with allowed transitions, one active plan per
  mentee, activation needs ≥ 1 item, completion needs a closing note. Items reference existing goals, skills (target
  level), training (optional assignment through the existing action), learning paths, tasks and projects — nothing is
  copied. Progress = achieved goals, validated training/tasks/paths, published project evaluations, mentor
  assessments at target level. Mentee feedback / mentor recommendations thread. Pages: Development plans, plan page,
  mentee profile tab.
- 11.4 Meetings: 7 types; title, description, agenda, organizer, participants (one-on-one = exactly one), start/end
  entered in the organizer's time zone (`users.timezone`, new Profile setting) and stored in the app time zone,
  location or external URL. Statuses Scheduled/Rescheduled/Completed/Cancelled with a change history. Conflicts
  (organizer and participants) refused under row locks. Participants notified on creation, reschedule and
  cancellation; reminders 24 h and 1 h before (configurable). Calendar type "Mentor meetings". `provider` /
  `provider_reference` columns (default `external`) for a future BigBlueButton integration; no video server.
- 11.5 Reports: summary, challenges, progress observations, mentor feedback, decisions, recommendations, attachments
  (private disk, policy-checked download), draft visible to the organizer only, publication final and notified. Action
  items (Pending/In progress/Completed/Cancelled) for attendees, optional task/goal link, notified on publication,
  overdue reminders once per due date. Private notes: encrypted, per author, never in reports or other responses.
- 11.6 Engagement: `EngagementMonitor` (fixed query count) with explainable indicators — last platform activity,
  missing weekly reports, overdue tasks/training, blockers, stale goals, missed meetings, training not started,
  onboarding delay; statuses Active/Needs attention/Follow-up required/Inactive. GitHub is not an input. Daily
  `MonitorEngagement`: one open alert per mentee, escalation only when worse, auto-resolution, cooldown after a manual
  resolution; acknowledge/resolve with a note; history flyout. Signals, not scores.
- 11.7 Cohort objectives: admin-defined objectives per cohort with targets (skills with level, training, learning
  paths, projects), expected achievements, deadline, responsible mentors; progress = share of the cohort's active
  mentees who completed each target; cohort comparison. Mentors see objectives of their own cohort, their active
  mentees' cohorts and those they are responsible for; responsible mentors can mark an objective achieved.
- Dashboards (`MentorshipOverview`): admin — onboarding in progress/delayed/completed, active plans, meetings this
  week, engagement alerts by status and mentees needing follow-up, upcoming meetings, cohort objective progress;
  mentor — mentees needing attention, onboarding, upcoming meetings, pending follow-up actions, active plans, cohort
  objectives; mentee — onboarding checklist, active plan with validated progress, upcoming meetings, own follow-up
  actions. Counts come from records; empty states otherwise. Quick action "Schedule meeting".
- Permissions: `mentorship.monitor`, `mentorship.configure`, `cohort-objectives.manage` (admin), `meetings.manage`
  (admin, mentor); policies for onboarding, initial assessments, plans, meetings, action items, attachments, alerts
  and cohort objectives. Mentor access is always derived from active mentorships (former mentors lose it).
- Notifications: category "Mentoring and follow-up"; types onboarding progress/completed/reminder, initial
  assessment published, development plan, meeting scheduled/reminder/report, follow-up action, engagement alert,
  cohort objective; overdue actions reuse "Overdue work". Super administrators receive none of them.
- Scheduled commands: `mentorship:onboarding` (hourly), `mentorship:meeting-reminders` (every 15 min),
  `mentorship:action-items` (daily 08:15), `mentorship:engagement` (daily 07:00); idempotent, `withoutOverlapping`.
- Migrations `2026_12_20_000001`…`000006` (additive; `users.timezone`, `skill_assessments.initial_assessment_id`).
  Config `config/mentorship.php` (env overrides listed in `.env.example`). Reference seeder `MentorshipReferenceSeeder`
  (run by `deploy/deploy.sh`, `DatabaseSeeder` and the video seed).
- Translations: 555 French strings, including seeded steps and criteria. Video documentation: new `followup`
  chapter (mentor guide) with EN/FR narration; not rendered locally.
- Tests: `tests/Feature/Mentorship/Advanced/` (58 tests: onboarding, initial assessment, plans, meetings/reports/
  action items, engagement, cohort objectives, dashboards) and `tests/e2e/meetings.spec.js` (2). Updated
  `NavigationTest` expectations. PHPUnit 402 tests on SQLite, Pint, frontend build, `npm audit`, all 10 Playwright
  tests passed. MySQL/MariaDB: CI matrix only (no local server).
- Dependencies: `composer audit` reported 34 advisories in guzzle and Symfony components; updated within the
  existing constraints (guzzle 8.8.1, psr7 3.7.0, Symfony 8.1 → 8.2); `composer audit --locked` clean afterwards.
- Deployment: deploy as usual — `deploy.sh` runs the migrations and the reference seeders (permissions and onboarding
  defaults); the existing cron scheduler runs the new commands. Optionally set thresholds in `.env`.

### Phase 14 — Communication and collaboration (2026-12-21)

Branch `feature/phase-14-communication`. Existing mentorship, project, training, review, evaluation and notification
workflows are unchanged; messages never validate competencies, tasks or training. ADR-036 to ADR-041.

- Database: migration `2026_12_21_000001_create_communication_tables` (additive): nullable unique `users.username`
  (backfilled); `conversations` (direct, project, cohort, plan; kind, slug, topic, unique `direct_key`, archive
  columns), `conversation_participants` (per-user read pointer, mute, archive, pin), `messages` (reply parent,
  rendered HTML, optional subject morph, GitHub references, pin, edit and soft-removal columns),
  `message_revisions`, `message_reactions`, `message_mentions`, `message_attachments`, `message_reports`,
  `announcements`, `announcement_targets`, `announcement_reads`. Foreign keys, unique constraints and indexes on
  every lookup column.
- Private messages (Messages workspace): contact rules — mentor ↔ active mentees, mentor ↔ mentor, members of the
  same open project, administrators ↔ anyone with messaging access; super administrators excluded. History with
  "Load earlier", unread counters, replies with quotes, editing with revision history (configurable window),
  deletion (text and files removed, replies kept), reactions (fixed emoji set), read receipts ("Seen"), mute,
  archive, pin, people search and conversation filters (all, unread, direct, channels, pinned, archived).
- Channels: project channels (general, technical, Q&A, announcements by default; custom channels by project leads),
  cohort channels (general, announcements, Q&A, knowledge sharing, training), one private discussion per
  development plan. Access derived from current membership (ADR-037); announcement channels post by managers only;
  pinned messages, archive/reopen, information panel with members and pinned messages. Task, meeting, action item
  and plan references are shown only to viewers allowed to open them; GitHub issue and PR links become chips.
  Task comments and project management are not duplicated.
- Messages: sanitized Markdown, highlight.js code blocks, `@username` mentions (only users who can read the
  conversation), attachments (configurable size/count/types, private disk, policy-checked download with `nosniff`,
  sandbox CSP and `no-store`). No external link previews (nothing is fetched server-side).
- Announcements: audiences everyone, mentors, mentees, cohorts, projects or users; scheduling, expiration, pinning,
  priority (important/critical notify), read acknowledgements with counts for the author, withdrawal. Published by
  `communication:announcements` (every 5 min) and immediately when due on save.
- Real time: Livewire polling — open thread 4 s (visible tab only), list 15 s, top-bar counter 30 s; typing
  indicator and optional presence via cache. Reverb evaluated and not used (ADR-036): no new server process,
  port or paid service.
- Notifications (category "Messages and announcements", existing `Notifier`, preferences and idempotency keys):
  private message (once per unread streak, not while muted), mention, reply, important announcement, new channel,
  daily unread digest by e-mail only (`communication:digest`, `MESSAGE_DIGEST_TIME`, titles and counts only, no
  content). Recipients are re-checked against access rules; super administrators receive none.
- Search: Messages → Search (text, sender, conversation, date range) over the user's own conversations only; global
  search group "Messages" with the same scope.
- Moderation (admin, `communication.moderate`): reported messages (dismiss or remove; reporter and author cannot
  resolve), organizational channels list with inactivity filter and archiving. System → Communication (super
  administrator): attachment size and count, retention days, edit window, presence, service status without content.
  Audited: message removed by a moderator, report created/resolved, channel archived/reopened, announcement
  created/updated/withdrawn, communication settings. `communication:maintenance` (daily 03:30) applies retention,
  keeping messages with open reports.
- Mentorship integration: "Message" on the mentee profile, "Discussion" on development plans and projects, "Share in
  a conversation" on meetings (meeting reference). Private mentor notes are never shareable; only published reports
  are reachable through the meeting reference.
- Security: permissions `messages.use` (admin, mentor, mentee), `communication.moderate` and `announcements.publish`
  (admin); policies for conversations, messages, attachments, announcements and reports; feature flag
  `communication`; rate limits (messages per minute, new conversations per hour, reports per hour, duplicate
  messages within 15 s, attachment downloads); every list query scoped server-side.
- UI: Flux/Tailwind workspace with sidebar, thread, composer, attachments, unread badges, info panel; mobile list ↔
  thread navigation; light and dark modes. French: 288 new strings in `lang/fr.json`.
- Configuration: `config/communication.php`; optional env overrides in `.env.example` and `.env.production.example`.
- Video documentation: new `messages` chapter in the mentor guide (EN/FR narration); not rendered locally.
- Tests: `tests/Feature/Communication/` — 62 tests (messaging permissions, mentorship reassignment, project and cohort
  channels, delivery, replies, edits, deletion, reactions, pins, read state, notification recipients and
  preferences, digest, attachments and downloads, announcements and audiences, moderation, settings, unauthorized
  access, search visibility, super-administrator privacy); `tests/e2e/messaging.spec.js` (2: live exchange with
  Markdown, code, XSS attempt, unread badge, read receipt; mobile and dark mode). Updated `NavigationTest`.
  Results on SQLite: PHPUnit 464/464 passed. `EngagementTest::test_github_activity_is_never_an_input` (Phase 11) failed
  on Sundays and Mondays — a mentee activated two days earlier then falls in the last completed week and triggers
  "missing weekly reports" — and now runs at a fixed mid-week time (the engagement tests pass on every weekday). Pint clean,
  `npm run build` passed, Playwright 12/12 passed, `npm audit` 0 vulnerabilities, `composer audit` clean after
  updating `laravel/fortify` 1.44.0 → 1.45.0 (low-severity login-throttle advisory, within the existing constraint).
  MySQL/MariaDB: CI matrix only (no local server).
- Deployment: no new infrastructure. `deploy.sh` runs the migration and `RolesAndPermissionsSeeder` (new
  permissions); the existing cron scheduler runs the three new commands; the existing queue worker sends
  notifications. `public/.user.ini` (12 MB uploads) and Nginx (26 MB bodies) already fit the 10 MB default
  attachment limit; attachments live in `storage/app/private/messages` and are covered by `deploy/backup.sh`.

## Known Issues

- Production blockers (backups, MySQL CI run, live GitHub verification) and
  GitHub limitations are listed in `docs/AUDIT.md`.
- Lazy loading now throws outside production: eager-load relations in new
  code, or pages will fail locally.

- Frontend build requires Node ≥ 20 (Vite 8). The default `node` on the dev
  machine is 18; use `nvm use 20`.
- French validation messages (`lang/fr/validation.php`) are not yet provided.
- The `intl` PHP extension is not installed locally; avoid `Number::*`
  formatting helpers (or install `php-intl` on servers).
- Platform-wide notification settings (AGENTS.md §9 General Settings) are
  not implemented; delivery is controlled per user only.
- Calendar has no training sessions, evaluation deadlines or internal events:
  no such dated entities exist yet, so these types are hidden rather than
  simulated (mentor meetings are shown since Phase 11).
- Phase 11: meeting times use the organizer's time zone; participants without a
  time zone see the platform default. No recurring meetings, calendar invites
  (ICS) or video-conferencing integration. Meeting attachments are limited to the
  report author's uploads. Engagement thresholds are environment settings (not
  editable in the UI). Cohort progress counts the cohort's active mentees at read
  time, so it changes when membership changes. Onboarding steps added later do
  not reopen completed onboardings.
- Phase 14: delivery is polling-based (a few seconds of delay; one request every 4 s per open conversation tab).
  Message search uses `LIKE`. No external link previews. Channel unread counts start when a member first opens
  Messages (no history appears as unread). Mentions still notify in muted conversations. Former direct participants
  keep read-only history (ADR-040). Attachments are capped at 12 MB by Livewire's temporary upload limit. Presence
  is approximate (last activity within 90 s). No demo messages are seeded. Edit history is kept for every edit,
  without a separate purge setting (retention removes it with the message).
- Bulk actions on tables are not implemented (no bulk workflow exists that
  is safe to batch); sorting is on the main admin/mentor tables only.
- Search uses `LIKE '%term%'`, which cannot use indexes; fine at current
  scale, revisit (FULLTEXT) if data grows.
- Roles and permissions are code-defined and shown read-only in System →
  Security (see ADR-019); custom roles are not supported.
- SMTP host checks resolve DNS before connecting; a DNS-rebinding attacker
  controlling the configured host could still change its address between
  check and connection. Only super admins (2FA, re-authenticated) can set it.
- Delivery history records messages handed to the mail server, not final
  inbox delivery (no bounce/webhook tracking).
- Invitation links carry the token in the URL (like Laravel password reset
  links), so it can appear in web server access logs until used or expired.
- FreeDev AI uses polling (1 request/s per open chat with a pending answer); fine for the expected load, switch
  to SSE/broadcasting if many users chat at once. Token estimates for the context budget are approximate
  (4 characters per token). Ollama's own concurrency (1) caps "Maximum concurrent generations".
- Notification counters refresh by polling (30 s); no broadcasting server is used.
- Laravel Boost (referenced in CLAUDE.md) was not installed: `boost:install`
  regenerates AGENTS.md and the project guidelines.

## Next Action

1. Fix production 2FA: deploy this change (or rebuild config/route caches in
   `current/`, docs/DEPLOYMENT.md §7), run `deploy/healthcheck.sh`, then enroll
   the super administrator and store the recovery codes. Add the
   `Browser end-to-end (2FA enrollment and login)` check to branch protection.
2. Push `main` and `release/v1.0` (deployment stays disabled); confirm all CI
   jobs pass, including `PHPUnit (mysql)` and `PHPUnit (mariadb)`.
3. Run the remaining root steps (docs/DEPLOYMENT.md §3) and the preflight as
   `freedev-deploy`; then Actions → Run workflow → `preflight`.
4. Enable `PRODUCTION_DEPLOY_ENABLED`, deploy, create the super administrator,
   verify System → Health and test a MariaDB restore (§6.3).
5. Create and install the GitHub App, then verify webhooks, OAuth linking and a
   manual sync on a real repository.
6. Browser/responsive pass on Phases 06–09 pages, CSP, French validation messages.
7. FreeDev AI: as root re-run `deploy/setup-server.sh` (installs `freedev-hub-ai-worker`), deploy, run
   System → Artificial Intelligence → Test AI connection on the server, then enable the module.
8. Phase 14: push `feature/phase-14-communication`, open a pull request, confirm the CI matrix (SQLite, MySQL,
   MariaDB, Playwright) and review before merging; render the `messages` video chapter.
