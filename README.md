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

Open `.env` and set `DATABASE_URL` to the connection string of the Neon **dev** branch
(Neon dashboard → Connect). Keep `APP_ENV=local`. The `.env` file is never committed.

## Run locally

```bash
php -S localhost:8000 -t public
```

- http://localhost:8000 – home page; shows "Database connection: OK" when Neon is reachable
- http://localhost:8000/health – JSON: `{"status":"ok","database":"ok"}` (HTTP 200),
  or `{"status":"error","database":"error"}` (HTTP 503) when the database is not reachable

## Test

```bash
vendor/bin/phpunit                    # all tests
vendor/bin/phpunit --testsuite Unit   # only unit tests
```

## Project layout

| Folder | Contents |
|---|---|
| `public/` | The only folder the web server exposes: `index.php` (front controller), `css/app.css`, `.htaccess` |
| `src/Core/` | `Env` (.env loader), `Database` (PDO), `Router`, `View`, `helpers.php` (`e()`) |
| `src/Views/` | `layout.php` and page templates |
| `tests/Unit/` | PHPUnit unit tests |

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
