# The 10 states of every screen

User decision 2026-12-16. Every screen handles the states below through one shared Core part per state; a module never
builds its own. Tests: `modules/Core/Tests/Feature/UxStatesTest.php`, `modules/Core/Tests/Unit/SearchCorrectionTest.php`,
`modules/Orders/Tests/Feature/OrderListStatesTest.php`, the last two tests of `PartnerPortalTest.php`.

| State | Shared part | What the user gets |
| --- | --- | --- |
| Empty | `<x-core::empty-state>` (Blade), `Concerns\Lists\ListEmptyState` (app lists), `related-table` | Why it is empty and one next step — except the dashboard cards (/erp) and the 休暇・勤怠予定 tables of 行先掲示板: a short title alone, e.g. 「この期間の売上はありません」 (user 2026-12-18: no long message there; `why` is optional). App lists: a search or 絞り込む that finds nothing shows only 「条件に合うレコードはありません」 / 「条件を解除するか、ほかの一覧に切り替えてください。」 (user 2026-12-16; no 絞り込みを解除 button, 検索を解除 for a search); an app without records 「まだレコードがありません」 + レコードを登録する; hidden by access 「表示できるレコードはありません」 + 権限を依頼する. |
| Loading | `states.js` / `states.css` ("loading: the frame at once"), `data-sfk-busy` | The frame at once, only the data after the answer (user 2026-12-16), everywhere: a page change draws the next screen's frame on the click — as it looked at the last visit in this tab (another record of the same app counts; only on a page that has every stylesheet of the page it was taken on — a dashboard's frame on /portal showed huge unstyled icons, 2026-12-18 — else the skeleton), every data text a soft bar (table cells, record values, inputs, the record title, figures), headings / labels / buttons / tabs / table headers as they are; the first time, the drawn skeleton of its kind. Inside a screen (並び替え, paging, 一覧 tabs, search, 絞り込む 適用, 全体 / 個人), started by the user: the same screen, its data as bars, until the answer is drawn (live refreshes never blank it). A dialog of the server (Filament actions): its window at once, its content when it arrives; 絞り込む opens at once with placeholder rows (its fields are fetched on hover). A pressed button shows 保存中… / 処理中…. |
| Error | `Failures`, `FailureKind`, `Resources/error-views/errors/*`, `RequestReference` | Japanese page or dialog: what failed, whose fault (入力内容 / アクセス権 / ログイン / システム側 / 外部サービス / 通信環境…), how to fix it, 再試行, and the 参照番号 (`X-Sfk-Ref`, also in the log context `ref`). Input stays. No stack trace or message, even in a Livewire response (`sfkError` JSON). |
| Offline | `states.js`, `public/sfk-sw.js`, `public/offline.html` | The screen stays with 「HH:MM 時点」. Reading and typing go on. Saves and page changes are held, never sent automatically: after reconnecting, the bar offers もう一度送信 / 送信しない. Live parts refresh. |
| Slow network | `states.js` slow panel | Real steps and seconds, never a fake %. After 5 s: 中止する, 表示件数を20件にして軽くする (lists) or バックグラウンドで続ける (saves); page changes offer 移動を中止する. |
| No results | `Domain\Search\SearchCorrection` (+ `sfkStates.correct` in the browser) | The typo fixed: 「デザインベーパー」に一致するレコードがなかったため、近い表記の「デザインペーパー」で検索しました。 with 「デザインベーパー」のまま検索する and 検索を解除 (アプリ panel: 近い名前の…を表示しています; 取引先ポータル: 近い言葉…の結果を表示しています, 検索し直す / 検索をクリア). Used by app lists, the 取引先ポータル searches (`?exact=1`) and the アプリ panel. Values come only from rows the user may see. |
| Permission denied | 403 page, `emptyRequestAccess`, `AccessRequests` | Why, and three ways on: 権限を依頼する (a 通知 to the administrators, `core.access-request`), 前の画面に戻る, ホームへ. |
| Session expired | `states.js` session timer, `core.session.keep-alive` | A warning 5 min before, with ログインを延長する. On expiry (or a 419) the unsaved input is saved as a draft first, then ログインし直す. After sign-in the draft is restored where it was, with 元に戻さない. |
| Form validation | `lang/ja/validation.php`, `states.js` validation | Every message says how to fix it (「…を入力してください（必須）。」). The field is marked `aria-invalid` and tied to its message; the first error gets focus and is read out. Values stay. |
| Success | `Filament\Support\Done` | Done (naming the record) · reassurance (saved, in 変更履歴…) · 次へ with a button where there is one (続けて登録, 詳細を表示). |

## Drafts

Kept in this browser's localStorage under `sfk-draft:<hmac of guard:user id>:<path>`. Nothing personal goes into the
key or the page settings (`<meta name="sfk-states">`). A draft is deleted when it is restored or discarded, and all of
them at ログアウト. Livewire forms are saved from their `data`; plain forms opt in with `data-sfk-draft` (e.g. the
取引先ポータル chat).

## Speed

`states.js` / `states.css` are static files with an immutable cache (`/core/states.{js,css}?v=`); they add no query.
The empty-state reason reads one `exists()` query only while a list is empty. The typo fix reads distinct values
(≤ 3,000, ≤ 4 columns) only when a search found nothing.


## Speed of clicks (2026-12-16)

Measured on the development stack (Neon in Singapore, ~80 ms a query): opening menus, the bell, the アプリ panel, row
ticks and closing dialogs took 16–180 ms in the browser — no server. What waited was the server:

| Click | Before | After |
|---|---|---|
| 削除 dialog (受注) | 12.3 s, 123 queries (the schema's foreign keys read table by table whenever the day's cache had run out) | frame at once; content 1.3 s, 11 queries → 5 (one catalog query cached until the next migration, one query for all reference counts) |
| Closing a dialog | the whole list drawn again: 2.6 s, 11 queries, and the next click waited behind it | nothing drawn again (`Core\Livewire\QuietModalClose`): 3 queries |
| ファイルに書き出す (6,919 受注) | 18.7 s, 90 queries (chunks of 500 with the list's relations) | one streamed query without relations |
| 絞り込む, first opening | the window after the data (0.5–0.9 s) | window at once with placeholder rows; data fetched on hover |
| Page change | dimmed old page, skeleton after 600 ms | the next screen's frame on the click |

Still the server's time (development only): a page or list change takes 1.9–2.9 s here, of which the database round
trips are 1.1–1.7 s — production in Tokyo next to its database pays ~1 ms a query.
