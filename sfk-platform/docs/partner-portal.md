# 取引先ポータル (PartnerPortal module)

User request 2026-12-08: a dashboard of its own for customers (得意先) and suppliers (仕入先). They sign in to our
system and see their 納品書, 請求書, 注文状況 and 支払状況, and download them. They also get 通知 and ONE message chat
with the company, which any administrator answers (since 2026-12-15 also the 取引先's 自社担当者). At the same time `/portal` (the staff's page after sign-in) was cut
down to the greeting and one お知らせ section that administrators fill.

## Who uses what

| Who | Where | What |
|---|---|---|
| 取引先's people (accounts) | `/partner` (own sign-in `/partner/login`, e-mail + password) | ホーム, 納品書, 請求書 (得意先; 注文状況 hidden for now, PP-13); 納品実績, 入金状況 (仕入先); メッセージ, お知らせ, 通知, アカウント設定 |
| Company administrators (`user_type` 管理者 / システム管理者) | 01. 取引先マスタ → the 取引先's page → tab 取引先ポータル (`PartnerAccountsTab`) | its accounts: 追加 (with the first password), 編集, パスワードを再設定, ロックを解除, 停止 / 再開, 削除 |
| Company administrators | /erp → システム → 取引先ポータル (`PartnerPortalPage`), also the メッセージ icon of /erp → 取引先メッセージ (Core `MessageSource` 'partners', 返信待ち counted, pulse `pp`) | メッセージ (all chats, 返信待ち first), アカウント (every account with its state, linked to its 取引先's page), お知らせ to 取引先, アクセス履歴 |
| 自社担当者 of a 取引先 (01. 取引先マスタ → 自社担当者, `partner_staff`; user 2026-12-15) | the メッセージ icon of /erp → 取引先メッセージ (only when they are 担当 of a 取引先 with a portal account), and their 通知 — same page, no menu entry | メッセージ only: the chats of their own 取引先 (返信待ち of those counted), reply and 対応済にする |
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
  file (PDF, images, Office, CSV, ZIP, AI / EPS / PSD; 20 MB, `partner-portal.attachments`). Any administrator answers,
  and so do the 取引先's **自社担当者** (user 2026-12-15, `PartnerStaff`): above the box the 取引先 chooses the 宛先 —
  担当者全員 or one 担当者 by name (one 担当者: shown as the fixed 宛先; none: no choice, the company's administrators as
  before); the message keeps it (`partner_messages.to_user_id`) and both sides show it (「宛先：…」 under the 取引先's
  message, 「→ … 宛」 on the staff side, 「担当 …」 in the chat's head). Only a 担当者 of that 取引先 may be chosen (else
  「宛先の担当者を選び直してください。」). A 担当者 opens the staff page through 取引先メッセージ of the メッセージ icon (or the
  通知) and sees only メッセージ with the chats of their own 取引先; both sides' chats show what is unread as in a
  messenger (user 2026-12-15): 「ここから未読メッセージ（N件）」 before the first of the other side's messages after
  this side's last read (`PartnerMessaging::firstUnreadId()`, asked before opening marks it read; new ones while open
  join it), those messages ringed with a dot, and 既読 under one's own messages the other side has read
  (`staff_read_at` / `partner_read_at`, shared per side); every open, reply, 対応済 and file asks
  `PartnerMessaging::staffMayAnswer()` (administrator, or a row in `partner_staff` — never cached); アカウント / お知らせ /
  アクセス履歴 and システム → 取引先ポータル stay for administrators. 返信待ち lasts until a reply or 対応済にする. The 担当者
  written to (all of them when 担当者全員) get the 通知 `partner-portal.message.staff` (取引先ポータル: 担当取引先からのメッセージ,
  title 「… から新しいメッセージ（○○ 宛）」); the administrators who were not among them get `partner-portal.message` (bell +
  e-mail per 通知設定) — both once until someone of the company reads the chat. The 取引先 gets a portal 通知 once until it reads the chat. Files are
  stored on `Uploads::disk()` and served with `sandbox` CSP; only bitmap images are shown inline.
