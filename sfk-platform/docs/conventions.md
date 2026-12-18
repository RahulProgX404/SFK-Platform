# Conventions: the detailed rules by area

The rules every change follows, area by area (moved here from AGENTS.md on 2026-12-18, text unchanged). AGENTS.md
says when to read which section; the dates and "user" notes record who decided a rule and when.


## Money

Money = integer yen; use `Modules\Core\Domain\Money\Yen` and the partner's `RoundingMode` (blank ⇒ 切捨).

## Tax and billing cycle

Tax via `Modules\Core\Domain\Tax\TaxRate`; billing cycle via `Modules\Core\Domain\Billing\BillingCycle`.

## Document numbers

Document numbers via `Modules\Core\Application\Numbering\DocumentNumberGenerator` inside the save transaction.

## Aggregates

Derive aggregates (job cost, AR/AP, stock) from source rows. Do not keep incrementing totals.

## Foreign keys and indexes

Real foreign keys + unique constraints; no string join keys. Every foreign key column gets an index (`->index()`;
PostgreSQL does not add one) — `DatabaseIndexTest` fails otherwise.

## Records another screen shows (onlyVisible)

Records of an app shown on another screen (related lists, 履歴 sections, searches) are read through
`<Resource>::onlyVisible(<Model>::query())`, so app permissions and レコードのアクセス権 apply — never a bare
`Model::query()` for what the user sees. Choices of another app's records (security review 2026-11-14, as the legacy
lookups): relationship dropdowns, the lookups and the values they copy, 絞り込む choices and prefills (`?order=`) use
`<Resource>::visibleOr($query, <this app's visible records' foreign key subquery>)` — what the user may see, plus
what their records already refer to, so an edit keeps its value; a reference saved outside a Filament select (quick
entries) is checked with Core `Filament\Support\VisibleChoice`. Applies to 受注 / 売上 / 請求書 / 取引先; the equipment
masters (03. 機械マスタ, 19. 消耗品マスタ) stay open so 日報 can always be filed. Calculations (rounding, 締日, prices)
read the related record as it is. Signed-in users whose 在籍状況 can no longer sign in are signed out on their next
request (Core `EnsureAccountIsActive`); temporary passwords must be changed (no 「そのまま使う」).

## Speed: queries and caches

Speed first (user, 2026-11-11 — pages must never feel like loading; check it on every change): each query is a round
trip to the database (~80 ms from Japan to Neon), so count the queries of the pages you touch before and after. No new
query on every request: setup and access data (registry, spaces, アクセス権, 一覧, 帳票, field / record rules, user
cards, table columns) is read through `Core\Application\Cache\ReferenceCache` (model events bump it; call `bump()` after
pivot syncs and bulk deletes), figures that add up business data through `DataCache` (plain values only — the cache
unserializes no objects); both versions are in the table `cache_versions` (shared by local development and Render).
Panels and dialogs build nothing while closed (QuickEntry steps, 絞り込む); writes the page does not show go after the
response (`defer()`); no per-row queries. Pages swap in place (Filament SPA mode with hover prefetch): inline scripts
must survive running again, and elements appended to the body must check `isConnected`. A new cache gets a test with
`config(['core.reference_cache' => true])` that changes are seen (`ReferenceCacheTest`).

## Speed: page weight, components and CSS

Speed: nothing large goes into every page — panel CSS / JS live in the theme views served as one cached file
(`ThemeAssets`), the account pages' (login, portal, password, アカウントの切り替え) in `AccountAssets` (2026-12-18: no
`<style>` / static `<script>` inline there either), big data of a dialog is fetched when it opens (e.g. 絞り込む). The
bell's unread count comes from the cache (`UnreadNotificationCount`): a bulk write to `notifications` outside the bell
must call `UnreadNotificationCount::changed($userId)`. A screen drawn by a Livewire component
(dashboard, quick entries, wizards, 分析) keeps its styles in a view of their own in the theme (`ThemeAssets::SCREEN_STYLES`,
other modules `ThemeAssets::extend()`), scoped to its own classes — never a `<style>` inside the component, which every
Livewire update would send again (the dashboard's were ~40 KB, 2026-11-25). CSS: no `:has()` whose argument
changes while the page is used (`[aria-expanded]`, `:checked`, a class Alpine toggles) and no `:not(:has(…))` on common
wrappers — each such change makes the browser restyle the whole page (60–210 ms per click, measured 2026-11-20); use a
class the element already carries or `:focus-within`. Filament's own such rules are replaced when its stylesheet is
served (`Core\Filament\Support\FilamentStylesheet`, `InteractionStyleTest`). Record pages name the belongs-to relations
they show (also of their rows, `papers.supplier`) in `batchedRelations()` — one query per related table on every
request (`Core\Application\Records\RelationBatch`); list pages name the belongs-to relations of their rows that
point at the same table more than once in `batchedTableRelations()` (pass 2026-11-24). The signed-in user comes from
the reference cache (`Core\Auth\CachedUserProvider`): a write to `users` without model events must call
`ReferenceCache::bump()`. Modules are cached
(`php artisan module:cache`, part of `optimize`); a new conventional folder in a module needs it rebuilt.
Lists draw 100+ rows, so nothing per row may be a component of its own (2026-11-09): user names are
`UserPopup` buttons carrying their card (one script draws it, `core::filament.user-popup-script`; 従業員カテゴリ /
役職 of all users read in two queries per request), the row 「…」 is one button per row with the page's one menu
(`AppRecordActions` → `core::filament.tables.row-menu`, `row-menu-script`; the actions stay on the table) and its
icons are CSS (`.sfk-i-*`). Pages and Livewire updates are sent without the indentation of their HTML
(`Core\Http\HtmlIndentation`, about two thirds smaller). Dialog windows clip with `overflow: clip`, never `hidden`
(hidden cut long dialogs off without a scrollbar).

## Uploaded files

Uploaded files go on `Modules\Core\Application\Files\Uploads::disk()` (private; object storage on Laravel Cloud, whose
servers keep no files) — never `disk('local')`; a tool that needs a file path reads `Uploads::localFile()`. No new
system programs or extra containers (the host runs only the PHP app, Postgres, Valkey and the queue).

## Security

Security (review 2026-12-17, `docs/security-review-2026-12-17.md`): a link stored from input (通知, notices, redirects)
is a page — `Core\Domain\Web\PageLink::safe()` / `::local()` (Core `Notice::url()` applies it); every CSV cell goes
through `Core\Application\Export\CsvCell::safe()`; links are built from the system's own host only — Core `TrustHosts`
refuses other Host / X-Forwarded-Host values, so a second domain must be listed in `TRUSTED_HOSTS`; a password change
ends the account's other sessions (staff `AuthenticateStaffSession`, 取引先 `AuthenticatePartner::rememberPassword()`
after any sign-in or own change). Keep `composer audit` clean. Scripts (2026-12-18, R-2): the CSP runs only inline
scripts with the response's nonce (Core `Http\CspNonce`; every `<script>` written in a Blade template gets it at
compile time, a script tag built in PHP adds `CspNonce::attribute()`) — never an inline `onclick="…"` /
`javascript:` link (use a listener); Alpine / `wire:` expressions still run (`'unsafe-eval'` stays).
`ContentSecurityPolicyTest` checks the main pages. Security events (sign-ins, wrong passwords, locks,
password / rights / permission changes, deletions, exports) go through Core `Application\Audit\SecurityLog` (channel
`security`; ids and field names only — never a password, token, e-mail address or value): a new delete path outside
`RecordDeletion` or a new export records itself. A decided workflow step is final for its requester: an approved
16. 申請管理 request is changed only by the app's administrators (SEC-001). A 日報's 作業者 is the user themselves
unless they administer 08 or have 財務分析を表示 (Production `WorkerChoice`, checked on every save, user 2026-12-17).

