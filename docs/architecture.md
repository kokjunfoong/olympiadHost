# Architecture

## Runtime

```mermaid
flowchart TB
    subgraph Docker Compose
        web[web: nginx] --> app[app: PHP-FPM 8.4]
        app --> db[(db: MySQL 8.4)]
        sched[scheduler: schedule:run every 60 s] --> db
        web -- /app, /apps websocket --> rev[reverb: php artisan reverb:start :8080]
        app -- publishes events --> rev
    end
    app -. Prism .-> providers[OpenAI / Anthropic / Gemini / Ollama]
```

- `web` serves `public/` and passes PHP to `app`. Generated PDFs, editor uploads and the public disk are shared
  between the two through named volumes.
- `app` is the only container that migrates. Its entrypoint (`docker/entrypoint.sh`) waits for the database, runs
  `migrate --force`, optionally `olym:simulate --fresh --force` when `DEMO_SEED=true`, caches config and views, and then
  marks itself healthy. `scheduler` and `web` wait for that health state.
- `reverb` runs the same image with `php artisan reverb:start --host=0.0.0.0 --port=8080`. nginx proxies `/app` (the
  websocket) and `/apps` (the publish API) to it with `Upgrade` headers, so the browser connects to the site's own host and
  port. The app publishes through `REVERB_HOST=reverb`; the browser gets its address from `OLYM_LIVE_HOST/PORT/SCHEME`.
- Queues are not used (`QUEUE_CONNECTION=sync`), so there is no worker container.
- The scheduler runs `olym:expire-test-accounts` every ten minutes (`app/Console/Kernel.php`).

## Request path

1. Route middleware: `auth`, then `can.read` (`EnsureCanRead`: safe requests need `view` on at least one delegation),
   `check.translation.delegation[:translate]` for delegation-scoped translation pages, `can.global:<permission>` for
   pages that are not about one delegation.
2. `ReadOnlyGuard` (in the `web` group): any non-safe request from a read-only user gets 403, except logout and
   Livewire updates, which are checked per method in `AppServiceProvider` (a read-only user may only call the help chat).
3. Route-level `can:<permission>` gates, for example `can:set-questions`, `can:manage-polls`, `can:manage-exam`.
4. Controller or Livewire component, which reads and writes Eloquent models and, for AI features, calls `AiClient`.

## Permission model

Permissions are defined in `App\Support\Permissions` and stored in the spatie/laravel-permission tables with teams:
the team id is the delegation id, and team `0` means every delegation.

| Permission | Lets the holder |
| --- | --- |
| `view` | Read pages for the delegation |
| `translate` | Edit that delegation's translations, use AI drafts |
| `comment` | Comment on questions |
| `vote` | Vote in polls |
| `grade` | Enter and moderate marks, read answer sheets with AI |
| `set-questions` | Create and edit sections and questions |
| `manage-polls` | Create, edit and delete polls |
| `manage-exam` | Create translations, upload submissions, manage students |
| `manage-users` | Manage accounts, grants and AI settings |

Bundles: `read-only`, `translator`, `grader`, `participant`, `examiner`, `leader`, `delegation-full`, `admin`,
`host`. The legacy `role_id` (Host, Admin, Leader, Examiner) is mapped to a bundle by `Permissions::legacyGrant`.
`User::isReadOnly()` is true when the user holds nothing beyond `view` on any delegation.

Global-only actions (`can.global`, the permission held on team `0`): user, grant and AI settings pages and the audit
log (`manage-users`), delegation management (`manage-exam`), and the paper header and footer editors (`set-questions`). Per-delegation actions use `can:<permission>,<delegation>`.

## AI layer (`app/Ai`)

| Piece | Job |
| --- | --- |
| `Contracts\AiClient` | `available()`, `text()`, `vision()`; the only thing features depend on |
| `ManagedAiClient` | Resolves the feature's settings, tries a user's allowed choice first, then the primary and fallback, logs every attempt |
| `AiSettings`, `FeatureSettings` | `config/ai.php` defaults overridden by `ai_feature_settings` rows set on the AI Settings page |
| `ModelAllowlist`, `ModelCatalog`, `ModelChoice` | Per-feature approved models (`ai_feature_models`), custom models (`ai_custom_models`), vision capability, and validation of a user's `provider\|model` pick |
| `PrismTransport` | Implements `AiTransport` on top of Prism; `Testing\FakeTransport` and `FakeAiClient` replace it in tests |
| `ProviderKeys` | Reports whether a server provider key is set, never the value; `usable()` also counts the user's own key |
| `UserKeys` | Users' own provider keys (`user_api_keys`, encrypted, profile page): a call whose first model's provider the user has a key for runs on that key, skips the daily caps and never falls back to a server key |
| `Limits\FeatureLimits` | Per-minute, per-user daily request and cost caps and the global cost cap of the server keys; `guarded()` runs a call under the user's lock and a global slot (own-key calls: lock and per-minute limit only) |
| `AnswerReading\*` | Renders sheets with `pdftoppm`, builds the prompt, parses and limits the reply |
| `HelpChat\*` | Prompt, reply formatting and rate/daily limits for the help chat |

