# OndeVai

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

`php bin/geocode-stores.php` looks up the store coordinates with OpenStreetMap Nominatim (one-time helper; it only prints).

## Run locally

```bash
php -S localhost:8000 -t public
```

- http://localhost:8000 – home page; shows "Database connection: OK" when Neon is reachable
- http://localhost:8000/health – JSON: `{"status":"ok","database":"ok"}` (HTTP 200),
  or `{"status":"error","database":"error"}` (HTTP 503) when the database is not reachable

## Test

```bash
vendor/bin/phpunit                           # all tests
vendor/bin/phpunit --testsuite Unit          # only unit tests (no database needed)
vendor/bin/phpunit --testsuite Integration   # database tests on TEST_DATABASE_URL
```

The integration tests rebuild the test branch from `schema.sql` + `seed.sql` at the start of every run,
and run each test inside a transaction that is rolled back.

## Project layout

| Folder | Contents |
|---|---|
| `public/` | The only folder the web server exposes: `index.php` (front controller), `css/app.css`, `.htaccess` |
| `src/Core/` | `Env` (.env loader), `Database` (PDO), `Router`, `View`, `helpers.php` (`e()`) |
| `src/Views/` | `layout.php` and page templates |
| `bin/` | Command-line scripts: `db.php`, `geocode-stores.php` |
| `database/` | `schema.sql` (tables) and `seed.sql` (demo data) |
| `tests/Unit/` | PHPUnit unit tests |
| `tests/Integration/` | PHPUnit tests against the Neon test branch |

## Deploy to Render

1. Push the repository to GitHub (`composer.lock` must be committed; the Docker build uses it).
2. In Render: **New → Web Service**, connect the GitHub repository.
3. Settings:
   - Language / runtime: **Docker** (Render finds the `Dockerfile` in the root)
   - Region: **Frankfurt**
   - Instance type: **Free**
   - Health check path: `/health`
4. Environment variables:
   - `DATABASE_URL` = connection string of the Neon **main** branch
   - `APP_ENV` = `production`
5. Create the service. Render builds the image and starts Apache on the port it gives in `$PORT`.
6. Open `https://<your-service>.onrender.com/health` and check for `{"status":"ok","database":"ok"}`.

If the build fails, the Render **Logs** tab shows the failing step.
The free service sleeps after 15 minutes without traffic; the first request then takes about a minute.