## Rights, never names

No user names/emails in code; use the ユーザー種別 `user_type` (`super_admin` / `admin` / `employee`) for system rights and
user / 従業員カテゴリ dashboards (`Modules\Core\Access\DashboardAccess`) for panel access. There are no roles and no
organizations; never gate features on a category or 役職 name.

## App screens: base classes

Screens of an app (feature) extend `Modules\Core\Filament\AppResource` (app permissions, spaces, status) and its
pages extend `Modules\Core\Filament\AppPages\App{List,Create,Edit,View}Record(s)` (the shared app screen design) —
see `docs/permissions.md`. Their parts are traits by feature (`AppPages\Concerns\Lists\*`: インライン編集, 検索, 絞り込む,
表示件数, カレンダー, エクスポート, legacy buttons, 一括削除; `Concerns\Records\*`: コメント, 変更履歴, 帳票, ‹ ›) — add to
the one a change belongs to.

## Components (SFK UI)

Components (SFK UI, `core::filament.ui`, included by the theme and the login layout): our own styles for check boxes,
radio buttons, option lists, switches, tooltips, attachments, collapsible groups, multi-select chips, drop-down
options and read-only tables, whose design language follows KUC (Cybozu's MIT UI component library — see
`THIRD_PARTY_NOTICES.md`; no library code is copied). Style a new component there, by component; our own native
inputs take the look with `sfk-ui-check` / `sfk-ui-radio`. Toasts keep their own design. A new Composer / npm
dependency gets a license check (`composer licenses --no-dev`) and a line in THIRD_PARTY_NOTICES.md.

## Record and field access rights

Access rights beyond the app permissions (docs/permissions.md): レコード (`RecordAccess`, via
`AppResource::getEloquentQuery()` and `canView/canEdit/canDelete($record)`) and フィールド (`FieldAccess`, via
`RecordSections::gate()` and AppListRecords). Keep them working: overrides of `getEloquentQuery()` call the parent,
forms and record pages build their fields through `RecordSections::rows()` (or call `RecordSections::gate()`), list
column names are the form's attribute names, and records that have a 作成者 store it in `created_by`.

## アプリ管理 (app administrators)

アプリ管理 (`AppAbility::Manage`, user 2026-11-11): a row of an app's or space's アクセス権 can make its users that app's
administrators (it ticks every other ability). Anything inside an app that is "for administrators" — アプリの設定,
admin-only legacy buttons / workflow steps, 管理者のみ 帳票, bypassing レコード / フィールドのアクセス権 — asks
`AppAccess::manages($user, $appCode)` (pages: `$this->isAppAdministrator()`), never `user_type->isAdministrator()`.
Everything outside the app (ダッシュボード設定 incl. アプリの権限, 共通管理, ユーザー管理, pay rates) keeps
`user_type->isAdministrator()`.

## Look

Look (since 2026-11, `../design_ref/*.png`, `core::filament.design` over `core::filament.theme`): white surfaces with
hairline borders and small rounded corners (`--sfk-radius` 6px, cards `--sfk-radius-lg` 10px), the brand blue
(`BasePanelProvider::BRAND_BLUE`, #05467E) as primary — through the `--sfk-primary` / `--kt-blue` tokens, never a
hard-coded colour; dark text, soft grey table headers. No top bar except on the ERP home (/erp, ErpPanelProvider) —
elsewhere the sidebar (search, bell, user menu inside) collapses fully and a floating button opens it. An app's
screens (`HasAppChrome`) always open with the sidebar collapsed; other screens get back the state the user had before
the apps (Core `AppPages\AppSidebarState`, a body-start script before Alpine reads Filament's stored state). The sidebar
follows `../sidebar.png` (bug.md 2026-11-07): a grey column (`--sfk-sidebar`), the dashboard name with ≡ (closes it) at
the right, quiet section names (⌄ only on hover / when closed) with a hairline between sections, dark icon + label
rows, the open screen a white raised card with a blue bar on its left edge and dark text. While the server works (user 2026-12-16, the 10 states, `docs/ux-states.md`): the frame at once, only the data after the
answer — a page change draws the next screen's frame on the click (as last seen in the tab, data as bars; the drawn skeleton
the first time), a list / dashboard update keeps its frame with the data as bars, a server dialog opens its window at once,
a pressed button shows its busy label (保存中…); never a full-screen overlay. Closing a dialog never draws the page again
(`Core\Livewire\QuietModalClose`); mark texts that are data but not figures with `data-sfk-data` if Core's rule misses them. Style new parts only with the `--sfk-*` tokens at the
top of `core::filament.design` (ui-refine.md, 2026-11; sizes of `../index-ref.png`): type (`--sfk-fs-title` 18px,
`-heading` 16, `-body` 14, `-label` 14 for labels / table headers / buttons / tabs / navigation, `-small` 13, `-badge` 12,
`-figure` 18; nothing above 22px;
weights `--sfk-fw-*` 400/500/600/700, never heavier), colour roles (`--sfk-ink` / `-text` / `-muted` / `-subtle`,
`-line` / `-line-soft` / `-line-strong`, `-page` / `-surface` / `-head` / `-hover`, `-success` / `-warning` / `-danger`
with `-soft` grounds), spacing (`--sfk-space-1…10` on a 4px scale, `--sfk-gutter` 24px / 16px on phones) and one control
height (`--sfk-control` 36px for buttons, inputs, selects and toolbar tools); table header rows on `--sfk-table-head`,
the app lists' (index pages) on the dark `--sfk-list-head` with white labels. Font: Noto Sans JP, served by this system
(`public/fonts/noto-sans-jp`, OFL — no font host is allowed by the CSP), system Japanese fonts as fallback; amounts,
quantities, dates and codes use tabular numerals. Filament's `text-sm` is 14px (the theme redefines `--text-xs` …
`--text-3xl`, at most 20px). Table headers (except the dark ones, which are white) and field labels (key names on record / edit / new pages)
are black (`--kt-label`), never grey. No table column is bold (no `->weight()` on table columns; the theme forces normal weight in table cells —
only the header row is bold).

