# SFK Platform

Replacement for SFK's legacy system, built as a **modular monolith** on Laravel 13 · Filament 5 · PostgreSQL 17.

- **ERP core**: masters, orders (注番), production, purchasing, sales → delivery notes → invoices, receivables/payables. Implemented step by step from the reverse-engineered knowledge base in `../SYSTEM_BRAIN`.
- **Extension products** (SNS management, SEO analyzer, …): live in the same codebase and share users and the core kernel, but each has its own panel (URL or domain) and its own API, so it can be used outside the ERP.

> Status: the business apps of phases 1–3 are built; see [docs/roadmap.md](docs/roadmap.md).

## Stack

| Layer                   | Choice                                                                   |
| ----------------------- | ------------------------------------------------------------------------ |
| Runtime                 | PHP 8.4, Laravel 13                                                      |
| Admin UI                | Filament 5 (Livewire 4) — one panel per product                          |
| Database                | PostgreSQL 17 (SQLite works for a quick local look and the test suite)   |
| Queue / cache / session | Redis                                                                    |
| Permissions / history   | Core: ユーザー種別, app / record / field rights, 変更履歴 (`RecordsHistory`) |
| PDF                     | 帳票出力: FPDF + FPDI over uploaded PDF forms (docs/documents.md) |
| Quality                 | Pest 4, Larastan 3 (level 6), Pint, GitHub Actions (SQLite + PostgreSQL) |

## Quick start

### A. Docker (recommended — matches production)