Features: `translation`, `critique`, `comment_grouping`, `help_chat`, `answer_reading` (needs a vision model).
Every attempt (success or failure, fallback or not, user-chosen or not) is one row in `ai_usage_logs` with tokens,
duration, cost, error and `user_key` (run on the user's own key); the host sees it at `/admin/ai/usage`.

AI access: every signed-in user may use the server's keys within the daily caps (`config('ai.limits')`,
`ai.help_chat`, `ai.answer_reading`, `ai.compare`), counted from `ai_usage_logs` rows with `user_key = 0`.
`users.ai_disabled` is the host's per-account off switch (`AiAccess`); shared guest/demo accounts keep it set.

## Marking, moderation and results

- **Uploads** (`SubmissionsController`, `SheetBuilder`): a PDF is checked and kept; photos are rebuilt into one PDF with all
  metadata stripped and the EXIF orientation applied as rotation. Every upload is a new `submissions` row (a version); the
  newest per student and section is the graded sheet. Limits are in `config/submissions.php`.
- **Marks** (`ModerationController`): marks are clamped to `questions.max_marks`. `mark_moderations` holds one state per
  delegation and section: `open` (examiners edit) to `submitted` (examiners locked, `manage-exam` may edit) to `moderated`
  (locked for all until `unlock`, which requires a reason). Transitions run under a row lock and are audited.
- **Translations** are made final per section (`translation_finalisations`); a final question translation is read-only until reopened.
- **Voting**: only the leader votes. `vote` is in the `leader` bundle alone and is never granted directly
  (`Permissions::BUNDLE_ONLY`); `grantRole('leader', ...)` refuses a global grant and a second delegation
  (`LeaderGrantRefused`), so `votingDelegationId()` is the one delegation the account leads. One vote per delegation per poll (`votes` is unique on poll and delegation; the migration that added the
  index kept the earliest vote of each delegation by `created_at`, then id, and dropped the rest); `VoteChanged` and
  `PollStateChanged` are broadcast on the private `polls` channel through `LivePolls`, which swallows broadcaster errors.
- **Results** (`ResultsBoard`, `ResultsExport`, `MedalRules`, `ResultsPublication`): one builder decides what a viewer may see,
  and the page, the CSV and the PDF all use it. Medal cut-offs live in `tournament_settings`. Publishing is derived from the
  newest `results.publish` or `results.unpublish` audit event and needs every pair moderated, or an override reason.
- **Audit** (`App\Support\Audit`, `audit_events`): append-only; the model and its builder throw on update and delete.

## Guided tour

`App\Support\Tour\TourSteps` builds up to seven steps from the user's permissions and offers a step only when its page opens
for that user. `users.tour_version` and `tour_completed_at` record completion; `OLYM_TOUR_VERSION` forces a re-run.

## Model comparison

`TranslationCompare` (Livewire) runs a draft through two or three allowlisted models one step at a time. `CompareLimits` caps
models per run, runs per minute and per day, and cost; each call is logged in `ai_usage_logs` and each run in the audit log.
Using an output only fills the editor; saving remains the user's action.

## Answer-sheet reading

`AnswerReadingController::read` (route gate `can:grade`) validates the submission, applies `ReadingLimits` (size, pages, per-minute, per-user
daily, daily cost cap), renders pages to PNG, calls `AiClient::vision` and stores an `answer_readings` row.
`ReadingParser` keeps only listed question ids and clamps marks to `max_marks`. Nothing reaches the `marks` table until an
examiner reviews and confirms (`review`).

## Tables

| Area | Tables |
| --- | --- |
| Accounts and access | `users`, `roles` (legacy), spatie `permissions`, `roles`-equivalent, `model_has_*`, `role_has_permissions` |
| Exam | `sections`, `questions`, `questions_logs`, `question_logs`, `additions` |
| Translation | `delegations`, `translations`, `question_translations`, `question_translation_logs` |
| Discussion and voting | `comments`, `polls`, `options`, `votes` |
| Grading | `students`, `submissions`, `marks`, `mark_moderations`, `answer_readings`, `translation_finalisations` |
| Results and audit | `tournament_settings`, `audit_events` |
| AI | `ai_feature_settings`, `ai_feature_models`, `ai_custom_models`, `ai_usage_logs` |
| Test accounts | `test_account_requests` |

## Test accounts

`olym:provision` (see [test-accounts.md](test-accounts.md)) creates the next `<ISO3>-N` delegation and an account with the
requested bundles on that delegation only; `olym:expire-test-accounts` removes expired ones with their grants.

## Quality gates

- Pest tests (`tests/Feature`, `tests/Unit`) on in-memory SQLite; the `simulation` group runs the whole tournament.
- Larastan level 5 over `app/` with an empty `phpstan-baseline.neon` (keep it empty). Model relations are typed so Larastan can follow them.
- `olym:simulate [--countries --students --fresh --force --ocr]` drives a whole tournament through the real routes and also runs
  inside the Docker image; the `simulation` test group wraps it.
- Pint (Laravel preset), enforced in CI on the whole tree (`composer lint`).
