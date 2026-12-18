# SFK Platform: rules for every change (people and AI sessions)

Loaded by `CLAUDE.md` (here and in the repository root). Keep it under 150 lines. The detailed rules for each area
(lists, forms, record pages, dashboard, portal …) are in `docs/conventions.md`: read the section for the area you touch.

## Project
- Replaces the company's legacy ERP (旧システム) for a Japanese envelope / bag maker: orders, sales, purchasing,
  production, 日報, HR, a staff dashboard, internal messages, and a portal for customers / suppliers (取引先ポータル).
- Users: Japanese office staff and administrators on desktop, factory workers on phones, 取引先 (some aged 60+).
- The spec is `../SYSTEM_BRAIN` (apps, fields, rules BR-xx, defects D-/C-xx). Screenshots: `../design_ref`; legacy app
  templates: `../*-templates/<app>.zip`; legacy buttons: `../gusuku`, `../js-customization`.
- Stack (checked 2026-12-18): PHP 8.4, Laravel 13.48, Filament 5.12, Livewire 4.4, PostgreSQL 17 (Neon), Redis,
  Pest 4, Larastan 3 (level 6), Pint (laravel preset). No npm build: CSS / JS are Blade views and files in
  `modules/*/Resources/assets`. Deploys: Render (`render.yaml`, uses the same Neon database as local development);
  AWS being prepared (`../.github/workflows/deploy-aws.yml`, `docs/deploy-aws.md`).

## Commands (from `sfk-platform/`; PHP runs only in Docker)
`D` below = `MSYS_NO_PATHCONV=1 docker compose run --rm --no-deps -T -e DB_URL= app` (a one-off container on the
LOCAL database; `-e DB_URL=` is what keeps it off Neon). The container sees only `sfk-platform/`, not the repo root.
- Run: `docker compose up -d --build` → http://localhost:8080/erp. Edits show ~3 s later (`docker/php/dev-watch.sh`).
  Sign in yourself or ask the user; never `php artisan serve`, never plant cookies in the user's browser.
- Tests: `D php vendor/bin/pest --parallel --processes=4`; PostgreSQL: add `-c phpunit.pgsql.xml` (keep 4 processes:
  more run out of shared memory). A full run takes ~8 min: run it in the background. One file:
  `D php vendor/bin/pest path/to/Test.php`.
- Format: `D vendor/bin/pint` (check only: `--test`). Static analysis: `D php vendor/bin/phpstan analyse --memory-limit=1G`.
- Migrate the local database: `D php artisan migrate`.
- Everything before a push, in one command: `sh check.sh` (Pint, PHPStan, views, Pest on SQLite and PostgreSQL with
  the browser tests, production image). CI (`../.github/workflows/ci.yml`) runs the same; `docs/testing.md`.

## Map
- `modules/<Name>/` = one feature area (`php artisan module:list`; new ones only via `php artisan make:module <Name>`):
  `Domain/` (plain PHP rules, no framework) ← `Application/` (services, imports, caches) ← `Filament/` and `Http/`
  (screens); `Models/`, `Database/Migrations/`, `Resources/views|assets`, `Tests/Feature/`, `module.json`
  (`depends_on`: use another module only if it is listed there).
- `modules/Core` holds everything shared: the app screen frame (`Filament/AppPages`), caches, states, motion, security,
  notifications, deletion, documents. A thing two apps need goes in Core, not copied.
- `app/Modules`: module loader only. `tests/Feature`: cross-module tests and the rule tests (`CodebaseRulesTest`).
- `docs/`: one doc per feature (`docs/architecture.md`, `performance.md`, `ux-states.md`, `permissions.md` …).

