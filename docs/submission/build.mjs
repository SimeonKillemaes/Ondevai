// Builds the Assignment 2 submission: screenshots of the live app, the ER diagram, the HTML page
// and the PDF (A4, page numbers, printed backgrounds).
//
//   php docs/submission/schema-tables.php                                   (tables.json from the real schema)
//   BASE_URL=https://ondevai.onrender.com node docs/submission/build.mjs     (everything)
//   node docs/submission/build.mjs --skip-screenshots                       (only HTML + PDF again)
//
// Read-only on the live site, except one step: Pedro (a separate seed user) saves the checklist of his
// accepted request JNA2P7EF, so the payment form (simulated Continente) can be shown. Reset production
// afterwards: php bin/db.php reset --production
import { chromium } from '@playwright/test';
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..', '..');
const img = join(here, 'img');
mkdirSync(img, { recursive: true });
const skipScreenshots = process.argv.includes('--skip-screenshots');
const BASE_URL = (process.env.BASE_URL || '').replace(/\/$/, '');
if (!skipScreenshots && !BASE_URL) {
  throw new Error('Set BASE_URL, e.g. BASE_URL=https://ondevai.onrender.com node docs/submission/build.mjs');
}

const LIVE_URL = 'https://ondevai.onrender.com';
const REPO_URL = 'https://github.com/SimeonKillemaes/Ondevai';
const PASSWORD = 'ondevai'; // the shared password of the fictional seed users

// --- screens, in the order of the demo story ---------------------------------------------------
// user: seed user (null = logged out); phone: also a phone screenshot; prepare: actions before the shot
const SCREENS = [
  { id: 'landing', user: null, path: '/', phone: true, story: '—', caption: 'Landing page: what OndeVai is, with an example request and how it works.' },
  { id: 'register', user: null, path: '/register', story: 'US-01', caption: 'Register: name, email, password, address and usual Continente.' },
  { id: 'dashboard', user: 'fernanda', path: '/dashboard', phone: true, story: 'US-01', caption: 'Dashboard after logging in: the two main actions, points, rating and shortcuts.' },
  { id: 'new-request', user: 'fernanda', path: '/requests/new', phone: true, story: 'US-02/03, US-04, US-05', caption: 'New request: items with an optional brand and brand rule, stores as boxes ("Every store"), deadline, estimate and visibility.' },
  { id: 'my-requests', user: 'fernanda', path: '/requests', story: 'US-14', caption: 'My requests: status badge, progress bar, helper ("Accepted by Inês"), deadline and stores.' },
  { id: 'request-delivered', user: 'fernanda', path: '/requests/8', phone: true, story: 'US-14, US-16', caption: 'Request detail with timeline: delivered, amount confirmed by Continente (simulation) and the requester\'s confirmation.' },
  { id: 'feed', user: 'ines', path: '/bring-along?store=1&tab=groups', phone: true, story: 'US-07/08', caption: 'Bring along: the store you are going to, group and public tabs, distance from that store to the requester.' },
  { id: 'helper-detail', user: 'ines', path: '/bring-along/requests/1?store=1', story: 'US-08, US-09', caption: 'Request as a helper sees it before accepting: every item with its brand rule, no address.' },
  { id: 'checklist', user: 'ines', path: '/deliveries/3', phone: true, story: 'US-09, US-10', caption: 'Delivery page after accepting: checklist per item (bought / other brand taken / skipped) and the address.' },
  {
    id: 'till', user: 'pedro', path: '/deliveries/32', phone: true, story: 'US-12',
    caption: 'After shopping: report the payment; Continente confirms it (clearly labelled "Continente confirmation – simulation").',
    prepare: async (page) => {
      // the only change on the live site: Pedro saves his checklist (every item bought), no payment
      for (const item of await page.locator('fieldset.checklist-item').all()) await item.getByLabel('Bought').check();
      await page.getByRole('button', { name: 'Save checklist' }).click();
      await page.waitForLoadState();
    },
  },
  { id: 'helper-delivered', user: 'ines', path: '/deliveries/8', story: 'US-16', caption: 'Helper side after delivery: waiting for the requester, then "Payment received" closes the request.' },
  { id: 'rewards', user: 'ines', path: '/rewards', phone: true, story: 'US-17, US-20', caption: 'Rewards: balance in points and euros, history of credited deliveries and a discount used (simulation).' },
  { id: 'rating', user: 'rui', path: '/requests/9', story: 'US-25', caption: 'Closed request: what the helper bought per item, and the rating form (1–5 stars, optional comment).' },
  { id: 'closed-rated', user: 'fernanda', path: '/requests/4', story: 'US-25', caption: 'Closed request after both sides rated each other.' },
  { id: 'my-groups', user: 'fernanda', path: '/groups', story: 'US-18, US-23', caption: 'My groups: type, members and how many requests you can bring along per group.' },
  { id: 'group-page', user: 'fernanda', path: '/groups/1', phone: true, story: 'US-18, US-19, US-27', caption: 'Group page (admin): invite link with "Copy link", open requests, members, and "Leave group".' },
  { id: 'join', user: 'marta', path: '/join/bc7Kq2xRb9Lm', story: 'US-19', caption: 'Invite link: join a private group (opened only, not joined).' },
  { id: 'profile', user: 'ines', path: '/profile', story: 'US-01, US-11', caption: 'Profile: details, and the linked Cartão Continente with phone number.' },
];

