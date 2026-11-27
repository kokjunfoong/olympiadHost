# Test accounts

Visitors can ask for a temporary account on the login page. A mail handler reads the request and runs one artisan command; the app sends no mail itself.

## The email

The login page shows the address in `OLYM_REQUEST_EMAIL` (note hidden while empty) and lists the requestable bundles and permissions, generated from `App\Support\Permissions`. A request should name:

- a country; the handler turns it into an ISO 3166-1 alpha-3 code, e.g. `USA`;
- the permissions or bundles wanted, e.g. `grade, translate` or `leader`.

Refused by default: `host`, `admin` and anything holding `manage-users`, `manage-exam` or `set-questions`. The owner can allow single permissions with `OLYM_PROVISION_ALLOW=manage-exam`.

## The command

```
php artisan olym:provision --country=USA --perms=grade,translate --requester=person@example.com --json
```

| Option | Meaning |
| --- | --- |
| `--country` | ISO 3166-1 alpha-3 code, case-insensitive, from `config/olym.php`. |
| `--perms` | Comma separated bundle or permission names, 1 to 12. |
| `--requester` | Requester email; case and `+tag` are ignored for the limit. Optional, but without it only the daily cap applies. |
| `--json` | One JSON object on stdout (errors too). |

It creates the next delegation `USA-N` (highest existing number for the country plus one, starting at 10, so gaps are not refilled), one account `usa-N@<OLYM_TEST_ACCOUNT_DOMAIN>` holding every requested bundle and permission on that delegation only, and a random 20 character password. If no bundle is requested, `view` is added.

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
{"delegation":"USA-12","accounts":[{"email":"usa-12@demo.test","password":"...","roles":["grade","translate"]}],"expires_at":"2026-12-12T10:00:00+00:00","login_url":"https://app.example/login"}
```

Failure: `{"error":"message","code":2}` with the same exit code. The password appears only in this output; keep it just long enough to send the mail.
