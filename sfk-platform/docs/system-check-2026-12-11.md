# System check and legacy comparison (2026-12-11)

User request 2026-12-11: (1) in the 取引先ポータル, show 白石封筒's 売掛 as the customer's 買掛 and 白石封筒's 買掛 as the
supplier's 売掛; (2) test every company activity (受注, 製造, 売上, 納品書, 請求書, 入金・支払, 日報, 申請 and the rest)
by creating, changing and deleting, and check the buttons; (3) report what the legacy system did differently, what changed and what
is missing.

## 1. Change: the 取引先's side of the money (PP-12)

| Who | Before (白石封筒's words) | Now (the 取引先's words) |
|---|---|---|
| 得意先 home | 売掛残高（最新の締め） | **買掛残高（最新の締め）** — later the same day ホーム lost its figures and 取引明細 was removed (PP-13) |
| 得意先 menu / page | 請求書・入金状況 | **請求書・お支払い状況** → **請求書** (later the same day; payment columns hidden for now) |
| 得意先 invoice states | 未入金 / 一部入金 / 期限超過 / 入金済 | **未払い / 一部支払済 / 期限超過 / 支払済** |
| 得意先 invoice columns, detail | 入金済, 入金状況, 「ご入金」 (入金日 / 入金額) | **お支払済額, お支払い状況, 「お支払い履歴」 (支払日 / 支払額)** |
| 得意先 取引明細 | 前月残高 / ご入金額 / 当月残高 | **前月買掛残高 / お支払額 / 当月買掛残高** |
| 得意先 通知 kind | 入金確認 | **お支払いの確認** |
| 仕入先 home | 前回のお支払い / 未払残高（当社から） | **前回のご入金 / 売掛残高（最新の締め）** |
| 仕入先 menu / page | お支払い状況 (お支払い履歴, 支払日, 支払額) | **入金状況 (入金履歴, 入金日, 入金額)** |
| 仕入先 月別 table | 月別の残高: 当月仕入額 / お支払額 / 当月残高 | **月別の売掛残高: 当月納品額 / 入金額 / 当月売掛残高** |
| 仕入先 CSV | 支払日 / 支払額; 納品(仕入)No / 仕入金額合計 | **入金日 / 入金額; 納品No / 納品金額合計** |
| 仕入先 通知 kind | お支払い | **ご入金** |

