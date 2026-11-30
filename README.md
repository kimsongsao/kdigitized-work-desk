# WorkDesk

A multi-tenant help desk and project management app for companies of every size, from a small café answering customer questions to an enterprise IT, HR or software team. Each company gets its own isolated workspace with tickets, SLAs, workflow automation, projects with task boards and burndown charts, reports, an API and single sign-on, in **English and Khmer**.

Built by [Kdigitized Solutions](https://kdigitized.com).

---

## Contents

- [Features](#features)
- [Plans](#plans)
- [Tech stack](#tech-stack)
- [Getting started](#getting-started)
- [Demo accounts](#demo-accounts)
- [Configuration](#configuration)
- [Running in production](#running-in-production)
- [Architecture](#architecture)
- [REST API](#rest-api)
- [Localization](#localization)
- [Testing](#testing)
- [Roadmap](#roadmap)

---

## Features

### Tickets

- Guided ticket form: pick a topic, add a title, describe the problem, choose urgency.
- Describe a problem by typing, **dictating** (speech to text in English or Khmer), or recording a **voice note**.
- Drag and drop **attachments** (up to 5 files, 10 MB each). Files are stored privately and only served to people allowed to see the ticket.
- Conversation thread with **internal notes** that are hidden from the requester.
- Status workflow (Open → In Progress → On Hold → Resolved → Closed) with enforced transitions. A requester's reply reopens a resolved ticket.
- One-click agent actions: *Assign to me*, *Start working*, *Put on hold*, *Mark resolved*, *Reopen*.
- **Bulk actions** on the ticket list: select tickets to assign, re-prioritise or change their status in one go. Tickets you cannot change are skipped.
- **Quick views** for staff: *Assigned to me*, *Unassigned*, *My teams*, *At risk*, *Breached*.
- Activity timeline for every change.

### Projects and tasks

- **Projects** with an owner, team, members, colour, start and due dates, and a status (Planning → Active → On Hold → Completed / Cancelled) with enforced transitions.
- **Milestones** that track progress from their tasks and flag when they are overdue.
- **Tasks** with an assignee, priority, due date, discussion and three ways to size the work:
  - **Story points** (0–100).
  - **Planned hours**, the estimate.
  - **Remaining hours**, which start at the plan, drop to zero when the task is done and return to the plan if it is reopened. Every change is recorded for the hours burndown.
- A drag-and-drop **Kanban board** (To Do, In Progress, In Review, Done) or a filterable list. The board has instant search (press `/`) and remaining hours and points per column. On the task page, details save as soon as they change.
- **Excel import**:
  - Download a template with dropdowns for status, priority, milestone and assignee, fill it in, and upload it.
  - Set up a whole new project, or add milestones and tasks to an existing one.
  - Every row is checked first, and nothing is saved until the whole file is valid. Problems are listed by sheet and row.
  - Assignees are matched by email and added to the project. Status and priority can be written in English or Khmer.
- **Project reports** for the whole project or one milestone:
  - **Burndown** in tasks, hours or story points, with ideal and total-scope lines.
  - Weekly **velocity**, and a finish-date **forecast** based on the last four weeks.
  - **Cycle time** (start to done) and **lead time** (created to done).
  - Per-person **workload**: open tasks by status, remaining hours, overdue tasks and tasks done in the last 30 days.
- Turn a help desk **ticket into a task**: create a task from the ticket page and both stay linked.
- Progress bars and overdue counts for every project and milestone, plus *My project tasks* on the dashboard.
- Assignees are notified in-app and by email. Tasks created by an Excel import don't send notifications, so a large import doesn't flood inboxes.
- Two permissions: *Work on the projects they are a member of* and *Create and manage all projects*. Projects and project reports are available on every plan.

### Service levels and escalation

- SLA policies by priority and/or category, with first response and resolution targets.
- 24/7 or business-hours calendars. The clock pauses while a ticket is On Hold.
- *At risk* and *breached* tracking, plus automatic escalation on breach (raise priority, hand over to a supervisor).
- Manual escalation with a reason and a full escalation history.

### Workflow automation

- Rules made of a trigger (ticket created or updated, reply added, SLA breached), conditions (all or any) and actions.
- Actions: set status, priority or category; assign to a person or the least busy agent; add an internal note; escalate.

### Teams and departments

- **Agent teams** (Business and Enterprise) such as Service Desk, Network or Billing.
- Categories route new tickets straight to a team, and members are notified while a ticket waits unassigned.
- Team queue on the dashboard, a team filter on the ticket list, and a *Route to team* workflow action.
- *Assign to least busy agent* picks within the ticket's team.
- Agents see their own teams' tickets even without the *view all tickets* permission.
- **Departments** for the people who submit tickets, used in user management, exports and workflow conditions.

### Reports

- Volume over time, **backlog trend**, **busiest hours** heatmap, SLA compliance, average first response and resolution times, and breakdowns by priority, category, **department**, team and agent.
- CSV export.

### Companies, people and permissions

- Self-service company sign-up with a starting template: General, IT support, Customer service, HR or Facilities.
- Employees join through the company's join link or an allowed email domain.
- Sign in with email and password, **Google**, **Facebook** or **Telegram**.
- **Enterprise single sign-on** over OpenID Connect: each company connects its own identity provider (Keycloak, Microsoft Entra ID, Okta or an in-house IAM). People sign in with their work email or the company's direct link, and first-time users get an account with the default role. See [Single sign-on](#single-sign-on-enterprise).
- Roles with 19 fine-grained permissions, editable per company.
- Self-service profile: name, email, department, language, time zone, profile photo (with cropping), password, and connected social accounts.
- Platform console for the operator: every company, plan changes, suspension, onboarding.

### Experience

- Tabler UI with light and dark mode, responsive down to phone width.
- Split-screen sign-in pages: the email and password form comes first, with SSO and social logins below it.
- Dates are stored in UTC and shown in each person's local time zone. Each company has a time zone, people can override it in their profile, and new sign-ups pick up the browser's zone automatically.
- In-app and email notifications, delivered in each recipient's own language.

---

## Plans

Plans are enforced in the app. There is no payment integration yet; the platform admin assigns plans.

| | Free | Business | Enterprise |
|---|:---:|:---:|:---:|
| Support agents | 3 | 25 | Unlimited |
| Tickets, attachments, voice, knowledge base | ✓ | ✓ | ✓ |
| Projects, milestones & task boards | ✓ | ✓ | ✓ |
| Project reports (burndown, velocity, workload) & Excel import | ✓ | ✓ | ✓ |
| SLA policies & escalation | | ✓ | ✓ |
| Workflow automation | | ✓ | ✓ |
| Help desk reports & analytics | | ✓ | ✓ |
| REST API | | ✓ | ✓ |
| Agent teams, email to ticket | | ✓ | ✓ |
| Single sign-on (OpenID Connect) | | | ✓ |
| Audit log, data export | | | ✓ |

Features outside a company's plan are hidden from the menu, and their pages and API endpoints return `403`. Plan limits live in [`app/Enums/Plan.php`](app/Enums/Plan.php).

---

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.3+ (8.4 recommended), Laravel 13 |
| Database | PostgreSQL (uses `jsonb`, `generate_series` and `FILTER` aggregates) |
| Auth | Session auth, Laravel Sanctum (API tokens), Laravel Socialite (Google, Facebook, and a generic OpenID Connect provider for SSO), Telegram Login Widget |
| Frontend | Blade, Tabler 1.x, Tabler Icons, ApexCharts, Vite |
| Spreadsheets | PhpSpreadsheet (Excel templates and imports) |
| Fonts | Inter, Kantumruy Pro (Khmer) |
| Tests | Pest |

---

## Getting started

### Requirements

- PHP 8.3+ with the `pdo_pgsql`, `openssl`, `fileinfo`, `mbstring`, `intl`, `gd`, `zip` and XML (`dom`, `simplexml`, `xmlreader`, `xmlwriter`) extensions. Most PHP installs include these; `gd`, `intl` and `zip` are the ones most often missing.
- Composer
- Node.js 20+ and npm
- PostgreSQL 14+

### Install

```bash
git clone <repository-url> workdesk
cd workdesk

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Create two databases, one for the app and one for the tests:

```bash
createdb it_help_desk
createdb it_help_desk_testing
```

Set the connection in `.env`. Adjust the host, port and user to your server; DBngin's PostgreSQL uses port `5433`.

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=it_help_desk
DB_USERNAME=postgres
DB_PASSWORD=
```

Run the migrations with demo data, then start everything:

```bash
php artisan migrate --seed
composer run dev
```

`composer run dev` starts the web server, the Vite dev server and a queue worker. The scheduler is not included; in a second terminal run:

```bash
php artisan schedule:work
```

The scheduler runs `sla:check` every minute. Without it, SLA breaches are not flagged or escalated.

Open <http://localhost:8000>.

---

## Demo accounts

The seeder creates three companies. Every password is `password`.

| Email | Company | Plan | Role |
|---|---|---|---|
| `platform@example.com` | Kdigitized Solutions | Enterprise | Administrator + **platform admin** |
| `admin@example.com` | Acme Corporation | Enterprise | Administrator |
| `supervisor@example.com` | Acme Corporation | Enterprise | Supervisor |
| `agent@example.com` | Acme Corporation | Enterprise | Support Agent |
| `dev@example.com`, `dev2@example.com`, `qa@example.com` | Acme Corporation | Enterprise | Support Agent (Software Engineering team) |
| `test@example.com` | Acme Corporation | Enterprise | Requester |
| `cafe@example.com` | Sunrise Café | Free | Administrator |
| `staff@example.com` | Sunrise Café | Free | Support Agent |

Acme Corporation also gets four sample software projects (Customer Portal v2, CI/CD Pipeline Migration, Mobile Help Desk App, API Security Hardening). They include milestones, tasks in every board column, comments, story points and planned hours. Task history is spread over the project timeline, so the burndown, velocity and forecast charts have data to show.

Reset the demo data at any time with `php artisan migrate:fresh --seed`.

---

## Configuration

### Social login

A provider's button only appears on the login page once its credentials are set.

| Provider | `.env` keys | Callback URL to register with the provider |
|---|---|---|
| Google | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | `https://your-domain/auth/google/callback` |
| Facebook | `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | `https://your-domain/auth/facebook/callback` |
| Telegram | `TELEGRAM_BOT_USERNAME`, `TELEGRAM_BOT_TOKEN` | Create a bot with **@BotFather**, then `/setdomain` |

- Telegram's login popup only works on the domain registered with BotFather, so use a real domain or a tunnel, not plain `localhost`.
- New social users need a company to join: either the join link they arrived from, or a company that accepts their verified email domain.

### Single sign-on (Enterprise)

An administrator opens **Organization settings → Single sign-on** and enters the identity provider's issuer URL, client ID and client secret. WorkDesk reads the endpoints from `/.well-known/openid-configuration` and checks them before saving.

For **Keycloak**:

1. In the realm, create a client with *Client authentication* on and *Standard flow* enabled.
2. Set *Valid redirect URIs* to `https://your-domain/sso/callback` (shown on the settings page).
3. Copy the client ID and the secret from the *Credentials* tab. The issuer URL is `https://keycloak-host/realms/<realm>`.

People sign in from **Company single sign-on (SSO)** on the login page (by work email), or from the company's direct link `https://your-domain/sso/<company-slug>`.

- **Flow:** the authorization code grant with PKCE. The client secret is sent in the token request body (`client_secret_post`), and the person's details come from the provider's userinfo endpoint. Request the `openid`, `email` and `profile` scopes.
- **Accounts:** an identity seen before signs in to its account. Otherwise the account with the same email in that company is linked, or a new one is created with the company's default role. An email that belongs to another company is refused.
- **Password and social sign-in** keep working alongside SSO.
- **Secrets:** client secrets are stored encrypted with the app key.

Issuer URLs must be public HTTPS addresses, because the server fetches them. For a self-hosted install whose IdP is on the internal network, set `HELPDESK_SSO_ALLOW_PRIVATE_NETWORK=true`.

### Help desk settings

[`config/helpdesk.php`](config/helpdesk.php) holds:

- the copyright holder shown in the footer
- the default role for new users
- the public email domains that can never be used for auto-join
- the SLA *at risk* threshold
- the available languages
- the attachment rules: disk, file count, size and allowed types

| `.env` key | Default | Purpose |
|---|---|---|
| `HELPDESK_DEFAULT_ROLE` | `requester` | Role given to people who sign up themselves |
| `HELPDESK_TIMEZONE` | `Asia/Phnom_Penh` | Time zone for new companies until they choose their own |
| `HELPDESK_ATTACHMENTS_DISK` | `local` | Private disk for attachments |
| `HELPDESK_SSO_ALLOW_PRIVATE_NETWORK` | `false` | Allow SSO identity providers on private addresses and plain HTTP. Only for self-hosted installs whose Keycloak or IAM is on the internal network |

### Mail and queues

Notifications are queued and sent by email and in-app. Configure `MAIL_*` for a real mailer; locally the `log` mailer writes emails to `storage/logs`. `QUEUE_CONNECTION=database` works out of the box.

---

## Running in production

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Keep two processes running:

```bash
php artisan queue:work --tries=3       # notifications
* * * * * php artisan schedule:run     # cron entry: SLA checks every minute
```

- **HTTPS:** serve over HTTPS. Browsers only allow the microphone for dictation and voice notes on secure origins.
- **Attachments:** files live on the private `local` disk (`storage/app/private/attachments`). Include that directory in backups, or point `HELPDESK_ATTACHMENTS_DISK` at a private S3 bucket.
- **Platform admin:** make your own account the platform admin:

  ```bash
  php artisan tinker --execute 'App\Models\User::withoutGlobalScopes()->where("email", "you@company.com")->update(["is_platform_admin" => true]);'
  ```

---

## Architecture

### Multi-tenancy

One database is shared by all companies; every company-owned table has an `organization_id`.

- **Scoping:** models that use the [`BelongsToOrganization`](app/Models/Concerns/BelongsToOrganization.php) trait are automatically limited to the current company and stamped with it on create.
- **Current company:** [`App\Support\Tenancy`](app/Support/Tenancy.php) holds it. It is a scoped binding, reset for every request and every queued job.
- **Middleware:** [`IdentifyOrganization`](app/Http/Middleware/IdentifyOrganization.php) sets the company from the signed-in user. It runs **before route model binding**, so another company's records resolve to `404`.
- **Validation:** rules use `app(Tenancy::class)->exists('categories')` / `->unique(...)` instead of `Rule::exists`, so IDs from other companies are rejected.
- **Cross-company jobs:** jobs such as `sla:check` run each ticket inside its own company with `Tenancy::runAs()`.
- **Email addresses:** each email belongs to exactly one company.

### Domain logic

| Area | Location |
|---|---|
| Ticket actions (create, update, reply, escalate, attachments) | `app/Actions/Tickets` |
| Company sign-up | `app/Actions/Organizations/CreateOrganization.php` |
| Social sign-in | `app/Actions/Auth/LoginWithSocialAccount.php`, `app/Services/Auth` |
| Single sign-on (OIDC discovery, Socialite provider, account linking) | `app/Actions/Auth/LoginWithSso.php`, `app/Services/Auth/Oidc`, `app/Http/Controllers/Auth/SsoController.php` |
| SLA calendars, pausing, breach monitor | `app/Services/Sla` |
| Workflow engine | `app/Services/Workflows/WorkflowEngine.php` |
| Projects, milestones and tasks | `app/Models/Project.php`, `app/Models/Task.php`, `app/Policies/ProjectPolicy.php`, `app/Http/Controllers/Project*`, `Task*`, `MilestoneController.php` |
| Excel template and import | `app/Services/Projects/ProjectSpreadsheet.php`, `app/Actions/Projects/ImportProjectSpreadsheet.php` |
| Help desk reports | `app/Services/Reports/HelpDeskReport.php` |
| Project reports (burndown, velocity, forecast, workload) | `app/Services/Reports/ProjectReport.php` |
| Bulk ticket changes | `app/Http/Controllers/TicketBulkUpdateController.php`, which applies each change through `UpdateTicket` |
| Ticket changes (keeps SLA, activity log and notifications in sync) | `app/Services/TicketUpdater.php` |
| Permissions, plans, templates, ticket, project and task statuses | `app/Enums` |

Changes made by a workflow never trigger other workflows, so rules cannot loop.

### Time zones

- **Storage:** the application timezone stays `UTC`; every timestamp in the database is UTC.
- **Display:** [`DisplayTimezone`](app/Support/DisplayTimezone.php) holds the viewer's zone (their own, else their company's). Views convert dates with the `forViewer()` Carbon macro, for example `$ticket->created_at->forViewer()->translatedFormat('j M Y, H:i')`.
- **SLA business hours** such as 09:00–17:00 are read in the company's time zone.
- **Reports** treat date ranges as whole local days and group the daily chart by local date. Project burndowns and velocity count days and weeks (Monday first) in the viewer's time zone.
- **The API** returns ISO-8601 UTC timestamps.

### Permissions

Each permission is a Laravel gate named after the permission, for example `tickets.view_all`, `reports.view` or `organization.manage`. A gate passes only when the user's role grants the permission **and** the company's plan includes the feature it needs. Routes use `can:` middleware, and views use `@can`.

---

## REST API

- **Base URL:** `/api/v1`
- **Auth:** Bearer token from Sanctum. Users can create tokens on the *API tokens* page, or exchange credentials for one.
- **Plan:** the API needs a plan with the API feature (Business or Enterprise).
- **Language:** responses use the user's language, or the `Accept-Language` header.

```bash
curl -X POST https://your-domain/api/v1/auth/token \
  -H "Accept: application/json" \
  -d email=agent@example.com -d password=password -d device_name=cli
```

| Method | Endpoint | Notes |
|---|---|---|
| `POST` | `/auth/token` | Get a token |
| `DELETE` | `/auth/token` | Revoke the current token |
| `GET` | `/me` | Current user, role and effective permissions |
| `GET` | `/tickets` | Filters: `search`, `status`, `priority`, `category`, `assignee=me\|unassigned`, `team=mine\|none\|{id}`, `sla=at_risk\|breached\|escalated`, `per_page` |
| `POST` | `/tickets` | Create. Accepts multipart `attachments[]` and `voice_note` |
| `GET` | `/tickets/{id}` | Includes SLA, attachments and escalations |
| `PATCH` | `/tickets/{id}` | `status`, `priority`, `category_id`, `assignee_id`, `team_id`. Fields you lack permission for are rejected |
| `DELETE` | `/tickets/{id}` | Requires `tickets.delete` |
| `GET` / `POST` | `/tickets/{id}/comments` | Internal notes only for allowed users |
| `POST` | `/tickets/{id}/escalations` | `reason`, optional `escalate_to_id` |
| `GET` | `/tickets/{id}/activities` | Staff only |
| `GET` | `/attachments/{id}` | Download a file |
| `GET` | `/categories` | |
| `GET` | `/teams` | Requires a plan with teams |
| `GET` | `/reports/summary` | `from`, `to` (`Y-m-d`, local days). Includes teams and agents. Requires `reports.view` |

---

## Localization

- **Languages:** English and Khmer (`km`). People switch from the header; the choice is saved to their account.
- **Fallback order:** saved language → session → company default → browser language.
- **Files:** interface strings are in [`lang/km.json`](lang/km.json), keyed by the English text. Framework messages (validation, auth, pagination) are in `lang/km/*.php`.
- **Activity log:** entries are stored as English templates and translated when displayed, so each viewer reads them in their own language.
- **Khmer font:** Kantumruy Pro is bundled with only its Khmer subset, so it downloads only when Khmer text is on the page.

Add a new language in three steps:

1. Add it to `locales` in `config/helpdesk.php`.
2. Add `lang/<code>.json`.
3. Add `lang/<code>/*.php`.

A test fails if any `__()` string in the views or app code has no Khmer translation. Strings built from variables, such as Excel sheet names and column headers, are not detected, so add those by hand.

---

## Testing

Tests run against the PostgreSQL database `it_help_desk_testing` (see `phpunit.xml`). Every test runs inside a fresh company on the Enterprise plan. SSO tests fake the identity provider with `Http::fake()` and never touch the network. Import tests build real `.xlsx` files from the template.

```bash
php artisan test --compact                               # full suite
php artisan test --compact tests/Feature/SlaTest.php     # one file
php artisan test --compact --filter="tenant"             # by name
```

Format PHP code with Pint before committing:

```bash
vendor/bin/pint
```

---

## Roadmap

- [x] Tickets, SLA, escalation, workflows, reports, API
- [x] Attachments, voice notes, dictation
- [x] English and Khmer
- [x] Social login (Google, Facebook, Telegram)
- [x] Multi-tenancy, plans, platform console
- [x] Departments and agent teams (team queues, routing, team reports)
- [x] Local time zones
- [x] Projects, milestones and Kanban task boards linked to tickets
- [x] Story points, planned and remaining hours, burndown, velocity and workload reports
- [x] Excel template import for projects, milestones and tasks
- [x] Bulk ticket actions and quick views
- [x] Enterprise SSO over OpenID Connect (Keycloak, Entra ID, Okta, in-house IAM)
- [ ] Git integration (link branches, commits and pull requests to tasks)
- [ ] Task change history timeline
- [ ] SAML 2.0, SSO group-to-role mapping, enforced SSO
- [ ] Password reset
- [ ] Audit log and full data export
- [ ] Email to ticket and knowledge base
- [ ] Online billing for plans

---

© [Kdigitized Solutions](https://kdigitized.com). All rights reserved.
