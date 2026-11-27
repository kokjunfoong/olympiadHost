# Architecture

## Runtime

```mermaid
flowchart TB
    subgraph Docker Compose
        web[web: nginx] --> app[app: PHP-FPM 8.4]
        app --> db[(db: MySQL 8.4)]
        sched[scheduler: schedule:run every 60 s] --> db
    end
    app -. Prism .-> providers[OpenAI / Anthropic / Gemini / Ollama]
```

- `web` serves `public/` and passes PHP to `app`. Generated PDFs, editor uploads and the public disk are shared
  between the two through named volumes.
- `app` is the only container that migrates. Its entrypoint (`docker/entrypoint.sh`) waits for the database, runs
  `migrate --force`, optionally `olym:simulate --fresh --force` when `DEMO_SEED=true`, caches config and views, and then
  marks itself healthy. `scheduler` and `web` wait for that health state.
- Queues are not used (`QUEUE_CONNECTION=sync`), so there is no worker container.
- The scheduler runs `olym:expire-test-accounts` every ten minutes (`app/Console/Kernel.php`).

## Request path

1. Route middleware: `auth`, then `can.read` (`EnsureCanRead`: safe requests need `view` on at least one delegation),
   `check.translation.delegation[:translate]` for delegation-scoped translation pages.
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

Bundles: `read-only`, `translator`, `grader`, `voter`, `participant`, `examiner`, `leader`, `delegation-full`, `admin`,
`host`. The legacy `role_id` (Host, Admin, Leader, Examiner) is mapped to a bundle by `Permissions::legacyGrant`.
`User::isReadOnly()` is true when the user holds nothing beyond `view` on any delegation.

## AI layer (`app/Ai`)

| Piece | Job |
| --- | --- |
| `Contracts\AiClient` | `available()`, `text()`, `vision()`; the only thing features depend on |
| `ManagedAiClient` | Resolves the feature's settings, tries a user's allowed choice first, then the primary and fallback, logs every attempt |
| `AiSettings`, `FeatureSettings` | `config/ai.php` defaults overridden by `ai_feature_settings` rows set on the AI Settings page |
| `ModelAllowlist`, `ModelCatalog`, `ModelChoice` | Per-feature approved models (`ai_feature_models`), custom models (`ai_custom_models`), vision capability, and validation of a user's `provider\|model` pick |
| `PrismTransport` | Implements `AiTransport` on top of Prism; `Testing\FakeTransport` and `FakeAiClient` replace it in tests |
| `ProviderKeys` | Reports whether a provider key is set, never the value |
| `AnswerReading\*` | Renders sheets with `pdftoppm`, builds the prompt, parses and limits the reply |
| `HelpChat\*` | Prompt, reply formatting and rate/daily limits for the help chat |

Features: `translation`, `critique`, `comment_grouping`, `help_chat`, `answer_reading` (needs a vision model).
Every attempt (success or failure, fallback or not, user-chosen or not) is one row in `ai_usage_logs` with tokens,
duration, cost and error; the host sees it at `/admin/ai/usage`.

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
| Grading | `students`, `submissions`, `marks`, `answer_readings` |
| AI | `ai_feature_settings`, `ai_feature_models`, `ai_custom_models`, `ai_usage_logs` |
| Test accounts | `test_account_requests` |

## Test accounts

`olym:provision` (see [test-accounts.md](test-accounts.md)) creates the next `<ISO3>-N` delegation and an account with the
requested bundles on that delegation only; `olym:expire-test-accounts` removes expired ones with their grants.

## Quality gates

- Pest tests (`tests/Feature`, `tests/Unit`) on in-memory SQLite; the `simulation` group runs the whole tournament.
- Larastan level 5 over `app/` with `phpstan-baseline.neon`.
- Pint (Laravel preset), enforced in CI on changed files only.
