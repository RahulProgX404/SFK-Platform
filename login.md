# MASTER PROMPT: Upgrade Existing SFK ERP Authentication — User Selection Login, Smart Account Remembering & One-Touch Account Switching

## 1. ROLE

Act as a Senior Laravel Architect, Authentication and Security Engineer, Database Architect, Frontend Engineer and UX Designer.

Your task is to upgrade the existing authentication and login experience of my SFK ERP platform.

I want to replace the conventional employee email-and-password login experience with a simple, fast and intelligent **Select Your Account → Enter Password → Login** experience.

The system should feel similar to selecting a Windows user account or choosing an account in a modern business application.

The goal is to make employee login and account switching extremely convenient while maintaining strong enterprise-level security.

**This is an upgrade to my existing ERP authentication system. Do not rebuild authentication from scratch or create a separate user management system.**

---

# 2. EXISTING TECHNOLOGY AND PROJECT CONTEXT

The ERP is based on:

- Laravel 13
- Filament 5
- PHP 8.4
- PostgreSQL 17
- Docker
- Render deployment
- Existing ERP authentication, user management, roles and permissions

Inspect the actual repository and verify the versions and implementation before changing anything.

Reuse:

- Existing User model.
- Existing authentication guards.
- Existing session management.
- Existing password hashing.
- Existing roles and permissions.
- Existing User Management module.
- Existing login and logout processes.
- Existing middleware and authentication policies.

Do not introduce a second authentication system.

---

# 3. CRITICAL AUTHENTICATION RULES

These rules are mandatory.

### Rule 1 — Only administrator-created users can access the ERP

Only accounts registered and managed through the existing **User Management** module by an authorized administrator can log in.

Requirements:

- Disable public employee registration if it exists.
- Do not allow users to create accounts through the login page.
- Only administrator-authorized account creation is permitted.
- Only active and approved user accounts may authenticate.
- Disabled, suspended, deleted or otherwise ineligible accounts must not log in.
- Preserve existing account activation and permission policies.

Never create a user automatically when someone enters an unknown employee ID, email or name.

### Rule 2 — Regular employees log in using account selection and password

For ordinary employee accounts:

1. Open the login page.
2. Select an employee from the searchable user list.
3. Enter the password.
4. Click Login.

The employee should not need to type their email address every time.

The account selection identifies the user; the password authenticates that selected account.

### Rule 3 — Only Super Admin can use email-based login

Super Admin must retain a dedicated email-and-password login option.

Requirements:

- Only users with the existing, explicitly verified Super Admin role may authenticate through the email-login flow.
- Ordinary employees must not be able to authenticate using email.
- A normal administrator role must not automatically qualify as Super Admin.
- Do not rely on a frontend role check.
- Enforce this restriction on the backend for every authentication request.
- Changing request parameters, JavaScript variables or form values must never bypass this restriction.

Preserve existing Super Admin authorization and any additional authentication requirements such as MFA or two-factor verification.

Do not remove or weaken existing security controls.

If the current role architecture uses different names, map this requirement to the actual existing Super Admin permission model rather than inventing an overlapping role.

---

# 4. NEW LOGIN PAGE DESIGN

Create a polished, minimal and efficient login interface.

The login experience should be simple enough that an employee can log in within seconds.

## 4.1 Employee Login Screen

Display:

- SFK branding.
- Welcome message.
- Searchable employee selector.
- Selected employee information.
- Password field.
- Login button.
- Remember this account on this device option.
- Super Admin login option.
- Password visibility toggle.

The default login experience should be employee selection.

Do not require the employee to enter an email address.

### Example layout

Employee Login

Welcome Back

[ Search employee name, reading or employee ID... ]

Frequently Used

- 山田 太郎
- 佐藤 花子
- 田中 次郎

Recently Used

- 鈴木 一郎
- 高橋 美咲

All Employees

[ Selected employee ]

Password

[ Enter your password ]

[ ] Remember this account on this device

[ Login ]

Super Admin Login

