# Phase 7 — Security hardening & testing

## What changed

| Area | Change | Where |
|---|---|---|
| Content-Security-Policy | New nonce-based policy on every page. Only our own bundle and `<script nonce>` blocks run; inline handlers, injected scripts, plugins, framing and off-site form posts are blocked. | `app/Http/Middleware/SecurityHeaders.php` |
| Inline handlers removed | `onchange` / `onclick` replaced by `data-autosubmit`, `data-per-page` (handled in `resources/js/app.js`) and `data-print` (a small nonce script on the print pages). | stock list, table footer, print pages |
| More headers | `Cross-Origin-Opener-Policy: same-origin`; stricter `Permissions-Policy`. | same middleware |
| Session cookie | `secure` now defaults to **on when `APP_ENV=production`** (override with `SESSION_SECURE_COOKIE`). | `config/session.php` |
| Private files | Turned off Laravel 12's built-in `/storage/{path}` route for the private disk. Attachments are served only by `AttachmentController`, after a policy check. | `config/filesystems.php` |
| Upload rate limit | Routes that accept files allow 30 uploads per user per minute (`ITAMS_UPLOADS_PER_MINUTE`). | `AppServiceProvider`, `routes/web.php` |
| N+1 fix | The Users list ran ~6 queries per row (one for each permission check). It now runs a fixed number. | `User::canSeeUser()`, `UserPolicy` |
| Indexes | `devices.status`, `devices.purchase_date`, `employees(status, end_date)`, `device_maintenance.sent_at`, `asset_histories.occurred_at` (used by Super Admin and report filters). Adds indexes only. | migration `2026_11_16_200000_…` |

**Trade-off:** the CSP allows `'unsafe-eval'`, because Alpine.js compiles `x-*` expressions at runtime. Moving to the `@alpinejs/csp` build would remove it, but every inline Alpine expression would have to be rewritten. That isn't worth it now: no inline or injected script can run, and that is the main protection. `ITAMS_CSP_ENABLED=false` turns the header off for diagnosis only.

## New tests (151 → 189)

| Test | What it proves |
|---|---|
| `Security/RouteProtectionTest` | Goes through **every registered route**. A guest is redirected to login from all of them except `/`, `/login`, `/up`. Every signed-in route also forces the first-login password change. Private storage isn't served directly. CSRF is enforced (419). |
| `Security/AuthorizationMatrixTest` | **8 roles × 25 pages**, export, and 16 write actions. The expected result comes from `config/itams.php`, so the test fails if a controller or policy disagrees with the permission table. Also checks that each scoped role gets 403/404 for another organization's device. |
| `Security/SecurityHeadersTest` | The CSP is present and has no `unsafe-inline` for scripts. Every response gets a fresh nonce, and it matches the page's `<script>` tags. **Scans all views** for inline handlers, un-nonced scripts and `javascript:` URLs. |
| `Security/UploadThrottleTest` | The 4th upload in a minute gets 429. Another user has their own allowance. |
| `Performance/QueryCountTest` | 10 list pages and all 16 reports run the **same number of queries for 2 rows as for 12**. This found the Users N+1. Strict mode (already on outside production) catches lazy loading. This test also catches per-row `count()` / `exists()` calls. |

## Security checklist

| # | Item | Status |
|---|---|---|
| 1 | Authentication: rate limit per account+IP, temporary account lock, generic error message, login history | ✅ (Phase 2, tested) |
| 2 | Session regenerated at login; invalidated at logout; other sessions ended on password change/reset/deactivation; remember-me cookie tied to the password hash | ✅ tested |
| 3 | Password policy: 10+ characters with upper, lower, digit, symbol; forced change after reset | ✅ tested |
| 4 | Authorization: every route requires auth; permission and policy on every action; role levels stop privilege escalation | ✅ route walk + matrix |
| 5 | Data isolation: global scope by organization/unit; another unit's records → 404; report filters can only narrow results | ✅ tested |
| 6 | CSRF on every state-changing request | ✅ tested |
| 7 | XSS: Blade escaping everywhere (only `{!! !!}` is the static icon set); CSP as a second layer | ✅ reviewed + scan test |
| 8 | SQL injection: queries are bound; the raw SQL fragments contain only code constants (enum values, fixed table names) | ✅ reviewed |
| 9 | Mass assignment: strict mode rejects unknown or non-fillable attributes; protected columns are ignored | ✅ tested |
| 10 | Uploads: extension allow-list plus content sniffing; stored on the private disk under random names; extension taken from the detected type; served with `nosniff` and a sandbox CSP; size limits; rate limit | ✅ tested |
| 11 | Spreadsheet formula injection in Excel exports | ✅ (Phase 6, tested) |
| 12 | Headers: CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy, COOP, `no-store` on signed-in pages, HSTS in production | ✅ tested (HSTS: Phase 8) |
| 13 | Cookies: HttpOnly, SameSite=Lax, Secure in production | ✅ |
| 14 | Audit trail: activity log for admin, asset and export actions, with IP and user agent | ✅ |
| 15 | Dependencies: `composer audit` and `npm audit` | ✅ 0 advisories (2026-11-16) |
| 16 | Production config: `APP_DEBUG=false`, HTTPS, cached config | ⏳ Phase 8 |

Known and accepted: someone who knows a username can lock that account for 15 minutes by failing the login 10 times. This is the usual trade-off of an account lock, and every attempt is recorded in login history.

## Notes from this session

- MariaDB had stopped (killed, not a clean shutdown), and that made the test run hang. I started it again with `mysqld --standalone`. If you use the XAMPP control panel, start MySQL from there next time.
- `npm run build` was re-run because `app.js` changed. If you use `npm run dev`, the CSP allows the Vite dev server automatically.

## Test it

```bash
php artisan test    # 189 tests
```

1. Open any page → DevTools → Console: there should be no CSP errors. Network → the page response has a `Content-Security-Policy` header.
2. Item stock → change the unit filter or tick "Only at or below reorder level": the list reloads (this used to be an inline handler).
3. Any list → "Rows per page": the list reloads with the new size.
4. A handover → Print → the **Print** button opens the print dialog.
5. Visit `/storage/attachments/x` while signed in → 404.

## Next: Phase 8 — Deployment

`.env.production` template, `APP_DEBUG=false`, HTTPS/HSTS, config/route/view caching, queue worker, scheduled warranty alerts, DB backup script plus a restore drill, log rotation, deployment guide.