- **PP-06 お知らせ to 取引先.** Audience: 全取引先 / 得意先 / 仕入先 / one 取引先, with 重要 and a 掲載期間. A 通知 goes out
  at 掲載開始 (on save, or `partner-portal:notify` every 5 minutes for later dates). The portal's お知らせ also lists the
  notices of 共通管理 → お知らせ whose 公開先 is 取引先 or 全員 (user 2026-12-10; `NoticeFeed`, one UNION ALL query;
  `/partner/notices/company/{id}`). At their 掲載開始 Core `PortalNoticePublisher` tells the people of the 公開先 once
  (`portal_notices.notified_at`; on save, or `core:portal-notices` every 5 minutes): 社内 / 全員 every employee (Core
  通知 `core.portal-notice`, not the writer), 取引先 / 全員 every 取引先's accounts (portal 通知, `NoticePublisher::
  publishCompany`, registered with `PortalNoticePublisher::alsoTell`). A notice is 未読 for an account until it opens it
  (`partner_notice_reads`; すべて既読にする on the list). The menu carries no counts (user 2026-12-16); it is a column on the left of every page (user 2026-12-17, the ERP
  sidebar's look; under 768 px a strip under the header). The
  メッセージ icon shows the number of the company's messages since the chat was last read
  (`PartnerMessaging::unreadByPartner`) and ホーム's お知らせ card glows while one is 未読; both follow the pulse
  (`/partner/badges`). A sign-in with an 未読 notice opens `/partner/notices` (also at the end of the first sign-in's
  パスワードの変更); without one it opens the page asked for, else `/partner`.
- **PP-07 Billing per account.** 請求・支払情報を表示 (`can_view_billing`) per account. Without it the account sees no
  請求書, お支払い or amounts due, and gets no billing 通知. The ordering staff of a customer may see their
  orders and 納品書 without the money.
- **PP-09 Accounts made by administrators (user 2026-12-09).** Besides 新規登録 (PP-14), no sign-up, invitation or e-mailed reset. On the
  取引先's page an administrator adds an account (name, e-mail = login, 請求・支払情報を表示) with a first password —
  typed, or generated when left blank and shown once — like ユーザー管理. The account must replace it at its first
  sign-in (`must_change_password` → `/partner/password/change`, the only page until then; the administrator's password
  cannot be kept; 8+ characters with letters and numbers). パスワードを再設定 sets a new first password the same way.
  The actions take the account from the 取引先 of the page only (another 取引先's account = 404).
- **PP-10 Lock (user 2026-12-09, Core `LoginLock`; 5 tries since 2026-12-15).** 5 wrong passwords in a row
  (`PortalAuthController::MAX_FAILURES`) lock the account: it cannot sign in, not even with the right password, until an
  administrator presses ロックを解除 on the 取引先's page. Every wrong try says how many are left (「…あと4回間違えると
  ログインできなくなります。」); the lock shows a red box at the top of the login page 「パスワードを5回続けて間違えたため、
  ログインできなくなりました。お手数ですが、<会社名>までご連絡ください。」 with the company's TEL (`PARTNER_PORTAL_COMPANY_PHONE`,
  a tel: link). A successful sign-in starts the count again. Administrators get the Core 通知 `core.login.locked`
  (「パスワードを5回続けて間違えました。…」). An address with no account that can sign in (unknown, stopped, no password)
  gets the same answers, counted in the cache for 7 days, so the page never tells which addresses exist; a stopped
  account's right password still says 「このアカウントではログインできません。」. 管理者 / 従業員 keep 3 (docs/login.md).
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
  with ホームに戻る / お知らせの一覧を見る) with すべてのお知らせを見る — two thirds of the width; 未読 ones stand out (user
  2026-12-15: a blue ground with a blue bar on the left, date and title bold, the 未読 tag filled); the other third one big
  button per page (icon, the menu's words, ›): メッセージ with the number of new ones, 納品書 and 請求書 with the number
  of 未読 documents (user 2026-12-15; all live, `data-badge`, `/partner/badges`), 請求書 for billing accounts only
  (suppliers 納品実績 / 入金状況). A 納品書 / 請求書 is 未読 for an account while the 通知 of its publication is unread
  (once key `delivery_note:<id>` / `invoice:<id>`, `PartnerNotificationKind::documentKey()`): opening the document, its PDF
  or that 通知 reads it; documents published before the account existed are not counted. The lists mark 未読 rows. The
  counts come from the bell's one grouped query (`PartnerNotifier::unreadByKind()`), so ホーム costs no extra query.
  Seen, not read (user 2026-12-15, for people of 70 too): each button's picture acts out its page (the bubble types, the
  truck drives, the 請求書's lines are written, a coin drops into the box; in turns from the top) and counts pulse;
  お知らせ's megaphone sways (faster while one is 未読), every row is one link with a nudging ›, 重要 a filled red tag.
  No pointing hand, in no case (user 2026-12-16). A card's frame glows only while there is something to see (user
  2026-12-16): the お知らせ card while one is 未読, the メッセージ button while a message is new — `data-news`, kept
  current by the pulse; 納品書 / 請求書 show their count only. Under 1,240 px (the menu takes 220 px; 1,024 px before the menu moved left) お知らせ come first (user 2026-12-15), the buttons under
  them. Motion stops on hover and with reduced motion; no `:has()`. 通知 and the お知らせ list mark 未読 rows with a blue
  ground, a bar and a filled 未読 tag.
  No summary cards, 進行中のご注文 or 最近の納品書. The 取引明細 page is removed; 注文状況 is hidden for now
  (`PortalFeatures::ordersShown()`, `PARTNER_PORTAL_ORDERS=true` brings it back): no menu, its pages answer 404, no
  注文状況 通知 is sent and those already sent are not listed (`PartnerNotification::shown()`). No person's name of the
  取引先 is shown anywhere in the portal or its e-mails — the header, greetings, the account's own messages and the
  e-mail salutation say the company (「株式会社… 様」); アカウント設定 has no 氏名. The account's name stays for the staff
  side (the 取引先's 取引先ポータル tab).
- **PP-14 新規登録 (until 2026-12-12 はじめてご利用の方) — the 取引先 registers itself (user 2026-12-11).** E-mail addresses are unknown at the start
  and nothing extra has to be sent: `/partner/start` (button 新規登録 on the login page), three steps with a step bar — 1 確認,
  2 メールアドレス, 3 パスワード (`PortalRegistrationController`, `PartnerRegistration`). Step 1 is the 請求書で確認
  form, opened at once (user 2026-12-12: no choice page; the お支払い (仕入先) and 初回ログインコード forms were removed
  from the portal; the staff side's 初回ログインコードを発行, its printable ご案内 and the table `partner_signup_codes`
  followed the same day): the 取引先コード (printed on its documents; 全角 / 半角 and case do not matter), the
  請求書番号 of one of that 取引先's 請求書 dated from 2026-01-01 on (`PartnerRegistration::INVOICES_FROM`; any month,
  送付 does not matter — most 請求書 of 2026 are still 「未」 — and leading zeros may be left out, 「1915」 finds
  0001915) and that 請求書's **今回御買上額（税抜）** (`invoices.subtotal`, not the 今回御請求額; 0 proves nothing) — user
  2026-12-12. A 取引先 without a 請求書 yet, and every further person, gets an account from an administrator (PP-09).
  A failed 確認 never says which entry was wrong. **Three wrong entries in a row lock the 取引先's 新規登録** (user
  2026-12-12; `partner_registration_locks`, `PartnerRegistration::recordFailure()`): the second says 「あと1回…」, the
  third and every later try — the right entries too — say to contact the company; administrators get the 通知
  `partner-portal.registered` 「… の新規登録を停止しました」 with the 取引先's page, whose 取引先ポータル tab shows
  「新規登録 ロック中」 and 新規登録のロックを解除 (administrators only). A passed 確認 starts the count again. An unknown
  取引先コード locks nothing (there is nothing to lock); every wrong try also counts for the IP, 20 an hour (and the
  route's `partner-login` limit). Each step-1 try, and opening step 1 (会社を変更する on step 3), drops the 取引先
  proved before. Trade-off of the lock: anyone who knows a 取引先コード can lock that 取引先's
  新規登録 on purpose; the accounts already there and their sign-in are not touched. A 請求書 opens only the **first** account of a 取引先 (`PartnerRegistration::isOpen()`,
  checked again in the transaction); later people come by an administrator. Step 2 shows the
  company it registers as and mails a 6-digit 確認番号 (`RegistrationCodeMail`, 15 minutes, 5 sends an hour per
  取引先); step 3 takes it with the password (5 wrong 確認番号 → step 2 again) — 確認番号をもう一度送る in small type right
  under 「…に確認番号を送りました。」, and 会社を変更する (back to 請求書で確認) / メールアドレスを変更する under the form. The steps live 30 minutes in the session.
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
New messages are never in the bell, its count or the 通知 list (user 2026-12-16, `PartnerNotification::scopeShown()`):
they show only on the メッセージ icon; their row is still written, for the e-mail and its once-key.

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
   `partner_notice_reads`; 2026-12-15: `partner_messages.to_user_id`, the 宛先 — existing messages = all 担当者).
3a. The scheduler also runs `core:portal-notices` (every 5 minutes).
2. `.env`: `PARTNER_PORTAL_COMPANY_NAME`, `_POSTAL_CODE`, `_ADDRESS`, `_PHONE`, `_FAX` (header, e-mails, PDFs). Mail
   is only needed for the e-mail copy of portal 通知.
3. The scheduler runs `partner-portal:notify` (every 5 minutes) and `partner-portal:prune` (daily).
4. Add the account on the 取引先's page and give the person the address `https://<host>/partner/login`, the e-mail
   address and the first password.
