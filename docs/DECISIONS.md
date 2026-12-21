
# FreeDev Hub — Architecture Decisions

## ADR-001 — Application Architecture

Decision: Laravel modular monolith.
Reason: Simplicity, maintainability and scalability.

## ADR-002 — Achievement Validation

Decision: Mandatory mentor validation.
Reason: Ensure reliable and verified mentee progression.

## ADR-003 — Performance Evaluation

Decision: Configurable weighted evaluation criteria.
Reason: Consistent individual performance assessment.

## ADR-004 — GitHub Integration

Decision: Asynchronous synchronization using GitHub App.
Reason: Security, reliability and loose coupling.

## ADR-005 — User Interface

Decision: Livewire, Flux UI and Tailwind CSS.
Reason: Consistent, reactive and maintainable interfaces.

## ADR-006 — Authentication

Decision: Laravel Fortify (headless) with Blade/Flux views; public registration disabled.
Reason: Proven auth flows and rate limiting without custom code. Accounts are
provisioned by administrators; deactivated accounts are blocked at login and
signed out mid-session.

## ADR-007 — Roles and Permissions

Decision: Spatie Permission, with roles and permissions defined as PHP enums
(`App\Enums\Role`, `App\Enums\Permission`) and synced by an idempotent seeder.
Reason: Single source of truth in code, safe to re-run on every deployment.
Route/feature checks use permissions; resource-level rules will use Policies.

## ADR-008 — Navigation

Decision: Navigation is declared once (`App\Support\Navigation`) and filtered by
registered route and permission.
Reason: Modules appear automatically as they are delivered; no placeholder links.

## ADR-009 — UI Components

Decision: Flux UI free edition plus small Blade components in
`resources/views/components/ui` for gaps (tables, empty states, stats, dialogs).
Reason: Flux Pro is not installed; avoid paid or extra dependencies.

## ADR-010 — Mentorship Assignments

Decision: One active mentor per mentee; mentorship rows are never deleted.
Reassigning ends the current row (ended_by, end_reason) and creates a new one.
Reason: Complete, auditable assignment history; simple access rule
("active mentor of") for profiles, goals and report feedback.

## ADR-011 — Account Lifecycle

Decision: Admins provision accounts with a random password and a set-password
email; users are deactivated, never deleted. Accounts with active mentorships
cannot be deactivated or change role.
Reason: Preserve historical data and avoid orphaned mentorships.

## ADR-012 — Competency Assessments

Decision: Assessments are append-only rows; the latest per skill is the
current level. Only the active mentor can assess, with a required
justification. Skills are archived rather than deleted once used.
Reason: Traceable progression and explicit mentor assessment (no derived levels).

## ADR-013 — Training Workflow Status

Decision: A shared `WorkStatus` enum (assigned, in progress, pending review,
changes requested, validated) is introduced now; Phase 03 only exposes
Assigned → In progress. Submission and validation are added with the Review Center.
Reason: One workflow for training and tasks; no partial validation path.

## ADR-014 — Projects and Board

Decision: Project roles are per project (lead mentor / member mentee). The
Kanban uses Livewire's built-in `wire:sort`; the board only allows
Assigned ↔ In progress, while review states are locked until reached through
submissions and reviews.
Reason: Keeps the validation rule ("mentor-validated only") enforced server-side
and avoids a JS drag-and-drop dependency.

## ADR-015 — Attachments

Decision: Task attachments are stored on the private `local` disk and streamed
through an authorized controller; type and size are whitelisted.
Reason: Mentee work may be private; no public URLs.

## ADR-016 — Review Workflow

Decision: Tasks and training implement a `Reviewable` contract and share one
submission/review model (polymorphic `submissions`, one `review` per
submission). Decisions are final; corrections happen through a new submission.
Reason: Single, auditable validation path; reviewer, decision, date and
evidence are always recorded; only explicit mentor approval validates work.

## ADR-017 — Project Evaluations

Decision: Evaluations snapshot the template name and each criterion's name and
weight into `project_evaluation_scores`; scores are integers 0–10 and weights
whole percentages totalling 100, giving a final score out of 100. Evaluations
open only when the project is Completed; publishing is final. Pedagogical
closure (`projects.closed_at`) requires a published evaluation for every
participating mentee and freezes membership and status.
Reason: Preserve historical criteria and scores, keep the official score
traceable (publisher, date), and make closure a meaningful checkpoint.

## ADR-018 — Progress and Analytics

