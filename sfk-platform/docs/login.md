# Login, account selection and アカウントの切り替え

Upgrade of 2026-12-03 (request: `../login.md`). The users, passwords, `web` guard, sessions, ユーザー種別 and
在籍状況 rules stay as before; what changed is how an account is named on the login page.

## Who signs in where

| Form | Who | Sends | Route |
|---|---|---|---|
| 従業員ログイン (default tab) | 管理者 and 従業員 whose 在籍状況 can sign in (在籍中, 休職中) | `login` (ログインID) + `password` | `POST /login` |
| スーパー管理者 (`/login?admin=1`) | ユーザー種別 スーパー管理者 only | `email` + `password` | `POST /login/admin` |

- **ログインID** = the part of the registered e-mail address before the @, lower case (`Core\Domain\Auth\LoginId`):
  `tomy@s-f-k.co.jp` → `tomy`, employees taken over from 旧システム `00011@employees.invalid` → `00011`. 社員番号
  (`employee_code`) was empty for every account (2026-12), so it could not be the login; it is searchable.
- The employee login never takes an e-mail address (`@` is refused) and never finds a スーパー管理者; the e-mail login
  looks the account up *with* `user_type = super_admin`, so any other account is "not found". Both are server checks.
- Unknown account and wrong password give the same message. 5 failures per account + address, then a wait (plus the
  route limit 20/min). The 在籍状況 message comes only after a correct password (as before).
- Nothing on the login creates an account; there is no self-registration and no password reset by e-mail
  (administrators reset passwords in ユーザー管理; the forced change after a reset still applies).
- ユーザー管理 refuses an e-mail address whose ログインID another 管理者 / 従業員 already has
  (`LoginDirectory::isTaken()`); two accounts sharing one (only in older data) are not listed and sign in by neither.
  ユーザー管理, the user page and プロフィール show the ログインID.

## The screen (simplified 2026-12-03: "a very normal user can login in just a sec")

One card, two steps — no tabs:

1. **アカウントを選択**: big name buttons of the accounts this browser used (best first, up to 6, × removes one),
   他のアカウント opens the search and the full list. A browser with no history (never signed in here, nothing
   remembered) gets only the search box, open at once: no name is shown — or asked from the server — until something is
   typed (user 2026-12-10),
   「この端末の履歴を消去」. A browser that remembered exactly one account skips this step.
2. **Password**: the chosen person (avatar, name, ログインID), the password field (focused, 👁 toggle), one big
   ログイン button, 「この端末に記憶する」 (ticked by default; a remembered account keeps its choice) and
   「ログインしたままにする」; 「‹ 別のアカウント」 goes back. After a wrong password the same person stays chosen.

スーパー管理者 reach their e-mail form from the quiet link 「スーパー管理者ログイン」 under the card (`?admin=1`);
「従業員ログインに戻る」 returns. Without script the form alone is shown and the ログインID is typed.

## Account selector (`core::auth.account-picker`)

