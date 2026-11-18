# OndeVai

**Live:** https://ondevai.onrender.com (demo logins below; the first visit after 15 minutes without visitors takes about a minute)

Neighbours who are already going to a Continente store bring along groceries for people who cannot easily go themselves.
Assignment 2 MVP – see `SPEC.md` (what) and `ARCHITECTURE.md` (how).

Stack: PHP 8.3 (no framework), PostgreSQL on Neon via PDO, server-rendered HTML, hosted on Render with Docker.

## Requirements

- PHP 8.3 with the `pdo_pgsql` extension (check with `php -m`)
- Composer 2
- A Neon PostgreSQL database (branches `main`, `dev`, `test`)

## Install

```bash
composer install
cp .env.example .env
```

Open `.env` and set:

- `DATABASE_URL`: connection string of the Neon **dev** branch (Neon dashboard → Connect)
- `TEST_DATABASE_URL`: connection string of the Neon **test** branch (must be a different branch)
- `APP_ENV=local`

The `.env` file is never committed.

## Database

```bash
php bin/db.php reset          # drop and recreate all tables, then load the demo data
php bin/db.php seed           # delete all data and load the demo data again
php bin/db.php reset --test   # the same on TEST_DATABASE_URL
```

`bin/db.php` refuses to run unless `APP_ENV` is `local` or `test`, so it can never wipe production.
The tables are described in `docs/data-model.md`; the SQL is in `database/schema.sql` and `database/seed.sql`.

Demo logins (password `ondevai` for all):

| User | Email | Role in the demo |
|---|---|---|
| Fernanda Costa | fernanda@example.com | Requester, Matosinhos, no card |
| Inês Almeida | ines@example.com | Helper, Matosinhos, card linked |
| Rui Teixeira | rui@example.com | Foz, card linked |
| Marta Sousa | marta@example.com | Boavista, no card |
| Tiago Ferreira | tiago@example.com | Antas, card linked |
| Sofia Martins | sofia@example.com | Gaia, no card |
| Pedro Oliveira | pedro@example.com | Foz, card linked |
| Ana Rodrigues | ana@example.com | Bonfim (Campo 24 de Agosto), no card |
| Carlos Mendes | carlos@example.com | Matosinhos, card linked |
| João Pereira | joao@example.com | Gaia, card linked |
| Joana Lima | joana@example.com | Foz, no card |
| Miguel Santos | miguel@example.com | Antas, card linked |

`php bin/geocode-stores.php` looks up the store coordinates with OpenStreetMap Nominatim (one-time helper; it only prints).

## Run locally

```bash
php -S localhost:8000 -t public
```

- http://localhost:8000 – landing page; register, or log in with a demo user (see above)
- http://localhost:8000/dashboard, /requests (My requests), /requests/new, /bring-along (lists to bring along), /deliveries (My deliveries), /groups (My groups), /groups/search (public groups), /rewards and /profile – after logging in
- http://localhost:8000/join/bc7Kq2xRb9Lm – invite link of the demo group "My building, Rua Brito Capelo"
- http://localhost:8000/health – JSON: `{"status":"ok","database":"ok"}` (HTTP 200),
  or `{"status":"error","database":"error"}` (HTTP 503) when the database is not reachable

## Test

```bash
vendor/bin/phpunit                           # Unit + Integration + Http
vendor/bin/phpunit --testsuite Unit          # only unit tests (no database needed)
vendor/bin/phpunit --testsuite Integration   # database tests on TEST_DATABASE_URL
vendor/bin/phpunit --testsuite Http          # the real app on test servers: log-in, CSRF, other users' data, error pages
vendor/bin/phpunit --group external          # by hand only: calls the real Nominatim service (needs internet)
```

The integration tests rebuild the test branch from `schema.sql` + `seed.sql` at the start of every run,
and run each test inside a transaction that is rolled back. The HTTP tests reload the demo data before
each test class and start `php -S` on ports 8010–8012 (keep those free). See `docs/TESTING.md` for the
totals, the coverage table and the known limitations.

### End-to-end tests (Playwright)

One-time set-up (needs Node.js):

```bash
npm install
npx playwright install chromium
```

Run (stop your own `php -S` server first; Playwright starts its own on port 8000):

```bash
npx playwright test             # all end-to-end tests, desktop and 360 px phone width
npx playwright show-report      # open the HTML report of the last run
```

Playwright resets the **test** branch (`php bin/db.php reset --test`), then starts
`php -S localhost:8000 -t public` with `DATABASE_URL` set to `TEST_DATABASE_URL`, `APP_ENV=test`
and `GEOCODER=fake` (no Nominatim calls). Run PHPUnit and Playwright one after the other,
not at the same time: both reset the test branch.

## Configuration

| Variable | Meaning |
|---|---|
| `DATABASE_URL` | PostgreSQL URL the app uses |
| `TEST_DATABASE_URL` | Neon test branch, only for tests |
| `PRODUCTION_DATABASE_URL` | Neon main branch, only in your local `.env`, for `php bin/db.php reset --production`; never on Render |
| `BASE_URL` | only for the smoke test: the site to test, e.g. the live Render URL |
| `APP_ENV` | `local` (shows PHP errors), `test`, or `production` (secure cookie, friendly errors only) |
| `GEOCODER` | `nominatim` (default) or `fake` (tests: no network calls) |

