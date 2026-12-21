
# AGENTS.md — FreeDev Hub

## 1. Project Overview

FreeDev Hub is a mentorship, competency tracking, project
management and performance evaluation platform for FreeDev.

Website: https://freedev.dev/

The objective is to track mentees from beginner level to
professional autonomy through training, projects, mentor
validations and individual performance evaluations.

## 2. Technology Stack

- PHP 8.4, Laravel 13
- Laravel Fortify 1 (headless authentication, 2FA)
- Livewire 4, Flux UI 2 (free edition)
- Tailwind CSS 4, Vite 8 (Node ≥ 20)
- MySQL 8 (production)
- SQLite (local development and testing)
- Spatie Laravel Permission 8
- Chart.js 4
- GitHub App: REST API and signed webhooks (HTTP client, no SDK)
- Database queue and scheduler (cron)
- PHPUnit 12, Laravel Pint
- GitHub Actions CI (`.github/workflows/ci.yml`)

Use compatible dependency versions.
Respect the existing project configuration.
Use a modular monolith architecture.
Avoid unnecessary dependencies and overengineering.

## 3. User Roles

### Administrator
- Manage users, roles and permissions.
- Manage mentors, mentees and cohorts.
- Assign mentees to mentors.
- Manage skills and evaluation criteria.
- Monitor projects and platform-wide statistics.

### Mentor
- Manage assigned mentees.
- Assign projects, tasks and training.
- Review and validate submissions.
- Assess competencies.
- Evaluate mentees after each project.
- Provide feedback and development goals.

### Mentee
- Access assigned tasks, projects and training.
- Update work progress.
- Report blockers.
- Submit completed work with evidence.
- Access feedback, evaluations and personal progress.

Enforce authorization server-side using Laravel Policies.

## 4. Core Modules

### Mentorship
- Cohort management.
- Mentor-mentee assignments.
- Assignment history.
- Individual development goals.
- Weekly progress reports.

### Competency Management
- Skill categories and skills.
- Individual competency assessments.
- Assessment history and supporting evidence.

Competency levels:
- 0: Not acquired.
- 1: Beginner.
- 2: Assisted practitioner.
- 3: Autonomous.
- 4: Advanced.

### Training Management
- Training catalog.
- Internal and external learning resources.
- Training assignments.
- Learning paths.
- Training submissions and validation.

### Project Management
- Projects and project members.
- Milestones and deadlines.
- Tasks, priorities and assignments.
- Kanban and list views.
- Comments and attachments.
- Skills associated with tasks.
- GitHub repository associations.

### Review Center

All completed tasks and training must be reviewed
by an authorized mentor.

Workflow:

Assigned -> In Progress -> Pending Review -> Validated

Pending Review -> Changes Requested -> In Progress

Rules:
- Mentees cannot validate their own work.
- Mentors can approve or request corrections.
- Corrections require feedback.
- Record reviewer, decision, date and evidence.
- Only validated achievements update progress cards.
- Pending submissions remain visible in workspaces.
- Competency levels require explicit mentor assessment.
- GitHub events must never automatically validate work.

### Project Performance Evaluation

At the end of every project, mentors must individually
evaluate each participating mentee.

Default criteria and weights:

| Criterion                  | Weight |
|----------------------------|--------|
| Technical skills           | 20%    |
| Work and code quality      | 15%    |
| Problem-solving            | 15%    |
| Autonomy and initiative    | 10%    |
| Deadline management        | 10%    |
| Communication              | 10%    |
| Teamwork                   | 10%    |
| Discipline and commitment  | 5%     |
| Documentation              | 5%     |

Each criterion is scored from 0 to 10.

Final score = SUM(score * weight / 10)

Requirements:
- Configurable evaluation templates.
- Weights must total 100%.
- Individual evaluation per mentee and project.
- Strengths, weaknesses and recommendations.
- Draft and published evaluation states.
- Preserve historical criteria and scores.
- Only published evaluations update progress cards.
- Require all mentee evaluations before pedagogical
  project closure.

### GitHub Integration

Use a GitHub App with minimum required permissions.

Synchronize:
- Repositories.
- Commits.
- Issues.
- Pull requests.
- Code reviews.
- Milestones.
- Contributor activities.

Use background jobs, signed webhooks and scheduled sync.
Associate GitHub identities with platform users.
Prevent duplicate events and respect API rate limits.
Never expose credentials.

GitHub statistics are activity indicators, not direct
measurements of competency or productivity.