// --- demo accounts (fictional seed data) ------------------------------------------------------
const ACCOUNTS = [
  ['Fernanda Costa', 'fernanda@example.com', 'Requester (Matosinhos, no card); admin of "My building, Rua Brito Capelo"; her FRN8D3LV is delivered and waits for her confirmation'],
  ['Inês Almeida', 'ines@example.com', 'Helper with a Cartão Continente; 200 points; has accepted Rui\'s RUI9P5XC'],
  ['Rui Teixeira', 'rui@example.com', 'Requester and helper (Foz, card); admin of "Leça da Palmeira Parents"'],
  ['Marta Sousa', 'marta@example.com', 'Requester in no group: shows that group-only requests stay hidden'],
  ['Tiago Ferreira', 'tiago@example.com', 'Antas, card; member of three groups'],
  ['Sofia Martins', 'sofia@example.com', 'Gaia, no card: her delivery for João closed without points'],
  ['Pedro Oliveira', 'pedro@example.com', 'Foz, card; admin of "Foz do Douro Neighbours"; has accepted Joana\'s request'],
  ['Ana Rodrigues', 'ana@example.com', 'Bonfim, no card; admin of the private group "Rua do Heroísmo 220"'],
  ['Carlos Mendes', 'carlos@example.com', 'Matosinhos, card; open requests for everyone and for his group'],
  ['João Pereira', 'joao@example.com', 'Gaia, card; member of "Gaia Families"'],
  ['Joana Lima', 'joana@example.com', 'Foz, no card; her request JNA2P7EF is accepted by Pedro'],
  ['Miguel Santos', 'miguel@example.com', 'Antas, card; admin of "Antas Football Friends"'],
];

const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

// --- 1. screenshots ---------------------------------------------------------------------------
async function logIn(context, user) {
  const page = await context.newPage();
  await page.goto(`${BASE_URL}/login`, { timeout: 120_000 });
  await page.getByLabel('Email').fill(`${user}@example.com`);
  await page.getByLabel('Password').fill(PASSWORD);
  await page.getByRole('main').getByRole('button', { name: 'Log in' }).click();
  await page.waitForURL(/\/dashboard$/);
  return page;
}

async function shoot(page, file, maxHeight) {
  const height = await page.evaluate(() => document.documentElement.scrollHeight);
  const width = page.viewportSize().width;
  await page.screenshot({ path: join(img, file), clip: { x: 0, y: 0, width, height: Math.min(height, maxHeight) }, fullPage: true });
}

async function takeScreenshots(browser) {
  await (await browser.newPage()).goto(`${BASE_URL}/health`, { timeout: 120_000 }); // wake the free service
  for (const [kind, viewport, maxHeight] of [['desktop', { width: 1280, height: 800 }, 1500], ['phone', { width: 390, height: 844 }, 1700]]) {
    const pages = {};
    for (const screen of SCREENS) {
      if (kind === 'phone' && !screen.phone) continue;
      const key = screen.user ?? 'guest';
      if (!pages[key]) {
        const context = await browser.newContext({ viewport, deviceScaleFactor: 2 });
        pages[key] = screen.user ? await logIn(context, screen.user) : await context.newPage();
      }
      const page = pages[key];
      await page.goto(BASE_URL + screen.path, { timeout: 120_000 });
      if (screen.prepare && kind === 'desktop') await screen.prepare(page);
      if (screen.prepare && kind === 'phone') await page.reload();
      await shoot(page, `${screen.id}-${kind}.png`, maxHeight);
      console.log(`  ${kind} ${screen.id}`);
    }
  }
}

