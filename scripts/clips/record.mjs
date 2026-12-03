#!/usr/bin/env node
/**
 * Records the docs/clips.md shot list against a local OlymProject site.
 * Media goes to docs/media and is gitignored. Refuses to wipe any database
 * that is not sqlite under /tmp.
 */
import { chromium } from 'playwright-core';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { assertResolvedThrowaway, readLaravelDatabase } from './throwaway-db.mjs';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const BASE = (process.env.CLIP_BASE || 'http://127.0.0.1:8099').replace(/\/$/, '');
const PASSWORD = 'password';
const MEDIA = path.join(ROOT, 'docs/media');
const VIDEO_DIR = path.join(ROOT, 'scripts/clips/videos');
const PAUSE_MS = 1000;

const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC',
    'base64',
);

const CLIPS = [
    [1, '01-overview', clip01],
    [2, '02-team-generator', clip02],
    [3, '03-permissions', clip03],
    [4, '04-read-only', clip04],
    [5, '05-ai-translation', clip05],
    [6, '06-model-compare', clip06],
    [7, '07-help-chat', clip07],
    [8, '08-guided-tour', clip08],
    [9, '09-live-voting', clip09],
    [10, '10-comments-grouping', clip10],
    [11, '11-answer-reading', clip11],
    [12, '12-moderation', clip12],
    [13, '13-results', clip13],
    [14, '14-ai-admin', clip14],
    [15, '15-audit-log', clip15],
    [16, '16-simulation', clip16],
    [17, '17-mobile', clip17],
    [18, '18-leader-authoring', clip18],
    [19, '19-student-profiles', clip19],
    [20, '20-review', clip20],
    [21, '21-language', clip21],
    [22, '22-front-pages', clip22],
];

function parseOnly(argv) {
    const i = argv.indexOf('--only');
    if (i === -1) {
        return null;
    }
    const raw = argv[i + 1];
    if (!raw) {
        throw new Error('--only needs a comma-separated list of clip numbers, for example --only 1,5');
    }
    const nums = raw.split(',').map((s) => Number(s.trim()));
    if (nums.some((n) => !Number.isInteger(n) || n < 1 || n > 22)) {
        throw new Error(`--only must be clip numbers 1-22, got ${raw}`);
    }
    return new Set(nums);
}

function browserLaunch() {
    const candidates = [
        process.env.CLIP_BROWSER,
        '/usr/bin/google-chrome',
        '/usr/bin/google-chrome-stable',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
        '/usr/bin/microsoft-edge',
        path.join(homedir(), '.cache/ms-playwright/chromium-1247/chrome-linux64/chrome'),
    ].filter(Boolean);
    for (const executablePath of candidates) {
        if (existsSync(executablePath)) {
            return { executablePath };
        }
    }
    return { channel: process.env.CLIP_CHANNEL || 'chrome' };
}

function assertThrowawayDb() {
    const { connection, database } = readLaravelDatabase(process.env);
    const real = assertResolvedThrowaway(connection, database);
    console.log(`database connection=${connection} database=${real}`);
    return real;
}

function artisan(args, { input = '', timeout = 900000 } = {}) {
    const result = spawnSync('php', ['artisan', ...args], {
        cwd: ROOT,
        env: process.env,
        input,
        encoding: 'utf8',
        timeout,
        maxBuffer: 20 * 1024 * 1024,
    });
    const out = `${result.stdout || ''}${result.stderr || ''}`;
    if (result.error) {
        throw new Error(`php artisan ${args.join(' ')} failed to start: ${result.error.message}`);
    }
    if (result.status !== 0) {
        throw new Error(`php artisan ${args.join(' ')} exited ${result.status}\n${out.slice(-4000)}`);
    }
    return out;
}

function reseedDemo() {
    assertThrowawayDb();
    console.log('Re-seeding the throwaway database after simulate wiped it...');
    artisan(['olym:demo', '--fresh', '--force', '--no-pdfs']);
}

function usa10Leader() {
    assertThrowawayDb();
    const result = spawnSync('php', [], {
        cwd: ROOT,
        env: process.env,
        encoding: 'utf8',
        input: `<?php
require ${JSON.stringify(path.join(ROOT, 'vendor/autoload.php'))};
$app = require ${JSON.stringify(path.join(ROOT, 'bootstrap/app.php'))};
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$existing = App\\Models\\User::query()->where('email', 'like', 'leader.usa.10.%@sim.test')->orderBy('id')->first();
$simPassword = App\\Support\\Simulation\\TournamentScenario::PASSWORD;
if ($existing) { echo json_encode(['username' => $existing->username, 'password' => $simPassword]); return; }
$delegation = App\\Models\\Delegation::query()->where('code', 'USA-10')->first();
if (!$delegation) { fwrite(STDERR, "no USA-10 delegation\\n"); exit(1); }
$user = new App\\Models\\User([
    'name' => 'Leader USA-10',
    'username' => 'leader.usa.10.clip',
    'email' => 'leader.usa.10.clip@sim.test',
    'password' => $simPassword,
]);
$user->forceFill([
    'email_verified_at' => now(),
    'tour_version' => (int) config('olym.tour_version', 1),
    'tour_completed_at' => now(),
])->save();
$user->grantRole('leader', $delegation);
echo json_encode(['username' => $user->username, 'password' => $simPassword]);
`,
    });
    const leader = parseLeader(result.stdout);
    if (result.status !== 0 || !leader) {
        throw new Error((result.stderr || result.stdout || 'could not read the USA-10 leader').trim());
    }
    return leader;
}

function parseLeader(stdout) {
    const lines = (stdout || '').trim().split('\n');
    for (let i = lines.length - 1; i >= 0; i -= 1) {
        try {
            const row = JSON.parse(lines[i]);
            if (row && row.username && row.password) {
                return row;
            }
        } catch {
            // a warning line is not the leader json
        }
    }
    return null;
}