The platform must work without GitHub integration.

### Advanced Mentorship Management (Phase 11)

- Onboarding: configurable checklist (automatic, mentee or mentor steps)
  closed by the active mentor's approval; GitHub only when the learning
  path requires it; reminders; never validates competencies.
- Initial assessment: configurable criteria and catalog skills, draft →
  published (final), compared with later competency assessments.
- Individual development plans: Draft, Active, On hold, Completed,
  Archived; items reference existing goals, skills, training, learning
  paths, tasks and projects; progress from validated work only.
- Mentorship meetings: types, participants, time zones, conflicts,
  reminders, reports, encrypted author-only private notes, follow-up
  action items, attachments. Ready for a future BigBlueButton provider.
- Engagement monitoring: explainable indicators from platform activity
  (not GitHub), one open alert per mentee, acknowledge/resolve history.
  Signals, never competency or performance scores.
- Cohort objectives: targets, deadlines, responsible mentors, collective
  progress and cohort comparison.

Thresholds live in `config/mentorship.php`. Mentor access always follows
active mentorships.

### Communication and Collaboration (Phase 14)

- Private messages: mentor ↔ active mentees, mentor ↔ mentor, members of
  the same open project, administrators ↔ anyone with messaging access.
  History, unread counters, replies, edits (with revision history),
  deletion, reactions, read receipts, mute, archive and pin per user.
- Channels derived from existing records: project channels (general,
  technical, Q&A, announcements, custom by project leads), cohort channels
  (general, announcements, Q&A, knowledge sharing, training) and one
  private discussion per development plan. Access follows project, cohort
  and mentorship membership at read time; nothing is copied.
- Messages: sanitized Markdown, highlighted code, @username mentions,
  GitHub issue/PR references, shared task, meeting, action item and plan
  references (shown only to viewers allowed to see them), validated
  attachments on the private disk behind a policy-checked download.
- Announcements: audiences (everyone, mentors, mentees, cohorts, projects,
  users), scheduling, expiration, pinning, priority, acknowledgements.
- Moderation: explicit reports, channel archiving, settings in
  System → Communication. Administrators never read private conversations
  unless a participant reports a message; super administrators have no
  messaging access at all.
- Delivery by Livewire polling (no broadcasting server). Messages never
  validate competencies, tasks or training.

Limits live in `config/communication.php` and System → Communication.

### Mentee Progress Card

Each mentee has an individual development profile:

- Personal information.
- Assigned mentor and cohort.
- Validated skills and competency levels.
- Validated training and tasks.
- Completed and evaluated projects.
- Published project scores.
- Performance evolution.
- Development goals.
- Mentor feedback.
- Achievement timeline.

Only the mentee, authorized mentors and administrators
can access this profile.

### Analytics and Dashboards

Admin dashboard:
- Global mentorship statistics.
- Cohort progression.
- Project completion.
- Skills distribution.
- Pending validations.
- Performance evolution.

Mentor dashboard:
- Assigned mentees.
- Pending reviews.
- Individual progression.
- Overdue tasks and blockers.
- Pending project evaluations.

Mentee dashboard:
- Current assignments.
- Learning progress.
- Upcoming deadlines.
- Feedback and evaluations.
- Validated achievements.

## 5. Data Architecture

Main entities:

- users
- roles
- permissions
- cohorts
- mentorships
- skill_categories
- skills
- skill_assessments
- trainings
- training_assignments
- training_skills
- projects
- project_members
- milestones
- tasks
- task_assignments
- task_skills
- submissions
- submission_evidences
- reviews
- evaluation_templates
- evaluation_criteria
- project_evaluations
- project_evaluation_scores
- repositories
- github_accounts
- github_activities
- development_goals
- weekly_reports
- onboarding_steps, mentee_onboardings, onboarding_step_completions
- assessment_criteria, initial_assessments, initial_assessment_scores
- development_plans, development_plan_items, development_plan_notes
- meetings, meeting_participants, meeting_changes, meeting_reports,
  meeting_private_notes, meeting_attachments, meeting_action_items
- engagement_alerts
- cohort_objectives, cohort_objective_items, cohort_objective_mentor
- conversations, conversation_participants, messages, message_revisions,
  message_reactions, message_mentions, message_attachments, message_reports
- announcements, announcement_targets, announcement_reads
- notifications
- audit_logs

Use appropriate foreign keys, indexes, unique constraints
and database transactions.

Preserve historical data and validation traceability.


## 6 . Global UI/UX and Application Navigation