// --- 2. ER diagram (Mermaid from docs/data-model.md) -------------------------------------------
async function renderErDiagram(browser) {
  const doc = readFileSync(join(root, 'docs', 'data-model.md'), 'utf8');
  const docSource = doc.replace(/\r\n/g, '\n').match(/```mermaid\n([\s\S]*?)```/)[1]; // the file has Windows line endings
  // relationships from data-model.md, columns (type, PK/FK) from the real schema (tables.json)
  const relationships = docSource.split('\n').filter((line) => /\|\||\}o|o\{|\|\{|\}\|/.test(line));
  const tables = JSON.parse(readFileSync(join(here, 'tables.json'), 'utf8'));
  const entities = tables.map((t) => `    ${t.name} {\n${t.columns.map((c) => {
    const type = String(c.default ?? '').startsWith('nextval') ? 'serial' : c.type.replace(/\(.*\)/, '').replace('timestamp with time zone', 'timestamptz').replace(/ /g, '_');
    const keys = [c.pk && 'PK', c.fk && 'FK'].filter(Boolean).join(',');
    return `        ${type} ${c.name}${keys ? ' ' + keys : ''}`;
  }).join('\n')}\n    }`);
  const mermaidSource = ['erDiagram', ...relationships, ...entities].join('\n');
  const page = await browser.newPage();
  await page.setContent('<div id="d"></div>');
  await page.addScriptTag({ url: 'https://cdn.jsdelivr.net/npm/mermaid@10.9.1/dist/mermaid.min.js' });
  const svg = await page.evaluate(async (source) => {
    window.mermaid.initialize({
      startOnLoad: false,
      theme: 'base',
      themeVariables: {
        fontFamily: 'DM Sans, Arial, sans-serif', fontSize: '13px',
        primaryColor: '#FFFFFF', primaryBorderColor: '#B23A3A', primaryTextColor: '#2B2B2B',
        lineColor: '#5C5C5C', tertiaryColor: '#F7F4EF', attributeBackgroundColorOdd: '#FFFFFF', attributeBackgroundColorEven: '#F9ECEA',
      },
      er: { useMaxWidth: false, entityPadding: 10, fontSize: 13 },
    });
    const { svg } = await window.mermaid.render('er', source);
    return svg;
  }, mermaidSource);
  writeFileSync(join(img, 'er-diagram.svg'), svg);
  console.log('  er-diagram.svg');
}

// --- 3. the HTML document ---------------------------------------------------------------------
function cleanSql(s) {
  return String(s)
    .replace(/::(text|numeric|integer|double precision|character varying|bpchar|regclass|timestamp with time zone)(\[\])?/g, '')
    .replace(/\(\((.*)\)\)/s, '($1)');
}

function keyCell(column) {
  const parts = [];
  if (column.pk) parts.push('<b>PK</b>');
  if (column.fk) parts.push(`FK → ${esc(column.fk.table)}(${esc(column.fk.column)})`);
  return parts.join('<br>');
}

function constraintCell(column) {
  const parts = [];
  if (column.notNull && !column.pk) parts.push('NOT NULL');
  if (column.unique) parts.push('UNIQUE');
  if (column.default && !String(column.default).startsWith('nextval')) parts.push(`DEFAULT ${esc(cleanSql(column.default))}`);
  for (const check of column.checks) parts.push(`CHECK ${esc(cleanSql(check))}`);
  if (column.fk?.extra) parts.push(esc(column.fk.extra));
  return parts.join('<br>');
}

function typeCell(column) {
  if (String(column.default ?? '').startsWith('nextval')) return 'serial';
  return esc(column.type.replace('timestamp with time zone', 'timestamptz').replace('character(13)', 'char(13)'));
}

function dataTables() {
  const tables = JSON.parse(readFileSync(join(here, 'tables.json'), 'utf8'));
  const descriptions = JSON.parse(readFileSync(join(here, 'descriptions.json'), 'utf8'));
  return tables.map((t) => `
    <section class="db-table">
      <h3>${esc(t.name)}</h3>
      <p class="db-table__about">${esc(descriptions[t.name]?._table)}</p>
      <table>
        <thead><tr><th>Column</th><th>Type</th><th>Key</th><th>Constraints</th><th>Description</th></tr></thead>
        <tbody>
          ${t.columns.map((c) => `<tr><td class="mono">${esc(c.name)}</td><td class="mono">${typeCell(c)}</td><td>${keyCell(c)}</td><td class="small">${constraintCell(c)}</td><td>${esc(descriptions[t.name]?.[c.name])}</td></tr>`).join('')}
        </tbody>
      </table>
      ${t.constraints.length ? `<p class="db-table__extra"><b>Table rules:</b> ${t.constraints.map((x) => `<span class="mono">${esc(cleanSql(x))}</span>`).join(' · ')}</p>` : ''}
    </section>`).join('');
}