async function ensureEnglish(page) {
    if (await page.getByRole('link', { name: 'Dashboard', exact: true }).count()) {
        return;
    }
    const profile = page.locator('[data-tour="profile"]');
    if (await profile.count()) {
        await profile.click();
    } else {
        await page.getByRole('button', { name: 'Menu' }).click();
    }
    await page.locator('button[name="locale"][value="en"]').first().click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
}

async function pause(page, ms = PAUSE_MS) {
    await page.waitForTimeout(ms);
}

async function dismissTour(page) {
    const skip = page.getByRole('button', { name: 'Skip tour' });
    if (await skip.isVisible().catch(() => false)) {
        await skip.click();
        await pause(page, 300);
    }
}

async function login(page, username, { tour = 'skip', password = PASSWORD } = {}) {
    await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
    await page.locator('#login').fill(username);
    await page.locator('#password').fill(password);
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    try {
        await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 20000 });
    } catch {
        const err = await page.locator('.text-red-600, .text-red-700, [role="alert"]').allInnerTexts().catch(() => []);
        throw new Error(`Login as ${username} stayed on ${page.url()} ${err.join(' ')}`.trim());
    }
    await pause(page, 400);
    if (tour === 'skip') {
        await dismissTour(page);
    }
    await pause(page);
}

async function logout(page) {
    await dismissTour(page);
    await page.locator('[data-tour="profile"]').click();
    await page.getByRole('button', { name: 'Log Out' }).click();
    await page.waitForURL((url) => url.pathname === '/' || url.pathname.endsWith('/login'), { timeout: 15000 });
    await pause(page);
}

async function clickNav(page, name) {
    const tour = {
        Showcase: 'nav-showcase',
        Dashboard: 'nav-dashboard',
        Comments: 'nav-comments',
        Voting: 'nav-voting',
        Translations: 'nav-translations',
        Submissions: 'nav-submissions',
        Moderation: 'nav-moderation',
        Results: 'nav-results',
        Downloads: 'nav-downloads',
    }[name];
    const link = tour
        ? page.locator(`a[data-tour="${tour}"]:visible`)
        : page.getByRole('link', { name, exact: true }).locator('visible=true');
    await link.click();
    await pause(page);
}

async function tryIt(page, cardId) {
    const card = page.locator(`[data-card="${cardId}"]`).first();
    await card.scrollIntoViewIfNeeded();
    const link = card.locator('a[data-try]').first();
    if (await link.count()) {
        await link.click();
    } else {
        await card.locator('[data-try-action]').click();
    }
    await pause(page);
}

async function pickSelects(scope, index = 1) {
    const selects = scope.locator('select');
    const n = await selects.count();
    for (let i = 0; i < n; i++) {
        const options = selects.nth(i).locator('option');
        const count = await options.count();
        if (count > index) {
            await selects.nth(i).selectOption({ index });
        }
    }
}

async function selectMatching(select, pattern) {
    const value = await select.evaluate((el, source) => {
        const re = new RegExp(source, 'i');
        const option = [...el.options].find((item) => item.value !== '' && re.test((item.textContent || '').trim()));
        return option ? option.value : null;
    }, pattern);
    if (value === null) {
        const labels = await select.locator('option').allInnerTexts();
        throw new Error(`No option matching ${pattern}. Options: ${labels.join(' | ')}`);
    }
    await select.selectOption(value);
}

function usaRow(page) {
    return page.locator('tbody tr', { hasText: 'USA-10' }).first();
}

async function openUsa10Section(page, { skipShowcase = true } = {}) {
    await page.goto(`${BASE}/moderation`, { waitUntil: 'domcontentloaded' });
    const row = usaRow(page);
    if (!(await row.count())) {
        throw new Error(`No USA-10 row on the moderation list at ${page.url()}`);
    }
    await row.getByRole('link', { name: 'View' }).click();
    await pause(page);
    const rows = page.locator('tbody tr');
    const n = await rows.count();
    let fallback = null;
    for (let i = 0; i < n; i++) {
        const title = (await rows.nth(i).locator('td').first().innerText()).trim();
        const href = await rows.nth(i).locator('a').first().getAttribute('href');
        if (!href) {
            continue;
        }
        if (skipShowcase && /showcase/i.test(title)) {
            continue;
        }
        fallback = { title, href };
        break;
    }
    if (!fallback) {
        throw new Error('No USA-10 section link on the moderation sections page');
    }
    await page.goto(fallback.href, { waitUntil: 'domcontentloaded' });
    await pause(page);
    return { ...fallback, url: page.url() };
}