```bash
cp .env.example .env              # set SUPER_ADMIN_EMAIL / SUPER_ADMIN_PASSWORD
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

Open http://localhost:8080 → sign in → the dashboard selection portal (`/portal`) offers the ERP (`/erp`)
and the platform settings (`/settings`: users, 従業員カテゴリ, 役職). Mail: http://localhost:8025.
After changing `SUPER_ADMIN_*` in `.env`, run `php artisan core:super-admin` to apply it.

Speed: the app container does not check the source files on each request (slow through the Windows/macOS file
sharing). Its watcher (`docker/php/dev-watch.sh`, see `docker compose logs app`) reloads PHP a few seconds after an
edit and keeps the route / Filament component caches and the class map current. Should an edit not show up,
`docker compose restart app`.

### B. Without Docker (Laravel Herd / local PHP)

The host PHP needs `pdo_pgsql` for PostgreSQL; otherwise use SQLite for a quick look:

```bash
cp .env.example .env
# set DB_CONNECTION=sqlite and delete the other DB_* lines; set CACHE_STORE/SESSION_DRIVER/QUEUE_CONNECTION=database
php artisan key:generate
php artisan migrate --seed
php artisan serve                 # http://localhost:8000/erp
```

## Everyday commands

| Command                                        | Purpose                                                  |
| ---------------------------------------------- | -------------------------------------------------------- |
| `php artisan module:list`                      | Modules, type, enabled state, dependencies               |
| `php artisan make:module Sales`                | New business module (plugs into the ERP panel)           |
| `php artisan make:module Sns --type=extension` | New extension product (own panel `/sns`, API `/api/sns`) |
| `composer test`                                | Pest test suite (app + all modules)                      |
| `composer analyse`                             | PHPStan / Larastan                                       |
| `composer lint`                                | Pint formatter                                           |
| `php artisan module:cache` / `module:clear`    | Cache the modules (also part of `php artisan optimize`)  |

## Production checklist

Environment (`.env` of the server):

| Variable | Value | Why |
| --- | --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` | debug pages show code and secrets to anyone |
| `APP_URL` | `https://…` | links, redirects and secure cookies use HTTPS; browsers get HSTS |
| `TRUSTED_PROXIES` | the load balancer / TLS proxy addresses (or `*` behind a private proxy) | HTTPS and client IPs (login lockout) are seen correctly |
| `TRUSTED_HOSTS` | extra host names besides `APP_URL`'s (comma separated; empty when the system has one address) | any other Host / X-Forwarded-Host is refused, so links in 通知 and e-mails always point at this system (security review 2026-12-17) |
| `LOG_SECURITY_STREAM` / `LOG_SECURITY_LEVEL` | where the セキュリティログ goes (default `php://stderr`, with the platform's logs) and its level (default `info`, independent of `LOG_LEVEL`) | sign-ins, wrong passwords, locks, rights / permission changes, deletions and exports stay traceable (Core `SecurityLog`, security audit 2026-12-17) |
| `VIEW_CHECK_CACHE_TIMESTAMPS` | `false` | views are compiled on deploy; no file check per rendered view |
| `LOG_LEVEL` | `warning` | |
| `UPLOADS_DISK` | `local` on a server of our own; the bucket's disk name on Laravel Cloud | where uploaded files are kept (`Modules\Core\Application\Files\Uploads`) |

On every deploy: `composer install --no-dev --classmap-authoritative`, `php artisan migrate --force`,
`php artisan optimize` (config, routes, events, views and modules cached), `php artisan filament:cache-components`,
then reload PHP-FPM. OPcache with `opcache.validate_timestamps=0` (as in `docker/php/php.ini`).

### AWS (EC2 + RDS + S3)

Step by step in [docs/deploy-aws.md](docs/deploy-aws.md): one EC2 server (Docker: Caddy HTTPS, the production image,
Redis), RDS PostgreSQL 17, S3 uploads, SES mail; deploys from GitHub Actions (`.github/workflows/deploy-aws.yml` at the
repository root) through ECR and SSM Run Command, without stored AWS keys. Server files: `docker/aws/`.

### Laravel Cloud (production host)

Region Tokyo. Resources: Serverless Postgres 17 (same region; `CREATE EXTENSION pg_trgm` must work — list search),
Laravel Valkey (`SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` = `redis`), a managed queue, the scheduler, and a
**private** Object Storage bucket (location hint Asia-Pacific) whose disk name goes into `UPLOADS_DISK`.

- Do not make the bucket the default disk: `FILESYSTEM_DISK` stays `local`, so Livewire keeps its temporary uploads on
  the app server. With more than one app replica, set `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK` to the bucket as well.
- The servers keep no files between deploys: never write uploads to `disk('local')` — use `Uploads::disk()`.
- qpdf is not on Laravel Cloud's image: an uploaded 帳票 background the PDF reader cannot open is refused with a message
  (save it again as a plain PDF). No other system program or extra container is needed.
- Build: `composer install --no-dev --classmap-authoritative` (no npm step: Filament ships its built assets). Deploy: `php artisan migrate --force`,
  `php artisan optimize`, `php artisan filament:cache-components`.

Security built in: browser protections on every response (Content-Security-Policy, no framing by other sites,
nosniff, no referrer to other sites, HSTS over HTTPS — `Modules\Core\Http\Middleware\SecurityHeaders`), login lockout
per account and address, CSRF on every form, private uploads opened only through temporary signed URLs (with a sandbox CSP when this system serves them; from the
private bucket on Laravel Cloud),
app / record / field access rights on every screen, list, related list and PDF. Check dependencies with
`composer audit` before each release.

## Repository layout

```
app/Modules/              Module system (discovery, base providers, panel base, generators) — framework glue
modules/
  Core/                   kernel    shared kernel: money & rounding, tax, 締日/月度, numbering, users
  Erp/                    kernel    ERP shell: /erp panel, navigation groups, dashboard
  <Business>/             business  ERP features (to be built: MasterData, Orders, Sales, …)
  <Extension>/            extension secondary products (Sns, SeoAnalyzer, …)
stubs/module/             templates used by make:module
docker/                   PHP-FPM image, nginx config
docs/                     architecture, module guide, ADRs, roadmap
```

Read next: [docs/architecture.md](docs/architecture.md) → [docs/modules.md](docs/modules.md) → [docs/roadmap.md](docs/roadmap.md).
