# OlymProject — Olympiad Exam Management System

A web platform for running an international olympiad exam: organisers write the exam, each country's
delegation translates it into its own language, delegations debate and vote on changes, and graders
record marks. Built with Laravel 10, Livewire 3 and Tailwind CSS.

## Features

- **Exam authoring** — questions grouped into sections, written in a rich-text editor (CKEditor 5)
  with image upload; every edit is kept in a change log.
- **Translation workflow** — each delegation translates the questions into its own language.
  An AI assistant (OpenAI `gpt-4o-mini`) drafts a translation and can critique a human translation
  against the original.
- **Discussion and voting** — delegations comment on questions (comments can be grouped into themes
  by AI), and live polls let them vote on decisions, built with Livewire for instant updates.
- **PDF papers** — generates the original and translated exam papers per section with dompdf,
  paginated automatically, with an admin-designed header and footer.
- **Submissions and moderation** — upload students' answer scripts and enter marks per student and
  question.

## Roles

| Role | Can do |
|------|--------|
| Host | Everything, including managing user accounts |
| Admin | Create and delete sections, questions, polls, translations, students, submissions and delegations; edit the PDF header and footer |
| Leader / Examiner | Work on their own delegation's translations, comment, vote, view papers and mark scripts |

Access is enforced by route middleware: every page needs a signed-in user, `admin.guard` and
`hostGuard` restrict management pages, and `check.translation.delegation` keeps each delegation
inside its own translations.

## Tech stack

PHP 8.1+, Laravel 10, Livewire 3 + Volt, Tailwind CSS, Vite, MySQL, dompdf, Guzzle (OpenAI API), Pest.

## Running locally

```bash
composer install
npm install && npm run build
cp .env.example .env          # fill in DB_* and, for AI features, OPENAI_API_KEY
php artisan key:generate
php artisan migrate            # also creates the Host, Admin, Leader and Examiner roles
php artisan storage:link
php artisan serve
```

To try it with sample data (three delegations, two sections, comments, a live poll and marks):

```bash
php artisan db:seed --class=DemoSeeder   # logins: host@demo.test, admin@demo.test, leader.mys@demo.test, … password "password"
```

New accounts register as Examiner. To make the first Host:

```bash
php artisan tinker --execute="App\Models\User::where('email','you@example.com')->update(['role_id'=>1]);"
```

## Tests

```bash
npm run build      # views need the Vite manifest in public/build
php artisan test   # in-memory SQLite, no network
```

Pest feature tests cover:

- Auth, profile and route access control (guests, role guards, PDF path traversal).
- Voting: vote, unvote, no double counting, poll page and automatic closing of expired polls.
- Moderation: saving marks (update instead of duplicate, non-numeric and unknown-student rejection).
- Translation delegation middleware: matching team (case-insensitive), other delegations (403), host and admin bypass.
- Admin CRUD: creating and deleting sections and questions, and examiners being turned away.
- The AI translation endpoint, with the ChatGPT service mocked so no request leaves the machine.

GitHub Actions (`.github/workflows/tests.yml`) installs PHP 8.2 and Node 20, builds the assets and runs the suite on every push and pull request.
