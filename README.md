# OlymProject

[![CI](https://github.com/<your-github-user>/<repo>/actions/workflows/ci.yml/badge.svg)](https://github.com/<your-github-user>/<repo>/actions/workflows/ci.yml)
[![Coverage](https://codecov.io/gh/<your-github-user>/<repo>/branch/main/graph/badge.svg)](https://codecov.io/gh/<your-github-user>/<repo>)

A web platform for running an international science olympiad: organisers write the exam, every country's
delegation translates it into its own language, delegations debate and vote on changes, and graders
record marks. Access is granted per delegation with fine-grained permissions (including a read-only login
that the server enforces), and a provider-agnostic AI layer (OpenAI, Anthropic, Gemini, Ollama) assists with
translation drafts, translation critique, comment grouping, an in-app help chat and reading scanned
answer sheets, always with a human making the final call. Built with Laravel 12, Livewire 3 and Tailwind CSS,
covered by roughly 400 Pest tests and a whole-tournament simulation that drives the real routes.

## Features

- **Exam authoring**: questions grouped into sections, written in a rich-text editor (CKEditor 5) with image
  upload; every edit is kept in a change log.
- **Translation workflow**: each delegation translates the questions into its own language; an AI assistant can
  draft a translation or critique a human one against the original.
- **Discussion and voting**: delegations comment on questions (comments can be grouped into themes by AI), and
  live polls built with Livewire let them vote on decisions, closing automatically when they expire.
- **PDF papers**: original and translated papers per section, generated with dompdf, with an admin-designed
  header and footer.
- **Per-delegation permissions and read-only login**: nine permissions (`view`, `translate`, `comment`, `vote`,
  `grade`, `set-questions`, `manage-polls`, `manage-exam`, `manage-users`) are grouped into bundles and granted to a
  user on one delegation or on all of them. An account with nothing beyond `view` is read-only, and the server refuses
  its writes (HTTP and Livewire) regardless of what the UI shows.
- **AI provider adapters**: one `AiClient` contract over [Prism](https://github.com/prism-php/prism). Each feature has a
  provider, model and fallback that the host can change at runtime; a model allowlist and a per-call model picker let
  users choose among approved models; every attempt is written to a usage log with tokens, duration and cost.
- **Help chat and info tooltips**: a help icon on each page explains it in place, and a rate- and budget-limited help
  chat answers questions about using the app.
- **AI answer-sheet reading**: scanned or PDF answer sheets are rendered to images, sent to a vision model, and come back
  as transcriptions and suggested marks that an examiner confirms or corrects before anything is saved.
- **Test-account provisioning**: visitors can ask for a temporary account; `olym:provision` creates a delegation and
  accounts with the requested permissions, limits requests per requester and per day, and a scheduled job expires them
  (see [docs/test-accounts.md](docs/test-accounts.md)).
- **Tournament simulation**: `olym:simulate` runs a complete tournament (delegations, students, translations, voting,
  marking, optionally answer reading with a fake AI) through the real HTTP routes and checks that no request returns
  5xx, that permission refusals hold and that totals add up.

## Screenshots

Screenshots are not committed yet; add them under `docs/screenshots/` and link them here.

| Dashboard | Translation editor | AI settings |
| --- | --- | --- |
| _placeholder_ | _placeholder_ | _placeholder_ |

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
    AI --> LOG[(ai_usage_logs)]
    S[Scheduler container:<br/>schedule:run every minute] --> X[olym:expire-test-accounts]
    X --> DB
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
`php artisan migrate --force` and, when `DEMO_SEED=true`, `olym:simulate --fresh --force`; the host login is printed
in the `app` container log (`docker compose logs app`). Services: `web` (nginx), `app` (PHP-FPM 8.4, non-root),
`db` (MySQL 8.4, not published) and `scheduler` (runs `schedule:run` every minute, which expires test accounts).
The app key is generated once and kept in the storage volume unless you set `APP_KEY`. Pass AI keys as environment
variables (`OPENAI_API_KEY`, `ANTHROPIC_API_KEY`, `GEMINI_API_KEY`), for example from a `.env` file next to
`docker-compose.yml` that Compose reads. Reset everything with `docker compose down -v`.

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
php artisan db:seed --class=DemoSeeder      # host@demo.test, admin@demo.test, ... password "password"
php artisan olym:simulate --countries=4 --students=5 --fresh   # wipes the database
```

New registrations get the Examiner role. To make the first Host:

```bash
php artisan tinker --execute="App\Models\User::where('email','you@example.com')->update(['role_id'=>1]);"
```

Run `php artisan schedule:run` every minute from cron to expire test accounts.

## Testing and quality

```bash
npm run build         # views need the Vite manifest in public/build
composer test         # php artisan test: in-memory SQLite, no network, AI faked
composer test -- --group=simulation   # only the tournament simulation
composer analyse      # Larastan (PHPStan level 5) over app/
composer lint         # pint --test, whole tree
composer format       # pint
```

CI (`.github/workflows/ci.yml`) runs on every push and pull request with PHP 8.4: Larastan, Pint, the test suite with
pcov coverage, and an optional coverage upload when a `CODECOV_TOKEN` secret exists.

- **Larastan** runs at level 5 with a baseline (`phpstan-baseline.neon`) that records the findings that existed when it
  was introduced, so CI is green today and any new finding fails. Shrink the baseline as files are touched.
- **Pint** (`pint.json`, Laravel preset) is checked in CI **only on PHP files changed in the push or pull request**,
  because many legacy files do not pass yet. `composer lint` checks the whole tree and currently fails. Follow-up:
  run `composer format` in a dedicated formatting-only commit, then make CI check everything.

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
- Containers run as a non-root user with `APP_DEBUG=false`; the database port is not published.

## Project layout

```
app/Ai/            AiClient contract, ManagedAiClient, Prism transport, allowlist, answer-reading and help-chat helpers
app/Support/       Permissions catalogue, test-account provisioning, tournament simulation
app/Console/       olym:provision, olym:expire-test-accounts, olym:simulate
app/Livewire/      Interactive components (translation editor, polls, help chat, ...)
docs/              architecture.md, test-accounts.md
docker/            nginx config, entrypoint, PHP settings
```