function testingTotals() {
  const md = readFileSync(join(root, 'docs', 'TESTING.md'), 'utf8');
  const count = (suite) => (md.match(new RegExp('--testsuite ' + suite + '` \\| (\\d+)')) || [])[1] || '?';
  const flows = (md.match(/\| Manual checks \| this file, below \| (\d+) \| ([^|]+)\|/) || []);
  return { unit: count('Unit'), integration: count('Integration'), http: count('Http'), manual: flows[1] || '?', manualDetail: (flows[2] || '').trim() };
}

function figure(screen, n) {
  const desktop = `img/${screen.id}-desktop.png`;
  const phone = screen.phone ? `img/${screen.id}-phone.png` : null;
  return `
    <figure class="shot${phone ? ' shot--with-phone' : ''}">
      <div class="shot__images">
        <img class="shot__desktop" src="${desktop}" alt="">
        ${phone ? `<img class="shot__phone" src="${phone}" alt="">` : ''}
      </div>
      <figcaption><span class="shot__number">${n}</span> ${esc(screen.caption)} <span class="shot__story">${esc(screen.story)}</span></figcaption>
    </figure>`;
}

function buildHtml() {
  const t = testingTotals();
  const total = [t.unit, t.integration, t.http].every((x) => x !== '?') ? Number(t.unit) + Number(t.integration) + Number(t.http) : '?';
  const shots = SCREENS.map((s, i) => figure(s, i + 1)).join('');
  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>OndeVai – Assignment 2: MVP</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Libre+Baskerville:wght@400;700&display=swap">
<link rel="stylesheet" href="submission.css">
</head>
<body>

<section class="cover">
  <p class="eyebrow">Information Systems Architecture</p>
  <h1>OndeVai</h1>
  <p class="cover__subtitle">Assignment 2: MVP</p>
  <p class="cover__lead">Neighbours shopping for neighbours, at Continente.</p>
  <dl class="cover__meta">
    <dt>Student</dt><dd>Simeon Killemaes</dd>
    <dt>Date</dt><dd>23 November 2026</dd>
    <dt>Live app</dt><dd><a href="${LIVE_URL}">${LIVE_URL.replace('https://', '')}</a></dd>
    <dt>Repository</dt><dd><a href="${REPO_URL}">${REPO_URL.replace('https://', '')}</a></dd>
  </dl>
  <p class="cover__note">All names, addresses and accounts in this document and in the app are fictional demo data.</p>
</section>

<section class="page">
  <h2>About the app</h2>
  <p class="lead">OndeVai lets people post a Continente shopping list, and a neighbour who is going to the store anyway brings it along. The helper is paid back by the requester and earns points for every delivery that Continente confirms.</p>
  <h3>The core flow, working end to end</h3>
  <ol class="flow">
    <li><b>Post</b> a list: items with an optional brand and a rule (other brand is fine / only this brand), one or more stores, a deadline, shared with everyone and/or trusted groups.</li>
    <li><b>Bring along:</b> a helper picks the store they are going to, sees nearby requests and accepts a whole list.</li>
    <li><b>Shop:</b> the checklist per item (bought, other brand taken, skipped), then the payment is reported and confirmed by Continente.</li>
    <li><b>Deliver and repay:</b> both sides confirm; the request closes and the helper earns 100 points (with limits), then both rate each other.</li>
  </ol>
  <h3>Stack</h3>
  <p>PHP 8.3 without a framework, PostgreSQL on <b>Neon</b> via PDO, server-rendered HTML with one stylesheet and a little vanilla JavaScript, hosted on <b>Render</b> (Docker). Tested with PHPUnit and Playwright.</p>
  <p class="callout"><b>Simulation:</b> OndeVai has no access to Continente's systems. The till confirmation and the Cartão Continente points are simulated and always labelled <b>"Continente confirmation – simulation"</b> in the app.</p>

  <h2 class="spaced">Demo accounts</h2>
  <p>Every seed account uses the password <b class="mono">${PASSWORD}</b>. Live: <a href="${LIVE_URL}">${LIVE_URL}</a> (the free service may need about a minute to wake up).</p>
  <table class="accounts">
    <thead><tr><th>Name</th><th>Email</th><th>Role in the demo story</th></tr></thead>
    <tbody>${ACCOUNTS.map(([n, e, r]) => `<tr><td>${esc(n)}</td><td class="mono">${esc(e)}</td><td>${esc(r)}</td></tr>`).join('')}</tbody>
  </table>
</section>

<section class="page er-page">
  <h2>Data tables</h2>
  <p>The ER diagram of the PostgreSQL database (from <span class="mono">docs/data-model.md</span>). The tables below are read from the real <span class="mono">database/schema.sql</span>.</p>
  <figure class="er"><img src="img/er-diagram.svg" alt="ER diagram"></figure>
</section>

<section class="page tables">
  ${dataTables()}
</section>

<section class="page">
  <h2>Key design choices</h2>
  <ul class="choices">
    <li><b><span class="mono">user_groups</span>, not <span class="mono">groups</span>:</b> GROUPS is a reserved word in SQL; the name avoids quoting it everywhere.</li>
    <li><b>The admin is a role in <span class="mono">group_members</span></b>, not a column on the group: when the admin leaves, the role moves to the longest-standing member. A partial unique index allows at most one admin per group.</li>
    <li><b>Unique <span class="mono">assignments.request_id</span>:</b> one helper per request. Accepting is an atomic <span class="mono">UPDATE … WHERE status = 'open'</span>; the unique key is the second safety net when two helpers accept at the same moment (tested with two real processes).</li>
    <li><b><span class="mono">till_transactions</span> is the simulated Continente system:</b> it holds the purchases "Continente" confirmed. A composite foreign key to <span class="mono">request_stores</span> means a purchase can only be at a store the request allows.</li>
    <li><b>Unique <span class="mono">points_ledger.request_id</span>:</b> a delivery can never be credited twice. Discounts used are negative rows; the balance is the sum, so points are never edited in place.</li>
    <li><b>Rules in services, not in the database:</b> the 7-day deadline, the brand rule per item, visibility, the point limits (≥ €10, 5 per pair per month, 5 per helper per week, in Lisbon time) and the order of the confirmations live in small PHP rule classes with unit tests. The database guards the facts that must never break (keys, uniqueness, value lists, "cancelled needs a reason").</li>
  </ul>
</section>

<section class="page screens">
  <h2>Screenshots</h2>
  <p>The live app after the UX redesign, with the demo data, in the order of the demo story. Desktop, with the phone version beside the most important screens.</p>
  ${shots}
</section>

<section class="page">
  <h2>Testing</h2>
  <table class="totals">
    <thead><tr><th>Suite</th><th>Tests</th><th>What it covers</th></tr></thead>
    <tbody>
      <tr><td>PHPUnit Unit</td><td>${t.unit}</td><td>Every business rule without a database, including the failing cases</td></tr>
      <tr><td>PHPUnit Integration</td><td>${t.integration}</td><td>Services and database constraints on the Neon test branch, incl. real races (two processes) and leaving a group as all-or-nothing</td></tr>
      <tr><td>PHPUnit HTTP</td><td>${t.http}</td><td>The real app on a test server: log-in and CSRF checks on every route, other users' data, error pages, production settings</td></tr>
      <tr><td>Playwright</td><td>20 × 2 = 40 runs</td><td>Critical flows in a browser, each on desktop and at 360 px phone width, incl. a full regression and a read-only smoke test of the live site</td></tr>
      <tr><td>Manual checks</td><td>${t.manual}</td><td>${esc(t.manualDetail)}</td></tr>
    </tbody>
  </table>
  <p>In total <b>${total}</b> PHPUnit tests and <b>40</b> Playwright runs, all passing. Tests must be able to fail: rules were broken on purpose to see the matching tests fail.</p>
  <h3>How they are run</h3>
  <ul>
    <li><span class="mono">vendor/bin/phpunit</span>: Unit, Integration and HTTP (needs <span class="mono">TEST_DATABASE_URL</span>, a separate Neon branch).</li>
    <li><span class="mono">npx playwright test</span>: starts the app against the test branch and runs every test on desktop and phone.</li>
    <li>Live smoke test: <span class="mono">BASE_URL=${LIVE_URL} npx playwright test --config playwright.smoke.config.ts</span></li>
    <li>Manual checks with expected and actual results: <span class="mono">docs/TESTING.md</span>, which also maps every acceptance criterion to its tests.</li>
  </ul>
  <h3>Known limitations</h3>
  <ul>
    <li>Continente is simulated: no real card or till data, and points cannot really be redeemed.</li>
    <li>Render's free plan sleeps after 15 minutes without visitors: the first page then takes about a minute, and everyone has to log in again.</li>
    <li>Addresses are found with Nominatim (best effort); when an address is not found, the usual Continente is used as the location.</li>
    <li>Without JavaScript a new request has one item row, and "Every store" is hidden.</li>
    <li>Expiry is checked when pages are read (no background job).</li>
    <li>No password reset, email confirmation or limit on log-in attempts.</li>
  </ul>
</section>

<section class="page">
  <h2>How I worked with the LLM</h2>
  <ul class="method">
    <li><b>Before the first prompt</b> I wrote the rules the LLM had to follow: <span class="mono">SPEC.md</span> (the MVP user stories with acceptance criteria), <span class="mono">ARCHITECTURE.md</span> (layers and folder structure: SQL only in repositories, rules in services, no queries in views), <span class="mono">CLAUDE.md</span> (stack, code, UI and test rules) and <span class="mono">docs/PLAN.md</span> (the steps).</li>
    <li><b>One flow at a time:</b> for every step the LLM first gave a plan (files to create or change) and waited for my "go". Then code, tests (PHPUnit for every rule, Playwright for the critical flows), my manual checks in <span class="mono">docs/TESTING.md</span>, and a commit that I made myself after checking.</li>
    <li><b>Spec changes only with approval:</b> SPEC.md, ARCHITECTURE.md and the data model were never changed without my explicit approval.</li>
    <li><b>Prompt log:</b> every prompt and a one-line result are in <span class="mono">docs/PROMPT_LOG.md</span>.</li>
    <li><b>UX review:</b> a screenshot-based review with measured contrast and touch targets, 35 findings, a design system in two variants, and a roll-out to every screen. See <span class="mono">docs/UX_REVIEW.md</span> and <span class="mono">docs/ux/</span>.</li>
  </ul>
  <figure class="before-after">
    <div><img src="../ux/before/05-dashboard-1280.png" alt=""><p>Before: three equal panels with seven buttons.</p></div>
    <div><img src="img/dashboard-desktop.png" alt=""><p>After: two main actions, stats and quiet shortcuts.</p></div>
    <figcaption>The dashboard before and after the UX review (desktop).</figcaption>
  </figure>
</section>

</body>
</html>`;
}

// --- 4. PDF -----------------------------------------------------------------------------------
async function exportPdf(browser, htmlFile) {
  const page = await browser.newPage();
  await page.goto(pathToFileURL(htmlFile).href, { waitUntil: 'networkidle' });
  await page.evaluate(() => document.fonts.ready);
  await page.pdf({
    path: join(here, 'OndeVai_Assignment2.pdf'),
    format: 'A4',
    preferCSSPageSize: true, // so the ER page can be landscape
    printBackground: true,
    displayHeaderFooter: true,
    headerTemplate: '<span></span>',
    footerTemplate: '<div style="width:100%;font-family:Arial,sans-serif;font-size:8px;color:#5C5C5C;padding:0 14mm;display:flex;justify-content:space-between"><span>OndeVai – Assignment 2</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>',
    margin: { top: '14mm', bottom: '16mm', left: '14mm', right: '14mm' },
  });
}

const browser = await chromium.launch();
try {
  if (!skipScreenshots) {
    console.log('Screenshots from ' + BASE_URL);
    await takeScreenshots(browser);
  }
  if (!existsSync(join(img, 'er-diagram.svg')) || !skipScreenshots) await renderErDiagram(browser);

  const html = buildHtml();
  // privacy guard: no connection strings or private addresses may end up in the document
  for (const forbidden of [/postgres(ql)?:\/\//i, /neon\.tech/i, /@gmail\./i, /sslmode/i]) {
    if (forbidden.test(html)) throw new Error('Refusing to build: the document contains ' + forbidden);
  }
  const htmlFile = join(here, 'submission.html');
  writeFileSync(htmlFile, html);
  await exportPdf(browser, htmlFile);
  console.log('Written: docs/submission/submission.html and OndeVai_Assignment2.pdf');
} finally {
  await browser.close();
}
