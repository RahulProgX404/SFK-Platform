# 取引先ポータル (PartnerPortal module)

User request 2026-12-08: a dashboard of its own for customers (得意先) and suppliers (仕入先). They sign in to our
system and see their 納品書, 請求書, 注文状況 and 支払状況, and download them. They also get 通知 and ONE message chat
with the company, which any administrator answers. At the same time `/portal` (the staff's page after sign-in) was cut
down to the greeting and one お知らせ section that administrators fill.

## Who uses what

| Who | Where | What |
|---|---|---|
| 取引先's people (accounts) | `/partner` (own sign-in `/partner/login`, e-mail + password) | ホーム, 注文状況, 納品書, 請求書・入金状況, 取引明細 (得意先); 納品実績, お支払い状況 (仕入先); メッセージ, お知らせ, 通知, アカウント設定 |
| Company administrators (`user_type` 管理者 / システム管理者) | 01. 取引先マスタ → the 取引先's page → tab 取引先ポータル (`PartnerAccountsTab`) | its accounts: 追加 (with the first password), 編集, パスワードを再設定, ロックを解除, 停止 / 再開, 削除 |
| Company administrators | /erp → システム → 取引先ポータル (`PartnerPortalPage`), also the メッセージ icon of /erp → 取引先メッセージ (Core `MessageSource` 'partners', 返信待ち counted, pulse `pp`) | メッセージ (all chats, 返信待ち first), アカウント (every account with its state, linked to its 取引先's page), お知らせ to 取引先, アクセス履歴 |
| Every staff user | `/portal` | greeting + お知らせ (`portal_notices`), buttons to their dashboards |
| Company administrators | 共通管理 → 会社設定 → お知らせ (`PortalNoticeResource`) | お知らせ with 公開先 社内 (`/portal`) / 取引先 (`/partner/notices`) / 全員 (both): 重要, 固定, 掲載開始 / 掲載終了 |

## Rules

- **PP-01 Isolation.** Accounts live in `partner_accounts` behind the guard `partner` (session). They are never `users`: a portal account can't open `/erp` or any staff
  screen, and a staff session is not a portal session. Every portal query is narrowed to the signed-in 取引先
  (`PortalData`, `ReadsPortalRequest`), and an id of another 取引先 answers 404. 得意先 pages need `is_customer`,
  仕入先 pages need `is_supplier`.
- **PP-02 Publication.** A 納品書 / 請求書 shows only once it is issued: 送付 `未送済` or `済` (`DocumentPublication`).
  A document still at `未` is a draft, so the customer never sees it.
- **PP-03 注文状況.** The ステータス of 04. 受注入力 folds into 受付済 → 製造中 → 製造完了 → 発送済. A job whose quantity is
  fully sold (売上済数量 ≥ 数量) is 納品済. Internal work steps (断裁, 製袋 …) are never shown (`OrderStage`).
- **PP-04 支払期限 / 入金状況.** 支払期限 = 請求日 + the customer's 回収予定区分 months, on its 回収予定日 (`PaymentTerms`,
  the dashboard's rule). 入金状況 comes from the invoice's 入金 (receipt): 未入金 / 一部入金 / 期限超過 / 入金済
  (`PaymentState`).
- **PP-05 Messages.** Each 取引先 has one chat (`partner_threads`, unique per 取引先). Its people write and attach one
  file (PDF, images, Office, CSV, ZIP, AI / EPS / PSD; 20 MB, `partner-portal.attachments`). Any administrator answers.
  返信待ち lasts until a reply or 対応済にする. Administrators get the Core 通知 `partner-portal.message` (bell + e-mail per
  通知設定) once until one of them reads the chat. The 取引先 gets a portal 通知 once until it reads the chat. Files are
  stored on `Uploads::disk()` and served with `sandbox` CSP; only bitmap images are shown inline.
- **PP-06 お知らせ to 取引先.** Audience: 全取引先 / 得意先 / 仕入先 / one 取引先, with 重要 and a 掲載期間. A 通知 goes out
  at 掲載開始 (on save, or `partner-portal:notify` every 5 minutes for later dates). The portal's お知らせ also lists the
  notices of 共通管理 → お知らせ whose 公開先 is 取引先 or 全員 (user 2026-12-10; `NoticeFeed`, one UNION ALL query;
  `/partner/notices/company/{id}`). At their 掲載開始 Core `PortalNoticePublisher` tells the people of the 公開先 once
  (`portal_notices.notified_at`; on save, or `core:portal-notices` every 5 minutes): 社内 / 全員 every employee (Core
  通知 `core.portal-notice`, not the writer), 取引先 / 全員 every 取引先's accounts (portal 通知, `NoticePublisher::
  publishCompany`, registered with `PortalNoticePublisher::alsoTell`). A notice is 未読 for an account until it opens it
  (`partner_notice_reads`; すべて既読にする on the list). The お知らせ tab shows the 未読 count and メッセージ the number of the
  company's messages since the chat was last read (`PartnerMessaging::unreadByPartner`); both follow the pulse
  (`/partner/badges`). A sign-in with an 未読 notice opens `/partner/notices` (also at the end of the first sign-in's
  パスワードの変更); without one it opens the page asked for, else `/partner`.
- **PP-07 Billing per account.** 請求・支払情報を表示 (`can_view_billing`) per account. Without it the account sees no
  請求書, 取引明細, お支払い or amounts due, and gets no billing 通知. The ordering staff of a customer may see their
  orders and 納品書 without the money.
- **PP-09 Accounts are made by administrators (user 2026-12-09).** No sign-up, invitation or e-mailed reset. On the
  取引先's page an administrator adds an account (name, e-mail = login, 請求・支払情報を表示) with a first password —
  typed, or generated when left blank and shown once — like ユーザー管理. The account must replace it at its first
  sign-in (`must_change_password` → `/partner/password/change`, the only page until then; the administrator's password
  cannot be kept; 8+ characters with letters and numbers). パスワードを再設定 sets a new first password the same way.
  The actions take the account from the 取引先 of the page only (another 取引先's account = 404).
- **PP-10 Lock (user 2026-12-09, Core `LoginLock`).** 3 wrong passwords in a row lock the account: it cannot sign in,
  not even with the right password, until an administrator presses ロックを解除 on the 取引先's page. The second
  failure warns that one more locks it; a successful sign-in starts the count again. Administrators get the Core
  通知 `core.login.locked`. The same lock applies to 管理者 / 従業員 (docs/login.md).
- **PP-11 One side at a time (user 2026-12-10, Core `SignInSides` + `SignedOutElsewhere`).** A browser signed in as
  staff cannot open `/partner/login` (it goes to `/portal`), and one signed in to the portal cannot open `/login` or
  `/login/admin` (it goes to `/partner`). The other login opens after the logout. The portal keeps its own return
  address (`partner.url.intended`), never Laravel's `url.intended` of the staff login.
- **PP-08 Access log.** Sign-ins, PDF downloads and CSV exports go to `partner_access_logs` (アクセス履歴), written
  after the response. `partner-portal:prune` deletes entries after a year.

## 通知 to the 取引先 (`PartnerNotifier`, portal bell + optional e-mail)

| Kind | When |
|---|---|
| メッセージ | an administrator answered |
| 納品書 | a 納品書 became published (PP-02) |
| 請求書 (billing) | a 請求書 became published |
| 注文状況 | a job moved forward a step (製造中 → 製造完了 → 発送済 → 納品済; never back) |
| 入金確認 (billing) | an invoice became fully paid (`partner-portal:notify` scan) |
| お支払い (billing) | a payment line to the supplier was entered (scan) |
| お知らせ | a お知らせ for them reached 掲載開始 |

Each has a once-key, so a document never notifies twice. Accounts switch e-mails off in アカウント設定.

## Real time and speed

The portal has no WebSocket. Each page polls `/partner/pulse/{partner}/{account}/{hmac}`, which runs outside the
`web` middleware with no session and no database, and makes one cache read (`PortalPulse`). When the version moves,
the header's badges and the open chat fetch what is new. The staff page polls `checkPulse()`. That is one cache read
too, and the page is redrawn only when a 取引先 wrote, read or was answered. Stylesheet and script are two static files
(`Resources/assets`), versioned and cached for a year. Lists are paginated (30), and the home page makes a handful of
aggregate queries. PDFs use the attached 帳票 PDF when one exists, else they are drawn with Core `JapanesePdf`.

## Setup

1. `php artisan migrate` (tables `portal_notices`, `partner_accounts`,
   `partner_threads`, `partner_messages`, `partner_notices`, `partner_notifications`, `partner_access_logs`; the
   existing お知らせ of `dashboard_portals` is copied into `portal_notices`; 2026-12-09: `must_change_password`,
   `failed_login_attempts`, `locked_at` on `partner_accounts` and `users`, the reset-token table dropped; 2026-12-10:
   `portal_notices.audience` (existing notices = 社内), `portal_notices.notified_at` (existing notices count as told),
   `partner_notice_reads`).
3a. The scheduler also runs `core:portal-notices` (every 5 minutes).
2. `.env`: `PARTNER_PORTAL_COMPANY_NAME`, `_POSTAL_CODE`, `_ADDRESS`, `_PHONE`, `_FAX` (header, e-mails, PDFs). Mail
   is only needed for the e-mail copy of portal 通知.
3. The scheduler runs `partner-portal:notify` (every 5 minutes) and `partner-portal:prune` (daily).
4. Add the account on the 取引先's page and give the person the address `https://<host>/partner/login`, the e-mail
   address and the first password.