The above is a functional design reference, not a requirement to copy the exact styling.

Use the existing SFK design system and application theme.

## 4.2 Selected Account Display

When an employee is selected, display a compact account card containing:

- Employee avatar or initials.
- Employee name in Kanji.
- Employee ID.
- Department, if available.
- Account selection status.

Make it easy to change the selection without refreshing the page.

Do not expose unnecessary employee personal information.

---

# 5. SMART EMPLOYEE SEARCH

The user selector must support searching by the following identifiers.

### 5.1 Kanji name

Example:

山田 太郎

Searching for 山田 should find the matching account.

### 5.2 Hiragana name

Example:

やまだ たろう

Searching by the employee's hiragana reading should find the matching account.

### 5.3 Furigana

Support the employee's registered furigana or reading information.

Before implementation, inspect the existing User Management schema.

If a furigana field already exists, reuse it.

If it does not exist:

- Add an appropriate field through a safe database migration.
- Add the field to User Management so authorized administrators can maintain it.
- Validate and normalize its contents.
- Do not require every existing account to have furigana immediately.
- Preserve compatibility with older records.

### 5.4 Email local-part search

Employees must be searchable by the part of their email address before the @ symbol.

Example:

test@sfk.jp

Searchable term:

test

Additional examples:

- taro@sfk.jp → taro
- hanako@sfk.jp → hanako
- yamada.taro@sfk.jp → yamada.taro

Important:

- Extract the local part from the registered email address.
- Do not expose the complete email address in employee search results.
- Do not allow ordinary employee authentication through the email-login flow.
- Searching by an email local part must only identify the employee account. Authentication still requires selecting that account and entering its password.

### 5.5 Employee ID search

Employees must also be searchable by their actual employee ID or canonical login identifier.

Support:

- Exact ID search.
- Partial ID search.
- Prefix matching.
- Case-insensitive matching where applicable.

Employee ID search is important and must remain available even when name searching is enabled.

### 5.6 Smart search behavior

Implement:

- Unicode normalization.
- Whitespace normalization.
- Case-insensitive matching where applicable.
- Japanese Kanji matching.
- Hiragana matching.
- Registered furigana matching.
- Email local-part matching.
- Employee ID matching.

Handle Japanese full-width and half-width character differences appropriately.

Consider kana normalization to improve search results without generating false matches.

The system should be responsive while typing.

Requirements:

- Debounce search requests appropriately.
- Avoid sending a request for every keystroke.
- Avoid loading the complete user database into the browser.
- Use efficient indexed database queries.
- Return a reasonable number of results.
- Support pagination or incremental loading for large employee lists.
- Highlight matching text where practical.

Do not implement an expensive fuzzy-search algorithm when ordinary indexed matching is sufficient.

---

# 6. SMART ACCOUNT LIST AND SORTING ALGORITHM

This is one of the most important UX features.

Do not display employee accounts in a simple alphabetical list only.

Create an intelligent account-selection system that prioritizes accounts the current browser user has actually used.

The goal is to make the employee's usual account available immediately.

## 6.1 Account Categories

Organize account results using sections such as:

1. Frequently Used
2. Recently Used
3. Remembered Accounts
4. All Employees

Allow an employee to find their account quickly without searching every time.

### Frequently Used

Accounts that have been successfully used most frequently on this browser.

### Recently Used

Accounts that have been used successfully most recently.

### Remembered Accounts

Accounts that the user explicitly chose to remember on this browser.

### All Employees

All eligible employee accounts registered in User Management, accessible through searching or browsing as appropriate.

## 6.2 Smart Ranking Algorithm

Implement a lightweight local ranking algorithm.

Use the following ranking signals:

- User-pinned or remembered account.
- Most recent successful login.
- Number of successful logins on this browser.
- Recently selected account.
- Previously used account.

Suggested ranking:

| Priority | Signal                           |
| -------- | -------------------------------- |
| 1        | User-pinned / remembered account |
| 2        | Most recently used account       |
| 3        | Frequently used account          |
| 4        | Other previously used accounts   |
| 5        | Matching remaining employees     |

