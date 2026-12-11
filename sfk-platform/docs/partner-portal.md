# 取引先ポータル (PartnerPortal module)

User request 2026-12-08: a dashboard of its own for customers (得意先) and suppliers (仕入先). They sign in to our
system and see their 納品書, 請求書, 注文状況 and 支払状況, and download them. They also get 通知 and ONE message chat
with the company, which any administrator answers. At the same time `/portal` (the staff's page after sign-in) was cut
down to the greeting and one お知らせ section that administrators fill.

## Who uses what

| Who | Where | What |
|---|---|---|
| 取引先's people (accounts) | `/partner` (own sign-in `/partner/login`, e-mail + password) | ホーム, 納品書, 請求書 (得意先; 注文状況 hidden for now, PP-13); 納品実績, 入金状況 (仕入先); メッセージ, お知らせ, 通知, アカウント設定 |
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
- **PP-04 支払期限 / お支払い状況.** 支払期限 = 請求日 + the customer's 回収予定区分 months, on its 回収予定日 (`PaymentTerms`,
  the dashboard's rule). お支払い状況 comes from the invoice's 入金 (receipt): 未払い / 一部支払済 / 期限超過 / 支払済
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
  請求書, お支払い or amounts due, and gets no billing 通知. The ordering staff of a customer may see their
  orders and 納品書 without the money.
- **PP-09 Accounts made by administrators (user 2026-12-09).** Besides はじめてご利用の方 (PP-14), no sign-up, invitation or e-mailed reset. On the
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
- **PP-12 The 取引先's side of the money (user 2026-12-11).** The portal names money as the 取引先 sees it, the mirror
  of 白石封筒's books: a customer's 売掛 (23. 売掛管理) is its **買掛** — page 請求書 (called 請求書・お支払い状況 until 2026-12-11; its payments are
  hidden for now — the list's お支払済額 / 残額 / 支払期限 / お支払い状況 and 未払い / 支払済 tabs, the same facts and
  お支払い履歴 on a 請求書's page, those CSV columns; the 請求書's own figures (前回御請求額 … 今回御請求額) stay —
  `PortalFeatures::invoicePaymentsShown()`, `PARTNER_PORTAL_INVOICE_PAYMENTS=true` shows them) with 未払い / 一部支払済 / 期限超過 / 支払済 and its お支払い履歴;
  a supplier's 買掛 (23B) is its **売掛** — page 入金状況 (入金履歴,
  月別の売掛残高: 当月納品額 / 入金額 / 当月売掛残高, CSV 入金日 / 入金額), 納品実績 CSV 納品No / 納品金額合計. The issued
  documents themselves (請求書 / 納品書 PDF and the 請求書's 前回御請求額 · ご入金額 · 繰越金額 block) keep their wording.
- **PP-13 Simple ホーム, nothing more (user 2026-12-11).** ホーム must be understood at a glance by anyone, people over
  60 too: one column, large type (titles 18px, buttons 52px high), plain words and no figures. It holds only the greeting
  with the date and the **company's** name, the latest 10 お知らせ (`PortalPageController::HOME_NOTICES`; date
  Y年n月j日 + the title as a blue link, underlined on hover, 重要 / 未読 tags; the title opens the notice, whose page ends
  with ホームに戻る / お知らせの一覧を見る) with すべてのお知らせを見る — two thirds of the width; the other third one big
  button per page (icon, the menu's words, ›): メッセージ with the number of new ones (live, `data-badge`), 納品書,
  請求書 (billing accounts; suppliers 納品実績 / 入金状況). Under 1,024 px the buttons come first.
  No summary cards, 進行中のご注文 or 最近の納品書. The 取引明細 page is removed; 注文状況 is hidden for now
  (`PortalFeatures::ordersShown()`, `PARTNER_PORTAL_ORDERS=true` brings it back): no menu, its pages answer 404, no
  注文状況 通知 is sent and those already sent are not listed (`PartnerNotification::shown()`). No person's name of the
  取引先 is shown anywhere in the portal or its e-mails — the header, greetings, the account's own messages and the
  e-mail salutation say the company (「株式会社… 様」); アカウント設定 has no 氏名. The account's name stays for the staff
  side (the 取引先's 取引先ポータル tab).
- **PP-14 はじめてご利用の方 — the 取引先 registers itself (user 2026-12-11).** E-mail addresses are unknown at the start
  and nothing extra has to be sent: `/partner/start` (button on the login page), three steps with a step bar — 1 確認,
  2 メールアドレス, 3 パスワード (`PortalRegistrationController`, `PartnerRegistration`). Step 1 asks the 取引先コード
  (printed on its documents; 全角 / 半角 and case do not matter) and what the 取引先 has in hand:
  - **当社からの請求書** (existing 得意先): 請求書番号 + 今回御請求額 of a published 請求書 (PP-02) of the last 6 months;
  - **当社からのお支払い** (仕入先): お支払日 + お支払額 of a payment line of the last 6 months;
  - **初回ログインコードのご案内** (new 取引先 with nothing to prove itself with yet, or one more person): a code an
    administrator issued on the 取引先's page (初回ログインコードを発行, needs a 取引先コード): 12 characters without
    look-alikes (`RegistrationInput`, about 59 bits), stored as an HMAC only (`partner_signup_codes`), valid 30 days, used
    once; issuing again revokes the one before. The issuing administrator gets 「ご案内を印刷」 — an A4 letter with
    the address, 取引先コード, code and 有効期限 (`StaffSignupLetterController`; the code stays readable 15 minutes in
    that administrator's session only).
  The amount is the secret: 0 and round thousands (¥100,000) prove nothing. A failed 確認 never says which entry was
  wrong; wrong tries are slowed down — 5 per 取引先コード in 15 minutes, 20 per IP an hour — never locked, so nobody
  can lock a 取引先 out. 請求書 / payment open only the **first** account of a 取引先 (`RegistrationMethod::onlyFirstAccount()`,
  checked again in the transaction); later people come by a 初回ログインコード or an administrator. Step 2 shows the
  company it registers as and mails a 6-digit 確認番号 (`RegistrationCodeMail`, 15 minutes, 5 sends an hour per
  取引先); step 3 takes it with the password (5 wrong 確認番号 → step 2 again). The steps live 30 minutes in the session.
  The new account: the company's name as 氏名 (PP-13), 請求・支払情報を表示 on, no password to replace,
  `email_verified_at`, `registered_via` + `registration_proof` (shown in the 取引先ポータル tab, column 登録). It is
  signed in at once; administrators get the 通知 `partner-portal.registered` (取引先ポータル: 新規登録) with the
  取引先's page, where 利用停止 is.
- **PP-08 Access log.** Sign-ins, PDF downloads and CSV exports go to `partner_access_logs` (アクセス履歴), written
  after the response. `partner-portal:prune` deletes entries after a year.

## 通知 to the 取引先 (`PartnerNotifier`, portal bell + optional e-mail)

| Kind | When |
|---|---|
| メッセージ | an administrator answered |
| 納品書 | a 納品書 became published (PP-02) |
| 請求書 (billing) | a 請求書 became published |
| 注文状況 | a job moved forward a step (製造中 → 製造完了 → 発送済 → 納品済; never back) — off while 注文状況 is hidden (PP-13) |
| お支払いの確認 (billing) | an invoice became fully paid (`partner-portal:notify` scan) |
| ご入金 (billing) | a payment line to the supplier was entered (scan) |
| お知らせ | a お知らせ for them reached 掲載開始 |

Each has a once-key, so a document never notifies twice. Accounts switch e-mails off in アカウント設定.

## Real time and speed

The portal has no WebSocket. Each page polls `/partner/pulse/{partner}/{account}/{hmac}`, which runs outside the
`web` middleware with no session and no database, and makes one cache read (`PortalPulse`). When the version moves,
the header's badges and the open chat fetch what is new. The staff page polls `checkPulse()`. That is one cache read
too, and the page is redrawn only when a 取引先 wrote, read or was answered. Stylesheet and script are two static files
(`Resources/assets`), versioned and cached for a year. Lists are paginated (30), and the home page reads only the 10 latest お知らせ and the chat. PDFs use the attached 帳票 PDF when one exists, else they are drawn with Core `JapanesePdf`.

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