async function ensureOpen(page) {
    const found = await openUsa10Section(page);
    const status = await page.getByText(/Status:/).first().innerText();
    if (!/open/i.test(status)) {
        const reason = page.getByPlaceholder('Reason for unlocking');
        if (!(await reason.count())) {
            throw new Error(`USA-10 section "${found.title}" is "${status.trim()}" and has no Unlock control`);
        }
        await reason.fill('Opened so the clip can submit marks');
        await page.getByRole('button', { name: 'Unlock' }).click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    return { ...found, url: page.url() };
}

async function clip01(page) {
    await login(page, 'host');
    await page.getByRole('heading', { name: 'Showcase' }).waitFor();
    await pause(page);
    await clickNav(page, 'Dashboard');
    await page.getByRole('heading', { name: 'Sections' }).waitFor();
    await clickNav(page, 'Translations');
    await clickNav(page, 'Voting');
    await clickNav(page, 'Results');
}

async function clip02(page) {
    await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
    const country = page.locator('#team-country');
    if (!(await country.count())) {
        throw new Error('Generate team accounts is not on /login. Set OLYM_TEAM_GENERATOR=true for this site.');
    }
    await country.selectOption('FRA');
    await page.locator('#team-recovery-email').fill('clips@example.com');
    await pause(page);
    await page.locator('#generate-team').click();
    await page.locator('#team-credentials').waitFor({ timeout: 20000 });
    await pause(page);
    const downloadPromise = page.waitForEvent('download');
    await page.locator('#download-credentials').click();
    const download = await downloadPromise;
    const saved = path.join(VIDEO_DIR, download.suggestedFilename());
    await download.saveAs(saved);
    const text = readFileSync(saved, 'utf8');
    await page.evaluate((body) => {
        const pre = document.createElement('pre');
        pre.id = 'opened-credentials-file';
        pre.textContent = body;
        pre.style.cssText = 'position:fixed;inset:1.5rem;z-index:99999;overflow:auto;margin:0;padding:1rem;background:#fff;color:#111;border:4px solid #111;font:14px/1.4 ui-monospace,monospace';
        document.body.appendChild(pre);
    }, text);
    await pause(page, 1500);
    await page.evaluate(() => document.getElementById('opened-credentials-file')?.remove());
    const leader = text.match(/Role:\s*leader\s*\nUsername:\s*(\S+)\s*\nEmail:\s*\S+\s*\nPassword:\s*(\S+)/i);
    if (!leader) {
        throw new Error('The credentials file has no leader username and password');
    }
    await login(page, leader[1], { password: leader[2] });
    await pause(page);
}

async function clip03(page) {
    await login(page, 'host');
    const translateHref = await page.locator('[data-card="translation"] a[data-try]').first().getAttribute('href');
    if (!translateHref) {
        throw new Error('Showcase has no translation Try it link to use as the forbidden URL');
    }
    await page.goto(`${BASE}/users/create`, { waitUntil: 'domcontentloaded' });
    await page.locator('#name').fill('Clip Grader');
    await page.locator('#email').fill('clip.grader@demo.test');
    await page.locator('#username').fill('clip.grader');
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#team').fill('USA-10');
    await page.locator('#role_id').selectOption('');
    await page.getByRole('button', { name: 'Create User' }).click();
    await page.getByText(/created successfully/i).waitFor();
    await pause(page);
    await page.goto(`${BASE}/users`, { waitUntil: 'domcontentloaded' });
    const row = page.locator('tbody tr', { hasText: 'clip.grader' });
    await row.getByRole('link', { name: 'Grants' }).click();
    await selectMatching(page.locator('#role'), '^grader\\b');
    await selectMatching(page.locator('#delegation_id'), 'USA-10');
    await pause(page);
    await page.getByRole('button', { name: 'Add grant' }).click();
    await page.getByText(/grader/i).first().waitFor();
    await pause(page);
    await logout(page);
    await login(page, 'clip.grader');
    await page.goto(`${BASE}/translation`, { waitUntil: 'domcontentloaded' });
    await pause(page);
    const response = await page.goto(translateHref, { waitUntil: 'domcontentloaded' });
    if (!response || response.status() !== 403) {
        throw new Error(`Translate URL ${translateHref} returned ${response ? response.status() : 'no response'}, expected 403`);
    }
    await pause(page);
}

async function clip04(page) {
    await login(page, 'readonly');
    await clickNav(page, 'Dashboard');
    await clickNav(page, 'Comments');
    await page.getByRole('button', { name: 'View Questions' }).first().click();
    await page.waitForLoadState('domcontentloaded');
    await page.locator('a[href*="/comment/"]').first().click();
    await pause(page);
    const add = page.getByRole('button', { name: 'Add New Comment' });
    if (await add.isVisible().catch(() => false)) {
        throw new Error('Read-only account can see Add New Comment');
    }
    const id = page.url().match(/\/comment\/(\d+)/);
    if (!id) {
        throw new Error(`Could not find a question comment page to refuse, at ${page.url()}`);
    }
    const denied = await page.goto(`${BASE}/comments/create/${id[1]}`, { waitUntil: 'domcontentloaded' });
    if (!denied || denied.status() !== 403) {
        throw new Error(`Comment create returned ${denied ? denied.status() : 'no response'}, expected 403`);
    }
    await pause(page);
    await clickNav(page, 'Voting');
    const view = page.getByRole('link', { name: 'View Poll' }).first();
    if (!(await view.count())) {
        throw new Error('No live poll to show the refused vote');
    }
    await view.click();
    await page.getByText(/leader votes|read-only|No delegation/i).first().waitFor();
    await pause(page);
}

async function clip05(page) {
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/showcase`, { waitUntil: 'domcontentloaded' });
    await tryIt(page, 'ai_translation');
    const form = page.locator('#ai-translate');
    await form.waitFor();
    await pickSelects(form, 1);
    await pause(page);
    await form.getByRole('button', { name: 'Generate AI Translation' }).click();
    await page.getByRole('button', { name: 'Accept Changes' }).waitFor({ timeout: 30000 });
    await page.getByRole('heading', { name: /comparison/i }).first().waitFor();
    await pause(page);
    await page.getByRole('button', { name: 'Accept Changes' }).click();
    await page.locator('#translatedTitle').waitFor({ timeout: 20000 });
    await pause(page);
    await page.locator('#translatedTitle').fill('Clip draft title');
    const editable = page.locator('.ck-editor__editable');
    await editable.first().waitFor({ timeout: 15000 }).catch(() => {});
    const editors = await editable.count();
    if (editors) {
        const target = editors > 1 ? editable.nth(1) : editable.first();
        await target.click();
        await page.keyboard.type(' Edited in the clip.');
    }
    await pause(page);
    await page.getByRole('button', { name: 'Save Translation' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
}

async function clip06(page) {
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/showcase`, { waitUntil: 'domcontentloaded' });
    await tryIt(page, 'model_compare');
    await page.getByRole('button', { name: 'Compare models' }).click();
    const boxes = page.locator('#compare-panel input[type="checkbox"]');
    await boxes.first().waitFor();
    const n = Math.min(3, await boxes.count());
    if (n < 2) {
        throw new Error('Compare models needs at least two approved models');
    }
    for (let i = 0; i < n; i++) {
        await boxes.nth(i).check();
    }
    await pause(page);
    await page.getByRole('button', { name: 'Run comparison' }).click();
    await page.getByRole('button', { name: 'Use this one' }).first().waitFor({ timeout: 40000 });
    await pause(page);
    await page.getByRole('button', { name: 'Use this one' }).first().click();
    await pause(page);
}