Do not make the ranking unnecessarily complex.

Use a deterministic scoring algorithm so the same data always produces consistent ordering.

Possible scoring model:

- Explicitly remembered: +100
- Successful login in the last 24 hours: +40
- Successful login in the last 7 days: +25
- Successful login in the last 30 days: +10
- Usage frequency bonus: capped at +25
- Recently selected account: additional small bonus

Adjust the scoring if a simpler implementation is more appropriate.

The ranking is only a user-experience convenience. It must never influence authorization or account eligibility.

## 6.3 Browser-Local Usage History

Use browser storage to remember account identifiers and login history.

Store only the minimum information necessary, such as:

- Stable employee login ID.
- Last successful login timestamp.
- Successful login count.
- Remembered/pinned preference.

Requirements:

- Update history only after successful authentication.
- Never increment login counts after failed attempts.
- Keep a limited history, such as the most recent 10 accounts.
- Remove invalid, deleted or disabled accounts from the displayed history.
- Allow users to remove remembered accounts.
- Allow users to clear browser-local account history.
- Include a versioned storage schema.
- Handle unavailable or disabled browser storage gracefully.

Use localStorage or an equally suitable browser-local mechanism for convenience metadata only.

Do not trust values stored in browser storage.

A user must never gain access to an account merely by modifying localStorage.

Important: The history is specific to the current browser/device. Do not expose one employee's browser history as a company-wide ranking to other employees.

---

# 7. BROWSER PASSWORD MANAGER INTEGRATION

I want employees to have the option of saving their passwords in their browser.

The implementation must support standard browser password managers, including Chrome, Edge, Firefox and Safari where their password-manager behavior permits it.

## 7.1 Mandatory Security Rule

**Never store raw passwords or reversibly encrypted passwords in:**

- localStorage.
- sessionStorage.
- IndexedDB.
- JavaScript variables persisted across sessions.
- Custom browser cookies.
- Application-managed account-history storage.

Never write plaintext passwords into browser storage yourself.

Allow the browser's native password manager to handle password saving.

## 7.2 Standard Form Integration

Use appropriate native HTML form semantics and autocomplete attributes.

For employee login, support a conventional username field that contains the selected account's canonical login identifier:

- Username field: autocomplete="username"
- Password field: autocomplete="current-password"
- Appropriate stable input names.
- Proper form submission semantics.
- Correct password-manager compatibility.

For Super Admin:

- Email field: autocomplete="username"
- Password field: autocomplete="current-password"

When an employee selects an account, populate the canonical username/login identifier into the form in a way that browser password managers can recognize.

Do not use artificial hidden fields or unreliable JavaScript hacks simply to force password autofill.

Test the actual implementation in supported browsers.

## 7.3 Remember This Account

Provide a checkbox:

[ ] Remember this account on this device

This option should save the employee's account identifier in browser storage, not their password.

The browser password manager may separately offer to save the password after successful login.

Do not claim that the application knows whether a password is saved in the browser. Browser password-manager credential stores must not be queried, enumerated or inspected by the application.

Use native password-manager autofill and prompts wherever supported.

## 7.4 Failed Login

If the browser has filled a password for an account but authentication fails:

- Show a clear generic authentication error.
- Do not overwrite the stored account password.
- Do not silently change the selected account.
- Do not save failed login history.

---

# 8. ONE-TOUCH ACCOUNT SWITCHING

I want employees to be able to switch accounts easily while already using the ERP.

Implement an account-switching feature accessible through the current user's profile menu.

## 8.1 Profile Menu

When clicking the profile/avatar, provide:

- Current employee information.
- Switch Account.
- My Profile.
- Account Settings.
- Logout.

## 8.2 Switch Account Flow

When clicking Switch Account:

Open a clean account selector with:

- Frequently used accounts.
- Recently used accounts.
- Remembered accounts.
- Employee search.
- Employee ID search.
- Kanji/hiragana/furigana search.
- Email local-part search.

