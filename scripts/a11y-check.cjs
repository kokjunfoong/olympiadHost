#!/usr/bin/env node
/*
 * Runs axe-core in headless Chromium against the main pages at 1280px, light mode,
 * as the host and as a leader, plus /login. Prints violations by impact and page.
 *
 *   node scripts/a11y-check.cjs [--base http://127.0.0.1:8077] [--json] [--all]
 *
 * Env: A11Y_CHROME (Chromium binary path), A11Y_PASSWORD (default "password").
 * By default only serious and critical violations are listed; --all adds moderate and minor.
 */
const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright-core');

const args = process.argv.slice(2);
const flag = (n) => args.includes(n);
const opt = (n, d) => (args.includes(n) ? args[args.indexOf(n) + 1] : d);
const BASE = opt('--base', 'http://127.0.0.1:8077').replace(/\/$/, '');
const PASSWORD = process.env.A11Y_PASSWORD || 'password';
const USERS = ['host', 'leader.usa11'];
const FIXED = ['/dashboard', '/showcase', '/sections', '/moderation', '/students', '/results', '/voting', '/comments', '/translation', '/admin/audit', '/users', '/admin/translations'];
const DISCOVER = [/^\/sections\/\d+$/, /^\/moderation\/\d+\/sections$/, /^\/moderation\/\d+\/\d+$/, /^\/students\/\d+$/, /^\/voting\/\d+$/, /^\/comments\/\d+$/, /^\/comment\/\d+$/];

function chromePath() {
  if (process.env.A11Y_CHROME) return process.env.A11Y_CHROME;
  const root = path.join(os.homedir(), '.cache', 'ms-playwright');
  if (!fs.existsSync(root)) return undefined;
  for (const d of fs.readdirSync(root).filter((x) => x.startsWith('chromium-')).sort().reverse()) {
    const p = path.join(root, d, 'chrome-linux64', 'chrome');
    if (fs.existsSync(p)) return p;
  }
  return undefined;
}

async function login(page, user) {
  await page.goto(`${BASE}/login`);
  await page.fill('#login', user);
  await page.fill('#password', PASSWORD);
  await Promise.all([page.waitForURL((u) => !u.pathname.endsWith('/login'), { timeout: 15000 }), page.click('button[type=submit]')]);
}

async function scan(page, url, axeSource) {
  const res = await page.goto(BASE + url, { waitUntil: 'networkidle' });
  if (!res || res.status() >= 400) return { url, status: res ? res.status() : 0, violations: [] };
  await page.evaluate(() => document.documentElement.classList.remove('dark'));
  await page.evaluate(axeSource);
  const out = await page.evaluate(() => axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] } }));
  return { url, status: res.status(), violations: out.violations };
}

async function discover(page) {
  const found = [];
  for (const list of ['/sections', '/moderation', '/students', '/voting', '/comments', '/comments/1']) {
    const res = await page.goto(BASE + list, { waitUntil: 'domcontentloaded' });
    if (!res || res.status() >= 400) continue;
    const hrefs = await page.$$eval('a[href]', (as) => as.map((a) => new URL(a.href, location.href).pathname));
    for (const re of DISCOVER) {
      const hit = hrefs.find((h) => re.test(h));
      if (hit && !found.includes(hit)) found.push(hit);
    }
  }
  return found;
}

(async () => {
  const axeSource = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
  const browser = await chromium.launch({ executablePath: chromePath(), args: ['--no-sandbox'] });
  const levels = flag('--all') ? ['critical', 'serious', 'moderate', 'minor'] : ['critical', 'serious'];
  const report = [];

  const run = async (who, user) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 }, colorScheme: 'light' });
    const page = await ctx.newPage();
    let urls = ['/login'];
    if (user) {
      await login(page, user);
      urls = [...FIXED, ...(await discover(page))];
    }
    for (const url of urls) {
      if (user && url === '/login') continue;
      const r = await scan(page, url, axeSource);
      for (const v of r.violations.filter((x) => levels.includes(x.impact))) {
        report.push({ who, url, status: r.status, id: v.id, impact: v.impact, count: v.nodes.length, help: v.help, targets: v.nodes.slice(0, 3).map((n) => n.target.join(' ')) });
      }
    }
    await ctx.close();
  };

  await run('guest', null);
  for (const u of USERS) await run(u, u);
  await browser.close();

  if (flag('--json')) {
    console.log(JSON.stringify(report, null, 2));
  } else {
    for (const r of report) console.log(`${r.impact.padEnd(8)} ${r.who.padEnd(13)} ${r.url.padEnd(34)} ${r.id} x${r.count}  ${r.targets.join(' | ')}`);
    const by = {};
    for (const r of report) by[r.impact] = (by[r.impact] || 0) + r.count;
    console.log(`\nviolating nodes by impact: ${JSON.stringify(by)}; rule hits: ${report.length}`);
  }
  process.exit(report.length ? 1 : 0);
})().catch((e) => {
  console.error(e);
  process.exit(2);
});