async function clip07(page) {
    await login(page, 'host');
    await page.getByRole('button', { name: 'Help chat' }).click();
    await page.getByRole('dialog').waitFor();
    const model = page.getByRole('dialog').locator('select');
    if (await model.count()) {
        await pickSelects(page.getByRole('dialog'), 1);
    }
    await page.getByRole('dialog').locator('textarea').fill('How do I finalise a translation?');
    await pause(page);
    await page.getByRole('dialog').locator('button[type="submit"]').click();
    await page.getByRole('dialog').locator('a').first().waitFor({ timeout: 20000 });
    await pause(page);
    const helps = page.locator('button[aria-label="Help"]');
    const count = await helps.count();
    for (let i = 0; i < Math.min(2, count); i++) {
        await helps.nth(i).hover();
        await pause(page);
    }
    if (count < 2) {
        throw new Error(`Expected two Help info icons, found ${count}`);
    }
}

async function clip08(page) {
    await login(page, 'host');
    await page.goto(`${BASE}/users/create`, { waitUntil: 'domcontentloaded' });
    await page.locator('#name').fill('Clip Tour');
    await page.locator('#email').fill('clip.tour@demo.test');
    await page.locator('#username').fill('clip.tour');
    await page.locator('#password').fill(PASSWORD);
    await page.locator('#team').fill('USA-10');
    await page.locator('#role_id').selectOption('4');
    await page.getByRole('button', { name: 'Create User' }).click();
    await page.getByText(/created successfully/i).waitFor();
    await logout(page);
    await login(page, 'clip.tour', { tour: 'keep' });
    const next = page.getByRole('button', { name: 'Next' });
    await next.waitFor({ timeout: 10000 });
    for (let i = 0; i < 4; i++) {
        await pause(page);
        if (await page.getByRole('button', { name: 'Done' }).isVisible().catch(() => false)) {
            break;
        }
        await next.click();
    }
    await pause(page);
}

async function clip09(page, context) {
    const browser = context.browser();
    const leaderContext = await browser.newContext({
        viewport: { width: 720, height: 900 },
        recordVideo: { dir: VIDEO_DIR, size: { width: 720, height: 900 } },
        acceptDownloads: true,
    });
    leaderContext.on('dialog', (dialog) => dialog.accept());
    const leader = await leaderContext.newPage();
    let leaderVideo = null;
    try {
        await page.setViewportSize({ width: 720, height: 900 });
        await login(page, 'host');
        await login(leader, 'leader.usa11');
        await page.goto(`${BASE}/createPoll`, { waitUntil: 'domcontentloaded' });
        const stamp = new Date().toISOString().slice(11, 19);
        const title = `Clip live poll ${stamp}`;
        await page.locator('#title').fill(title);
        await page.locator('#description').fill('Recorded so the other window can vote.');
        await page.locator('#end_time').fill('30');
        await page.locator('#state').selectOption('live');
        await page.getByRole('button', { name: 'Add Option' }).click();
        const options = page.locator('#options-container input');
        await options.nth(0).fill('Yes');
        await options.nth(1).fill('No');
        await pause(page);
        await page.getByRole('button', { name: 'Create Poll' }).click();
        await page.waitForLoadState('domcontentloaded');
        const pollRow = page.locator('tbody tr', { hasText: title });
        await pollRow.waitFor();
        const href = await pollRow.getByRole('link', { name: 'View Poll' }).getAttribute('href');
        await page.goto(href, { waitUntil: 'domcontentloaded' });
        await leader.goto(href, { waitUntil: 'domcontentloaded' });
        const tally = page.locator('tbody tr').first().locator('td').nth(1);
        const before = (await tally.innerText()).trim();
        await pause(page);
        await leader.getByRole('button', { name: 'Vote', exact: true }).first().click();
        await leader.waitForLoadState('domcontentloaded');
        await pause(leader);
        try {
            await page.waitForFunction(
                (previous) => {
                    const cell = document.querySelector('tbody tr td:nth-child(2)');
                    return cell && cell.textContent.trim() !== previous;
                },
                before,
                { timeout: 15000 },
            );
        } catch (error) {
            throw new Error(`The host tally did not change within 15s. Broadcast is log, so this waits on the poll, not a Reverb live hop. ${error.message}`);
        }
        await pause(page, 1500);
    } finally {
        const video = leader.video();
        await leaderContext.close();
        leaderVideo = video ? await video.path() : null;
    }
    if (!leaderVideo) {
        throw new Error('The leader window was not recorded');
    }
    return { extraVideoPath: leaderVideo };
}

async function clip10(page) {
    await login(page, 'host');
    await page.goto(`${BASE}/showcase`, { waitUntil: 'domcontentloaded' });
    await tryIt(page, 'comments');
    await page.getByRole('button', { name: /Categorize Comments|Run again/ }).click();
    await page.locator('[data-comment-grouping] h4').first().waitFor({ timeout: 30000 });
    await pause(page);
}