After selecting an account:

1. Display the selected employee.
2. Request that employee's password.
3. Allow native password-manager autofill.
4. Authenticate the selected account.
5. Establish a new authenticated session for the target account.
6. Redirect to the appropriate authorized ERP destination.

The flow should require as few actions as possible.

Aim for:

Profile → Switch Account → Select Employee → Confirm with password.

If the browser has saved the target account's password, its native password manager may autofill it.

## 8.3 Critical Account Switching Security

Do not silently change the authenticated identity simply because the user selects another employee.

Do not allow an employee to access another employee's account without authenticating that account.

A session belonging to Employee A must never become Employee B's session merely by changing a client-side user ID.

When switching:

- Authenticate the target account.
- Revoke or invalidate the previous authenticated session as appropriate.
- Regenerate the session ID.
- Regenerate the CSRF token through the appropriate Laravel flow.
- Apply the target account's permissions.
- Prevent session fixation.
- Avoid retaining privileges from the previous account.
- Preserve existing security and MFA policies.

Implement switching as a secure server-side authentication operation.

Never implement user impersonation as a shortcut.

If the authentication fails, keep the user securely authenticated as the original account or return them to the appropriate login state according to the existing session policy. Do not leave the browser in a partially authenticated state.

---

# 9. SUPER ADMIN LOGIN

Create a dedicated Super Admin login option.

Example:

Employee Login | Super Admin Login

Super Admin Login should request:

- Registered Super Admin email.
- Password.

Requirements:

- Only an authorized Super Admin account may authenticate through this path.
- Normal employees cannot use this login method.
- Regular administrators cannot use it unless explicitly designated as Super Admin.
- Verify the actual role and account status on the server.
- Preserve existing MFA, password policy and security requirements.
- Use the existing authentication guard and user model.
- Apply appropriate login rate limits.
- Avoid exposing whether an email address is registered.
- Do not create a second Super Admin database or authentication mechanism.

Do not allow a regular employee to bypass account selection by submitting their email address directly to the login endpoint.

Backend validation must reject this even if someone manually sends an HTTP request.

---

# 10. USER MANAGEMENT INTEGRATION

Upgrade the existing User Management module only as needed.

The administrator should be able to manage:

- Employee ID / login identifier.
- Kanji name.
- Hiragana reading.
- Furigana.
- Registered email.
- Department.
- Account status.
- Roles and permissions.

Requirements:

- Preserve existing users and data.
- Make furigana optional for older records.
- Validate employee identifiers for uniqueness according to existing business rules.
- Prevent duplicate or conflicting account aliases where required.
- Do not make a user's display name their authentication credential.
- Do not allow an administrator to accidentally create ambiguous login identifiers.
- Ensure disabled users disappear from the selectable login list.

If any employee profile information changes, the login search must reflect the updated information without requiring manual browser cleanup.

---

# 11. SECURITY REQUIREMENTS

This feature changes the authentication entry point, so security is more important than convenience.

Audit and protect:

### Authentication

- Password verification using the existing Laravel hashing configuration.
- Active account verification.
- Server-side role verification.
- Login rate limiting.
- Session regeneration.
- Secure logout.
- Existing MFA requirements.
- Prevention of authentication bypass.

### Account enumeration

The employee selector necessarily exposes a limited list of account identities to the login page.

Minimize the information exposed:

- Return only necessary identifiers and display information.
- Do not return full email addresses.
- Do not return passwords, password hashes, permissions or internal security metadata.
- Restrict results to eligible active accounts.
- Rate-limit search requests.
- Avoid revealing whether an arbitrary password or account exists through different error messages.
- Apply sensible query-length and result limits.

### Browser storage

- Never store passwords.
- Never store session IDs or authentication tokens in localStorage.
- Treat remembered IDs as untrusted hints.
- Never use localStorage as an authorization source.
- Provide a clear option to remove local account history.

### Privacy

