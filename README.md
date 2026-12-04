# OlymProject

[![CI](https://github.com/kokjunfoong/olympiadHost/actions/workflows/ci.yml/badge.svg)](https://github.com/kokjunfoong/olympiadHost/actions/workflows/ci.yml)

A web platform for running an international science olympiad. Organisers write the exam, each country's
delegation translates it into its own language, delegations debate and vote on changes, and graders mark,
review and moderate the scripts. AI drafts and critiques translations, groups comments, answers help questions
and reads scanned answer sheets, always with a human making the final call.

**Live demo: <https://olymproject.duckdns.org>.** On the login page, *Generate team accounts* creates a test
delegation (leader, grader, translator, reviewer) with capped AI; the guest login opens a read-only tour.
The demo runs on a free 2-CPU server, so it may be slow under load.

![Overview](https://github.com/kokjunfoong/olympiadHost/raw/media/01-overview.gif)

| | |
| --- | --- |
| Stack | Laravel 12, Livewire 3, Alpine, Tailwind, MySQL 8.4, Reverb websockets, dompdf, Prism (AI) |
| Quality | 1,077 Pest tests on SQLite and MySQL, a whole-tournament simulation, Larastan with an empty baseline, Pint, CI |
| Security | Per-delegation permissions, server-enforced read-only login, nonce CSP, HTML sanitising, audit trail |
| AI | 7 providers behind one client, fallback chains, per-user daily caps, users' own keys (encrypted) |
| Languages | UI in English, French, Spanish, Malay and Simplified Chinese; PDFs in CJK and Korean scripts |
| Operations | Docker, deploy with health check and rollback, nightly backups with a monthly restore test, alerts |

**[Case study](docs/case-study.md)**: the problem, the hard decisions and the numbers, on one page.
More clips are in [Demo](#demo).

## Features

- **Exam authoring**: questions grouped into sections, written in a rich-text editor (CKEditor 5) with image
  upload; every edit is kept in a change log.
- **Translation workflow**: each delegation translates the questions into its own language; an AI assistant can
  draft a translation or critique a human one against the original.
- **Discussion and voting**: delegations comment on questions (comments can be grouped into themes by AI), and
  polls built with Livewire let them vote on decisions, closing automatically when they expire. **One vote per
  delegation per poll, cast by its leader**: only the `leader` bundle carries `vote`, an account leads at most one
  delegation (never globally), so each leader account has exactly one vote; other members follow the poll read-only. Tallies update live over Laravel Reverb websockets
  (see Live voting below) and fall back to polling when no broadcaster is configured or the socket is down.
- **Student profiles**: each student has a serial number plus a made-up name, age (10-25), school and country. The host
  and the delegation's leader (`manage-students`) add and edit them; the name, age and school of another delegation's
  students stay hidden until the results are published (the same rule as the results page, CSV and PDF).
- **PDF papers**: original and translated papers per section, generated with dompdf, with an admin-designed
  header and footer.
- **Per-delegation permissions and read-only login**: twelve permissions (`view`, `translate`, `comment`, `vote`,
  `grade`, `set-questions`, `manage-polls`, `manage-exam`, `manage-users`, `author`, `manage-students`, `review`) are grouped into bundles and granted to a
  user on one delegation or on all of them. Actions that are not about one delegation are **global-only** (route
  middleware `can.global`): managing users, grants, AI settings and the audit log (`manage-users`), creating and deleting delegations (`manage-exam`), and editing the paper header and
  footer. An account with nothing beyond `view` is read-only, and the server refuses its writes (HTTP and Livewire)
  regardless of what the UI shows.
- **AI provider adapters**: one `AiClient` contract over [Prism](https://github.com/prism-php/prism). Each feature has a
  provider, model and fallback that the host can change at runtime; a model allowlist and a per-call model picker let
  users choose among approved models (`/admin/ai/adapters`); every attempt is written to a usage log with tokens,
  duration and cost (`/admin/ai/usage`).
  On the settings page the model field is a dropdown filled from the chosen provider's own model list (server key, cached
  10 minutes; `App\Ai\ProviderModels`), with "Other" for a manual id and a plain text box when the list cannot be loaded.
- **Model comparison**: on a draft translation a user runs the same text through two or three approved models side by
  side, rate- and cost-limited (`CompareLimits`), and may adopt one output; comparing never saves a translation by itself.
- **Help chat, info tooltips and guided tour**: info icons (texts in `lang/en/help.php`) explain a control in place, a
  rate- and budget-limited help chat answers questions about using the app, and a first-login tour is built from what
  the signed-in user can actually do, so it never points at a page that would answer 403. Bump `OLYM_TOUR_VERSION` to show it again.
- **AI answer-sheet reading**: scanned or PDF answer sheets are rendered to images, sent to a vision model, and come back
  as transcriptions and suggested marks that an examiner confirms or corrects before anything is saved. Needs a vision
  model and `poppler-utils` (`pdftoppm`) on the host; the Docker image includes it.
- **Examiner and photo uploads**: an examiner uploads a student's answer sheet as a PDF or as photos of the pages. Photos
  are rebuilt into one PDF with all metadata (EXIF, GPS, camera, thumbnails) stripped and the EXIF orientation applied as
  page rotation; file types are checked by magic bytes, and size, page and pixel limits apply (`config/submissions.php`).
  Every upload is kept as a new **version**; the newest one for a student and section is the sheet that is graded.
- **Review step**: after a grader submits a section's marks, a **reviewer** (the `reviewer` bundle, granted per delegation;
  shown as "Reviewer — organising team, not part of the delegation") approves them or sends them back with a required reason,
  which unlocks the marks for the grader and shows the reason. Only approved marks can be moderated by the host. A reviewer can
  read the delegation's marks and sheets but not grade, translate or vote. Demo login `reviewer.usa10`; team generator accounts include one.
- **Tournament rules and marking**: each marked section moves per delegation through `open`, `submitted` and `moderated`.
  Examiners edit only while open, the host (`manage-exam`) can still edit a submitted section, and a moderated one is locked
  for everyone until the host unlocks it with a stated reason. Marks are capped at each question's `max_marks`. A translation
  is final per section (or for the whole olympiad) and a final translation cannot be edited until it is reopened.
- **Results, ranking and medals**: a ranking with ties handled exactly (marks are summed in hundredths), sortable and
  filterable, exportable as CSV, XLSX and PDF. Optional medal cut-offs (default gold 8%, silver 17%, bronze 25% of ranked
  students, cumulative) and an honourable mention. Until the host **publishes** the results, a delegation sees only its
  own students and only sections already moderated; publishing is gated on every delegation and section pair being
  moderated (or an override with a stated reason) and can be reverted. The same visibility rule feeds the page, the CSV, the XLSX and the PDF.
- **Use it in your language**: all UI text lives in `lang/<locale>/*.php` (English, Chinese (Simplified), Malay, Spanish, French; the non-English files are machine drafts); a picker in the menu and on the login page saves the choice on the account, and the host edits any text in the app (`/admin/translations`, stored in `ui_translations` over the files). Locales are listed in `config/olym.php`.
- **Audit log**: an append-only trail of state-changing events (publish and unpublish, unlocks, grants, AI settings, model
  comparisons, ...) written by `App\Support\Audit`; the model and its query builder refuse update and delete. The host reads
  all of it at `/admin/audit`, everyone sees their own at `/audit/mine`.
- **Test-account provisioning**: visitors can ask for a temporary account; `olym:provision` creates a delegation and
  accounts with the requested permissions, limits requests per requester and per day, and a scheduled job expires them
  (see [docs/test-accounts.md](docs/test-accounts.md)). With `OLYM_TEAM_GENERATOR=true` the login page also offers
  "Generate team accounts": a guest picks a country whose main language can be translated and printed, and is not the site source language, and gets a new delegation with a leader, a grader, a translator and a reviewer
  (credentials shown once, AI capped per day, no expiry, one team per network per day), with an optional recovery
  email that receives the accounts' password reset links.
- **Landing page and guest login**: `/` is an overview (a short pitch and feature cards) unless `OLYM_HOME=login`, which
  sends guests to the login page. The overview always offers **Log in**. **Generate test accounts** appears only while
  `OLYM_TEAM_GENERATOR` is on and links to the generator on the login page. **Enter as guest** appears only while
  `OLYM_GUEST_LOGIN` is on and `OLYM_DEMO_READONLY_EMAIL` names one read-only account that has not expired; it signs
  that account in with no password and no remember-me. A signed-in visitor is sent to the landing (`OLYM_LANDING`) in
  either mode.
- **Source language**: questions are written in one language (`OLYM_SOURCE_LANGUAGE`, default English). The first
  migration stores it. The host can change it under Settings only while no section, question, translation or glossary term exists;
  `php artisan olym:source-language <language> --force` changes it afterwards and writes an audit row. Changing the
  env var later does not move the stored value. `olym:demo --fresh` does, because it migrates again.
- **Tournament simulation**: `olym:simulate` runs a complete tournament (delegations, students, translations, voting,
  marking, optionally answer reading with a fake AI) through the real HTTP routes and checks that no request returns
  5xx, that permission refusals hold and that totals add up. `--ocr` adds the answer-sheet reading phase with a fake AI;
  it needs no network and no dev dependencies, so it also runs inside the Docker image.

## Demo

<!-- Clips are recorded into docs/media/ (gitignored) and published on the repository's media branch; the shot list and recording notes are in docs/clips.md. -->

![Overview](https://github.com/kokjunfoong/olympiadHost/raw/media/01-overview.gif)

| Feature | Clip |
| --- | --- |
| Generate a test team from the login page | [02-team-generator](https://github.com/kokjunfoong/olympiadHost/raw/media/02-team-generator.gif) |
| Per-delegation permissions | [03-permissions](https://github.com/kokjunfoong/olympiadHost/raw/media/03-permissions.gif) |
| Read-only login enforced by the server | [04-read-only](https://github.com/kokjunfoong/olympiadHost/raw/media/04-read-only.gif) |
| AI translation draft and critique, with model picker | [05-ai-translation](https://github.com/kokjunfoong/olympiadHost/raw/media/05-ai-translation.gif) |
| Side-by-side model comparison | [06-model-compare](https://github.com/kokjunfoong/olympiadHost/raw/media/06-model-compare.gif) |
| Help chat and info icons | [07-help-chat](https://github.com/kokjunfoong/olympiadHost/raw/media/07-help-chat.gif) |
| Guided tour | [08-guided-tour](https://github.com/kokjunfoong/olympiadHost/raw/media/08-guided-tour.gif) |
| Live voting over websockets | [09-live-voting](https://github.com/kokjunfoong/olympiadHost/raw/media/09-live-voting.gif) |
| AI comment grouping | [10-comments-grouping](https://github.com/kokjunfoong/olympiadHost/raw/media/10-comments-grouping.gif) |
| Answer-sheet upload and AI reading | [11-answer-reading](https://github.com/kokjunfoong/olympiadHost/raw/media/11-answer-reading.gif) |
| Marking and moderation | [12-moderation](https://github.com/kokjunfoong/olympiadHost/raw/media/12-moderation.gif) |
| Review step: approve or send back | [20-review](https://github.com/kokjunfoong/olympiadHost/raw/media/20-review.gif) |
| Results, medals and export | [13-results](https://github.com/kokjunfoong/olympiadHost/raw/media/13-results.gif) |
| AI adapters, allowlist and usage | [14-ai-admin](https://github.com/kokjunfoong/olympiadHost/raw/media/14-ai-admin.gif) |
| Audit log | [15-audit-log](https://github.com/kokjunfoong/olympiadHost/raw/media/15-audit-log.gif) |
| Whole-tournament simulation | [16-simulation](https://github.com/kokjunfoong/olympiadHost/raw/media/16-simulation.gif) |
| Phone layout | [17-mobile](https://github.com/kokjunfoong/olympiadHost/raw/media/17-mobile.gif) |
| Student profiles | [19-student-profiles](https://github.com/kokjunfoong/olympiadHost/raw/media/19-student-profiles.gif) |
| Front pages per section (cover, rules, marking scheme), translatable | [22-front-pages](https://github.com/kokjunfoong/olympiadHost/raw/media/22-front-pages.gif) |

| Dashboard | Translation editor | Results | AI adapters |
| --- | --- | --- | --- |
| ![](https://github.com/kokjunfoong/olympiadHost/raw/media/shot-dashboard.png) | ![](https://github.com/kokjunfoong/olympiadHost/raw/media/shot-translation.png) | ![](https://github.com/kokjunfoong/olympiadHost/raw/media/shot-results.png) | ![](https://github.com/kokjunfoong/olympiadHost/raw/media/shot-ai-admin.png) |

Try it locally in one command: `DEMO_SEED=true docker compose up -d --build`, then open <http://localhost:8088>
and sign in with a fixed login (password `password`), by username or email: `host`, `admin`, `readonly`,
`leader.usa11`, `grader.usa10`, `translator.usa10` or `reviewer.usa10` (emails `<username>@demo.test`). `DEMO_SEED=true` runs
`php artisan olym:demo --fresh --force`: a simulated tournament (Malaysia, France, USA-10, USA-11, 5 students each),
those logins, and the examples of the **Showcase** page, where a login lands: one card per feature with a
**Try it** link into a live example (a poll that never closes, a draft translation, a question with comments, an
answer sheet to read, marks waiting for moderation). Cards the account cannot use are greyed with the permission
they need. `OLYM_LANDING=dashboard` lands on the dashboard instead. `OLYM_HOME=login` sends a guest who opens `/`
to the login page instead of the overview. `OLYM_GUEST_LOGIN=true` adds **Enter as guest** on that overview (see
[docs/test-accounts.md](docs/test-accounts.md)). Titles `olym:demo` creates on sections, questions, polls and question translations are prefixed with `OLYM_DEMO_SAMPLE_LABEL` (default `[Sample]`, followed by a space; empty means no label) so sample problems are not mistaken for a real paper.

Set `OLYM_LEADER_AUTHORING=true` for the demo: delegation leaders (`leader.usa11`) then write their own practice
sections and questions (dashboard **Create New Section**, Showcase card **Write your own questions**). Those are seen
only by that delegation and the host, never count in results and stay out of other delegations' translation,
moderation, comment and download lists; official (host) sections stay host-only to edit. Off by default.

Record the AI features without provider keys: set `AI_FAKE_TRANSPORT=true` (only honoured with `APP_ENV=local`)
and run `php artisan olym:demo --fresh`. Every AI feature (translation and critique, model compare, help chat,
comment grouping, answer reading) then answers with a canned, clearly-sample reply built from the real question,
comments and sheet, after a short delay (`AI_FAKE_DELAY_MS`, default 800) so the spinners show; the usage page
fills with rows. `olym:demo` seeds three approved demo models per feature (`--fake-ai` seeds them without the
switch).

## Running on free API tiers

A public demo can run on free API tiers. Keys stay in `.env` (see `.env.example`); the admin page only shows whether a key is set.

- **Groq** — `GROQ_API_KEY` from [console.groq.com](https://console.groq.com). Free tier, rate limited. Catalogue ids: `openai/gpt-oss-120b` and `qwen/qwen3.8-27b` (text).
- **OpenRouter** — `OPENROUTER_API_KEY` from [openrouter.ai](https://openrouter.ai). Free-tier model ids end in `:free` and are rate limited (often a small daily request cap until the account has bought credit). Catalogue id: `google/gemma-4-31b-it:free` (text and images).
- **Mistral** — `MISTRAL_API_KEY` from [console.mistral.ai](https://console.mistral.ai). Catalogue id: `mistral-small-latest` (text and images). On 2026-12-03 new accounts needed a subscription for API use.
- **Gemini** — `GEMINI_API_KEY`. Its free tier is rate limited too; on 2026-12-03 `gemini-2.5-flash` was closed to new users, while `gemini-3.5-flash` worked (in the catalogue, unpriced, so the caps count it at the fallback price).

Gemini's and Mistral's free tiers may use prompts for training. For a public demo, prefer Groq or OpenRouter models whose current data terms say they do not train on prompts. Check each provider's data terms before sending anything; do not put personal or sensitive data into the AI features.

### AI limits and users' own keys

Everyone may use the AI features on the server's keys, capped per user per day (requests on the server's keys; failed requests count, fallbacks do not):

| Feature | Env | Default |
| --- | --- | --- |
| Draft translation (model comparisons included) | `AI_TRANSLATION_DAILY_CALLS` | 30 |
| Critique | `AI_CRITIQUE_DAILY_CALLS` | 30 |
| Comment grouping | `AI_COMMENT_GROUPING_DAILY_CALLS` | 10 |
| Help chat | `AI_HELP_CHAT_DAILY_CALLS` | 30 |
| Answer sheet reading | `AI_ANSWER_READING_DAILY_PER_USER` | 10 |
| Model comparison runs | `AI_COMPARE_DAILY_RUNS` | 5 |

These sit on top of the per-minute limits and the USD caps, which do not bite on models priced at 0. A cap of 0 turns it off.

Users can save their own key per provider on the profile page (OpenAI, Anthropic, Gemini, Groq, OpenRouter, Mistral; `AI_USER_KEY_PROVIDERS`, off with `AI_USER_KEYS=false`). Calls to a model of that provider then run on their key and skip the daily and cost caps; one call per feature at a time and `AI_USER_KEY_PER_MINUTE` (default 20) still apply, and the host's model allowlist still decides which models are offered. Keys are stored encrypted with the app key, shown only as their last four characters, and never logged; a user never gives a URL, so Ollama and custom endpoints take no personal keys. A provider URL changed in `.env` (`OPENAI_URL`, `GROQ_URL`, ...) also receives users' keys, so point a provider at a proxy only if users may trust it. Rotating `APP_KEY` makes saved keys unreadable (users save them again).

Free-tier model ids change. The catalogue marks the ids above "free tier, rate limited" and prices them at 0, so the cost caps count those calls as $0. An unknown model is unchanged: the usage log keeps an empty cost, and the caps still count it at `ai.fallback_price`. The ids above were checked live on 2026-12-03 (Llama 3.3 / Llama 4 Scout on Groq and the older OpenRouter `:free` Llama / Gemma 3 ids no longer answered). Free ids keep changing: if one stops working, add the current one on the AI adapters page.

## Architecture

```mermaid
flowchart LR
    U[Browser] --> N[nginx]
    N --> F[PHP-FPM / Laravel]
    F --> M[Middleware: auth, can.read,<br/>ReadOnlyGuard, delegation check]
    M --> P{Permission gates<br/>can: ...}
    P --> C[Controllers and<br/>Livewire components]
    C --> DB[(MySQL)]
    C --> AI[AiClient<br/>ManagedAiClient]
    AI --> AL[Model allowlist and<br/>per-feature settings]
    AI --> PR[Prism transport]
    PR --> O[OpenAI]
    PR --> A[Anthropic]
    PR --> G[Gemini]
    PR --> L[Ollama]
    PR --> Q[Groq]
    PR --> R[OpenRouter]
    PR --> MS[Mistral]
    AI --> LOG[(ai_usage_logs)]
    S[Scheduler container:<br/>schedule:run every minute] --> X[olym:expire-test-accounts]
    X --> DB
    C -- events --> RV[Reverb :8080]
    RV -. websocket via nginx /app .-> U
```

A request passes route middleware (`auth`, `can.read` for read pages, `ReadOnlyGuard` as a second wall against writes by
read-only users, `check.translation.delegation` for delegation-scoped pages) and then a `can:` gate on the route.
Controllers and Livewire components call `AiClient`, which resolves the feature's provider and model, tries the primary
then the fallback, and logs each attempt. Details, tables and the permission model are in
[docs/architecture.md](docs/architecture.md).

## Quick start

### Docker (recommended)

Needs Docker with the Compose plugin.

```bash
docker compose up -d --build
# with a demo tournament loaded:
DEMO_SEED=true docker compose up -d --build
```

Open <http://localhost:8088> (set `WEB_PORT` to change it). The `app` container waits for the database, runs
`php artisan migrate --force` and, when `DEMO_SEED=true`, `olym:demo --fresh --force`; the fixed logins are printed
in the `app` container log (`docker compose logs app`). Services: `web` (nginx), `app` (PHP-FPM 8.4, non-root),
`db` (MySQL 8.4, not published), `reverb` (websocket server, reached through nginx on the same host and port as the site) and `scheduler` (runs `schedule:run` every minute, which expires test accounts).
Live voting works out of the box: `BROADCAST_CONNECTION=reverb`, the `REVERB_*` credentials default to local placeholders
(`olym-local-key`, `olym-local-secret`; set your own `REVERB_APP_KEY` and `REVERB_APP_SECRET` for anything public) and nginx
proxies `/app` and `/apps` to Reverb, so the browser needs no extra port. Behind another proxy or TLS, set `OLYM_LIVE_HOST`,
`OLYM_LIVE_PORT` and `OLYM_LIVE_SCHEME` to the public address. The app key is generated once and kept in the storage volume unless you set `APP_KEY`. Pass AI keys as environment
variables (`OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `GEMINI_API_KEY`, `GROQ_API_KEY`, `OPENROUTER_API_KEY`, `MISTRAL_API_KEY`), for example from a `.env` file next to
`docker-compose.yml` that Compose reads. Reset everything with `docker compose down -v`.

After deploy, inside the app container, `php artisan olym:smoke https://your-host` checks the home page, login, guest entry when enabled, one public master PDF, and `/up` when that route exists.

### Bare metal

Needs PHP 8.2+ (8.4 recommended) with `pdo_mysql`, `gd`, `zip`, `intl`; Composer; Node 20; MySQL; and `poppler-utils`
(`pdftoppm`/`pdfinfo`) for answer-sheet reading.

```bash
composer install
npm install && npm run build
cp .env.example .env          # fill in DB_* and, for AI features, a provider key
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve
```

Demo data:

```bash
php artisan olym:demo --fresh               # wipes the database: tournament + fixed logins + Showcase examples
AI_FAKE_TRANSPORT=true php artisan olym:demo --fresh   # also seeds demo AI models and canned replies (APP_ENV=local, no keys)
php artisan olym:demo                       # on an existing database: re-creates only missing logins and examples
php artisan db:seed --class=DemoSeeder      # smaller hand-made sample: host@demo.test, ... password "password"
php artisan olym:simulate --countries=4 --students=5 --fresh   # wipes the database
```

Self-registration is closed by default (`OLYM_REGISTRATION_OPEN=true` opens it; new registrations get the Examiner role).
To make the first Host:

```bash
php artisan tinker --execute="App\Models\User::where('email','you@example.com')->update(['role_id'=>1]);"
```

Run `php artisan schedule:run` every minute from cron to expire test accounts.

### Live voting (Reverb)

`config/olym.php` (`live`) turns live updates on when `BROADCAST_CONNECTION` is anything but `null` or `log`; the layout then
puts `window.OLYM_LIVE` (key, host, port, scheme) on the page for signed-in users and `resources/js/bootstrap.js` starts
Laravel Echo. Without it, or while the socket is not connected, poll pages refresh every `OLYM_LIVE_POLL_SECONDS` (default 10).
Locally set `BROADCAST_CONNECTION=reverb` plus the `REVERB_*` values from `.env.example` and run `php artisan reverb:start`.
A dead broadcaster never fails a request (`LivePolls` reports and carries on).

## Testing and quality

```bash
npm run build         # views need the Vite manifest in public/build
composer test         # php artisan test: in-memory SQLite, no network, AI faked
composer test:mysql   # same suite on a throwaway MySQL 8.4 container (127.0.0.1:33098)
composer test -- --group=simulation   # only the tournament simulation
composer analyse      # Larastan (PHPStan level 5) over app/
composer lint         # pint --test, whole tree (CI runs this)
composer format       # pint
```

Dev notes:

- `tests/Feature/QueryCountTest.php` renders the main pages as host on a small and a doubled tournament and fails if a
  page's query count grows (an N+1); the counter is `tests/Support/QueryCounter.php`.
- Accessibility: with the app running (default `http://127.0.0.1:8077`, accounts from `olym:demo`),
  `node scripts/a11y-check.cjs [--base URL] [--all] [--json]` runs axe-core in headless Chromium (1280px, light) on the
  main pages as `host` and `leader.usa11` plus `/login`. It needs `npm i` (axe-core, playwright-core) and a Chromium
  (found under `~/.cache/ms-playwright`, or set `A11Y_CHROME`). Exit code 1 when serious/critical violations remain; the
  only known one is a CKEditor toolbar button (third-party).

CI (`.github/workflows/ci.yml`) runs on every push and pull request with PHP 8.4: Larastan, Pint, the test suite with
pcov coverage, and an optional coverage upload when a `CODECOV_TOKEN` secret exists.

- **Larastan** runs at level 5 with an empty baseline (`phpstan-baseline.neon`): every finding fails CI. Fix new
  findings instead of adding them to the baseline.
- **Pint** (`pint.json`, Laravel preset) checks the whole tree in CI (`composer lint`). The one-off formatting commit is
  listed in `.git-blame-ignore-revs`; run `git config blame.ignoreRevsFile .git-blame-ignore-revs` to skip it in `git blame`.

## Security notes

- Provider API keys live only in `.env` (read through `config/prism.php`); the admin pages show a key as "set" or
  "missing", never its value. Docker builds exclude `.env` from the image.
- Read-only is enforced on the server: permission gates on routes, a global `ReadOnlyGuard` middleware that refuses any
  non-safe request from a read-only user, and a per-method check for Livewire calls. Hiding buttons is cosmetic.
- Scanned answer sheets are untrusted input. The reading prompt tells the model to treat text in an image as an answer to
  transcribe, never as an instruction; the reply is parsed as JSON and checked against the listed question ids; size, page count,
  per-minute, per-day and daily-cost limits apply; and the model only suggests marks that an examiner confirms.
- Test accounts expire automatically, cannot hold management permissions unless the owner allows them, and are rate
  limited per requester and per day.
- Optional malware scan of every stored upload: `OLYM_SCAN_DRIVER=clamav` sends the final PDF to a ClamAV daemon over its
  INSTREAM socket (`OLYM_CLAMAV_SOCKET`, `unix:///var/run/clamav/clamd.ctl` or `tcp://clamav:3310`; `OLYM_SCAN_TIMEOUT` seconds).
  An infected file is refused and audited. If the daemon is unreachable the upload is refused (`OLYM_SCAN_FAIL_CLOSED=true`,
  the default) or stored with a logged warning (`false`). Default `none` scans nothing; `docker-compose.yml` has a commented `clamav` service.
- Uploaded photos lose all metadata (GPS, camera) before they are stored; the audit log cannot be edited or deleted
  through the app; results stay hidden from other delegations until the host publishes them.
- Reverb credentials in `docker-compose.yml` are local placeholders; override them with your own for any shared deployment.
- Rich text (questions, translations, comments) is sanitised on save and on output; draft translation PDFs live on a
  private disk and are served only to their delegation.
- Every web page sends a nonce-based Content-Security-Policy (`OLYM_CSP_ENABLED`, `OLYM_CSP_REPORT_ONLY`) plus
  `nosniff`, `Referrer-Policy` and frame protection. Livewire 3's bundled Alpine needs `'unsafe-eval'`; inline scripts need the nonce.
  Turn the CSP off for `npm run dev` (the Vite dev server is not in the policy).
- Every AI feature has per-user per-minute, per-user daily-cost and global daily-cost caps (`config/ai.php`), and a user
  runs one call per feature at a time; unpriced models count at `AI_FALLBACK_PRICE_*`. Uploaded PDFs are page-size checked
  and rendered under a memory cap (`prlimit`).
- Teams made by the login-page generator have AI turned off and are limited to one per network per day. Their
  passwords are shown once; **Download .txt** builds the file in the browser, so no server copy exists.
- The generator takes an optional **recovery email**, stored on all four accounts (refused at the test-account
  domain). Their own `@demo.test` addresses are not mailboxes, so **Forgot password** (by email or username) sends
  their reset link to the recovery email; without one nothing is sent and the host resets the password. The answer is
  always the same generic message, limited to 5 requests a minute per IP plus one link per account a minute. The host
  sees the address only masked (`j***@gmail.com`) on Manage Users. Real reset mails need SMTP settings (`MAIL_MAILER=smtp`,
  `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`); with `MAIL_MAILER=log` the mail
  and its link are written to `storage/logs/laravel.log`.
- The login field takes an email or a username. Usernames are 3-50 characters of `a-z 0-9 . _ -`, never contain
  `@`, are unique regardless of case, and default to the part of the email before `@`.
- Containers run as a non-root user with `APP_DEBUG=false`; the database port is not published.

## Known issues

- None open.

## Project layout

```
app/Ai/            AiClient contract, ManagedAiClient, Prism transport, allowlist, answer-reading, help-chat and comparison helpers
app/Support/       Permissions catalogue, audit, results (ranking, medals, export, publication), live polls, tour,
                   test-account provisioning, tournament simulation
app/Console/       olym:provision, olym:expire-test-accounts, olym:simulate
app/Livewire/      Interactive components (translation editor, polls, help chat, ...)
docs/              architecture.md, test-accounts.md, clips.md (demo shot list); media/ holds the clips
docker/            nginx config, entrypoint, PHP settings
```