Kept on purpose: the issued documents (請求書 / 納品書 PDF and the 請求書's 前回御請求額 · ご入金額 · 繰越金額 block) are
白石封筒's own documents and keep their legal wording. The staff screens (23 / 23-2 / 23B) are unchanged.
Rule PP-12 in `docs/partner-portal.md`; test `PartnerPortalTest` 「names the money from the 取引先's side」.

## 2. Tests run

| Suite | Result |
|---|---|
| Full suite, SQLite | **844 passed, 1 skipped, 0 failed** (7,848 assertions); the new scenario, run after it, passes (128 assertions) |
| Full suite, PostgreSQL (`phpunit.pgsql.xml`, incl. the new scenario) | **846 passed, 0 failed** (7,980 assertions) |
| Pint / PHPStan (L6) on the changed code | clean |

All tests run on their own databases (SQLite in memory / `sfk_test`), **never on the shared Neon data**. Nothing was
created or deleted in the data that Render shows.

### 2.1 New end-to-end scenario (`tests/Feature/CompanyWorkflowTest.php`)

One business cycle through the real screens and buttons (Livewire, as a user clicks them):

| Step | Screen / button | Checked |
|---|---|---|
| 04 受注 create, edit | 新規 → 保存; 編集 → 保存 | 注番 `sfk-0000001`, 締日 copied, 売上残数量 follows the edit |
| 05 仕入 create, edit | 新規 → 保存; 編集 → 保存 | 金額 = 数量 × 単価, job 仕入金額, 23B 買掛 month follow the edit |
| 08 日報 | quick entry → 登録 | job 製造数 and 社内原価 = the report's |
| 04 → 06 | 売上入力 (record button) → new sale prefilled | 売上先 / 注番 / 品名 prefilled; job 売上済数量 / 金額 / 残数量 |
| 10 / 11 | 06 list: 選択して納品書レコード作成, 選択して請求書レコード作成 (without a selection: asks for one) | one 納品書, one 請求書 with tax, its 21 入金 record |
| 11 | 編集: 送付 済 | published to the customer |
| 21 入金 | 編集: 入金明細 (part payment) | 入金済, 23 売掛 Oct ¥79,200 → Nov ¥29,200 |
| 07 支払 | 新規 → 保存 | total, 23B 支払 |
| 16 申請 | quick entry → 申請する (マネージャー) → 承認 | 申請前 → 第一申請中 → 承認済 |
| 取引先ポータル | customer / supplier sign-in | 買掛 / 売掛 wording (PP-12), 未払い ¥29,200, the issued 納品書 / 請求書, 注文状況, 入金履歴 |
| Deletes | 削除する (two confirmations) | sale with 入金 on its invoice: refused; 日報 / 仕入 deleted → job costs and 買掛 roll back (supplier credit −¥20,000 carried); job deleted → warning 「1件のレコードとの関連付けが解除されます」, the sale and its documents and 売掛 stay |

The existing 844 tests cover the rest app by app: 01 / 02 / 03 / 19 masters, 09 見積, FAX 受注書読込, 12 製袋予定表 board
(add / move / copy / delete), 14 事故報告, 15 運送 CSV → 仕入, 17 安全衛生, 18 アルコール, 20 消耗品発注 (承認依頼 / 承認する),
22 / 25 analytics, 23 / 23-2 / 23B (一括更新, 前月未作成, 請求書更新), 帳票出力, インライン編集, 一括削除, 再利用, コメント,
変更履歴, 絞り込む, 一覧, 検索, permissions, login / lock, 行先掲示板, messages, notifications, dashboard, partner portal.

### 2.2 Findings of the test run (no code defect found)

1. **Deleting a 受注 unlinks, it does not block.** 売上 / 仕入 / 日報 keep their record, the 注番 link is cleared
   (`nullOnDelete`), after a warning that names them. That matches the legacy behaviour (lookups kept copied values),
   but a job with sales can be deleted by mistake. ❓ Should a job with 売上 be **blocked** from deletion instead?
2. **A month with nothing left disappears from 23B** after its last purchase is deleted; a payment in a later month then
   stays as a credit (−) of the supplier. Correct by the receivables rules (docs/receivables.md), noted because the
   staff may expect a 0 row.
3. The portal's 支払期限 / 期限超過 read the server's real date; on 2026-12-11 every unpaid invoice due 11/30 shows
   期限超過 to the customer (correct; the legacy system had no customer view).

## 3. Legacy system vs new system

### 3.1 Apps (28 legacy apps)

| Legacy app | New system | Difference |
|---|---|---|
| 01 取引先マスタ | 01 (MasterData) | + tabs 受注 / 請求書 / 売掛明細 / 取引先ポータル; 受注入力 button; names unique |
| 02 従業員マスタ | 02 + ユーザー管理 | one person = one user; 勤務時間・収入の推移 card |
| 03 機械マスタ, 19 消耗品マスタ | 03, 19 | 19 keeps a stock ledger (入出庫) instead of a number decremented on every save (D-08-2) |
| 04 受注入力 | 04 | 注番 on create (D-04-1); 利益 from all sales, without tax (D-04-2, ❓Q1); FAX 受注書を読み込む (new); 過去の受注履歴検索 works (D-04-3); 日報一覧 shows the new reports (D-04-4) |
| 05 仕入入力 | 05 | 買掛 updated for everyone, not only one login (D-05-1); date / supplier change moves the 買掛 (D-05-2); CSV import all-or-nothing |
| 06 売上入力 | 06 | same list buttons, without the one-login restriction (R-01): administrators / アプリ管理; 編集制限 enforced; delete updates 23-2 (D-06-5) and the documents (item 2.4) |
| 07 支払入力 | 07 | 出金日 = 支払日; 買掛 follows on save |
| 08 日報 (legacy) + 08N 【新】日報入力 | **one app 08** with a step-by-step quick entry | one record per task, 残業 as 勤務種別, 残業単価 snapshot, report without rate refused; legacy MAX→SUM (C-01, D-08-3) |
| 09 見積書管理 | 09 | still no link to 受注 (as legacy, BP-02) |
| 10 納品書, 11 請求書 | 10, 11 | numbering locked (D-GEN-1); 請求日付 = closing date of the 月度 (❓Q2); 単価 filled on invoice rows (❓Q3); tax per rate on the document |
| 12 製袋予定管理 (Gantt plugin) | 12 **製袋予定表 board** | board of production-schedule.js; Gantt views gone |
| 13 在庫 (legacy) | merged into 19 | data migrated |
| 14 事故報告管理 | 14 quick entry | dormant approval 工場長確認中 dropped → 通知 to administrators and 営業関係者 |
| 15 運送代請求取込 | 15 | CSV import, rows posted as 仕入 |
| 16 申請管理 | 16 quick entry | 申請する picks a マネージャー (the legacy approver was not exported, U-07); 差戻し = cancel; employees see only their own |
| 17 安全衛生チェック, 18 アルコールチェック | 17, 18 quick entries | 18: 酒気帯び 有 notifies administrators at once |
| 20 消耗品発注 | 20 | 承認依頼 → 承認する; delivered quantity into 19 stock once |
| 21 売入金管理 | 21 | 入金判定 不足 / 過入金 / 済; saving a receipt updates 売掛 (D-GEN-3) |
| 22 過去売上, 25 得意先別売上計画 | 22, 25 + 分析 (売上分析, 日報分析) | business year May–April everywhere (C-05); 25 actuals from 06 |
| 22D (development copy) | not rebuilt | not needed |
| 23 売掛, 23-2 売掛(締日別), 23 買掛 | 23, 23-2, 23B | **derived from source rows** (R-05) on every change; credits carried; 一括更新 idempotent; AP tax not fixed at 10% (D-23B-1) |
| 32–35 シライシ apps | **not built** | templates never supplied (U-04); their Customine copies pointed at the main apps |

### 3.2 Cross-cutting changes

| Area | Legacy | New |
|---|---|---|
| Automation | Customine + browser JavaScript (could be bypassed, ran as the user) | server-side services in one transaction (R1–R4) |
| Key person | closing / billing bound to one login (R-01) | administrators and アプリ管理 of the app |
| Totals | stored, drifted, fixed by 一括更新 | derived from source rows on every save / delete |
| Concurrency | max+1 numbering; last save wins | locked sequences; 「他のユーザーがこのレコードを更新しました」 (R5) |
| Documents | PrintCreator SaaS, token in browser (R-02) | own 帳票出力 (PDF template designer), per app |
| Permissions | not exported (U-01) | app / record / field rights, spaces, ユーザー種別 |
| Audit | kintone history | 変更履歴 + コメント on every app, 通知 bell + e-mail |
| New, not in legacy | — | 取引先ポータル (customers / suppliers see orders, documents, money; chat), 社内メッセージ, 行先掲示板, 会社カレンダー, ERP dashboard (live), account-selection login with 3-strike lock, quick entries, CSV export on every list, folded search (全角/半角, カナ, romaji) |
| Removed | — | FAX送信 (user 2026-12-03) |

## 4. Missing or open points

| # | Point | State |
|---|---|---|
| M1 | **シライシ apps 32–35** (second unit's 売上 / 納品書 / 売掛) | not built — templates and the decision whether シライシ shares 納品書 numbers with the main company are missing (C-10, C-11) |
| M2 | Re-issue of 納品書 / 請求書 with `-R1, -R2` | not built (legacy coded, never wired) ❓Q4 |
| M3 | Void instead of delete for 納品書 / 請求書 | hard delete with 変更履歴 ❓Q5 |
| M4 | PrintCreator layouts (04 作業明細表 ×3, 06 納品書(縦型), 09, 10, 11, 12, 17, 20) | the 帳票出力 tool exists; each layout must be built / uploaded by an administrator (the legacy layouts were never exported, U-03). The portal draws its own PDF until then |
| M5 | 見積 → 受注 link | none (as legacy) |
| M6 | Money Forward / Crena / TIS keys | fields migrated, no integration (purpose unknown, U-08) |
| M7 | Bank statement import for 入金 | none (legacy entered by hand too) |
| M8 | Postal code → address fill (01, legacy plugin suspected) | not built |
| M9 | FAX import settings (issuer, stamps, 金山 rule) | configuration file, no admin screen ❓Q8 |
| M10 | 残業単価 by date | snapshot at entry ❓Q6 |
| M11 | Deleting a job with 売上 | **done 2026-12-11**: the warning lists the 売上 as links; 削除する / 削除しない, and in 一括削除 「…を除いて削除する」 (`RecordDeletion::reviewUnlinking()`) |
| M12 | Business decisions still open | ❓Q1 利益 without tax, ❓Q2 請求日付 of 末日, ❓Q3 単価 on invoice rows, ❓Q7 運送代 in 買掛 (docs/legacy-customizations.md) |
| M13 | Live check in a browser | buttons were checked through the screens in tests; a click-through on the shared Neon data was not done (it would add and delete real test records) |