- Keep login history local to the browser unless the existing company policy explicitly requires otherwise.
- Avoid company-wide employee login ranking visible to other employees.
- Do not log passwords or secrets.
- Avoid exposing unnecessary employee information.

### Existing security

Preserve:

- Existing role and permission architecture.
- Existing CSRF protection.
- Existing secure cookie settings.
- Existing session expiration.
- Existing account lockout policy if present.
- Existing audit trail requirements.

Do not weaken existing authentication controls in pursuit of one-touch login.

---

# 12. PERFORMANCE AND USER EXPERIENCE

The new login experience must be extremely fast.

Requirements:

- Fast initial account selector rendering.
- Efficient search.
- Minimal backend requests.
- No unnecessary full-page reloads while searching.
- Efficient account-history retrieval.
- No loading of every employee's full profile.
- Debounced asynchronous search.
- Proper request cancellation for outdated searches.
- No N+1 queries.
- Database indexes for search fields where justified.
- Efficient handling of large employee lists.
- Keyboard navigation.
- Accessible focus behavior.
- Responsive mobile layout.

Suggested measurable targets:

- Login page interaction: under 1 second on a representative environment.
- Local recent-account display: under 100 ms where practical.
- Search response: target P95 under 300 ms on a representative environment.
- Account switching interface: open immediately without reloading the entire ERP.

Measure actual performance rather than pretending these targets are achieved.

---

# 13. IMPLEMENTATION ARCHITECTURE

Inspect the existing code before deciding how to implement the feature.

Potential implementation areas:

- Login page/component.
- Authentication controller or action.
- Employee search endpoint.
- Authentication request validation.
- User model/search scopes.
- User Management form.
- Profile menu.
- Account switching service.
- Browser-local account-history utility.
- Authentication middleware.
- Tests.
- Database migrations, if necessary.

Use the existing architecture and naming conventions.

Do not introduce unnecessary packages.

Do not duplicate user records.

Do not create separate login tables unless there is a strong technical reason.

Do not move passwords or sessions into frontend state management.

Use server-side authorization and Laravel's established authentication mechanisms.

---

# 14. TESTING REQUIREMENTS

Test the feature with multiple authorized and unauthorized accounts.

## Employee login

1. Active employee can find their account by Kanji.
2. Active employee can find their account by hiragana.
3. Active employee can find their account by furigana.
4. Active employee can find their account by email local part.
5. Active employee can find their account by employee ID.
6. Employee can log in using the selected account and correct password.
7. Incorrect password is rejected.
8. Disabled employee cannot log in.
9. Unknown employee cannot create an account through login.
10. An employee cannot authenticate through the email-login endpoint.

## Smart account selection

11. Most frequently used local account is ranked appropriately.
12. Most recently used account is ranked appropriately.
13. Remembered account appears in the correct section.
14. Successful login updates browser-local account history.
15. Failed login does not update successful-login ranking.
16. Removed or disabled accounts disappear from selectable results.
17. Clearing account history works.
18. Modifying localStorage cannot grant account access.

## Browser password manager

19. Browser recognizes the employee login form.
20. Browser can offer to save credentials where supported.
21. Browser can autofill saved employee credentials where supported.
22. Selected account and autofilled credentials work together correctly.
23. Application never stores raw passwords in browser storage.
24. Password-manager behavior is tested in Chrome and Edge, with additional supported browsers where available.

## Account switching

25. Employee can open Switch Account from their profile.
26. Employee can select another authorized account.
27. Switching requires authentication of the target account.
28. Wrong target password is rejected.
29. Successful switching applies the target user's permissions.
30. The previous session cannot be used to bypass target authentication.
31. Session ID is regenerated correctly.
32. Old authorization state does not leak into the new account.

## Super Admin

33. Super Admin can log in using registered email and password.
34. Ordinary employees cannot use Super Admin email login.
35. Ordinary administrators cannot use Super Admin email login without the required role.
36. Changing frontend values or manually manipulating HTTP requests cannot bypass role checks.
37. Existing Super Admin MFA and permission rules remain enforced.

## Regression testing

