# Demo clips

Shot list for the README. Each clip is short (10–40 s), silent, recorded at 1440×900 in a clean browser window
(no bookmarks bar, zoom 100%). Save it as `docs/media/<file>` with the exact file name below; the README already
links every name, so a dropped-in file shows up without editing the README.

Format: `.mp4` (H.264) is preferred, under 10 MB. GitHub plays a repository `.mp4` only as a link, so for inline
playback either (a) also save a `.gif` with the same name (≤ 8 MB, 10–12 fps, 960 px wide), or (b) drag the `.mp4`
into any GitHub issue/PR comment box and paste the resulting `https://github.com/user-attachments/...` URL into the
README in place of the file link.

Setup before recording: `DEMO_SEED=true docker compose up -d --build` (or `php artisan olym:demo --fresh` locally)
for a full tournament plus the Showcase examples. The fixed logins always exist and are printed at the end
(`docker compose logs app`), usernames `host`, `admin`, `readonly`, `leader.usa11`, `grader.usa10`,
`translator.usa10` (or the email `<username>@demo.test`), password `password`. Every login lands on the Showcase page,
whose **Try it** links open each example directly. For AI clips
(5, 6, 7, 10, 11, 14) either set a real provider key, or record without keys: put `AI_FAKE_TRANSPORT=true` and
`APP_ENV=local` in `.env` and run `php artisan olym:demo --fresh` — that seeds three approved demo models per
feature, so the pickers and the compare columns are filled, and every feature answers with a canned sample reply
after ~800 ms (`AI_FAKE_DELAY_MS`). The usage page of clip 14 then has rows too.