Build a premium, modern, responsive SaaS workspace
inspired by Linear, Attio, Vercel and Raycast.

Avoid generic admin dashboard templates.

### Application Shell

Create a consistent application layout containing:

- Collapsible role-based sidebar.
- Persistent top navigation bar.
- Breadcrumb navigation.
- Contextual page titles and actions.
- Responsive main content area.
- Mobile navigation.
- Light, dark and system appearance modes.

### Top Navigation

Include:

- Global search and command palette.
- Role-based quick actions.
- Calendar.
- Notification center with unread counter.
- Inbox for operational communications.
- Quick access to FreeDev resources and services.
- Language selector.
- Appearance selector.
- User profile menu.

Keep the topbar compact.
Group secondary actions into dropdowns on small screens.

### Global Search

Implement a real global search accessible through
Ctrl+K and Cmd+K.

Search across authorized:

- Users and mentees.
- Mentors and cohorts.
- Projects and tasks.
- Training and competencies.
- Published evaluations.
- Resources and documentation.

Requirements:

- Categorized search results.
- Debounced search queries.
- Keyboard navigation.
- Direct navigation to selected results.
- Recent searches.
- Quick commands.
- Loading and empty states.
- Server-side authorization.
- Efficient indexed database queries.

Start with database-backed search.
Do not introduce a dedicated search engine unless needed.

### Data Tables

Every relevant listing must support:

- Search.
- Contextual filters.
- Sorting.
- Pagination.
- Status indicators.
- Row actions.
- Authorized bulk actions.
- Clear filters.
- Empty and loading states.

Preserve filters in URL query parameters where useful.

### Quick Actions

Provide contextual creation and workflow actions
based on the authenticated user's permissions.

Never expose unauthorized actions.

### Calendar

Centralize authorized:

- Task deadlines.
- Project milestones.
- Training sessions.
- Mentor meetings.
- Evaluation deadlines.
- Internal events.

Provide monthly, weekly and agenda views.

Reuse existing dates and domain entities.
Avoid duplicating project and task data.

### Notification Center

Support:

- In-app notifications.
- Optional email notifications.
- Unread counters.
- Mark as read and mark all as read.
- Direct links to related records.
- Notification preferences.
- Assignment, review and evaluation notifications.
- Deadline reminders.

Respect configured SMTP settings and user preferences.

### Design System

- Use existing FreeDev branding.
- Use Inter or an equivalent clean sans-serif font.
- Use consistent iconography.
- Use subtle borders and shadows.
- Use a consistent spacing scale.
- Use accessible typography and contrast.
- Build compact and reusable components.
- Maintain consistent form layouts.
- Provide contextual tooltips.
- Use toast notifications for action feedback.
- Use confirmation dialogs for sensitive actions.
- Implement skeleton and empty states.

Avoid excessive gradients, rounded containers,
large cards, animations and redundant headings.

### Functional UI Requirements

Every visible button, search input, filter, menu,
dropdown and navigation link must work.

Do not introduce placeholder actions or fake statistics.

Hide unfinished features until implemented.

Enforce permissions both in the UI and on the server.

### Implementation Strategy

Improve the existing interface incrementally.

Reuse existing Livewire, Flux UI and Tailwind components.
Centralize layout components and design tokens.

Do not rebuild completed business modules.

Test navigation, search, permissions, filters,
responsive layouts and notification workflows.

Document progress in docs/PROGRESS.md.


## 7. Engineering Standards

- Follow Laravel conventions.
- Apply SOLID principles pragmatically.
- Keep business logic outside Livewire components.
- Use Actions and Services for complex operations.
- Use Enums for statuses.
- Use Policies for authorization.
- Validate all inputs server-side.
- Use transactions for critical operations.
- Make validation operations idempotent.
- Prevent N+1 queries.
- Use pagination for large datasets.
- Protect sensitive information.
- Use reusable components.
- Provide factories and realistic demo seeders.
- Write tests for critical business rules.
- Avoid premature abstractions.
- Never use fake data as production functionality.
- Never mark unfinished features as completed.

## 8. Implementation Roadmap

Phase 01: Foundation, authentication and design system.
Phase 02: Users, roles, cohorts and mentorship.
Phase 03: Competencies and training management.
Phase 04: Projects, milestones and task management.
Phase 05: Submission and mentor validation workflows.
Phase 06: Project performance evaluations.
Phase 07: Mentee progress cards and dashboards.
Phase 08: Super Administrator and System Administration.
Phase 09: GitHub integration.
Phase 10: Testing, security and deployment.
Phase 11: Advanced mentorship management (onboarding, initial
assessment, development plans, meetings and reports, engagement
monitoring, cohort objectives).
Phase 14: Communication and collaboration (private messages, project
and cohort channels, announcements, moderation).