async function clip11(page) {
    await login(page, 'host');
    const section = await ensureOpen(page);
    await logout(page);
    await login(page, 'grader.usa10');
    await page.goto(`${BASE}/submissions/upload`, { waitUntil: 'domcontentloaded' });
    const student = page.locator('#student_id');
    await student.waitFor();
    const studentValue = await student.locator('option').nth(1).getAttribute('value');
    if (!studentValue) {
        throw new Error('The grader has no student to attach an answer sheet to');
    }
    await student.selectOption(studentValue);
    const studentLabel = await student.locator('option:checked').innerText();
    const serial = (studentLabel.match(/\(([^)]+)\)/) || [])[1];
    const sectionSelect = page.locator('#section_id');
    const sectionOptions = sectionSelect.locator('option');
    const sectionCount = await sectionOptions.count();
    let sectionValue = null;
    for (let i = 0; i < sectionCount; i++) {
        const text = (await sectionOptions.nth(i).innerText()).trim();
        if (text === section.title) {
            sectionValue = await sectionOptions.nth(i).getAttribute('value');
            break;
        }
    }
    if (!sectionValue) {
        throw new Error(`Upload form has no section "${section.title}"`);
    }
    await sectionSelect.selectOption(sectionValue);
    const photoA = path.join(VIDEO_DIR, 'sheet-a.png');
    const photoB = path.join(VIDEO_DIR, 'sheet-b.png');
    writeFileSync(photoA, PNG);
    writeFileSync(photoB, PNG);
    await page.locator('#files').setInputFiles([photoA, photoB]);
    await pause(page);
    await page.getByRole('button', { name: 'Upload' }).click();
    await page.waitForURL(/submissions/, { timeout: 20000 });
    await page.getByText(/uploaded/i).first().waitFor({ timeout: 10000 }).catch(() => {});
    await pause(page);
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    const markRow = serial ? page.locator('tbody tr', { hasText: serial }).first() : page.locator('tbody tr').first();
    const read = markRow.getByRole('button', { name: 'Read answer sheet' });
    if (!(await read.count())) {
        throw new Error(`No Read answer sheet button for ${serial || 'the first student'} at ${page.url()}`);
    }
    await read.click();
    await page.getByRole('button', { name: 'Save marks' }).waitFor({ timeout: 30000 });
    const mark = page.locator('input[type="number"]').last();
    await mark.fill('1');
    await pause(page);
    await page.getByRole('button', { name: 'Save marks' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
}

async function submitOpenSection(page) {
    await login(page, 'host');
    const section = await ensureOpen(page);
    await logout(page);
    await login(page, 'grader.usa10');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    const input = page.locator('input[type="number"]').first();
    await input.fill('3');
    await pause(page);
    await page.getByRole('button', { name: 'Submit for moderation' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.getByText(/Status:/).first().waitFor();
    await pause(page);
    return section;
}

async function clip12(page) {
    const section = await submitOpenSection(page);
    await logout(page);
    await login(page, 'host');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    const approve = page.getByRole('button', { name: 'Approve marks' });
    if (await approve.count()) {
        await approve.click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    await page.getByRole('button', { name: 'Finalise and lock' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.getByText(/locked|Moderated|Status:/i).first().waitFor();
    await pause(page);
    await page.getByPlaceholder('Reason for unlocking').fill('Unlocked for the recording');
    await page.getByRole('button', { name: 'Unlock' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
}

async function clip13(page) {
    await login(page, 'host');
    await page.goto(`${BASE}/results`, { waitUntil: 'domcontentloaded' });
    await page.locator('[data-results-table]').waitFor();
    await pause(page);
    const medals = page.locator('input[name="enabled"]');
    if (await medals.count() && !(await medals.isChecked())) {
        await medals.check();
        await page.getByRole('button', { name: 'Save medal rules' }).click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    const delegation = page.locator('select[name="delegation"]');
    const option = delegation.locator('option').nth(1);
    if (await option.count()) {
        await delegation.selectOption({ index: 1 });
        await page.getByRole('button', { name: 'Filter' }).click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    const csv = page.waitForEvent('download');
    await page.getByRole('link', { name: 'CSV' }).click();
    await (await csv).path();
    await pause(page);
    const pdf = page.waitForEvent('download');
    await page.getByRole('link', { name: 'PDF', exact: true }).click();
    await (await pdf).path();
    await pause(page);
    const unpublish = page.getByRole('button', { name: 'Unpublish' });
    if (!(await page.getByRole('button', { name: 'Publish results' }).count()) && await unpublish.count()) {
        await page.locator('input[name="reason"]').fill('Recording the results clip');
        await unpublish.click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    const publish = page.getByRole('button', { name: 'Publish results' });
    if (await publish.count()) {
        const reason = page.locator('form[action*="publish"] input[name="reason"]');
        if (await reason.count()) {
            await reason.fill('Recording the results clip');
        }
        await publish.click();
        await page.waitForLoadState('domcontentloaded');
    }
    await page.locator('[data-results-status]').waitFor();
    await pause(page);
}

async function clip14(page) {
    await login(page, 'host');
    await page.goto(`${BASE}/admin/ai`, { waitUntil: 'domcontentloaded' });
    const form = page.locator('form').filter({ has: page.locator('select[name="fallback_provider"]') }).first();
    await form.locator('select[name="fallback_provider"]').selectOption('anthropic');
    await form.locator('input[name="fallback_model"]').fill('claude-haiku-4-5');
    await pause(page);
    await form.getByRole('button', { name: 'Save' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/admin/ai/adapters`, { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="model"]').fill('demo-clip-14');
    await page.locator('input[name="input_price"]').fill('0.1');
    await page.locator('input[name="output_price"]').fill('0.2');
    await page.getByRole('button', { name: 'Add model' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    const allow = page.locator('input[name="allowed[]"]').first();
    if (await allow.count()) {
        await allow.check();
        await page.getByRole('button', { name: 'Save' }).first().click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    await page.goto(`${BASE}/admin/ai/usage`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('heading', { name: /usage/i }).waitFor();
    await pause(page);
}

async function clip15(page) {
    await login(page, 'host');
    await page.goto(`${BASE}/admin/audit`, { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="action"]').fill('user.');
    await page.getByRole('button', { name: 'Filter' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await logout(page);
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/audit/mine`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('heading', { name: /audit/i }).waitFor();
    await pause(page);
}

function summaryHtml(output) {
    const lines = output.split(/\r?\n/).map((line) => line.trimEnd());
    const start = lines.findIndex((line) => line.startsWith('|') && line.includes('Delegation') && line.includes('Total marks'));
    const rows = [];
    for (const line of start === -1 ? lines : lines.slice(start)) {
        if (!line.startsWith('|')) {
            continue;
        }
        const cells = line.split('|').slice(1, -1).map((cell) => cell.trim());
        if (cells.every((cell) => /^[-+]+$/.test(cell) || cell === '')) {
            continue;
        }
        rows.push(cells);
    }
    const table = rows;
    const body = table.map((cells, i) => {
        const tag = i === 0 ? 'th' : 'td';
        return `<tr>${cells.map((cell) => `<${tag}>${cell.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]))}</${tag}>`).join('')}</tr>`;
    }).join('');
    const note = lines.filter((line) => /steps in/.test(line)).slice(-2).join('\n');
    return `<!doctype html><html><head><meta charset="utf-8"><title>Simulation summary</title>
<style>body{font:16px/1.4 system-ui,sans-serif;margin:2rem;color:#111}table{border-collapse:collapse;margin-top:1rem}th,td{border:1px solid #333;padding:.4rem .7rem}th{background:#eee}pre{white-space:pre-wrap}</style>
</head><body><h1>Tournament simulation summary</h1>
<p>php artisan olym:simulate --countries=4 --students=5 --fresh --ocr</p>
<table>${body}</table>
<pre>${note.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]))}</pre>
</body></html>`;
}

async function clip16(page) {
    assertThrowawayDb();
    console.log('Running olym:simulate --countries=4 --students=5 --fresh --ocr --force');
    const output = artisan(['olym:simulate', '--countries=4', '--students=5', '--fresh', '--ocr', '--force']);
    if (!/Total marks/.test(output) && !/\| Delegation \|/.test(output)) {
        throw new Error(`Simulate finished without a summary table:\n${output.slice(-1500)}`);
    }
    const htmlPath = path.join(VIDEO_DIR, 'simulation-summary.html');
    writeFileSync(htmlPath, summaryHtml(output));
    await page.goto(`file://${htmlPath}`, { waitUntil: 'domcontentloaded' });
    await page.locator('table').waitFor();
    await pause(page, 2000);
}

async function clip17(page) {
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    await pause(page);
    await page.getByRole('button', { name: 'Menu' }).click();
    await pause(page);
    await page.getByRole('link', { name: 'Voting', exact: true }).click();
    await pause(page);
    const view = page.getByRole('link', { name: 'View Poll' }).first();
    await view.waitFor();
    await view.click();
    await pause(page);
    const vote = page.getByRole('button', { name: /Vote|Unvote|Change vote/ }).first();
    if (await vote.count()) {
        await vote.click();
        await page.waitForLoadState('domcontentloaded');
    }
    await pause(page);
}

async function clip18(page) {
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    const title = `USA-11 clip section ${Date.now().toString().slice(-5)}`;
    await page.getByRole('link', { name: 'Create New Section' }).click();
    await page.locator('#title').fill(title);
    await page.locator('#description').fill('A practice section only this delegation should see.');
    await pause(page);
    await page.getByRole('button', { name: 'Create Section' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    const row = page.locator('tbody tr', { hasText: title });
    await row.waitFor();
    await row.getByRole('button', { name: 'View' }).click();
    await page.waitForURL(/\/sections\/\d+/);
    await pause(page);
    await page.getByRole('link', { name: 'Create New Question' }).first().click();
    await page.locator('#title').fill('Clip practice question');
    await page.locator('#description').fill('Short practice item');
    await page.locator('#max_marks').fill('5');
    await page.getByRole('button', { name: 'Create Question' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.getByRole('link', { name: 'Edit Question' }).first().click();
    await page.locator('#title').fill('Clip practice question edited');
    await pause(page);
    await page.getByRole('button', { name: 'Update Title' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await logout(page);
    const leader = usa10Leader();
    await login(page, leader.username, { password: leader.password });
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    await pause(page);
    const body = await page.locator('body').innerText();
    if (body.includes(title)) {
        throw new Error(`leader.usa10 can see ${title}, which should stay on USA-11`);
    }
}

async function clip19(page) {
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/students`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('link', { name: 'Add New Student' }).click();
    await page.getByText(/made-up names only/i).waitFor();
    const name = `Avery Clip ${Date.now().toString().slice(-4)}`;
    await page.locator('#name').fill(name);
    await page.locator('#age').fill('17');
    await page.locator('#school').fill('Example School');
    await pause(page);
    await page.getByRole('button', { name: 'Create Student' }).click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto(`${BASE}/students`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('link', { name }).click();
    await page.getByText(name).first().waitFor();
    await pause(page);
    await page.getByRole('link', { name: 'Edit', exact: true }).click();
    await page.locator('#school').fill('Example School Edited');
    await page.getByRole('button', { name: 'Save Student' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/results`, { waitUntil: 'domcontentloaded' });
    await pause(page);
    await logout(page);
    await login(page, 'host');
    await page.goto(`${BASE}/results`, { waitUntil: 'domcontentloaded' });
    const publish = page.getByRole('button', { name: 'Publish results' });
    if (await publish.count()) {
        const reason = page.locator('input[name="reason"]');
        if (await reason.count()) {
            await reason.fill('Publish so other names show');
        }
        await publish.click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    await logout(page);
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/results`, { waitUntil: 'domcontentloaded' });
    await page.locator('[data-results-table]').waitFor();
    await pause(page);
}

async function clip20(page) {
    const section = await submitOpenSection(page);
    await logout(page);
    await login(page, 'reviewer.usa10');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    await page.getByText(/organising team/i).first().waitFor({ timeout: 5000 }).catch(() => {});
    await page.getByPlaceholder('Reason for sending back').fill('Please recheck the first mark');
    await pause(page);
    await page.getByRole('button', { name: 'Send back' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await logout(page);
    await login(page, 'grader.usa10');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    await page.locator('[data-review-reason]').waitFor();
    await page.locator('input[type="number"]').first().fill('4');
    await pause(page);
    await page.getByRole('button', { name: 'Submit for moderation' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await logout(page);
    await login(page, 'reviewer.usa10');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: 'Approve marks' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await logout(page);
    await login(page, 'host');
    await page.goto(section.url, { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: 'Finalise and lock' }).waitFor();
    await pause(page);
    await page.getByRole('button', { name: 'Finalise and lock' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
}

async function clip21(page) {
    await login(page, 'host');
    await page.locator('[data-tour="profile"]').click();
    await page.locator('button[name="locale"][value="fr"]').first().click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.reload({ waitUntil: 'domcontentloaded' });
    await page.locator('[data-tour="profile"]').click();
    await page.locator('button[name="locale"][value="fr"][aria-current="true"]').first().waitFor();
    await pause(page);
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    await page.locator('a[href*="/admin/translations"]').first().click();
    await page.waitForLoadState('domcontentloaded');
    const filter = page.locator('form[method="GET"]');
    await filter.locator('select[name="locale"]').selectOption('fr');
    await filter.locator('input[name="missing"]').check();
    await filter.locator('input[name="q"]').fill('nav.');
    await filter.locator('button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    const marker = 'Démo enregistrée';
    const missingNav = page.locator('tbody tr', { hasText: 'nav.' }).first();
    if (!(await missingNav.count())) {
        throw new Error('Missing-translations filter returned no French nav rows');
    }
    await missingNav.locator('textarea').fill(marker);
    await pause(page);
    await missingNav.getByRole('button', { name: /Enregistrer|Save/ }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/admin/translations?locale=fr&q=nav.showcase`, { waitUntil: 'domcontentloaded' });
    const showcase = page.locator('tbody tr', { hasText: 'nav.showcase' }).first();
    await showcase.waitFor();
    await showcase.locator('textarea').fill(marker);
    await pause(page);
    await showcase.getByRole('button', { name: /Enregistrer|Save/ }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/showcase`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('link', { name: marker }).first().waitFor();
    await pause(page);
}

async function clip22(page) {
    await login(page, 'host');
    await ensureEnglish(page);
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded' });
    const row = page.locator('tbody tr').filter({ hasNotText: /showcase/i }).first();
    const sectionTitle = (await row.locator('td').first().innerText()).trim();
    await row.getByRole('button', { name: 'View' }).click();
    await page.waitForURL(/\/sections\/\d+/);
    await page.getByRole('link', { name: 'Add front page' }).click();
    await page.locator('#front-page-title').fill('Cover');
    await page.getByRole('button', { name: 'Save front page' }).click();
    await page.waitForURL(/\/sections\/\d+$/);
    await pause(page);
    await page.getByRole('link', { name: 'Add front page' }).click();
    await page.locator('#front-page-title').fill('Rules');
    await page.getByRole('button', { name: 'Save front page' }).click();
    await page.waitForURL(/\/sections\/\d+$/);
    const rules = page.locator('ol li', { hasText: 'Rules' }).last();
    await rules.getByRole('button', { name: 'Move up' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.locator('ol li', { hasText: 'Rules' }).last().getByRole('button', { name: 'Move down' }).click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/downloads/untranslated`, { waitUntil: 'domcontentloaded' });
    const pdfRow = page.locator('tbody tr', { hasText: sectionTitle }).first();
    const download = page.waitForEvent('download', { timeout: 60000 });
    await pdfRow.getByRole('link', { name: 'Download PDF' }).click();
    await (await download).path();
    await pause(page);
    await logout(page);
    await login(page, 'leader.usa11');
    await page.goto(`${BASE}/translation`, { waitUntil: 'domcontentloaded' });
    const ownTranslation = page.locator('tbody tr', { hasText: 'USA-11' });
    if (await ownTranslation.count()) {
        await ownTranslation.first().getByRole('link', { name: 'View Sections' }).click();
    } else {
        await page.getByRole('link', { name: 'View Sections' }).first().click();
    }
    await page.locator('tbody tr', { hasText: sectionTitle }).getByRole('link', { name: 'View Questions' }).click();
    await page.getByText('Cover').first().waitFor();
    const reopen = page.getByRole('button', { name: 'Reopen', exact: true });
    if (await reopen.count()) {
        await reopen.click();
        await page.waitForLoadState('domcontentloaded');
        await pause(page);
    }
    const coverRow = page.locator('tbody tr', { hasText: 'Cover' }).first();
    await coverRow.getByRole('link', { name: /^(Update Translation|View)$/ }).click();
    await page.locator('input[name="title"]').fill('Couverture');
    await pause(page);
    const save = page.getByRole('button', { name: 'Save Translation' });
    if (!(await save.isEnabled())) {
        throw new Error('Save Translation is disabled because this section translation is still final');
    }
    await save.click();
    await page.waitForLoadState('domcontentloaded');
    await pause(page);
    await page.goto(`${BASE}/downloads/translations`, { waitUntil: 'domcontentloaded' });
    await page.locator('tbody tr', { hasText: 'USA-11' }).first().getByRole('link', { name: 'View Sections' }).click();
    const translated = page.locator('tbody tr', { hasText: sectionTitle }).first();
    const translatedPdf = page.waitForEvent('download', { timeout: 60000 });
    await translated.getByRole('link', { name: 'Download PDF' }).click();
    await (await translatedPdf).path();
    await pause(page);
}

function ffmpeg(args) {
    const result = spawnSync('ffmpeg', ['-y', '-hide_banner', '-loglevel', 'error', ...args], {
        encoding: 'utf8',
    });
    if (result.status !== 0) {
        throw new Error(`ffmpeg failed: ${result.stderr || result.stdout}`);
    }
}

function encode(webm, basename, extraWebm) {
    const mp4 = path.join(MEDIA, `${basename}.mp4`);
    const gif = path.join(MEDIA, `${basename}.gif`);
    let source = webm;
    if (extraWebm) {
        source = path.join(VIDEO_DIR, `${basename}-side.mp4`);
        ffmpeg([
            '-i', webm, '-i', extraWebm,
            '-filter_complex', '[0:v]scale=720:900:force_original_aspect_ratio=decrease,pad=720:900:(ow-iw)/2:(oh-ih)/2,setsar=1[a];[1:v]scale=720:900:force_original_aspect_ratio=decrease,pad=720:900:(ow-iw)/2:(oh-ih)/2,setsar=1[b];[a][b]hstack=inputs=2',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-an', source,
        ]);
    }
    let crf = 28;
    for (;;) {
        ffmpeg(['-i', source, '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-an', '-crf', String(crf), mp4]);
        if (statSync(mp4).size <= 10 * 1024 * 1024 || crf >= 38) {
            break;
        }
        crf += 4;
    }
    const attempts = [
        ['-i', source, '-vf', 'fps=12,scale=960:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=128[p];[s1][p]paletteuse', gif],
        ['-i', source, '-vf', 'fps=10,scale=960:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=64[p];[s1][p]paletteuse', gif],
        ['-i', source, '-vf', 'fps=10,scale=720:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=64[p];[s1][p]paletteuse', gif],
        ['-i', source, '-vf', 'fps=10,scale=640:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=48[p];[s1][p]paletteuse', gif],
    ];
    for (const args of attempts) {
        ffmpeg(args);
        if (statSync(gif).size <= 8 * 1024 * 1024) {
            break;
        }
    }
    const gifBytes = statSync(gif).size;
    if (gifBytes > 8 * 1024 * 1024) {
        throw new Error(`gif is ${gifBytes} bytes, over 8 MB after the 10 fps retries`);
    }
    return { mp4, gif, mp4Bytes: statSync(mp4).size, gifBytes };
}

async function launchBrowser() {
    const options = { headless: true, slowMo: 120, ...browserLaunch() };
    try {
        return await chromium.launch(options);
    } catch (error) {
        if (options.channel) {
            throw new Error(`No Chrome/Chromium at the usual paths and channel "${options.channel}" failed: ${error.message}`);
        }
        throw error;
    }
}

async function runClip(browser, number, basename, fn) {
    const mobile = number === 17;
    const narrow = number === 9;
    const width = mobile ? 390 : narrow ? 720 : 1440;
    const height = mobile ? 844 : 900;
    const context = await browser.newContext({
        viewport: { width, height },
        recordVideo: { dir: VIDEO_DIR, size: { width, height } },
        acceptDownloads: true,
        deviceScaleFactor: 1,
    });
    context.setDefaultTimeout(20000);
    context.setDefaultNavigationTimeout(45000);
    context.on('dialog', (dialog) => dialog.accept());
    await context.addInitScript(() => {
        const paint = () => {
            if (document.getElementById('clip-cursor')) {
                return;
            }
            const dot = document.createElement('div');
            dot.id = 'clip-cursor';
            dot.style.cssText = 'position:fixed;z-index:2147483647;width:14px;height:14px;margin:-7px 0 0 -7px;border-radius:50%;background:#e11d48;box-shadow:0 0 0 2px #fff;pointer-events:none';
            document.addEventListener('mousemove', (event) => {
                dot.style.left = `${event.clientX}px`;
                dot.style.top = `${event.clientY}px`;
            }, true);
            document.documentElement.appendChild(dot);
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', paint);
        } else {
            paint();
        }
    });
    const page = await context.newPage();
    let extra = null;
    try {
        extra = await fn(page, context);
        await pause(page, 400);
    } catch (error) {
        const shot = path.join(VIDEO_DIR, `fail-${number}.png`);
        await page.screenshot({ path: shot, fullPage: true }).catch(() => {});
        error.message = `${error.message} (page ${page.url()}, screenshot ${shot})`;
        throw error;
    } finally {
        const video = page.video();
        await context.close();
        var webm = video ? await video.path() : null;
    }
    let extraPath = null;
    if (extra && extra.extraVideoPath) {
        extraPath = extra.extraVideoPath;
    }
    if (number === 9 && !extraPath) {
        throw new Error('Clip 9 is missing the leader video');
    }
    if (!webm) {
        throw new Error('Playwright did not write a video');
    }
    return encode(webm, basename, extraPath);
}

async function main() {
    const only = parseOnly(process.argv.slice(2));
    mkdirSync(MEDIA, { recursive: true });
    mkdirSync(VIDEO_DIR, { recursive: true });
    if (!spawnSync('ffmpeg', ['-version'], { encoding: 'utf8' }).stdout) {
        throw new Error('ffmpeg is not on PATH');
    }
    const selected = CLIPS.filter(([number]) => !only || only.has(number));
    if (selected.some(([number]) => number === 16)) {
        assertThrowawayDb();
    }
    const browser = await launchBrowser();
    const results = [];
    let wiped = false;
    try {
        for (const [number, basename, fn] of selected) {
            if (wiped && number > 16) {
                reseedDemo();
                wiped = false;
            }
            process.stdout.write(`clip ${number} ${basename} ... `);
            try {
                const files = await runClip(browser, number, basename, fn);
                if (number === 16) {
                    wiped = selected.some(([later]) => later > 16);
                }
                results.push({ number, basename, ok: true, ...files });
                console.log(`ok mp4=${files.mp4Bytes} gif=${files.gifBytes}`);
            } catch (error) {
                if (number === 16 && selected.some(([later]) => later > 16)) {
                    wiped = true;
                }
                results.push({ number, basename, ok: false, error: error.message });
                console.log(`FAILED ${error.message}`);
            }
        }
    } finally {
        await browser.close();
    }
    const ok = results.filter((row) => row.ok);
    const failed = results.filter((row) => !row.ok);
    const skipped = CLIPS.filter(([number]) => only && !only.has(number)).map(([number, basename]) => ({ number, basename }));
    console.log('\nSummary');
    for (const row of ok) {
        console.log(`ok      ${row.number} ${row.basename}  ${row.mp4} (${row.mp4Bytes} bytes)  ${row.gif} (${row.gifBytes} bytes)`);
    }
    for (const row of failed) {
        console.log(`failed  ${row.number} ${row.basename}  ${row.error}`);
    }
    for (const row of skipped) {
        console.log(`skipped ${row.number} ${row.basename}`);
    }
    console.log(`totals ok=${ok.length} failed=${failed.length} skipped=${skipped.length}`);
    if (failed.length) {
        process.exitCode = 1;
    }
}

main().catch((error) => {
    console.error(error.message);
    process.exit(1);
});
