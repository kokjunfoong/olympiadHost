# OlymProject: case study

## The problem

An international science olympiad runs on one tight night. Organisers release the exam in one source
language, and every delegation must translate it, argue about wording, vote on changes and print papers
in its own script before the students sit down. Afterwards graders mark the scripts, a reviewer checks the marks
and the organisers moderate them before results and medals are published. Most of this traditionally
runs on shared documents and spreadsheets, where one stale save or one wrong permission costs a team its paper.

OlymProject puts the whole cycle in one web app: authoring, translation, discussion and voting, PDFs,
grading with review and moderation, and results. AI helps at each step but never decides.

**Live:** <https://olymproject.duckdns.org> (generate a test team on the login page).

## Scope in numbers

| | |
| --- | --- |
| Tests | 1,077 Pest tests, run on SQLite and on MySQL 8.4, plus a simulation that plays a whole tournament through the real routes |
| Static checks | Larastan with an empty baseline, Pint on the whole tree, both in CI |
| Permissions | 12 permissions in bundles, granted per delegation or globally, with permission-matrix tests over the routes |
| UI languages | 5 (English, French, Spanish, Malay, Simplified Chinese), with a host-side text editor |
| AI | 5 features on 7 providers, with fallbacks, daily per-user caps and users' own keys |
| Hosting cost | $0: a 2-CPU / 12 GB Arm server on a free tier, with a quota that blocks paid resources |
| Capacity (measured) | ~45 dashboard and ~24 results pages per second at full CPU; about 150 to 300 people working at once stay responsive |

## Four hard decisions

**1. Two translators, one question: refuse the stale save instead of merging.**
Translations are long rich-text documents, and a silent last-write-wins loses an hour of work. Each
translation carries a version token. A save is one `UPDATE ... WHERE version = ?` that also increments the
version, so the database decides atomically which of two concurrent saves wins. The loser sees
"someone else saved this" with an explicit *save my version over theirs* option, and Reverb shows who else
has the question open before it happens. The obvious alternative, merging, was rejected: a merged
translation that nobody read is worse than a visible conflict.

**2. Permissions per delegation, enforced on the server.**
Roles such as "leader" or "grader" break down when one person leads one delegation and helps another.
Permissions are granted per delegation, and actions that affect everyone (users, AI settings, delegations)
need a global grant. A read-only account is enforced in middleware for both HTTP and Livewire requests,
whatever the UI shows. Voting is "one vote per delegation": only the leader bundle can vote, an account
leads at most one delegation, and a unique database index refuses a second vote even under a race.

**3. Useful AI on free tiers without letting one user drain them.**
All AI goes through one client with a provider, model and fallback per feature, changeable at runtime.
Each user has daily call caps per feature, and each call holds a per-user lock plus one of a few global
slots, so a burst of users queues instead of exhausting the quota. Users may save their own provider key
(encrypted); calls on their key are uncapped, and the key never appears in error chains or logs. The help
chat's system prompt is built only from code (help texts, routes, the user's grants), and what the user
types goes only into the user message. When that prompt grew to about 9k tokens and exceeded a free
provider's request limit, it was changed to send only the help topics that match the page and the
question (about 4k tokens) instead of moving to a paid model.

**4. Operations sized to the real bottleneck, found by measuring.**
A load test showed the CPU saturating at about 10 concurrent requests, which is fine for an event of a
few hundred people, but it also exposed a worse limit: PHP ran only 5 workers. AI calls wait seconds on a
provider while holding a worker, so a handful of AI users could stall the whole site. Workers went to 20
(about 1 GB of RAM). A "site is busy" strip was added; it first used the load average, which lagged minutes
behind a burst and showed the strip on an idle server, so it now compares CPU-time samples every 15 seconds
and clears within about 25 seconds of the load ending. Deploys build, health-check and roll back
automatically, backups run nightly, and a monthly job restores the latest backup and compares table counts.

## How it was built

The project began as a 2025 university project and was rebuilt and extended in late 2026. I designed the
features and the architecture, directed AI coding agents for much of the implementation, and reviewed and
tested every change. Browser-driven exploratory testing ran against both a local copy and the live site, and
each round's defects were fixed and covered by tests before the next deploy.

## What I would do next

- Run it for a real competition; nothing replaces real users on the night.
- Add realtime co-editing only if conflicts turn out to be common in practice; the version check is
  simpler and has no merge surprises.
- Move AI calls to a queue with progress updates, so a slow provider never holds a web worker at all.