| # | File | What to show |
|---|------|--------------|
| 1 | `01-overview.gif` | Hero clip, ~20 s. Log in as `host` → lands on the Showcase page (pause on the cards) → click through Sections, Translations, Voting, Results in the top nav. Slow mouse, pause ~1 s per page. |
| 2 | `02-team-generator.gif` | Logged out on `/login` (with `OLYM_TEAM_GENERATOR=true`): pick a country, type a recovery email, press **Generate team accounts**, show the credentials panel (username, email, password per account, the recovery email line), press **Download .txt** and open the saved file, then log in as the new leader with its username. |
| 3 | `03-permissions.gif` | As host: `/users` → open a user → grant `grader` on one delegation only → log in as that user in a private window and show the translate button is missing / a translate URL gives 403. |
| 4 | `04-read-only.gif` | Log in as `readonly` / `password` (DemoSeeder): browse freely, try to post a comment or vote → refused. |
| 5 | `05-ai-translation.gif` | Translation editor (as a leader): pick the translation and critique models in the two pickers → **Generate AI Translation** → the draft and its critique appear → edit the text and save. |
| 6 | `06-model-compare.gif` | Same editor: open **Compare models**, choose 2–3 models, run, adopt one output. |
| 7 | `07-help-chat.gif` | Click the chat button top right, pick a model, ask "How do I finalise a translation?", show the answer with its links; hover two ℹ️ info icons on the page. |
| 8 | `08-guided-tour.gif` | First login of a fresh user (or bump `OLYM_TOUR_VERSION`): step through 3–4 tour steps. |
| 9 | `09-live-voting.gif` | Two windows side by side (host and a leader): host creates a poll, leader votes, the tally updates live in the host's window without reload. |
| 10 | `10-comments-grouping.gif` | Comments page of a question with several comments → **Categorize Comments** → the themed groups appear. |
| 11 | `11-answer-reading.gif` | As an examiner: upload photos of an answer sheet (shows them merged to one PDF) → **Read answer sheet** → suggested marks appear → correct one and confirm. |
| 12 | `12-moderation.gif` | Marks for a section: submit → host moderates → section locks; host unlocks with a reason. |
| 13 | `13-results.gif` | Results page: ranking with medals, filter by delegation, export CSV and PDF; publish results. |
| 14 | `14-ai-admin.gif` | `/admin/ai/adapters`: change a feature's provider/model and fallback, edit the allowlist; then `/admin/ai/usage` with tokens and cost. |
| 15 | `15-audit-log.gif` | `/admin/audit`: filter events; then `/audit/mine` as a leader. |
| 16 | `16-simulation.gif` | Terminal: `php artisan olym:simulate --countries=4 --students=5 --fresh --ocr` running to its summary table. |
| 17 | `17-mobile.gif` | Phone-sized window (390×844): dashboard, nav menu, a poll vote. |
| 18 | `18-leader-authoring.gif` | With `OLYM_LEADER_AUTHORING=true`, as `leader.usa11`: Create New Section → add a question → edit it; then as `leader.usa10` the section is absent from the dashboard. |
| 19 | `19-student-profiles.gif` | As `leader.usa11`: Students → **Add New Student** (name, age, school; country defaults to the delegation's; note "use made-up names only") → open its profile → Edit. Other delegations' rows show only serial and delegation (names, age, school hidden) until the host publishes the results, then they show. |
| 20 | `20-review.gif` | As `grader.usa10`: submit a section's marks. Log in as `reviewer.usa10` (labelled "Reviewer — organising team, not part of the delegation"): open the marks, **Send back** with a reason. Back as the grader the reason shows and the form is open again; resubmit. As the reviewer **Approve marks**; as `host` only now **Finalise and lock** appears. |
| 21 | `21-language.gif` | Log in, open the profile menu, pick **Français**: the nav and page switch to French and the choice sticks after a reload. As `host`, open **Language texts** from the dashboard, filter French with **Missing translations only**, change one text, save, and show it live on another page. |
| 22 | `22-front-pages.gif` | As `host`: open a section → **Front pages** → **Add front page** "Cover" (exam title, time allowed), add "Rules", move Rules above Cover and back. Download the untranslated section PDF: each front page is its own page before the questions. As a leader open the translation's section list: the front pages sit above the questions; translate "Cover", download the translated PDF. |

Screenshots (PNG, 1440×900) for the table under "Screenshots": `docs/media/shot-dashboard.png`,
`shot-translation.png`, `shot-results.png`, `shot-ai-admin.png`.

## Recording with Playwright

`node scripts/clips/record.mjs` plays each clip against a local site and writes `docs/media/<name>.mp4` (H.264) and a `.gif` with the same basename. Those files are gitignored. `ffmpeg` must be on `PATH`. The script uses `playwright-core` with an already-installed Chrome or Chromium (`CLIP_BROWSER` can point at the binary). `--only 1,5` runs those clip numbers.

Point the app at a throwaway sqlite file you created under `/tmp`. Do not use a shared or tunnel database: `olym:demo --fresh` and clip 16 both wipe it. Example environment (no secrets): `APP_ENV=local`, `APP_KEY` generated locally, `AI_FAKE_TRANSPORT=true`, `DB_CONNECTION=sqlite`, `DB_DATABASE=/tmp/olym-clips.sqlite`, `OLYM_LEADER_AUTHORING=true`, `OLYM_TEAM_GENERATOR=true`, `BROADCAST_CONNECTION=log`, `OLYM_LIVE_POLL_SECONDS=2`. Serve that process yourself from `public/` with the plain PHP server (`cd public && php -S 127.0.0.1:8099 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`; `php artisan serve` passes only some variables to its child, so the site would read `.env` instead), then run the script in the same environment so clip 16 hits the same file.

Clip 16 runs `php artisan olym:simulate --countries=4 --students=5 --fresh --ocr` and passes `--force` only after printing and checking that the connection is sqlite and the path is under `/tmp`, because a non-interactive run cannot answer the wipe prompt. The summary table is then shown in the recorded browser; it is not a terminal recording. If any later clip is selected, the script re-seeds the demo on that same file, since simulate wipes it.

Generate AI Translation opens a comparison of the original, the new draft, and the critique, with Accept Changes; accepting returns to the editor, where the text is edited and saved. Shot-list corrections from the current UI: the top nav item is Dashboard (that page is headed Sections), not Sections. Finalise and lock is shown only after Approve marks. Provider and fallback are edited on AI Settings (`/admin/ai`); the allowlist is on `/admin/ai/adapters`. A leader's Students list contains only their own delegation; other delegations' names show on the results page after the host publishes, not as masked rows on the student list. Without Reverb, clip 9's tally updates by polling. There is no fixture username `leader.usa10`. Clip 18 logs in as the USA-10 leader the simulator creates. A later clip re-seeds the demo and that account is gone, so the script creates the same leader (leader bundle on USA-10, the simulator password) on the throwaway file before that login. A gif still over 8 MB at 10 fps and 960 px is retried at 720 px and then 640 px, still at 10 fps. French nav labels are already translated except `nav.menu` ("Menu"), so the missing-only filter does not list `nav.showcase`; clip 21 filters the missing nav strings, then overrides `nav.showcase` so the new wording shows in the top nav. The demo tournament publishes results, so clip 13 unpublishes and publishes again to show that button.

## Publishing

The README loads every clip and screenshot from the repository's `media` branch, so `main` stays small. After recording, put the contents of `docs/media/` on that branch as a single commit (the README links `https://github.com/<owner>/<repo>/raw/media/<file>`, which also works while the repository is private) (an orphan branch, replaced on each re-record) and push it.