Implement incrementally.
Each phase must be functional and tested.


## 9. Super Administrator & System Administration

Introduce a fourth role: `super_admin`.

Separate technical administration from organizational
administration.

The Super Administrator manages platform-wide technical
configuration, security, integrations and shared resources.

### General Settings
- Application name, logo and branding.
- Default language and timezone.
- Registration and invitation settings.
- Maintenance and notification settings.

### Mail & SMTP
- SMTP host, port and encryption.
- SMTP username and password.
- Sender name and address.
- Connection testing and test emails.
- Email templates and delivery status.
- Apply validated mail settings at runtime.

### Integrations
- GitHub App configuration.
- External service integrations.
- API credentials and webhook settings.
- Integration status and synchronization history.
- Enable or disable individual integrations.

### Resource Center
Manage a centralized resource library containing:
- Development tools.
- Learning resources.
- Internal services.
- Technical documentation.
- Starter kits and project templates.
- AI tools and productivity resources.
- Career and professional opportunities.

Each resource supports:
- Title, description, category and icon.
- External URL or file attachment.
- Role-based and cohort-based visibility.
- Draft, published and archived status.
- Optional access instructions.
- Search, filtering and categorization.

### System Health
- Database connectivity.
- Queue and failed job monitoring.
- Scheduler heartbeat.
- Storage usage.
- Integration health.
- Application version.
- Sanitized error summaries.
- Backup status when available.

Display actual monitored states, including unknown
or unavailable states. Never simulate operational data.

### Security & Audit
- Manage roles and permissions.
- Enforce two-factor authentication for super admins.
- Monitor sensitive administrative actions.
- Audit configuration changes.
- Manage active sessions.
- Prevent deletion of the last super administrator.

### Feature Management
- Enable or disable optional modules.
- Preserve existing data when disabling modules.
- Enforce feature availability server-side.

### Security Rules
- Restrict technical settings to super administrators.
- Encrypt configurable secrets at rest.
- Mask credentials in the UI.
- Never expose secrets in logs, responses or audit records.
- Never modify the .env file through the web interface.
- Require re-authentication for sensitive changes.
- Validate configuration before applying changes.
- Support rollback when configuration changes fail.
- Prevent SSRF in connection testing and integrations.
- Never expose unrestricted shell or SQL execution.
- Do not bypass mandatory mentor validation workflows.

### UI/UX
Create a dedicated System Administration workspace
with its own navigation and technical dashboard.

Reuse the existing design system and UI components.
Keep technical settings separate from daily mentorship
and project management operations.

### Additional Data Entities
- system_settings
- integration_settings
- feature_flags
- resource_categories
- resources
- resource_visibilities
- system_health_checks
- audit_logs
- email_templates

Reuse existing tables where appropriate.
Avoid duplicate configuration mechanisms.

### Testing
Test permissions, encrypted settings, SMTP configuration,
resource visibility, feature flags and audit logging.


## 10. Agent Working Rules

Before starting:
- Read AGENTS.md.
- Read docs/PROGRESS.md if available.
- Inspect only files relevant to the current task.
- Check existing dependencies and conventions.

During implementation:
- Reuse existing code and components.
- Avoid unrelated refactoring.
- Avoid repeated repository-wide scans.
- Do not repeat project specifications.
- Do not generate unnecessary documentation.
- Keep code simple, maintainable and production-ready.
- Resolve minor technical decisions independently.
- Ask questions only when genuinely blocked.
- Never silently change core business rules.

After implementation:
- Run relevant tests.
- Fix introduced errors.
- Update docs/PROGRESS.md.
- Record significant decisions in docs/DECISIONS.md.
- Report changes, test results and remaining issues.
- Keep responses concise.

## 11. Definition of Done

A feature is complete only when:

- Business requirements are implemented.
- Authorization is enforced.
- Database integrity is preserved.
- UI is responsive and consistent.
- Error and empty states are handled.
- Relevant tests pass.
- No regression is introduced.
- Progress documentation is updated.

## 12. Core Business Principle

Learn -> Practice -> Submit -> Review -> Validate -> Progress

Only mentor-validated achievements and published
evaluations contribute to official mentee progression.