38. Existing ERP login behavior works as intended.
39. Logout works.
40. Session timeout works.
41. Existing password reset behavior remains functional.
42. Existing account-management operations remain functional.
43. Existing authorization and Filament panel access remain correct.

Add automated tests wherever practical.

Do not run destructive tests against production.

---

# 15. IMPLEMENTATION PHASES

Work incrementally.

### Phase 1 — Authentication Audit

Inspect existing login and authentication mechanisms.

Identify:

- Current login identifier.
- Existing roles.
- Super Admin identification.
- User Management structure.
- Session behavior.
- MFA requirements.
- Password-manager compatibility.
- Existing login routes and middleware.

Prepare an implementation plan.

### Phase 2 — Employee Selector

Implement:

- Searchable employee selector.
- Kanji and hiragana search.
- Furigana search.
- Email local-part search.
- Employee ID search.
- Efficient result rendering.

### Phase 3 — Smart Local Account History

Implement:

- Recent accounts.
- Frequently used accounts.
- Remembered accounts.
- Local ranking.
- Clear/remove history.
- Invalid account cleanup.

Store identifiers and minimal metadata only.

### Phase 4 — Secure Employee Authentication

Implement the selected-account/password flow.

Preserve existing password verification, session security, authentication guards and authorization.

### Phase 5 — Browser Password Manager

Implement native form compatibility and browser autofill support.

Test actual save and autofill behavior.

Never save passwords in application-managed storage.

### Phase 6 — Super Admin Login

Implement the separate email login route with strict server-side Super Admin role enforcement.

### Phase 7 — In-App Account Switching

Integrate the account switcher into the profile menu.

Implement secure reauthentication, session handling and permission refresh.

### Phase 8 — User Management Integration

Add furigana and other necessary searchable fields only where missing.

### Phase 9 — Security, Performance and Regression Testing

Run the entire test suite and verify all security boundaries.

---

# 16. DEFINITION OF DONE

The feature is complete only when:

- Only administrator-created eligible accounts can log in.
- Ordinary employees use account selection and password.
- Employee search supports Kanji, hiragana, furigana, email local part and ID.
- The list prioritizes frequently and recently used accounts.
- Browser-local account history works reliably.
- Browser password managers can save and autofill credentials where supported.
- The application never stores plaintext passwords or session tokens in browser storage.
- Super Admin email login is strictly role-restricted on the backend.
- Employees can switch accounts from their profile.
- Switching requires authentication of the target account.
- Session security and permissions remain correct.
- Existing ERP authentication and functionality are not broken.
- Automated tests pass.
- Actual browser tests have been performed.

---

# 17. FINAL INSTRUCTIONS

Follow these rules:

1. Inspect existing authentication before changing it.
2. Do not rebuild the authentication system unnecessarily.
3. Preserve all existing user accounts and password hashes.
4. Do not reset employee passwords.
5. Do not store passwords in browser storage.
6. Do not weaken MFA, CSRF, session security or existing authorization.
7. Enforce every role restriction on the backend.
8. Do not trust browser-local account history.
9. Do not allow account switching without target-account authentication.
10. Do not break existing password reset and logout functionality.
11. Do not create fake UI interactions.
12. Use safe, backward-compatible database migrations.
13. Measure actual search and login performance.
14. Test all critical authentication scenarios.
15. Do not stop after producing an audit report. Implement and verify the feature.

At completion, provide a report containing:

- Existing authentication behavior.
- Changes made.
- New and updated database fields.
- New routes and services.
- Account-search implementation.
- Account-ranking algorithm.
- Browser storage schema.

- Password-manager compatibility results.
- Super Admin role enforcement.
- Account-switching security.
- Automated test results.
- Browser testing results.
- Performance measurements.
- Deployment instructions.
- Any remaining limitations.

**Final objective:** Create an extremely simple and fast login experience where employees can select their own account, enter their password and access the ERP. Returning employees should see their usual accounts immediately, browser password managers should make password entry convenient, and account switching should be nearly effortless without sacrificing security.
