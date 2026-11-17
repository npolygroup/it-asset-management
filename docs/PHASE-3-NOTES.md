# Phase 3 — Master Data

## What was built

| Module | Who (default roles) | Notes |
|---|---|---|
| **Organizations** | Super Admin | Code, name, contact details, logo (PNG/JPG ≤ 1 MB, used on printed forms). Deactivate only, never deleted. |
| **Units** | Super Admin, Org Admin (own organizations only) | Head office / unit / factory / branch. Code unique per organization. Deactivate only. |
| **Departments** | Super Admin, Org Admin, Unit Admin | Organization-wide. Can be deleted only when unused. |
| **Employees** | Officer and above (view/create/edit); Unit Admin and above (transfer, status) | List with filters, create, edit, detail page, transfer with history, resignation / termination / leave. |
| **Employee lookup + "Create New Employee"** | anyone with `employee.view` | Reusable `<x-employee-lookup>` widget (already used in the user form; Phase 5 adds it to handover/takeover). |
| **Device categories** | IT Manager and above | Serialized vs quantity-tracked, spec fields, sort order. Tracking type is locked once in use. |
| **Accessories** | IT Manager and above | Charger, cables … (recorded per device on handover/takeover). |
| **Suppliers** | IT Manager and above | Purchase and repair vendors. Can be deleted only when unused. |

Key files:
- `app/Contracts/EmployeeDirectory.php`: the integration contract
- `app/Services/Employee/MockEmployeeDirectory.php`: **current driver**, reads `database/mock/employee-directory.json`
- `app/Services/Employee/HttpEmployeeDirectory.php`: real API driver, ready for `EMPLOYEE_API_DRIVER=http`
- `app/Services/Employee/EmployeeService.php`: lookup, import, create, update, transfer, status
- `resources/views/components/employee-lookup.blade.php` + `resources/js/employee-lookup.js`: the lookup widget
- Controllers in `app/Http/Controllers/Master/`, requests in `app/Http/Requests/Master/`, policies in `app/Policies/`

## Employee lookup flow

`GET /employees/lookup?code=…` (throttled 60/min) returns one of:

| status | Meaning | UI |
|---|---|---|
| `found` | In local DB and in your scope, or just imported from the directory | Employee card filled in (name, designation, department, unit, email, phone, PABX, floor, IP) |
| `not_found` | Unknown everywhere | **"Employee Not Found"** + **Create New Employee** pop-up. On save, the new employee is selected automatically |
| `prefill` | Directory knows them but their unit could not be matched | Create pop-up opens pre-filled. Pick the unit and save |
| `forbidden` | Exists in a unit you cannot access | Message only, no details revealed |
| `unavailable` | Directory timeout / error | Warning + manual Create option |

Directory hits are cached (`EMPLOYEE_API_CACHE_MINUTES`, default 30); misses are not cached.

### Mock data (current)

Edit `database/mock/employee-directory.json` to add test employees. Its organization/unit codes match the dev data (`110`, units `HO`, `125` Tongi Factory, `180` Bhaluka Factory). Try these codes as a user with access to Tongi Factory only:

| Code | Result |
|---|---|
| `7004`, `7007` | imported from the mock directory (Tongi Factory) |
| `7001`, `7005` | forbidden (Head Office) |
| `7003`, `7006` | forbidden (Bhaluka Factory) |
| `7008` | prefill (unit code `WH9` doesn't exist) |
| `9999` | simulated directory outage → unavailable |
| anything else | not found → Create New Employee |

### Switching to the real HR API later

Set in `.env`: `EMPLOYEE_API_DRIVER=http`, `EMPLOYEE_API_URL=https://hr.example/api`, `EMPLOYEE_API_TOKEN=…`

Expected: `GET {URL}/employees/{code}` with `Authorization: Bearer {token}` → `404` when unknown, or `200` with (optionally wrapped in `data`):

```json
{ "employee_id": "6586", "name": "…", "designation": "…", "organization_code": "110", "unit_code": "HO",
  "department_code": "IT", "department_name": "IT & MIS", "email": "…", "mobile": "…", "pabx": "…",
  "floor": "…", "joining_date": "2024-01-15" }
```

If the real API uses different field names, change only `App\DTO\EmployeeData::fromArray()`. The organization/unit codes in the API must match the codes entered under **Organizations** and **Units**.

## Test it

```bash
php artisan test        # 79 tests
```

Manual checks:
1. As `itofficer`: **Employees → New employee**. Only Unit 1 is offered; departments follow the unit's organization.
2. As `superadmin`: **Users → New user → Linked employee**. Type `7004` → imported; type `5555` → *Create New Employee* → save → it is selected.
3. Employee page → **Transfer** to another unit; the history appears on the page. Holding devices blocks transfers (Phase 5 makes this testable from the UI).
4. **Change status → Resigned** requires a last working day.
5. **Device Categories → edit a category in use** → the "Serialized" checkbox cannot be changed.

## Security notes

- Organization/unit/department ownership is never taken from the browser. Employees get their organization from the chosen unit, and the unit must be in the user's scope. A forged `organization_id` is ignored and covered by a test.
- Out-of-scope employees and departments return **404** (scoped route binding). The lookup reveals only that the code exists, never details.
- The lookup endpoint validates the code format and is rate-limited. The HTTP driver logs only the status code, never the token or response body.
- Logo uploads accept raster images only (SVG rejected: it can carry script), get a random file name, and are size- and dimension-limited.
- Master data that history refers to cannot be hard-deleted. Organizations and units are deactivate-only; departments, categories, suppliers and accessories are deletable only when unused.

## Note about your local data

The organization codes were changed in the UI to `110` and `210`, so:
- `DemoDataSeeder` now detects customised organizations and **skips** itself instead of re-creating `NPG`/`DEMO`.
- The mock directory fixture now uses organization code `110`.
- **Do not run `php artisan migrate:fresh --seed` on the dev database** unless you intend to wipe what you entered.

## Next: Phase 4 — IT Asset Management

Device registration (auto asset IDs from organization + category code), device list with filters, device details, image/invoice uploads (private storage), status management (lost/damaged/retired/disposed), item stock receive/adjust, and the asset history ledger.