## Project layout

| Folder | Contents |
|---|---|
| `public/` | The only folder the web server exposes: `index.php` (front controller), `css/app.css`, `.htaccess` |
| `src/Core/` | `Env` (.env loader), `Database` (PDO), `Router`, `View`, `Session`, `Csrf`, `Auth`, `Request`, `Response`, `helpers.php` (`e()`, form error helpers) |
| `src/Controllers/` | Read input, check login + CSRF, call a service, render or redirect |
| `src/Services/` | Rules: `AccountService`, `UserValidator`, geocoders |
| `src/Repositories/` | All SQL: `UserRepository`, `StoreRepository` |
| `src/Views/` | `layout.php` and page templates |
| `src/routes.php` | Every route of the app (used by `public/index.php` and by the HTTP security tests) |
| `bin/` | Command-line scripts: `db.php`, `geocode-stores.php` |
| `database/` | `schema.sql` (tables) and `seed.sql` (demo data) |
| `tests/Unit/` | PHPUnit unit tests |
| `tests/Integration/` | PHPUnit tests against the Neon test branch |
| `tests/Http/` | PHPUnit tests through real HTTP requests to a test server (security, error pages) |
| `tests/External/` | Tests that call outside services (Nominatim); only with `--group external` |
| `tests/e2e/` | Playwright end-to-end tests (`playwright.config.ts` in the root) |

## Deploy

OndeVai runs on **Render** (free web service, Docker) with the **Neon main** branch as its database.
Live: **https://ondevai.onrender.com** (health check: https://ondevai.onrender.com/health).
The `dev` and `test` branches stay for development and tests.

### 1. Production database (Neon main), from your laptop

1. In Neon, open the project → branch **main** → **Connect**, and copy the **pooled** connection string (`…-pooler…`, with `sslmode=require`).
2. Put it in your local `.env` as `PRODUCTION_DATABASE_URL=…`. `.env` is never committed.
3. Load the tables and the demo data:

   ```bash
   php bin/db.php reset --production    # tables + demo data
   php bin/db.php seed --production     # only the demo data again (keeps the tables)
   ```

   The command shows the database name and host, then asks you to type `main`. Anything else stops it without changes.

   It refuses to run when:
   - `APP_ENV=production`, so it can never run on the server;
   - the production URL is the same database as `DATABASE_URL` or `TEST_DATABASE_URL`;
   - `--test` and `--production` are given together.

   Without `--production` the old protection stays: only with `APP_ENV=local` or `test`.

   On a network that blocks the PostgreSQL port 5432 (for example the university Wi-Fi), use a VPN or a hotspot.

### 2. Render web service

1. Push the repository to GitHub (`composer.lock` must be committed; the Docker build uses it).
2. In Render: **New → Web Service**, connect the GitHub repository, branch `main`.
3. Settings:
   - Language / runtime: **Docker** (Render finds the `Dockerfile` in the root)
   - Region: **Frankfurt (EU Central)**, close to Neon's eu-central-1
   - Instance type: **Free**
   - Health check path: `/health`
   - Auto-deploy: **On** (every push to `main` deploys)
4. Environment variables (only these two; never the test or production URLs from your `.env`):

   | Key | Value |
   |---|---|
   | `DATABASE_URL` | the same Neon **main** pooled connection string as `PRODUCTION_DATABASE_URL` |
   | `APP_ENV` | `production` |

5. Create the service. The build installs the PHP extensions, checks them (the build stops if one is missing) and starts Apache on Render's `$PORT`.
6. Check `https://ondevai.onrender.com/health`: `{"status":"ok","database":"ok"}`.

### What production does differently

- **Errors:** PHP errors are never shown. They are written to Render's **Logs** tab, and visitors see the friendly error page. When the database cannot be reached, visitors get the 503 page "OndeVai can't reach its database right now".
- **Cookies:** the session cookie is `Secure`, `HttpOnly` and `SameSite=Lax`.
- **HTTPS:** Render serves HTTPS and passes the request on to Apache over HTTP. Redirects are relative, so they stay on HTTPS. The full invite link reads `X-Forwarded-Proto` and uses `https://`.
- **Time zone:** Europe/Lisbon, in PHP's settings and in the app's own clock.
- **Addresses:** looked up with the real Nominatim service (User-Agent `OndeVai/1.0`).

### Smoke test against the live site

A read-only Playwright test: landing page, log in as Inês, Bring along, Rewards. It changes no data.

```bash
BASE_URL=https://ondevai.onrender.com npx playwright test --config playwright.smoke.config.ts
```

In PowerShell:

```powershell
$env:BASE_URL="https://ondevai.onrender.com"; npx playwright test --config playwright.smoke.config.ts
```

### Good to know

- **Cold start:** the free service sleeps after 15 minutes without visitors. The first page then takes about a minute; after that it is fast again. Open the site a minute before a demo.
- **Sessions:** sessions are stored inside the container, so after a cold start or a new deploy everyone has to log in again.
- **Fresh demo data:** before a demo, reset the database with `php bin/db.php reset --production` (from your laptop).
- **Build problems:** if the build fails, the Render **Logs** tab shows the failing step.