## App screens: header, list and record layout

App screens (Core `app-header`, nothing per app): the breadcrumb home › app name on a list, home › app name ›
レコードの追加 / レコードの編集 / レコードの詳細 on the record screens, with (i) for the description popup. List: エクスポート (帳票出力; same ボタン名 = sub-menu; only one ボタン名 = the button bears it and lists its サブボタン名 at once, e.g. 04 「出力する書類」) and 新規 at the
top right, summary cards (`summaryCards()` with `SummaryCard::make()` — never a toolbar render hook of your own; drawn only for users who see everyone's money, `User::seesOverallFinance()`), the
一覧 as tabs, then search, 絞り込む, the switch of the legacy buttons (+ ボタンの説明 popup), 並び替え and ⚙ (the
app's `optionActions()`, 一括削除, アプリの設定) — no 列 chooser, the columns come from the 一覧; rows end with 「…」 (編集する → edit page, 削除する); 表示件数 and the page
numbers under the table, which fills the screen; cell values stay on one line (full text on hover). Record page:
the page's head buttons (`MenuButtons::head()`, e.g. 04's 売上入力), 編集, 再利用, エクスポート, 「…」 (印刷 / 削除), ⚙, ‹ › at the top right; the page's other buttons and the legacy buttons
under the name. Create / edit: キャンセル (left) and 保存 (right) in the form's footer, which stays at the bottom of the
screen; other buttons (e.g. FAX 読込) under the name. An app may add records in a panel over the screen instead of a
create page (`AppResource::quickCreateComponent()`, e.g. 08. 日報入力's step-by-step, mobile-first QuickDailyReport): Core
then opens it from 新規 (event `AppResource::QUICK_CREATE_EVENT`), the dashboard's 新規作成, `?new=1` (再利用:
`&duplicate=<id>`, all through `AppResource::newRecordUrl()`) and marks the saved record in the list (`?created=<id>`).
New quick entries extend Core `Filament\QuickEntry\QuickEntry` (user 2026-11-09; 14. 事故報告管理, 16. 申請管理,
17. 安全衛生チェック, 18. アルコールチェック — their create pages are gone): the app lists `QuickStep`s of `QuickField`s
(choice / person / lookup taps move on, date / time chips, number, text, select, custom partials such as 損害 and the
チェックリスト as cards), the optional fields (追加情報), defaults, the record form's rules and `create()`; the engine
keeps 戻る / 次へ, the check (a tap on a row goes back to its step, 次へ there returns to the check), フィールドのアクセス権,
再利用, 変更履歴 and opens the saved record. Look: `core::filament.quick-entry-styles` (shared with QuickDailyReport).
The walk (steps, 戻る / 次へ, the check, 追加情報, the jump to the first error, 再利用, フィールドのアクセス権) is Core
`Filament\QuickEntry\StepPanel`, which QuickEntry and 08's QuickDailyReport both extend — never a copy of it.
An app that is one screen (`AppResource::isSingleScreen()`, e.g. 12. 製袋予定管理's 製袋予定表 board) shows only its first
view — no 一覧 tabs, 絞り込む or toolbar — with ⚙ (administrators: アプリの権限 only) in place of 新規.
Every table on a record / form / dialog has the dark header row
(`kt-subtable`, `sfk-related-table`, `sfk-data-table`).

## Entry forms and record pages

Entry forms (user 2026-12-10: simple, clear, easy to fill — the legacy order of the fields kept, never a
step-by-step entry like 18): the create / edit page of every app that adds its records on a page
(`HasAppChrome::isEntryForm()`, page class `sfk-form`; not the quick-entry apps 08 / 14 / 16 / 17 / 18) is a sheet
form (user 2026-12-10, after a KYC form they showed): a soft lavender ground, one white sheet in the middle as wide
as the 1,500 px canvas (a form's cards and tabs join into it) under a title band (app name · 新規 / 編集,
`HasAppChrome::entryFormHead()`), each section heading a lavender band inside it, the fields as on the record page (user 2026-12-10): 「label ：
input」 rows in two columns read row by row — labels left-aligned in their own column (`--sfk-form-label`), the colons
on one straight line, inputs left-aligned after them; tables and panels across; one column under 1,200 px, the label
over its input on phones — a CSS grid over the legacy rows (their wrappers `display: contents`), never CSS columns
(a drop-down's panel would be cut into two columns); 40px fields with a grey frame
(`--sfk-control` is 40px there), 必須 as a red tag after the label, キャンセル / 保存 lined up with the sheet (form
tokens `--sfk-form-*` at the top of the styles), and — on forms taller than the window
with 3+ sections — the sticky index of the sections (`core::filament.form-styles`, `core::filament.form-index`; built
in the browser from the headings, nothing per app). Group headings are the layout's string rows / `sfk-order-label`;
a legacy ▼ / ▲ in one is left out on forms (the groups do not fold). Forms show no tabs of related records.
Their record pages (user 2026-12-10, 「詳細」 after their receipt-like sample `../image.png`, readable in a second;
`HasAppChrome::isDetailPage()`, page class `sfk-detail`, `core::filament.detail-styles`): one white card with the
record's title on top (`core::filament.record-head`; left out where the page has its own head,
`AppViewRecord::showsRecordHead()`, e.g. 01's profile); each group heading with its rows is one block
(`Records\DetailGroups`, applied in `AppViewRecord::infolist()` — only the grouping changes, never the entries, their
order or rights; forms and the print view keep the legacy rows): its title (18px bold) across, its fields as 「label ： value」 rows
in two columns read row by row, each field at its place on the entry form (user 2026-12-10: no lines, a colon, two columns) — labels (14px) left-aligned in
their own column, the colons of all rows on one straight line at its end, values (16px semibold) left-aligned after them; tables and
wide panels across the block with a light header row (in place of the dark one there) — a table always on a row of
its own (empty ones too), its name over it at the left edge with room above it (user 2026-12-10; a related list's
title and table are one `sfk-related` element), a card's own title (各種原価) drawn like a block's; empty is a quiet —; legacy
SPACERs (`kt-spacer`) are left out. The 取引先ポータル's record pages (注文 / 納品書 / 請求書, `.pp-facts` in its
`portal.css`) show their facts the same way.

## 共通管理 (/settings)

共通管理 (/settings) looks like 白石封筒 (user 2026-12-10): its home (`SettingsDashboard`) is drawn like the /erp
dashboard (`sfk-dash-header`, widgets as `sfk-dash-cell` cards in the `sfk-dash` grid, styles in `settings::styles`);
every other screen uses Settings `Concerns\HasCommonChrome` (breadcrumb home › group › screen › record with the
actions on the right, full width, the app screens' list / record frame by `commonPageKind()`) — a new 共通管理 page
uses it too.

## Record tabs from other modules

A record page of another module's app can get tabs and cards from other modules (`Core\Filament\Records\RecordTabs`,
e.g. 受注 / 請求書 / 売掛明細 on 01. 取引先マスタ, `ViewPartner::TABS`), read through the providing app's `onlyVisible()`;
fields shown in such a head respect フィールドのアクセス権. Its summary cards (of the record and of its tabs) are only for
users who see everyone's money (`User::seesOverallFinance()`, as the app lists' summary cards).

## Field order

Field order (create, edit and record page — one layout per app, `<App>Layout` rows, built as
`RecordSections::cards($main, $make, $footer, $developer)` — 開発者用フィールド for super admins): the fields in the order
of the legacy app's form (user 2026-12-10: the legacy app templates (`../*-templates/<app>.zip`) → template.json `form.layout`, groups via
their `canvasData`), row by row, left to right — the legacy LABELs as group headings where it has them (string rows,
left out when nothing under them is shown); fields the legacy form did not have go where they belong among them;
each legacy row starts in the left column of the two-column form / record page; each row filling the
12-column grid of the 1,500 px canvas (125 px a column: 250 dates / amounts / codes, 375 users / selects, 500–750
names, 1,500 notes and tables) and every field wide enough for its content at 16px. Legacy labels, drop-downs
showing 「-----」 when blank, lookups listing their choices when opened. Table fields (サブテーブル) are built with
`Modules\Core\Filament\Records\RecordTable::form()` / `entry()`: legacy column widths, the first row always shown,
⊕ / ⊖ at the end of each row, empty rows not saved; drop-downs inside a table are native selects (a custom
drop-down is cut off by the table's scroll box). The table's frame is as wide as its columns (`--kt-subtable-width`),
not the whole row; a group heading with the table's own name hides its label (`->hiddenLabel()`, e.g. 損害).

## Record rules (RecordRules)

What a record must be — required fields, values that must differ or be unique, rules between fields — is one
`Modules\Core\Application\Records\RecordRules` class per app (`AppResource::recordRules()`, e.g.
`AccidentReportRules`, `LeaveRequestRules`, `SafetyCheckRules`, `AlcoholCheckRules`), checked by Core on every screen
that saves: the quick entry (`QuickEntry::recordRules()`), the edit page (`AppEditRecord::beforeValidate()`, shown with
the inputs' own errors) and インライン編集 (the edited fields only, so a legacy record is not blocked by what it lacks
elsewhere). Uniqueness is checked there, not by database constraints (legacy records hold a few duplicates); decide
rules from SYSTEM_BRAIN and the legacy data, and mark the inputs `->required()` to match.

## App names

App names: `AppResource::appName()` is the name the app is built with (the registry starts with it); what users see —
sidebar, titles, notices, delete warnings — is `AppResource::displayName()`, the registry name, which administrators
change in アプリの設定 → 設定 → アプリ名 (`AppLifecycle::rename()`, `business_apps.name_customized`; the code sync then
leaves it alone until 元の名前に戻す). Never show `appName()` to users.

## Read-only fields

On record forms every field is either typeable or visibly not: inputs that cannot be changed are `->disabled()`,
and calculated values / lookup copies are shown with an entry (`TextEntry`, state from the form) — the Core theme
draws both as a grey disabled input with the not-allowed cursor. Never show a non-editable value that looks like
an input, and never leave an editable field looking disabled.

## Filtering (絞り込む)

App lists are filtered only through the shared 絞り込む dialog (legacy design, `design_ref/filter1-3.png`): return the
app's fields from `filterFields()` on its `AppListRecords` page (`Modules\Core\Application\Filters\FilterField`:
text / textarea / number / date / dateTime / choice / user, `relationship()` or `query()` for special storage, and
`relatedText($relation, $column)` for the number of a related record, e.g. 注番 `('order', 'order_number')`). Do not
add Filament table `->filters()`. 適用 filters for the session, 保存 (administrators) stores a list view.