- `GET /login/accounts?q=&offset=&known=` (`LoginDirectory::search()`, throttle 120/min, `no-store`). Answers
  `known` (accounts of the browser's history that may still sign in, in the given order) and one page of 30 other
  accounts matching `q` (all, by reading, when empty) plus `next`.
- Each account carries only `id` (ログインID), `name`, `kana`, `code` (社員番号, else 作業員コード) — no e-mail address,
  user id, rights or anything else. Listed: 管理者 / 従業員 who may sign in.
- Search: words separated by spaces, each must match; 氏名 (漢字, spaces ignored), フリガナ (stored in either kana),
  社員番号 / 作業員コード, ログインID; folded like the list search (`SearchText`: 全角 / 半角, case, カタカナ / ひらがな,
  romaji → kana). Closest first: the whole value, then its start, then anywhere; then by reading.
- The list is read through the ReferenceCache (every user save bumps it) and searched in PHP — no database query per
  search. The password check reads the account fresh from the database (`LoginDirectory::resolve()`).
- Browser: debounced 200 ms, the older request aborted, keyboard ↓ / ↑ / Enter / Esc, matches marked with `<mark>`
  (built as text nodes), さらに表示 for the next 30.

## Browser history (`core::auth.account-history-script`)

`localStorage["sfk.accounts"] = {"v":1,"accounts":[{"id","last","count","pinned"}]}`, at most 10. Never a
password, session id or token; read values are validated and clamped, and they only order the list.

- Ranking: remembered +100; last sign-in within 24 h +40 / 7 days +25 / 30 days +10; +5 per sign-in up to +25; ties by
  the latest sign-in, then ログインID. The name buttons follow this order (remembered first);
  the rest of the accounts come in the search list.
- Counted only after a success: the form leaves `sessionStorage["sfk.login.pending"]` (ログインID + remember choice),
  the server answers a success with the 5-minute cookie `sfk_login` (`LoginHint`, not encrypted, readable by the page,
  holds only the ログインID), and the next page (portal, any dashboard — part of theme.js — or the password change)
  counts it and deletes the cookie. A failed attempt sets no cookie.
- Accounts the server no longer lists are removed; × removes one, 「この端末の履歴を消去」 all. The current account is
  left out of the switcher's list.

## Password managers

Plain forms: employee `name="login" autocomplete="username"` (visible; filled by the selection and read-only —
user 2026-12-18: the ログインID is not changed on the login screen; 「別のアカウント」 chooses another. Without script it is
typed) + `autocomplete="current-password"`; スーパー管理者 `email`
`autocomplete="username"` + `current-password`. No hidden username field; the application never reads or writes
the browser's saved passwords. 「このアカウントをこの端末に記憶する」 has no `name` (stays in the browser).

## アカウントの切り替え

User menu of every dashboard (and the portal header). In a dashboard it opens `/account/switch?embed=1` in a dialog
(`core::filament.account-switch-script`, part of theme.js; Esc / × / キャンセル close it); without script the item is a
link to the page itself. `POST /account/switch` (signed in, throttle 20/min + 5 failures per user / account / address):

1. the target's password is checked (`LoginDirectory::resolve()` + hash check) — the signed-in user's password, a user
   id or an e-mail address prove nothing;
2. on failure nothing changes (still signed in as before, same session);
3. on success: `logoutCurrentDevice()` (session data and this device's remember-me cookie gone; the first account's
   other devices stay signed in), `session()->invalidate()`, new CSRF token, `login($target)`, new session id; then the
   portal (the dialog moves the whole window). `EnsurePasswordIsChanged` / dashboard access apply to the new account.

No impersonation: the switch is a normal sign-in of the target account.

### One tap for accounts kept signed in (user, 2026-12-03)

An account signed in (login page or switch) with 「ログインしたままにする」 is kept on this device
(`Core\Application\Auth\DeviceAccounts`): the cookie `sfk_device_accounts` (encrypted by the app, HTTP only, as long as
the remember-me cookie, at most 10 accounts) holds its user id, its remember token and an HMAC of its password hash —
never a password. The switcher marks those accounts 「ログイン中」 (`data-kept`, checked on the server when the page is
drawn) and a tap switches without the password. `POST /account/switch` with no password accepts only an account whose
token and digest still match the database, still on the employee login (never スーパー管理者) and whose 在籍状況 can
sign in; it stays kept. Otherwise: 「パスワードを入力してください。」.

Ends: signing that account in without the tick (removed from the cookie), ログアウト (cookie removed for every
account; the remember token of the account signed out changes), a password change or an administrator's reset
(digest), ログアウト of that account on another device (shared remember token), 退職 etc. Anyone at that device can
switch into the kept accounts — tick 「ログインしたままにする」 only on your own device. The login page still asks
for the password.

## ログインのロック (user, 2026-12-09)

3 wrong passwords in a row lock the account (Core `LoginLock`, columns `users.failed_login_attempts` / `locked_at`):
the employee login and the password check of アカウントの切り替え count (the e-mail login is for スーパー管理者 only). A locked account cannot
sign in, not even with the right password, and gets 「パスワードを3回続けて間違えたため、このアカウントは15分間ロックされています…」;
the second failure warns that one more locks it; a successful sign-in starts the count again. The lock runs out by
itself after 15 minutes (`LoginLock::USER_LOCK_MINUTES`, user 2026-12-17 — security review S-09: the account list is
public, so a lock that waited for an administrator let anyone lock every employee out until each was unlocked); the
first wrong password after it counts from 1 again. Administrators get the 通知 ログインのロック (`core.login.locked`,
「15分後に自動で解除されます」, link to the user's page) and may lift it sooner: ユーザー管理 → the user's page or edit
page → ロックを解除 (`UnlockLoginAction`); the list shows ロック中 and the page until when. スーパー管理者 are never
locked (a wait after 20 wrong passwords per 15 minutes from all addresses, S-06). Remaining trade-off: someone who
keeps typing wrong passwords can lock an account again every 15 minutes (the 通知 tells administrators each time).
The accounts of the 取引先ポータル are locked after 5 wrong passwords until an administrator unlocks them (user
2026-12-15; docs/partner-portal.md, PP-10).

## Not available / limits

- No MFA exists in the system (none was configured before), so none is enforced on either login.
- The selector shows the names of all active 管理者 / 従業員 to anyone who opens the login page (by design of the
  request); rate limits and the minimal fields limit what is exposed.
- 部署 is not shown: the system has no departments (`department_code` is a code only).
- Password-manager save / autofill prompts are native browser UI and were not automated in tests.