Decision: Official progression is computed on read by `MenteeProgress`
(no denormalised counters) from validated tasks/training, the latest
assessment per skill and published evaluations. Charts use Chart.js through
one Alpine component (`<x-ui.chart>`).
Reason: A single source of truth that cannot drift from the validation
records; acceptable cost at current scale (revisit with caching if needed).

## ADR-019 — Super Administrator and System Settings

Decision: `super_admin` is a separate role with technical permissions only;
super admins are separate accounts (invited from System → Security or created
with `system:create-super-admin`), never assigned by administrators. Platform
settings live in one typed key/value store (`system_settings`, secrets
encrypted with the app key, previous value kept for revert) applied in memory
at boot; integration credentials live in `integration_settings`
(`encrypted:array`). `.env` is never written. Roles and permissions stay
defined in code (synchronized by the seeder) and are shown read-only.
System routes require 2FA and a password confirmation younger than 15 minutes;
Livewire actions re-check it.
Reason: Separation of technical and organizational administration, a single
configuration mechanism, no secret exposure, reproducible permissions.

## ADR-020 — Feature Flags, Resources and Health

Decision: Optional modules (Resource Center, Weekly reports, Learning paths)
are enabled unless a `feature_flags` row disables them; enforcement is in
routes, actions and navigation, and data is never deleted. Resource
visibility uses rule rows per type (role, cohort); a type without rows does
not restrict. Health checks report measured or Unknown states only and are
persisted for history; scheduler liveness is a heartbeat command.
Reason: Mandatory mentor validation cannot be bypassed by toggles; honest
operational data.

## ADR-021 — Workspace Shell, Search, Inbox and Notifications

Decision: A single top bar (search, quick actions, calendar, inbox,
notifications, resources, language, appearance, profile) sits beside the
existing sidebar; on small screens secondary entries collapse into one menu.
Global search is database-backed (`LIKE`, wildcards escaped, minimum 2
characters, 5 results per category), every category scoped by the same
permissions/policies as its page; pages and quick actions are matched by
label. The "Inbox" is an operational queue computed from live workflow data
(pending reviews, blockers, overdue work, evaluations to write, missing
weekly report, unassigned mentees, health issues) — there is no messaging
module. The calendar reads due dates from existing tables (tasks,
milestones, projects, training assignments, goals, cohorts) and stores
nothing. Notifications use Laravel's `notifications` table: in-app delivery
is synchronous (after commit), e-mail is opt-in per type and queued through
the configured mailer. Quick-action "create" links reuse existing modals via
`?new=1`, honoured only when the user is authorized.
Reason: Real functionality without new entities or a search engine; no
duplicated data; authorization stays server-side.

## ADR-022 — GitHub Integration

Decision: A GitHub App (read-only permissions) authenticates with a JWT and
per-installation tokens (cached encrypted, fixed API host, plain HTTP client —
no SDK). Activity (commits, issues, pull requests, submitted reviews) is
stored per linked repository row in `github_activities`, deduplicated by
`(repository_id, type, GitHub id)` through upserts. Sources: signed webhooks
(queued, delivery ids kept 14 days against replays), hourly reconciliation
(`github:sync`, incremental with a 1-hour overlap, first run 90 days) and
manual sync; every run is recorded in `github_sync_runs` with a sanitized
error. Identities are mapped only through GitHub OAuth (verified numeric id),
never by e-mail or self-declared login; attribution is resolved at read time,
so linking later attributes past activity. GitHub milestones are not imported:
platform milestones remain the single source.
Reason: GitHub statistics are indicators; nothing in this module writes
tasks, submissions, reviews, assessments or evaluations, so mentor validation
cannot be bypassed, and the platform works with the integration disabled.

## ADR-023 — Release-based Deployment from CI

Decision: Production deploys only from `release/v1.0`, by the CI workflow's
`deploy` job after Pint, PHPUnit (SQLite + MySQL), frontend build and audits
pass, gated by the `PRODUCTION_DEPLOY_ENABLED` variable and the GitHub
`production` environment. CI pushes the exact tested commit over SSH to a bare
repository on the server and runs `deploy/deploy.sh` from that commit, which
builds a new directory under `releases/`, links `shared/.env` and
`shared/storage`, backs up MySQL + `storage/app` in maintenance mode, migrates,
seeds reference data only, then switches the `current` symlink atomically.
A failed health check switches the code back; migrations are never reversed
automatically (restore a pre-deploy backup instead). Backups are plain
`mysqldump` + `tar` scripts (no package), optionally GPG-encrypted and copied
off-site with rsync; their status file feeds System → Health.
Reason: no GitHub credentials or sudo rights on the server, reproducible
releases, zero-downtime code switches, and a recovery path that never guesses
how to undo schema changes.

