# Partner Portal (business module)

取引先ポータル: customers' and suppliers' own portal (/partner, はじめてご利用の方 self-registration PP-14) — a simple ホーム (お知らせ, メッセージ; PP-13), 納品書, 請求書 (買掛), 納品実績・入金状況 (売掛), 注文状況 (hidden for now), お知らせ, 通知 and one message chat with the company; staff side 取引先ポータル管理 in /erp

- Slug: `partner-portal` · Host panel: `erp` · Toggle: `MODULE_PARTNER_PORTAL_ENABLED`
- Business rules: link the SYSTEM_BRAIN rule IDs (BR-xx) this module implements.

| Folder | Put here |
|---|---|
| `Domain/` | Pure business rules: value objects, enums, calculators (no framework, no DB) |
| `Application/` | Use cases / actions orchestrating domain + persistence (one class per action) |
| `Models/` | Eloquent models |
| `Database/Migrations`, `Database/Seeders` | Schema and reference data |
| `Filament/Resources`, `Pages`, `Widgets` | UI — auto-discovered into the `erp` panel. App screens extend `Modules\Core\Filament\AppResource` (see docs/permissions.md) |
| `Tests/Unit`, `Tests/Feature` | Pest tests |
