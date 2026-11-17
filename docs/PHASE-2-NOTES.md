# Phase 2 — Foundation, Authentication & Authorization

## What was built

| Area | Files |
|---|---|
| Full database schema (all 40 tables, incl. stock tables) | `database/migrations/*` |
| Models + relationships for every table | `app/Models/*` |
| Enums (statuses, conditions, events) | `app/Enums/*` |
| Data isolation: per-user scope + global query scope | `app/Services/Access/AccessScope.php`, `app/Models/Scopes/ScopedToUserAccess.php`, `app/Models/Concerns/BelongsToAccessScope.php` |
| Append-only ledgers, user stamps | `app/Models/Concerns/AppendOnly.php`, `RecordsUserstamps.php` |
| RBAC config (permissions, 8 system roles, menu) | `config/itams.php` |
| Login (rate limit, account lockout, login history), logout, forced password change | `app/Services/Auth/LoginService.php`, `app/Http/Controllers/Auth/*` |
| Middleware: active-user check, password-changed gate, security headers | `app/Http/Middleware/*`, `bootstrap/app.php` |
| User management (CRUD, roles, unit/org access, activate, reset password, login history) | `app/Services/Admin/UserService.php`, `app/Http/Controllers/Admin/UserController.php`, `app/Policies/UserPolicy.php` |
| Role & permission management | `app/Services/Admin/RoleService.php`, `RoleController.php`, `RolePolicy.php` |
| Activity log viewer | `app/Http/Controllers/Admin/ActivityLogController.php` |
| Layout + reusable components | `resources/views/components/{layouts,ui}/*`, `sidebar`, `header`, `breadcrumb`, `icon` |
| Seeders (roles, NPG org + 6 units + departments, device categories, super admin, mock demo data) | `database/seeders/*` |
| Tests (40) | `tests/Feature/{Auth,Access,Admin,Database}/*` |

## Run it locally

```bash
# XAMPP: start MySQL from the XAMPP control panel first
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate   # first time only; then set DB_* and ITAMS_* values
php artisan migrate:fresh --seed                   # prints the Super Admin temporary password if ITAMS_SUPERADMIN_PASSWORD is empty
php artisan serve                                  # http://localhost:8000
```

Demo logins (local only, created when `ITAMS_DEMO_PASSWORD` is set in `.env`):

| Username | Role | Access |
|---|---|---|
| `orgadmin` | Organization Admin | all units of National Polymer Group |
| `unitadmin` | Unit Admin | Unit 1 |
| `itmanager` | IT Manager | Head Office + Unit 1 |
| `itofficer` | IT Officer | Unit 1 |
| `auditor` | Auditor | Head Office |
| `reportviewer` | Report Viewer | Head Office |
| `employee` | Employee | none (own devices only) |
| `demoadmin` | Unit Admin | Demo Subsidiary (mock second organization) |

## Test it

```bash
php artisan test          # uses the itams_testing database (phpunit.xml)
```

Manual checks:
1. Log in as `unitadmin`. **Users** lists only Unit 1 users; Head Office-only users and the demo subsidiary are hidden.
2. As `unitadmin`, create a user and try to tick a role at or above Unit Admin. Those roles are not offered, and a forged POST is rejected.
3. Open `/admin/users/{id}` for a user of another unit → 403.
4. Log in as `superadmin` with the temporary password → you are forced to change it.
5. Enter a wrong password 5 times → login is throttled; 10 failures lock the account for 15 minutes.
6. Deactivate a user while they are logged in → their next request signs them out.

## Security notes for this phase

- **Scope is server-side only.** Lists, route-model binding and counts all go through `AccessScope`. The browser never sends a trusted `unit_id`.
- **Privilege escalation is blocked** in `UserService`/`RoleService`, not just hidden in the UI. Users can only grant roles below their own level, units inside their scope, and permissions they hold. Nobody can edit their own roles or access.
- **Mass assignment:** security columns (`is_active`, `must_change_password`, `status`, `asset_code`, …) are not fillable. `Model::shouldBeStrict()` makes violations fail loudly outside production.
- **Temporary passwords** are shown once through the session flash. The session is encrypted (`SESSION_ENCRYPT=true`) and stored in the DB.
- **Deactivate / reset / delete** removes the user's DB sessions and rotates the remember token.
- **Open items for Phase 7:** Content-Security-Policy header, `SESSION_SECURE_COOKIE=true` + HTTPS in production, optional `Password::uncompromised()` (needs outbound internet), and the PHP `zip`, `gd` and `intl` extensions (needed for Excel export in Phase 6).

## Next: Phase 3 — Master data

Organizations, units, departments, employees (CRUD, transfer, resignation), the mock employee directory with the "Employee not found → create" flow, device categories, suppliers and accessories.
