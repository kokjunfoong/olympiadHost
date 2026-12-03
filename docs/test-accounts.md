# Test accounts

Visitors can ask for a temporary account on the login page. A mail handler reads the request and runs one artisan command; the app sends no mail itself.

## The email

The login page shows the address in `OLYM_REQUEST_EMAIL` (note hidden while empty) and lists the requestable bundles and permissions, generated from `App\Support\Permissions`. A request should name:

- a country; the handler turns it into an ISO 3166-1 alpha-3 code, e.g. `FRA`;
- the permissions or bundles wanted, e.g. `grade, translate` or `leader`.

Refused by default: `host`, `admin` and anything holding `manage-users`, `manage-exam` or `set-questions`. The owner can allow single permissions with `OLYM_PROVISION_ALLOW=manage-exam`.

## The command

```
php artisan olym:provision --country=FRA --perms=grade,translate --requester=person@example.com --json
```

| Option | Meaning |
| --- | --- |
| `--country` | ISO 3166-1 alpha-3 code, case-insensitive, from the `olym.provision.countries` map. Only a country whose main language can be translated and printed, and is not the site source language, is accepted. |
| `--perms` | Comma separated bundle or permission names, 1 to 12. |
| `--requester` | Requester email; case and `+tag` are ignored for the limit. Optional, but without it only the daily cap applies. |
| `--json` | One JSON object on stdout (errors too). |

It creates the next delegation `FRA-N` (highest existing number for the country plus one, starting at 10, so gaps are not refilled), one account `fra-N@<OLYM_TEST_ACCOUNT_DOMAIN>` holding every requested bundle and permission on that delegation only, and a random 20 character password. If no bundle is requested, `view` is added. The account's translation language is the English name from that map (French for `FRA`), not the country code.

Delegation and account expire after `OLYM_PROVISION_TTL_DAYS` (14). `olym:expire-test-accounts` runs every ten minutes from the scheduler (`php artisan schedule:run` must be in cron) and deletes them with their grants. Expired accounts cannot log in even before that run.

Limits: one account per requester per `OLYM_PROVISION_REQUESTER_WINDOW_DAYS` (7; count `OLYM_PROVISION_REQUESTER_LIMIT`), and `OLYM_PROVISION_DAILY_CAP` (20) per 24 hours overall. The `test_account_requests` table records each provision (requester, country, permissions, delegation code, user ids), never passwords.

### Exit codes

| Code | Meaning |
| --- | --- |
| 0 | Created. |
| 1 | Unexpected error or no free number; nothing was created. |
| 2 | Invalid or forbidden country, permissions or requester. |
| 3 | Requester limit reached. |
| 4 | Daily cap reached. |

### JSON

Success:

```json
{"delegation":"FRA-12","accounts":[{"email":"fra-12@demo.test","password":"...","roles":["grade","translate"]}],"expires_at":"2026-12-12T10:00:00+00:00","login_url":"https://app.example/login"}
```

Failure: `{"error":"message","code":2}` with the same exit code. The password appears only in this output; keep it just long enough to send the mail.

## Generate team accounts (login page)

Off by default; set `OLYM_TEAM_GENERATOR=true` for a demo. A guest picks a country from the login list (Country (Language), checked again on the server) and presses the button. The list is `olym.provision.countries`: countries whose main language can be translated and printed, except a country whose language is the site source language, because that team would have nothing to translate. `TestAccountProvisioner::generateTeam()` then creates, under the same lock and numbering as `olym:provision` (next free number for that country, taken addresses skipped):

- one delegation, for example `FRA-12`, with its translation in the mapped language (French);
- four accounts `fra-12-leader@…`, `fra-12-grader@…`, `fra-12-translator@…`, `fra-12-reviewer@…` holding the `leader`, `grader`, `translator` and `reviewer` bundles on that delegation only.

The emails, passwords, country, delegation code and login link are shown once in that response and never stored or sent back by Livewire. Generated teams have no expiry (`expires_at` stays null), so `olym:expire-test-accounts` keeps them. Their users get AI on the server's keys within the per-user daily caps that apply to everyone (`config('ai.limits')` and the help chat, answer reading and compare caps), or without caps on their own provider key saved on the profile page. The host can still turn AI off for one account with `users.ai_disabled` (`App\Ai\AiAccess`).

Limits: `OLYM_TEAM_GENERATOR_PER_IP` teams per IP per day (default 1, stored as a keyed hash of the IP in `test_account_requests.ip_hash`), the shared `OLYM_PROVISION_DAILY_CAP`, 5 attempts per minute per IP, and a honeypot field.

## Landing page and guest login

`/` is an overview unless `OLYM_HOME=login`, which redirects a guest to the login page. A signed-in user is redirected to the landing (`OLYM_LANDING`: showcase or dashboard) in both modes. Anything other than `login` is treated as `overview`.

The overview has three actions:

- **Log in**, always, to the login page.
- **Generate test accounts**, only while `OLYM_TEAM_GENERATOR=true`, linking to the generator already on the login page (`#team-generator`).
- **Enter as guest**, a POST to `/guest` (`guest.login`). Shown only while `OLYM_GUEST_LOGIN=true` and `OLYM_DEMO_READONLY_EMAIL` matches exactly one user who `User::isReadOnly()` accepts, who has AI off (`users.ai_disabled`, so anonymous visitors cannot spend the provider quota), and whose `expires_at` is null or still in the future (the same rule as the login form: not null and not `<= now()`). An expired account hides the button as well as refusing the POST.

The route is `POST /guest`, middleware `guest` and `throttle:10,1`. It answers 404 when guest login is off, the address is blank, no user matches, more than one user matches (letter case ignored), the user is not read-only, still has AI on, or is expired. It then `Auth::login($user, false)`, regenerates the session, and redirects to the landing. It never signs in an account that is not read-only, whatever the email is set to, and it sets no remember-me cookie. A signed-in read-only user who posts here is refused by `ReadOnlyGuard` (403) and stays themselves. Writes by the guest account stay refused by that guard and by the Livewire read-only check, including the profile password update.

Every guest shares that one account row, so a guest session (flag `guest_login` in the session, `App\Support\GuestSession`) keeps its language and tour state in the session and never writes them to the row; a language or tour saved on the row is ignored for guests.

Off by default (`OLYM_GUEST_LOGIN=false`, `OLYM_HOME=overview`).