## ADR-024 — Livewire Endpoint Gate and Browser E2E Tests

Decision: deployments verify Livewire's APP_KEY-hashed endpoints, not only
`/up`. `system:verify-livewire` runs after the route cache is built, and
`deploy/healthcheck.sh` fetches the Livewire script and probes the update
endpoint the login page advertises (deploy, preflight and CI). Critical
browser flows are tested with Playwright (`@playwright/test`, dev only)
against an isolated production-like server with cached routes; the first
suite covers mandatory 2FA enrollment and sign-in. `/settings/two-factor`
requires a recent password confirmation before the page loads.
Reason: a route cache built before an `APP_KEY` correction made every
Livewire action 404 while `/up` stayed healthy, and PHPUnit/Livewire tests
cannot see a missing JavaScript asset. Playwright needs no PHP-side driver
and runs headless in CI; Dusk would add a second PHP test stack.

## ADR-025 — Account Invitations through a Dedicated Password Broker

Decision: organizational accounts are created pending and activated by an
emailed, single-use, expiring invitation. Tokens use Laravel's password
broker with a separate `invitations` broker and table; the queued job creates
the token at send time; activation status is derived from `is_active`,
`activated_at` and the invitation columns (not a stored status). Existing
accounts are backfilled as activated. Super administrators keep their
separate provisioning.
Reason: reuses the framework's hashed token storage, expiry and single-use
deletion instead of custom crypto; separate tables keep password resets and
invitations from invalidating each other; creating the token inside the job
keeps it out of queue payloads; a derived status cannot drift from the data.

## ADR-026 — Email Design System

Decision: all transactional emails are built from one content model
(`EmailContent`) rendered by one Blade layout and a small set of email
components, with a generated plain-text twin. Notifications use
`MailMessage::view()` with the same views instead of Laravel's default
notification theme. Editable templates hold only the message text, one per
language; notices, cards and the footer are code. Users declare their locale
through `HasLocalePreference`.
Reason: a single structure keeps every email consistent and testable,
avoids duplicated HTML, guarantees security and expiry information even in
customized templates, and lets the administration preview exactly what is sent.

## ADR-027 — FreeDev AI: Queued Generation with Polled Partial Output

Decision: AI answers are generated by a queued job on a dedicated `ai` database
queue connection and Supervisor program, which streams Ollama's `/api/chat`
into the message row every 0.5 s; the Livewire page polls once per second
while an answer is pending. Concurrency is bounded by a pool of cache-lock
slots; every state transition is a conditional update. Providers sit behind
`AIProviderInterface`; the endpoint is server-controlled (`.env` + host
allowlist), runtime limits live in `SystemSettings`, the on/off state in
Feature management with a configurable default (off). Markdown is rendered
server-side by CommonMark with HTML escaped; highlight.js colours code
client-side.
Reason: CPU-only inference takes minutes per answer, so it must not hold
PHP-FPM workers or share the e-mail worker; polling plain HTTP requests is
reliable behind Nginx without SSE/WebSocket buffering changes or a broadcast
server; database rows make output survive reloads and give cancellation and
retry a single source of truth. The abstractions reuse existing settings,
feature-flag and audit mechanisms instead of a parallel configuration system.

## ADR-028 — Isolated narrated documentation recordings

Decision: keep video documentation in `tools/video-docs`, with a dedicated Playwright configuration,
private SQLite/storage/cache directories, existing demo seeders, off-camera real Fortify authentication,
local Piper narration and FFmpeg rendering. Never register demonstration routes or providers in production.
Browser and Laravel HTTP calls fail closed outside the demo origin/local AI fixture; mail is faked.
Narration scripts are bilingual JSON, timed from synthesized WAVs; chapters can be exported independently
or assembled into role guides. Only validated MP4/SRT exports and non-sensitive manifests are artifacts.
Reason: real interfaces and workflows remain demonstrable without touching production data, changing
business rules, weakening 2FA or requiring a paid narration service. Separate manual CI keeps rendering
failures independent of deployment. Immutable voice revisions, dependency pins and run manifests support
reproduction without claiming byte-identical browser video.

## ADR-029 — Mentor-created mentees and role-aware workflow notifications