## 一覧 (list views)

一覧 (list views) follow the legacy view settings: an app's list page supplies `listColumns()` (all columns, order of
（すべて）), `defaultListViews()` (`Modules\Core\Application\Views\ListView::table()/calendar()`, from SYSTEM_BRAIN
views.md; stored once) and `filterFields()`; its table builds columns from `viewColumns()`; its 「…」 entries go in
`optionActions()` (表示件数 is added by Core). Register a `views` page (subclass of `AppListViewSettings`, before
`view`) for アプリの設定 → 一覧: 追加 / 編集 / 複製 / 削除 / drag order (top = default), 表形式 or カレンダー形式.
A legacy CUSTOM view (e.g. Gantt chart, graph) is a カスタマイズ形式 view: `ListView::custom($key, $name, $screen)` in
`defaultListViews()` and `customListViews()` (screen => Blade view, drawn with `$page`; read the view's records with
`$page->getFilteredTableQuery()`); it cannot be created in the 一覧 editor, only renamed / filtered / copied / deleted.

## Legacy buttons

Legacy Customine / JS buttons keep their legacy label and place: 「一覧画面メニューの右側」 → `menuActions()` of the list page
(buttons right of 一覧 / 絞り込む; a button on the checked rows wraps its action in `onCheckedRows()` and the table is
`->selectable()`), 「レコード詳細メニューの上側」 → `menuActions()` of the record page (buttons before 編集). A legacy
「メニュー位置に文字を表示する」 text goes in `menuHelp()` as button label => explanation (the collapsible 「ボタンの説明」
panel, shown to the users the legacy text was shown to). Core draws the buttons as the app's button bar (MenuButtons,
core::filament.app-menu: icon + label; a checked-row button may carry a live 「N件」 badge via
`MenuButtons::withCheckedCount()`); give each one an icon. On a list they sit behind the switch next to 絞り込む
(user's design, 2026-11); do not move them into 「…」 or bulk actions.
Buttons of the legacy JavaScript (`../js-customization/<app>/`) are legacy buttons too: keep their labels, including
the 【新】 / [新] / (新) trial ones, as separate buttons next to the Customine ones (after them, in the script's order).

## 検索 (search)

検索 of the app lists (Core): an app marks its default columns `->searchable()` on AppTextColumn (a related record's
column: `->searchable(query: SearchQuery::through('customer', 'name'))`, never a raw `whereLike`); words compare
folded (全角 / 半角, case, カタカナ / ひらがな, romaji → kana — `Domain\Search\SearchText`, `Application\Search\SearchQuery`)
and the icon right of the box searches one column of the 一覧 (searchable columns + 絞り込む fields). Every default
search column gets a trigram index in its module's migration (`SearchIndex::create($table, [...])`, PostgreSQL) —
`ListSearchTest` fails otherwise.

## App lists

App lists (Core, automatic): search box on the left, one horizontal scroll with its bar at the end of the table (and a synced copy fixed at the bottom of the screen while the end of the table is out of view),
表示件数 20–300 per user, and every column sorts on a header click (昇順 ⇄ 降順). Database columns become sortable by
themselves; give computed columns (state from relations or flags) `->sortable(query: …)`.

## Record features

Record features (legacy app settings / record screen), for every app:
- register a `settings` page (subclass of `AppSettings`): アプリの設定 → 設定 with アクセス権 and その他の設定
  (インライン編集, コメント, 「レコードの再利用」, 「変更履歴」, 一括削除 per app); the gear has a ▾ menu of the
  settings shortcuts; when the legacy template switches one off (template.json info: useInlineEditAndDelete,
  useComment, enableRecordReuse, useHistory, enableBulkDeletion), return it from `appSettingDefaults()` on the
  resource — the registry starts the app that way;
- list rows end with `Modules\Core\Filament\Tables\AppRecordActions::make(<Resource>)` (pencil / ×, 保存 / キャンセル)
  and use `AppTextColumn` for their columns; the list page returns `inlineFields()` (`Tables\InlineField`, rules like
  the form) and overrides `inlineEditState()` / `saveInlineRecord()` for related data. 一括削除 (「…」) is Core;
- the model implements `Modules\Core\Application\Comments\HasRecordComments` with `Models\Concerns\RecordsComments`
  and returns the app's comment recipients (legacy app notification, e.g. 作成者 / 更新者) from
  `commentRecipients()`; the record page shows コメント | 変更履歴 and sends 通知 (database notifications). That
  side panel is always collapsed when a record opens (a bar of icons, comment count on コメント; 閉じる collapses
  it again) — keep it so in every app (Core `record-sidebar`, nothing per app);
- the model implements `Modules\Core\Application\History\HasRecordHistory` with `Models\Concerns\RecordsHistory`
  (override for related data, e.g. users of a ユーザー選択); versions are written by the App create/edit pages;
- the create page lists `duplicateExcludedFields()` (auto-numbered codes, attachments, legacy ids) and adds related
  data in `mutateDuplicateData()` for レコードを再利用する; the view page may give `historyLabels()`;
- related-record sections of a record (e.g. 見積履歴 / 納品履歴 / 請求履歴) without records say why in one quiet line
  with one next step (user 2026-12-16, Core `<x-core::empty-state compact>`; replaces the earlier blank rule);
- user names in lists and records use `Modules\Core\Filament\Support\UserPopup` (`->html()`, list cells
  `->disabledClick()`; the user of a belongs-to relation: `->state(UserPopup::of('creator'))`) for the ユーザー情報
  popup; 印刷する (print view) needs nothing per app;
- 帳票出力 (PrintCreator replacement, `docs/documents.md`) needs nothing per app: アプリの設定 → 帳票出力 (templates from
  uploaded PDFs, designer, 出力設定) and the buttons / 上部スペース on the list and record pages come from Core. Its
  fields are read from the app's record page (infolist), so keep every printable field and table there; tables
  built with `RecordTable::entry()` give their column headers. Page overrides of `getHeaderActions()` keep the
  parent's actions (the 帳票 buttons are among them).

## Deleting

Deleting: parts of a record (its rows, sub-tables, 変更履歴, コメント) cascade in the database; references from other
records (a 取引先 used by orders, a 機械 by daily reports …) block (`restrictOnDelete()`), and every delete goes through
`Modules\Core\Application\Records\RecordDeletion` (`GuardedDelete::apply()` on a DeleteAction) so a blocked delete says
what uses the record. App lists have one red 「…」 item (Core `bulkDelete`, two confirmations): 一括削除 of the
filtered list when no row is checked (その他の設定 + administrators), 選択したレコードを削除 of the checked rows (削除 permission).
The record page's 削除する asks twice too (Core `delete` → `confirmDelete`). Every first confirmation (and the list
row ×) warns which other apps' records are deleted, unlinked or keep the delete from happening
(`RecordDeletion::impact()` via `Support\DeleteImpact`, read from the foreign keys). A model that deletes other
records' rows itself in a `deleting` hook (e.g. 売上 → 納品書 / 請求書 rows) implements
`Modules\Core\Application\Records\DeletesWith` so the warning counts them. A reference that a delete unlinks but the
user should look at first (user 2026-12-11: the 売上 of a 受注) is registered by the referring module with
`RecordDeletion::reviewUnlinking($model, $table, $column)`: the warning lists those records as links (new tab, through
`onlyVisible()`, at most `LINK_LIMIT`), the dialog offers 削除する / 削除しない, and 一括削除 also 「…を除いて削除する」.
No per-app 削除 buttons.

## 通知 (notifications)

通知 (bell + e-mail, `docs/notifications.md`): every notification goes through Core `Notifier::send(Notice, $recipients, $actor)`
with a kind the module registers in `NotificationKinds` (it then appears in プロフィール → 通知設定); `Notice::about($record)`
so only users who may open the record get it. Never `Notification::sendToDatabase()` directly (toasts: `->send()`).
Conditions found by looking (dates, thresholds) are daily `NotificationCheck`s with `once()` keys.

## Real time

Real time (`docs/realtime.md`): production has **no WebSocket server** (no paid Laravel Cloud add-on,
`BROADCAST_CONNECTION=null`) — pages poll session-less cache pulses, so every real-time feature must work by polling
alone (cache reads only, no database). Optional Laravel Reverb push: Core `Realtime::send()` (private channels only,
after the commit, never failing the request), subscribers via `Realtime::channel()`; pushes carry signals / ids only.
Live pages (売上分析, 日報分析, user 2026-11-21): figures from other apps' records redraw themselves when those records
change — the page lists its tables (`liveTables()`, registered with Core `Realtime\DataPulse::watch()`) and draws
`core::filament.live-data` inside its Livewire component; Core stamps watched tables on every Eloquent save / delete
and the pulse carries the stamps. A new table such a page reads goes into its `liveTables()`. The dashboard is live
too (user 2026-11-24, every card, every user type): each `DashboardCard` lists its tables in `liveTables()` and draws
the marker in its own root (a new card goes into `DashboardCard::CARDS`); the page redraws on `DataPulse::REFERENCE`;
writes without model events that a card shows stamp themselves (`DataPulse::touchedBy()` for a user's own
`@me:` channel, e.g. `AppUsageLog`). A figure of a live component that is drawn with another value rolls to it
digit by digit, 100 ms apart (user 2026-12-18, Core `Resources/assets/motion.js`, nothing per page): a figure
rolls when it is a text of its own (`¥1,234`, `12<small>件</small>` — not `売上 ¥1,234`); `data-sfk-no-roll` opts one out.
An open record / edit page tells its user when someone else saves or deletes the record (user 2026-12-18, Core
`RecordPulse` + `Concerns\Records\RecordWatch`, pulse `x.r`): app records (HasRecordHistory) are stamped on every
Eloquent save / delete — a write without model events must call `RecordPulse::touched($record)`.

## 社内メッセージ (messaging)

社内メッセージ (Messaging module, `docs/messaging.md`): every read / write / download asks `MessagingAccess` (404 for
ids that are not the user's); real time = cache pulses (`Signals`), optionally pushed through Realtime; models that change no
dashboard figure implement Core `Cache\OutsideDataCache`; a module adds to every page's script only through
`ThemeAssets::extend()` (small scripts; screen styles as above) and to the page pulse through `PulseChannels` (cache reads only).
Messages from other people a user answers (user 2026-12-10: the 取引先's chats for administrators; later others) are a
Core `MessageSource` (`MessageSources::register()`: who, where, a cache-only count, its pulse channel) — the メッセージ
icon of /erp then opens a menu of 社内メッセージ and every source, its badge counting them all; never a second icon.

## Filament actions inside Blade

A Filament action put straight into a Blade view (`{{ $this->fooAction }}`, `{{ ($page->fooAction)([...]) }}`) is drawn
even when it is hidden — disabled, but visible. Wrap it: `@if (($a = ($this->fooAction)([...]))->isVisible()) {{ $a }} @endif`.

## Login

Login (`docs/login.md`, 2026-12-03): 管理者 / 従業員 sign in by selecting their account and typing its password —
the form sends the ログインID (`Core\Domain\Auth\LoginId`, the e-mail address's local part), never an e-mail address;
only スーパー管理者 use the e-mail login (`/login/admin`, `user_type` checked in the lookup). The selector's list
(`Core\Application\Auth\LoginDirectory`) shows only ログインID, 氏名, フリガナ and 社員番号 / 作業員コード — never an
e-mail address or anything else; the browser's account history (localStorage) only orders it and holds no password
or token. アカウントの切り替え checks the other account's password on the server and signs it in on a new session —
never impersonation; an account this device keeps signed in (ログインしたままにする) switches with one tap, proved by
its own remember token + password digest from the encrypted `DeviceAccounts` cookie (cleared at ログアウト), never by
an id the page sends. ユーザー管理 keeps ログインIDs unique among 管理者 / 従業員.
3 wrong passwords in a row lock an account (Core `LoginLock`, user 2026-12-09) — the employee login and the
password check of アカウントの切り替え count; the /partner login allows 5 (user 2026-12-15, `PortalAuthController::MAX_FAILURES`:
each wrong try says how many are left, the lock says to contact the company, unknown / stopped addresses answer the
same); a 管理者 / 従業員 lock runs out after 15 minutes (user 2026-12-17, `LoginLock::USER_LOCK_MINUTES`, security review
S-09) and an administrator may lift it sooner on the user's page; a 取引先 account stays locked until an administrator
unlocks it (its 取引先ポータル tab); スーパー管理者 are never locked.

## 行先掲示板

行先掲示板 (HumanResources `ActivityBoardPage`, /erp/schedule, user 2026-12-03): the whiteboard of who is out of
the company — 外出予定 (氏名, 理由, 外出時刻, 戻り予定 + 戻り日付 — both required, 状況 `OutingStatus`, 帰社), always entered for today
(no 日付 / 直帰 in the form; a trip shows every day until 戻り日付) — and below it 休暇・勤怠予定 of 今日 / 明日 / 今後の予定
(16. 申請管理 through `onlyVisible`). Every user sees it and adds their own outings; until 帰社 the person, whoever
entered it and administrators change it; once 帰社済 only administrators — the 帰社 button stays on the row, greyed out until the 外出 time (the page redraws then) and after 帰社済; 帰社 is never before 外出 (`ActivityBoard::canChange()` / `marksReturn()`, checked again
on every write). While someone is out (外出中 / 戻り予定超過) every other user has 通知 on their row — pressed once per row and user
(`activity_return_watches`, unique), then greyed out 通知設定済; 帰社 sends them a 通知 (`ActivityBoard::NOTIFICATION`) once. Whiteboard design (user 2026-12-04): the user's own status with 外出を登録 / 帰社, then 在席状況 — a card
per person (`ActivityBoard::whiteboard()`, `Presence`; colour only for those away, 在社 cards stay white), filtered in
the browser (外出中 / 在社 / すべて + name; 外出中 first and chosen at first, user 2026-12-18), then 休暇・勤怠予定. No list of
outings: each card carries its outing's buttons (通知, 帰社, 帰社を取り消す, 編集, 削除). 休暇 of 16. 申請管理 shows on the cards to
everyone as a coarse label only (休暇 / 午前休 / 午後休 / 遅刻 / 早退 — user decision), never category or reason. Own icon
(`hr::activity-board.icon`, `ActivityBoardPage::icon()`); reached from the sidebar item after 会社カレンダー and the
labelled button first in the top bar of /erp (before アプリ), both with the number out now (`ActivityBoard::outNow()`, DataCache). Live through DataPulse; row buttons use the board's own permission list
(no query per row).

## プロフィール

プロフィール: employees see only 一般設定 (their own 氏名 / 住所・連絡先); 通知設定, 従業員マスタ情報, パスワード設定 and
利用可能なダッシュボード are for administrators (user's decision, 2026-11).

## /portal

/portal (user 2026-12-08): only the greeting (with a button per dashboard) and ONE お知らせ section — a list of
`Core\Models\PortalNotice` (重要 / 固定 / 掲載開始・終了, read through `PortalNotices::visible()`, ReferenceCache),
edited by administrators in 共通管理 → 会社設定 → お知らせ (`PortalNoticeResource`). No other cards there. Seen, not read
(user 2026-12-15): a pointing hand (`core::partials.tap-hand`) taps the first dashboard's button; 重要 お知らせ are
always highlighted (red ground, bar, beacon), NEW ones green — by animation only, no hand in お知らせ. 公開先 (user
2026-12-10, `PortalNoticeAudience`): 社内 = /portal only, 取引先 = the 取引先ポータル's お知らせ only, 全員 = both; at
掲載開始 `PortalNoticePublisher` tells its 公開先 once (staff 通知 `core.portal-notice`; 取引先 via `alsoTell()`).

## 取引先ポータル (partner portal)

取引先ポータル (PartnerPortal module, `docs/partner-portal.md`, user 2026-12-08): customers / suppliers sign in at
`/partner` with `partner_accounts` (guard `partner`) — never `users`, never a Filament panel. Every portal read is
narrowed to the signed-in 取引先 (`PortalData`; another 取引先's id = 404), shows only published 納品書 / 請求書
(送付 未送済 / 済, PP-02) and money only to accounts with 請求・支払情報を表示 (PP-07). One chat per 取引先, answered by
any administrator from /erp → 取引先ポータル and by the 取引先's 自社担当者 (`partner_staff`, user 2026-12-15): the 取引先
writes to one 担当者 or to all of them (宛先), a 担当者 sees only the chats of their own 取引先 (`PartnerStaff`,
`PartnerMessaging::staffMayAnswer()` on every open / reply / file) through 取引先メッセージ (PP-05). Portal 通知 go through `PartnerNotifier` with once-keys; staff
通知 through Core `Notifier`. Real time = `PortalPulse` (session-less, signed, cache only). Accounts are added by administrators on the 取引先's page
(tab 取引先ポータル, Core `RecordActions` + `RecordTabs`) with a first password the person must replace at the first
sign-in, or by the 取引先 itself at 新規登録 (PP-14, user 2026-12-11/12: 取引先コード + the 請求書番号 of any of its 請求書 since 2026-01 + its 今回御買上額（税抜）; 3 wrong in a row lock the 取引先's 新規登録 until an administrator unlocks it on the 取引先's page —
the first account only; since 2026-12-12 /partner/start opens that 請求書 form at once, no お支払い / 初回ログインコード (removed, also on the staff side; later people get an account from an administrator); then a 6-digit
確認番号 to the e-mail address and the password; never saying which entry was
wrong; administrators told) — no invitations or e-mailed resets. A browser is signed in to one side at a time (user 2026-12-10): /login
and /partner/login are closed while the other side is signed in (Core `SignInSides`, `SignedOutElsewhere`); the
portal's return address is its own session key, never `url.intended`. お知らせ are 未読 per account until opened
(`NoticeFeed`, `partner_notice_reads`): a sign-in with one opens /partner/notices. The header menu
shows no counts (user 2026-12-16); new messages show only on the メッセージ icon (`PartnerMessaging::unreadByPartner`) —
never in the bell, its count or the 通知 list (`PartnerNotification::scopeShown()`; the row stays for the e-mail). ホーム is kept simple for every age (PP-13, user 2026-12-11): the company's
name, the latest 10 お知らせ as links (2/3, 未読 ones highlighted) and big buttons メッセージ / 納品書 / 請求書 (1/3) with the
number of new messages / documents (a document is 未読 while its 通知 is, user 2026-12-15) — no other figures; 取引明細 is gone, 注文状況 hidden
(`PortalFeatures::ordersShown()`), and no person's name of the 取引先 is shown anywhere. Understood by looking (user
2026-12-15): the buttons' pictures act out their pages, お知らせ have a swaying megaphone and come first on tablets and
phones; no pointing hand anywhere in the portal, and a card's frame glows only while there is something to see —
お知らせ while one is 未読, メッセージ while a message is new (user 2026-12-16, `data-news`, live through the pulse); chats on both sides show 「ここから未読」 and 既読 as a messenger. Its pages use their own
static stylesheet / script (`Resources/assets`), not the Filament theme.

## Dashboard home (/erp)

The home of a dashboard (/erp, Core `PortalPage`; bug.md 2026-11-05, `../design_ref/Dashboard.png`) is the dashboard:
ダッシュボード with 全体 | 個人 (page filter `scope`), the period (date button → page filters `from` / `to`) and
新規作成 (one button, no menu — user 2026-12-04: `PortalPage::createTarget()`, the first app of `config('<panel>.dashboard.create')`
the user has 追加 on — 受注入力's create page, else 日報入力's panel; none = disabled),
then the cards: the panel's Filament widgets
(business modules, e.g. Analytics `Filament/Widgets`), each saying its width in a 12-column grid. The money (rows 1–2,
分析 → 売上分析) needs 財務分析を表示 (`users.show_financial_analysis`, ticked by administrators in ユーザー管理;
`User::seesFinancialAnalysis()`, super admins always) and 財務分析の範囲 (`users.financial_scope`, bug.md 2026-11-06):
全体 sees everyone's money and may switch to 個人, 個人のみ only the sales they are the first 担当者 of
(`User::seesOverallFinance()`; money cards read `DashboardCard::salesData()`, 売上分析 its own row only; 分析 → 日報分析 and its tab only for 全体 — user
2026-11-09). Users without
財務分析を表示 get 個人の概要 as the first row (their 勤務時間, 出勤日数 — the days they filled a 日報 for —, 収入, 休暇日数,
有給休暇), then 勤務時間・収入の推移 (`WorkTrendCard`, two 12-month charts: hours and yen never share an axis); the same card is on the user's
page (ユーザー管理, 02. 従業員マスタ) for the person and administrators — other modules add cards there through Core
`UserDetailWidgets`. 作業者ランキング, 上位の売上先, 担当者別売上 and 売れ筋 TOP3 are only for 全体
(`DashboardCard::seesEveryonesMoney()`, bug.md 2026-11-07). 個人 has one layout for 個人のみ and for 全体 switched to 個人
(bug.md 2026-11-09; `DashboardCard::personalLayout()`, cards say `shownInLayout()` / `sortInLayout()`, PortalPage asks
through Core `FollowsDashboardFilters`): 売上合計 · 売上概要 (span 4 + 8, no 入出金); 売上の推移 · 最近表示した項目 (8 + 4;
`SalesTrendCard`: their own sales per month of a chosen year against the year before, personal-growth.png; 12-month
charts are drawn by `Dashboard\TrendChart` + `widgets.partials.trend-chart`). 休暇・勤怠予定 and 最近のアクティビティ are
no dashboard cards any more (user 2026-12-04, every layout): who is off is on 行先掲示板; アクティビティ is a page of its
own (`Analytics\Filament\Pages\ActivityPage`, /erp/activity, the user's 50 latest via `ActivityFeed`, live), opened
from the user menu right after プロフィール (`AnalyticsPlugin`). 全体 (bug.md 2026-11-11): 売上合計 · 売上概要 · 入出金 (4 + 5 + 3; every card
under its title shows its period, `DashboardCard::periodCaption()`; comparisons say their baseline — 前期間比 with that amount
and days, 前年同期比 — and are left out without one; amounts in whole yen, rankings in `sfk-dash-ranking` rows with a bar
against the first; 売上目標 counts each month's plan for the days of it the period covers, `Period::monthShares()`, in
one query). Refinement 2026-11-14: a card's period caption starts with a tag — `sfk-dash-tag is-selected` 選択期間 for the
date button's days (the button says 選択期間 and the preset, e.g. 今年度), a grey tag for a card's own period (暦年・月別,
今日・明日); the year-before comparison is 前年度同期 when the period is the business year so far. Every comparison chip is
`widgets.partials.change` (green ▲ / red ▼ / grey ±, 1 decimal) with its baseline amount and days beside it. Sales data
has a coverage (`Domain\SalesCoverage`, `SalesDashboard::coverage()`: first to last 売上日, or to today while sales are
entered — stale after 14 days without one): days outside it are no data, never ¥0 — no percentage when a compared period
reaches past it (the card says 「売上データは…まで」), chart months without data are not drawn or bridged
(「データなし」), the month the data ends in is dotted with a ring, and 売上の推移's 前年同期比 compares the same days of
both years that have data. List cards (rankings, 最近表示した項目) are not stretched to
their row (`sfk-dash-cell is-fit`; except 上位の売上先 and 売れ筋 TOP3, which take the height of their row with 売上の推移,
user 2026-11-18) but always keep the height of their full list — with fewer rows or none too (user
2026-11-17): the content lies in `.sfk-dash-stack` over an invisible copy of the full list
(`analytics::widgets.partials.ghost`, rows from the widget's `ROWS` constant); 「…はありません」 sits in the middle. On tablets (768–1279 px) cards pair up two per row (`sfk-dash-t-half` / `-t-full` say
when a card's desktop width does not decide it). Tooltips (user 2026-11-14): ONE tooltip on every screen — the light card of
`core::filament.ui` (all tippy boxes: Filament's `->tooltip()`, `x-tooltip="{{ $tip->x() }}"` built with Core
`Filament\Support\Tip`, and browser `title`s, which `window.sfkTipTitle` turns into the same tooltip on first hover);
no other tooltip style. Keep them short ("only important things"): a figure gets one line, a comparison chip the two
periods with their values and the difference, a ranking row the full name and 構成比 — never what the card already
shows. Dashboard texts live in `Analytics\Filament\Dashboard\DashboardTips` (from the cards' values, never a query on
open). The 12-month chart tooltip has the same look (`sfk-tip-panel`) and, with `TrendChart::build(…, $compare)`,
差額 and 前年同月比 of whole months;
売上の推移 (everyone's) · 上位の売上先 · 売れ筋 TOP3 (50 / 30 / 20 %, `sfk-dash-span-6` / `-30p` / `-20p` — the grid has
60 tracks at ≥ 1280 px, the space between cards is their padding); 担当者別売上 · 作業者ランキング · 最近表示した項目 (a third
each). Row 3 is for everyone (without money cards and 作業者ランキング — no 財務分析を表示 — 勤務時間・収入の推移 (2/3) and
最近表示した項目 (1/3) share one row, user 2026-12-04, on tablets one row each; 最近表示した項目 alone when the user may
not see their own rates; next to 作業者ランキング alone 8 of 12, `DashboardCard::teamCardSpan()`; クイックアクション first without 財務分析を表示; 作業者ランキング frames the user's own
row; クイックアクション is called 最近表示した項目 while it lists recent apps). The
top bar has アプリ in place of the search box (the search is in the sidebar): one panel over the whole screen with a
search box, スペース, よく使うアプリ (the five the user opens most, `AppUsageLog` written by every app screen; before
they opened any, those everyone opens most — always only apps they may open) and the apps. Administrators' drag
changes the default order (the registry); everyone else's drag only their own (`users.app_order`, 既定の並びに戻す);
without one they see the default. No アプリショートカット any more.

## スペース

スペース (ダッシュボード設定, docs/permissions.md): created and edited in a computer-first wizard window (`SpaceWizard`: step bar スペース名 → メンバー →
アプリ → check; ⚙ of a space in the アプリ panel opens it with `?space=<id>`), アクセス権 in its own dialog. Members are
employees by name and the employees of the space's 従業員カテゴリ, now and later (`SpaceMembership` — call `syncUser()`
after changing a user's categories or type outside `UserAccountService`).

## Motion

Motion (user 2026-12-18): Core `Resources/assets/motion.js` / `motion.css` (served with the states, StateAssets, on every
panel, the login pages and the 取引先ポータル) is the one place of every timing (`MOTION`) and of the shared motions —
button press (95 %, spring back), rolling numbers on live pages, drag to reorder (every `x-sortable`: lift 105 %, gap
200 ms, settle), the drawn ✓ of a success toast and the side panel (in from the right, out to the right before the
server drops it: `sfkMotion.openPanel` / `closePanel`, 売上分析 → 売上先別 明細, user 2026-12-18). Never a press `:active { transform }`, a Sortable animation
value or a timing of its own elsewhere; animate transforms / opacity only; reduced motion = a quick fade.
Not built on purpose: pull to refresh (pages refresh themselves) and card expand (no card opens into a view).

## The 10 states of every screen

The 10 states of every screen (user 2026-12-16, `docs/ux-states.md`) are Core, one shared part each — use them, never a
copy: empty = `<x-core::empty-state>` (why + one action — dashboard cards and 行先掲示板 tables: the title alone, user
2026-12-18; app lists get it from `ListEmptyState`); errors = Core
`Failures` / `FailureKind` (Japanese error pages in `Resources/error-views`, Livewire failures as `sfkError` JSON with
the 参照番号 of `X-Sfk-Ref`, never a stack trace); no results = `SearchCorrection` (lists, 取引先ポータル, アプリ panel);
success = `Filament\Support\Done` (done · safe · next); loading, offline (saves held until the user resends them),
slow network, session warning / drafts (localStorage per user, cleared at ログアウト) and validation focus = Core
`states.js` / `states.css` (`StateAssets::headTags()`, on every panel, the login and the portal).

## The old product's name

Never write the word for the old product anywhere; call it 旧システム in the UI and "legacy system" in English.

## SYSTEM_BRAIN ids

Cite the SYSTEM_BRAIN rule id in tests/docblocks when implementing a rule.