## Patterns (one approved way each; copy the file named)
- An app's screens: `modules/Orders/Filament/Resources/Orders/` — `OrderResource` extends Core `AppResource`, pages
  extend `AppListRecords` / `AppCreateRecord` / `AppEditRecord` / `AppViewRecord`, `ListOrders` (columns, 一覧,
  絞り込む fields, legacy buttons), `OrderLayout` (fields in the legacy form's order).
- Fetching data: records the user sees through `<Resource>::onlyVisible(...)` (access rights), never a bare
  `Model::query()`. Setup data through `ReferenceCache` (copy `modules/Core/Application/Portal/PortalNotices.php`),
  business totals through `DataCache`. Belongs-to relations of a record page in `batchedRelations()`. No query per row.
- Forms: field rows in `<App>Layout` via `RecordSections`; record rules (required, unique, between fields) in one
  `RecordRules` class (`modules/HumanResources/Application/LeaveRequests/LeaveRequestRules.php`); step-by-step entry
  extends `QuickEntry` (`.../LeaveRequests/QuickEntry/QuickLeaveRequest.php`).
- Errors and states: Core `Failures` / `FailureKind` (Japanese error page with 参照番号, no stack trace); empty =
  `<x-core::empty-state>` (why + one action; dashboard cards: title only); success = `Filament\Support\Done`;
  deletes = `RecordDeletion`; notifications = `Notifier::send()`. Details: `docs/ux-states.md`.
- Style: only the `--sfk-*` tokens of `core::filament.design`; components in `core::filament.ui`; a Livewire screen's
  CSS in its own theme view (`ThemeAssets::SCREEN_STYLES`), never a `<style>` or inline script inside a component.
  Timings and shared motions only in `modules/Core/Resources/assets/motion.js`.
- Naming: code, comments and docs in English; every UI text in Japanese, legacy labels exactly as the legacy system
  had them. Classes `<Thing>Resource`, `<Thing>Layout`, `<Thing>Rules`, `Quick<Thing>`; migrations
  `YYYY_MM_DD_00000N_<what>.php` in the module. Cite the SYSTEM_BRAIN id (BR-xx, APP_xx) in docblocks and tests.
- Tests: Pest feature tests in the module's `Tests/Feature`; page speed is tested by counting queries
  (`modules/Orders/Tests/Feature/OrderRecordQueriesTest.php`). A test keeps one container across its requests, so
  call `app()->forgetScopedInstances()` before the request you count (a real request starts empty). A critical flow
  also gets a browser test in `tests/Browser` (`docs/testing.md`); a new test must be seen failing once.

## House rules that change how code is written
- Speed first: every query is ~80 ms (Neon from Japan). Count the queries of a page before and after a change; no new
  query on every request; build nothing while a panel or dialog is closed. `docs/performance.md`.
- No descriptions on screens (no helper texts, subheadings, card or modal descriptions) unless the user asks; empty
  states are the one exception (why + one action).
- Never write the old product's name; say 旧システム in the UI, "legacy system" in English (`CodebaseRulesTest`).
- Money is integer yen (`Core\Domain\Money\Yen`), tax `TaxRate`, document numbers `DocumentNumberGenerator`; totals
  are derived from source rows, never kept as running counters.
- Database: real foreign keys, each with an index (`DatabaseIndexTest`); search columns get a trigram index
  (`ListSearchTest`); uniqueness of legacy fields is checked in `RecordRules`, not by constraints.
- Rights: never gate on a user's name, e-mail, category or 役職 name — use `user_type`, app permissions,
  `AppAccess::manages()` for app administrators.
- Security: scripts carry the CSP nonce (no `onclick=`, no `javascript:`); stored links through `PageLink`; CSV cells
  through `CsvCell`; uploads only on `Uploads::disk()`; security events through `SecurityLog`.
- A feature someone else's record page or list shows must still work by polling alone (production has no WebSocket
  server; `docs/realtime.md`).

## How to work
1. Read the `docs/conventions.md` section and the `docs/` page of the area, and the SYSTEM_BRAIN app doc, first.
2. Search for existing code before writing new code (`Grep` for the Japanese label or the class); extend the Core
   part a change belongs to instead of adding a per-app copy.
3. Anything bigger than a small fix: write a short plan (files, data changes, tests) before editing.
4. One purpose per change. Do not reformat, rename or "tidy" code the task does not need.
5. Check the real source (`vendor/filament`, `vendor/livewire`, `vendor/laravel`) or the official docs for any API you
   are not sure of; do not guess method names.
6. Windows host: write files with LF line endings (Pint fails on CRLF; in Python write bytes, not text mode).

## Done means
- It runs: the page or command was used in the dev stack, on desktop width and on a phone width (390 px) for screens.
- Tests cover the new behaviour (and the bug, for a fix); the query count of touched pages is no worse.
- `sh check.sh` passes (Pint, PHPStan, Pest on SQLite AND PostgreSQL, the image build).
- The empty, loading and error states of a touched screen work (`docs/ux-states.md`).
- The feature doc in `docs/` (and `docs/conventions.md` if a rule changed) is updated.
- The report to the user says plainly what was NOT tested or checked, and why.

## Never
- Touch production or shared data: local development and Render share ONE Neon database (`DB_URL` in `.env`). No
  migrate / migrate:fresh / db:wipe / db:seed / legacy:import against it without the user's yes; a hook
  (`../.claude/hooks/guard-shared-db.py`) blocks them unless `-e DB_URL=` is set.
- Commit secrets (`.env`, keys, `data_json/`), or put real names / e-mail addresses in code or tests.
- Weaken, skip or delete a test to make it pass; change the test only when the rule it checks really changed.
- Hide an error (empty `catch`, `@`, `?? null` over a real failure) instead of fixing it.
- Edit code unrelated to the task; commit or push unless the user asks; deploy (`vercel`, Render, AWS) unless asked.

## Ask first
- New Composer / npm packages or outside services (also needs a license check and `THIRD_PARTY_NOTICES.md`).
- Database changes: new migrations, changed columns, data fixes, anything run on Neon.
- Sign-in, passwords, sessions, access rights, the 取引先ポータル login, or anything about payments or money rules.
- Deleting data, screens, apps or features (also legacy buttons and fields), or a rule in this file.

## Priority
The user's direct instruction in the conversation wins over this file and over `docs/conventions.md` — except the
Never list, which holds unless the user explicitly lifts one item for one task. When the user corrects the same thing
twice, propose a new rule here (or, better, a test or hook that enforces it).