Decision: mentors create mentees through a dedicated `mentees.create` permission and `MenteeAccountPolicy`
(Gate abilities `createMentee`, `resendMenteeInvitation`), never `users.manage` or `mentorships.manage`.
`CreateMentee` fixes the role (mentee) and mentor (the actor) server-side, reuses `CreateUser`,
`AssignMentor`, the invitation job and the audit log in one transaction, refuses any existing e-mail address
(no take-over; the mentor is referred to an administrator) and notifies administrators instead of asking
for approval. Mentorship assignments and endings are now audited. All workflow notifications go through
`Notifier`, which receives candidates from `Recipients` (roles, active mentorships, project membership and
leads, assignments) and, after commit, drops the actor, inactive accounts and duplicates, checks each
recipient's policy for the record, builds the link and message per recipient and language, and claims an
event key in `notification_dispatches` (unique per user and event) so retries and repeated requests never
notify twice. Administrators receive oversight events only (new mentees, failed invitations, activations,
new and closed projects, blockers on high/urgent tasks); super administrators receive none. Notification
types belong to five categories; e-mail stays opt-in per type and only submitted preferences are stored, so
new types follow defaults. "Action required" is a stored flag queried by matching the JSON text.
Reason: least privilege for mentors with a complete audit trail; one place for recipient and delivery rules
instead of per-action ad hoc lists; a database unique key is idempotent across SQLite, MySQL and MariaDB
whatever channels the recipient enabled (in-app history alone cannot deduplicate e-mail-only users), and
JSON boolean comparison differs between MySQL and MariaDB.

## ADR-030 — Onboarding: computed checks, recorded completions, mentor approval

Decision: the checklist is configuration (`onboarding_steps`, archived rather than deleted) and each mentee has
one `mentee_onboardings` row. Automatic steps are evaluated from platform records (activation, profile with time
zone, GitHub account, published initial assessment, development goal, training assignment) and recorded once by
`SyncOnboarding`; manual steps are confirmed by the mentee or the mentor. GitHub applies only when the mentor marks
the mentee's path as requiring it. Only the active mentor's approval completes onboarding; approval never writes
competency assessments. Mentees existing before Phase 11 are backfilled as completed (`backfilled`).
Reason: one source of truth for facts the platform already knows, an explicit human decision at the end, no
reminders to accounts that were onboarded before the feature, and no competency inference from onboarding.

## ADR-031 — Plan and cohort targets reference existing records without a morph map

Decision: development-plan and cohort-objective items store `item_type` (`PlanItemType`) + `item_id`, unique per
plan/objective, validated against the mentee (goals, tasks, projects) or the catalog (skills, training, learning
paths). Progress is computed on read by `AchievementEvaluator` (batched per type): achieved goals, validated
training and tasks, fully validated learning paths, published project evaluations, latest mentor assessment at or
above the target level. Plan status never validates anything.
Reason: no duplicated goals or training; the existing Relation morph map (task, training assignment) stays
untouched; official progress keeps the Phase 07 rule (ADR-018) of validated achievements only.

## ADR-032 — Meetings stored in the application time zone, entered in the user's

Decision: `users.timezone` (nullable, platform default otherwise); meeting times are parsed from the organizer's
time zone, stored in the application time zone with the organizer's zone recorded, and displayed in each viewer's.
Conflicts are checked for organizer and participants inside a transaction that locks their user rows. Every change
(created, updated, rescheduled with previous times, completed, cancelled with reason) is a `meeting_changes` row.
`provider`/`provider_reference` (default `external` + URL) leave room for a BigBlueButton adapter without schema
changes. Reminders and overdue notices are idempotent through `notification_dispatches` keys per window/due date.
Reason: correct times across zones without per-row conversions in queries; race-free conflict checks on SQLite,
MySQL and MariaDB; history kept; no video server in this phase.

## ADR-033 — Private meeting notes are encrypted and author-only

Decision: `meeting_private_notes` (unique per meeting and author) with an `encrypted` cast and the body hidden from
serialization; read only by querying on the current user's id; mentees cannot write them. Reports have a separate
draft/published lifecycle; drafts are visible to the organizer only; attachments use the private disk and a
policy-checked controller.
Reason: private notes can never leak through a report, a Livewire payload, a JSON response or a database dump read
without the application key.

## ADR-034 — Engagement indicators are explainable signals with one open alert

