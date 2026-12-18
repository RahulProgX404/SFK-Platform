# Testing and the checks before a push

## The one command

From `sfk-platform/`: `sh check.sh`. In order, it runs:

1. Pint (code style)
2. PHPStan (types)
3. a compile of every Blade view
4. all tests on SQLite, then on PostgreSQL. This includes the browser tests and the rule tests
   (`CodebaseRulesTest`).
5. a build of the production image (`docker/render/Dockerfile`)

It stops at the first failure. The script runs in the dev container on the local database, never on Neon. The parts
are the composer scripts `check:static`, `check:sqlite` and `check:pgsql`, and `composer check` runs all three.

CI (`../.github/workflows/ci.yml`) runs the same scripts on every push and pull request, as parallel jobs, plus the
image build. The job named `checks` passes only when all of them passed. Render deploys a commit of main only after
its checks passed (`render.yaml` → `autoDeployTrigger: checksPass`).

### Protecting main (a repository owner does this once, on GitHub)

1. Open Settings → Branches → Add branch protection rule (or Settings → Rules → Rulesets → New branch ruleset), with
   the branch name pattern `main`.
2. Turn on "Require a pull request before merging".
3. Turn on "Require status checks to pass before merging", then "Require branches to be up to date before merging".
4. Search for the check `checks` and add it. It can be found only after CI has run once on GitHub.
5. Optional: turn on "Do not allow bypassing the above settings", so that administrators are blocked too.

## What is tested where (flows ranked by the damage a bug would do)

| Rank | Flow | Browser (real user) | Integration / unit |
|---|---|---|---|
| 1 | Money: yen rounding, tax, 月度 and closing days, 売掛 / 買掛 | — | `Core/Tests/Unit/YenAndTaxTest`, `MoneyAndDateEdgesTest`, `BillingCycleTest`, `Sales/…/ReceivableLedgerTest`, `SalesFlowTest`, `PurchasingFlowTest` |
| 2 | 取引先ポータル: a 取引先 sees only its own documents | `tests/Browser/PartnerPortalTest` (phone) | `PartnerPortal/…/PartnerPortalTest` (PP-01/02/07) |
| 3 | Sign-in and locks | `tests/Browser/SignInTest` | `Core/…/LoginTest`, `SecurityHardeningTest` |
| 4 | Deleting records (asks twice, refuses records in use) | `tests/Browser/RecordDeletionTest` | `tests/Feature/RecordDeletionTest` |
| 5 | 受注 entry, 注番 numbering | `tests/Browser/OrderEntryTest` | `Orders/Tests/Feature/…`, `Core/…/DocumentNumberGeneratorTest` |
| 6 | 日報 on a phone | `tests/Browser/DailyReportTest` (phone) | `Production/…/ProductionScreensTest` |
| 7 | Access rights per app | — | `AppAccessTest`, `Sales/…/VisibleChoicesTest`, `Messaging/…/MessagingSecurityTest` |

## Rules for tests

- Test what a user or a caller sees: the page, the response or the saved record, not private methods.
- Fake only services outside the app (mail, storage, HTTP).
- Use made-up data and test accounts only (`@example.test`). Never use real names, e-mail addresses, production data
  or real money.
- When a test finds a bug, fix the code, not the test. If it is unclear what the right behaviour is, ask.
- A new test must fail once. Break the code it guards, watch the test fail, then restore the code.
- No timing-dependent tests: freeze the time with `travelTo()`. App time is Asia/Tokyo.

## Browser tests (`tests/Browser`)

The browser tests use `pestphp/pest-plugin-browser` with Playwright's Chromium. The app runs inside the test process,
on the test database.

- Playwright is pinned to the plugin's own version (`package.json`, `docker/php/Dockerfile`). Newer versions quit
  when their stdin closes.
- After a full-page sign-in POST, Playwright's `click` does not return. Submit through
  `$page->script("…button.click()")`, then wait with `assertSee` (see `SignInTest`).
- Filament selects load their script on demand: use `chooseOption()` from `tests/Pest.php`.
- Use `->on()->mobile()` for phone flows.
- They run in one process, after the parallel run of the other tests (`--testsuite=Browser`). In parallel mode the
  plugin (v4.3.1) leaves its Playwright server running, holding the output open, so the command never ends. Under
  parallel load, the select of `OrderEntryTest` also timed out in 2 of 3 runs.