Decision: `EngagementMonitor` computes indicators (each with value, threshold result and summary) from platform
activity only; GitHub activity is not an input. Status: Inactive when quiet beyond `inactive_after_days`,
Follow-up required at `follow_up_signals` triggered indicators, Needs attention at one. `engagement_alerts` keeps
history; `open_mentee_id` (nullable unique, cleared on resolution) enforces one unresolved alert per mentee on every
database. Alerts escalate (and notify) only when worse, auto-resolve when back to normal, and respect a cooldown
after a manual resolution. Thresholds are configuration (`config/mentorship.php`).
Reason: mentors see why a mentee is flagged; no duplicate notifications; never a competency or performance score.

## ADR-035 — Mentorship permissions and scope

Decision: new permissions `mentorship.monitor` (organizational read access), `mentorship.configure` (onboarding
steps, criteria), `cohort-objectives.manage` (admin) and `meetings.manage` (admin, mentor). Mentor access to
onboarding, assessments, plans, alerts and cohort objectives is derived from active mentorships at request time
(`MentorshipScope`), so reassignment removes the former mentor's access immediately; administrators monitor but do
not approve onboarding, write assessments or edit plans. Super administrators get no mentorship notifications.
Reason: least privilege consistent with ADR-029; no stored access lists that could go stale.

## ADR-036 — Message delivery by polling, no broadcasting server

Decision: open conversations refresh with `wire:poll` (4 s, only while the tab is visible), the conversation list
every 15 s and the top-bar counter every 30 s. Typing indicators and presence are short-lived cache entries
(`Presence`). Laravel Reverb and broadcasting were evaluated and not adopted: `BROADCAST_CONNECTION` stays as is,
no WebSocket process, Supervisor program, Nginx upgrade location or paid service is needed. Reconnection and
fallback are inherent (the next poll catches up); the server stays the single source of truth for authorization.
Reason: works on the existing shared PHP-FPM server and in CI without extra infrastructure; the expected load
(tens of concurrent users) is small. Revisit with Reverb if polling load becomes measurable, keeping the same
policies for private channel authorization.

## ADR-037 — Channel access is derived from membership at read time

Decision: `conversations` holds direct, project, cohort and development-plan conversations.
`conversation_participants` stores per-user state (last read message, mute, archive, pin) and defines membership
only for direct conversations. Project channels are readable by current project members, cohort channels by
users of the cohort and mentors of its active mentees, plan discussions by the plan's mentee (once the plan is no
longer a draft) and the mentee's active mentor (`CommunicationAccess`). Announcement channels accept posts from
managers only (project leads, cohort mentors, moderators); archived channels and plans are read-only. Default channels are created on
demand (`ChannelDirectory`); state rows are created already caught up so history does not appear unread.
Reason: membership changes, mentor reassignment and project departures take effect immediately without sync jobs
or stale access lists (same principle as ADR-035).

## ADR-038 — Moderation without reading private conversations

Decision: administrators (`communication.moderate`) can open project and cohort channels, archive them and manage
reports. They never list or open direct conversations or plan discussions; the moderation page shows only the
reported message and the report. Removing a message, resolving a report, archiving/reopening a channel and
changing communication settings are audited. Reporters and authors cannot resolve reports about their own
messages. Messages with an open report are kept by the retention job.
Reason: AGENTS.md and the Phase 14 brief require confidentiality of private conversations; moderation must be
explicit and traceable.

## ADR-039 — Super administrators manage settings, not messages

Decision: the super administrator role gets no `messages.use` permission, appears in no contact list or
announcement audience, and receives no communication notifications. System → Communication shows limits and
service status (queue, failed jobs, retention run, counts) without any message content.
Reason: technical administration must not grant access to private communication.

## ADR-040 — Former direct participants keep read-only history

Decision: when a mentorship or project membership ends, both users keep their existing direct conversation in
read-only mode (labelled "Former participant"); they cannot post until a new relationship allows it. Channel
access ends immediately.
Reason: conversation history is part of the follow-up record; removing it would lose context, while posting
must follow current relationships.

## ADR-041 — Usernames for mentions, sanitized rendering, safe references

Decision: additive nullable unique `users.username`, backfilled from names and generated for new users, used for
`@username` mentions. Message bodies are rendered once on write with the existing `Support\Markdown` (HTML
escaped, unsafe links removed), then mentions and GitHub issue/PR links are annotated with DOMDocument; only users
allowed to receive the message become mentions. Shared records (task, meeting, action item, plan) are re-checked
against the viewer's policies on every render. No external link previews are fetched (no SSRF surface).
Attachments are served with `nosniff`, a sandbox CSP and `no-store`; images display inline only on request.
Reason: XSS and data-leak prevention with existing components; no new dependency.
