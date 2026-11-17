# ITAMS — Phase 1: Architecture & Database Design

**Project:** Enterprise IT Asset Management System (National Polymer Group PLC — Department of IT & MIS)
**Status:** Approved 2026-11-15 with the decisions below. Phase 2 implemented (see `PHASE-2-NOTES.md`).
**Date:** 2026-11-15

> **Decisions (answers to the open questions in section 7):**
> 1. **No approval workflow for now.** Handover/takeover status is `draft → completed` (or `cancelled`). Completing applies the device changes immediately. The approval columns and the `handover.approve`/`takeover.approve` permissions were dropped.
> 2. **Employee API: mock data.** `EMPLOYEE_API_DRIVER=mock` until the real API spec is available.
> 3. **Database:** stays compatible with both MySQL 8 and MariaDB.
> 4. **No signature capture.** An optional signed-copy upload is kept (`attachments`, category `signed_form`).
> 5. **Stock levels: yes.** Added `item_stocks` (quantity per unit and non-serialized category) and an append-only `stock_movements` ledger, plus `stock.view`/`stock.manage` permissions.
> 6. **Mock data for now.** `DemoDataSeeder` (local only) creates a demo second organization, mock employees and one demo login per role.
>
> Where the text below still mentions approval or signatures, these decisions take precedence.

---

## 0. Inputs and environment findings

**Sources used:** the master requirements prompt, the paper *IT Device Hand Over Form*, and the screenshots of the existing prototype (Hand Over, Dashboard, Users).

**What the paper form and prototype add to the prompt** (these are in the design):

| Source | Requirement |
|---|---|
| Paper form | Employee header fields **PABX, Floor, IP Address, End of Date**. These go on `employees` and are snapshotted on each handover. |
| Paper form | Item lines are *Name of Item / Product Description / Model / Qty / Remarks*. Items such as **Laptop Bag** and **Pen Drive** are quantity lines with no serial number, so the design supports **non-serialized items**. |
| Paper form | *Handed over by* / *Received by* signature lines. The printable document copies this layout and logo. |
| Prototype | Workflow tabs **Incomplete / Inprocess / Approved / Rejected**, which means handovers and takeovers go through an approval workflow (see Open Question 1). |
| Prototype | **Working Place/Zone** on users/employees. |

**Local environment** (checked on this machine):

| Tool | Version | Impact |
|---|---|---|
| PHP | 8.2.12 | **Laravel 12** (needs PHP ≥ 8.2). Laravel 13 needs PHP 8.3, so it can't run on this machine. |
| DB | **MariaDB 10.4** (XAMPP) | The prompt targets MySQL 8. The schema below works on both: no MySQL-8-only features, and the uniqueness rule uses a *stored generated column* instead of a partial index. Production should run MySQL 8.0+ or MariaDB 10.6+. |
| Composer | 2.5.5 | OK |
| Node | 22 | OK (Vite + Tailwind build) |

---

## 1. System Architecture

### 1.1 Layered architecture

```
┌──────────────────────────────────────────────────────────────────────────┐
│ Presentation   Blade views + reusable <x-*> components, Tailwind, Alpine │
│                Fetch API for lookups (employee search, device picker)    │
├──────────────────────────────────────────────────────────────────────────┤
│ HTTP           Routes (web.php, grouped by module)                       │
│                Middleware: auth, active-user, password-changed,          │
│                            throttle, security-headers, permission:*      │
│                FormRequests (validation + authorize())                   │
│                Thin Controllers                                          │
├──────────────────────────────────────────────────────────────────────────┤
│ Authorization  Policies (per model)  +  AccessScope service              │
│                (resolves allowed organization_ids / unit_ids per user)   │
├──────────────────────────────────────────────────────────────────────────┤
│ Domain         Services: HandoverService, TakeoverService,               │
│                DeviceService, MaintenanceService, EmployeeService,       │
│                ReferenceNumberGenerator, AssetHistoryRecorder,           │
│                DashboardService, ReportService                           │
│                Contracts: EmployeeDirectory (external API abstraction)   │
│                Enums: DeviceStatus, DeviceCondition, TransactionStatus…  │
├──────────────────────────────────────────────────────────────────────────┤
│ Persistence    Eloquent models + Global Scope `ScopedToUserAccess`       │
│                DB transactions + row locks for every state change        │
├──────────────────────────────────────────────────────────────────────────┤
│ Integration    HttpEmployeeDirectory (Laravel HTTP client, timeout,      │
│                retry, cache)  ·  Notifications (mail + database)         │
│                Laravel Excel  ·  DomPDF                                  │
└──────────────────────────────────────────────────────────────────────────┘
```

### 1.2 Packages

| Purpose | Package |
|---|---|
| RBAC | `spatie/laravel-permission` (provides `roles`, `permissions`, `model_has_*`, `role_has_permissions`) |
| Audit log | `spatie/laravel-activitylog` (table renamed to `activity_logs`) |
| Excel export | `maatwebsite/excel` |
| PDF | `barryvdh/laravel-dompdf` |
| Auth scaffolding | Custom login (no public registration), based on Laravel's built-in auth + `RateLimiter` |
| Frontend | Tailwind CSS 4, Alpine.js, Chart.js (all bundled through Vite, nothing loaded from a CDN) |
| Tests | Pest (feature + unit) |

### 1.3 Multi-organization data isolation (the core security mechanism)

Isolation is enforced at **four layers**. The frontend is never trusted.

1. **`AccessScope` service** is resolved once per request and returns the set of `organization_id`s and `unit_id`s the user may access:
   - Super Admin → all
   - Organization Admin → every unit of the organizations in `organization_user`
   - Unit-scoped roles (Unit Admin, IT Manager, IT Officer, Auditor, Report Viewer) → units in `user_unit_access`
   - Employee → only records where `employee_id` equals their own linked employee
2. **Global Eloquent scope `ScopedToUserAccess`** is applied to every tenant-owned model (Device, Employee, Handover, Takeover, DeviceAssignment, DeviceMaintenance, AssetHistory, Department). Every query, including **route-model binding**, is filtered automatically. A record ID from another unit returns **404**, which closes IDOR. Bypassing the scope requires an explicit `withoutGlobalScope()` call, allowed only in console jobs.
3. **Policies** re-check `organization_id`/`unit_id` against `AccessScope` and check the specific permission (e.g. `handover.approve`).
4. **FormRequests** validate that any submitted `organization_id`/`unit_id`/`department_id`/`device_id`/`employee_id` falls inside the user's scope (`Rule::in($scope->unitIds())`). Unit-scoped users with a single unit have it **set on the server** and the field is ignored. Ownership on transactions is copied from the device/employee record, never from the request.

### 1.4 Transaction safety (handover example)

```
DB::transaction(function () {
    lock devices      → SELECT … FOR UPDATE  (all selected device_ids)
    verify            → every device status = available, not retired/disposed,
                        within user scope, not on another open handover
    reference number  → ReferenceNumberGenerator (row lock on document_sequences)
    insert            → handovers, handover_items, device_assignments,
                        device_assignment_accessories
    update            → devices.status = assigned, current_employee_id
    append            → asset_histories (one per device), activity_logs
});
```

The database is a second line of defence: `device_assignments.active_device_id` is a **unique stored generated column**, `IF(returned_at IS NULL, device_id, NULL)`. Even a race that slips past the application lock cannot create two active assignments for the same device (Business Rule 1). In the same way, `takeover_items.device_assignment_id` is **unique**, so an assignment cannot be taken over twice (Rule 15).

### 1.5 Employee API integration

```
interface EmployeeDirectory { public function findByCode(string $code): ?EmployeeData; }

HttpEmployeeDirectory   — Laravel HTTP client; base URL/token from .env;
                          timeout 5s, connectTimeout 3s, retry(2, 200ms) on
                          connection errors only; response mapped to an
                          EmployeeData DTO; cached 30 min per employee code.
NullEmployeeDirectory   — used when EMPLOYEE_API_ENABLED=false (local DB only).
```

Lookup flow (`GET /employees/lookup?code=6586`, throttled to 30/min per user):

1. Validate the code format on the server (`regex:/^[A-Za-z0-9\-]{1,30}$/`).
2. Check the local `employees` table first (within the user's scope).
3. If not found locally, or the record is stale, call the API → **upsert** into `employees` (`source = api`, `api_synced_at`). `employee_code` is unique, so there are no duplicates.
4. API returns nothing → respond `{found:false}`. The UI shows **"Employee Not Found – Create New Employee"**, which opens a modal with the employee form. On save the new employee is selected automatically in the handover/takeover form, without leaving the page or losing entered lines.
5. API timeout or 5xx → the user sees "Employee directory unavailable – enter details manually". The error is logged with the code only (no PII, no token).

Secrets stay in `.env` (`EMPLOYEE_API_URL`, `EMPLOYEE_API_TOKEN`) and are read through `config/services.php`. They are never sent to the browser.

---

## 2. ER Diagram

```mermaid
erDiagram
    organizations ||--o{ units : has
    organizations ||--o{ departments : has
    organizations ||--o{ organization_user : ""
    users ||--o{ organization_user : ""
    users ||--o{ user_unit_access : ""
    units ||--o{ user_unit_access : ""
    users ||--o{ login_histories : ""
    users }o--o| employees : "linked to"

    organizations ||--o{ employees : employs
    units ||--o{ employees : ""
    departments ||--o{ employees : ""
    employees ||--o{ employees : "reports to"
    employees ||--o{ employee_transfers : ""

    device_categories ||--o{ devices : classifies
    suppliers ||--o{ devices : supplies
    organizations ||--o{ devices : owns
    units ||--o{ devices : located
    departments ||--o{ devices : ""
    employees ||--o{ devices : "current holder"

    employees ||--o{ handovers : receives
    handovers ||--|{ handover_items : contains
    devices ||--o{ handover_items : ""
    device_categories ||--o{ handover_items : ""

    handover_items ||--|| device_assignments : creates
    devices ||--o{ device_assignments : ""
    employees ||--o{ device_assignments : holds
    device_assignments ||--o{ device_assignment_accessories : bundles
    device_accessories ||--o{ device_assignment_accessories : ""

    employees ||--o{ takeovers : returns
    takeovers ||--|{ takeover_items : contains
    device_assignments ||--o| takeover_items : "closed by"

    devices ||--o{ device_maintenance : ""
    takeover_items ||--o| device_maintenance : "may open"
    devices ||--o{ asset_histories : "lifecycle"

    handovers ||--o{ attachments : "polymorphic"
    takeovers ||--o{ attachments : ""
    devices ||--o{ attachments : ""
```

**Assignment lifecycle (the key relationship):**

```
Handover HO-2026-000014 ──► handover_item #1 (Laptop NPL-LAP-000231)
                                  │
                                  ▼
                       device_assignment #88  assigned_at=2026-11-15, returned_at=NULL  (ACTIVE)
                                  │
Takeover TO-2026-000003 ──► takeover_item #5  → device_assignment #88 returned_at=2027-03-01 (CLOSED)
                                  │
                                  └─► devices.status = available | under_maintenance
```

Assignments are **never deleted or overwritten**. Each holding period is its own row, so the full chain of holders is: `device → device_assignments ORDER BY assigned_at`.

---

## 3. Database Table Structure

Conventions: `id` BIGINT UNSIGNED PK; FKs `RESTRICT` on delete unless stated (this prevents orphans and stops history from being deleted); `utf8mb4_unicode_ci`; all money as `DECIMAL(14,2)`; enums are stored as `VARCHAR(30)` backed by PHP enums (easier to extend than MySQL ENUM); `created_by`/`updated_by` FK → `users`.
**Soft deletes** are used only on master data (organizations, units, departments, users, employees, device_categories, suppliers, devices). Transaction and history tables are **never** deleted.

### 3.1 Organization structure

**organizations**
| Column | Type | Notes |
|---|---|---|
| code | varchar(20) | **unique**, e.g. `NPG` |
| name | varchar(150) | |
| short_name, address, phone, email | | nullable |
| logo_path | varchar(255) | used on printed forms |
| is_active | bool | default true |
| timestamps, deleted_at | | |

**units** — `organization_id` FK, `code` (unique per org), `name`, `type` (`head_office`, `unit`, `factory`, `branch`), `address`, `is_active`, timestamps, soft delete.
Indexes: `UNIQUE(organization_id, code)`.

**departments** — `organization_id` FK, `code`, `name`, `is_active`, timestamps, soft delete. `UNIQUE(organization_id, code)`.
*Departments are organization-wide (IT, Accounts, HR…) and shared across that organization's units. Employees and devices carry both `unit_id` and `department_id`.*

### 3.2 Users, access and security

**users**
| Column | Type | Notes |
|---|---|---|
| name | varchar(150) | |
| username | varchar(50) | **unique**, login identifier |
| email | varchar(150) | **unique** |
| password | varchar(255) | bcrypt/argon via `Hash` |
| employee_id | FK employees | nullable, **unique** (a user may be an employee) |
| is_active | bool | inactive users cannot log in |
| must_change_password | bool | forced change after admin reset |
| password_changed_at, last_login_at | timestamp | |
| last_login_ip | varchar(45) | IPv6 safe |
| remember_token, timestamps, deleted_at | | |

**organization_user** — `user_id`, `organization_id`, `granted_by`, `created_at`. PK `(user_id, organization_id)`. Cascade delete with user.
**user_unit_access** — `user_id`, `unit_id`, `granted_by`, `created_at`. PK `(user_id, unit_id)`. Cascade delete with user.

**roles / permissions / model_has_roles / model_has_permissions / role_has_permissions** — Spatie schema, plus two columns on `roles`:
- `level` TINYINT: rank used to **prevent privilege escalation**. A user may only create, edit or assign roles with `level` < their own highest level, and may only grant permissions they themselves hold.
- `is_system` bool: the 8 built-in roles cannot be deleted or renamed.

**login_histories** — `user_id` (nullable for unknown usernames), `identifier` (attempted username), `ip_address`, `user_agent` (varchar 255), `event` (`login`, `failed`, `locked_out`, `logout`), `created_at`. Index `(user_id, created_at)`, `(ip_address, created_at)`.

**password_reset_tokens, sessions** — Laravel defaults (`sessions` uses the database driver so active sessions can be revoked when a user is deactivated).

### 3.3 Employees

**employees**
| Column | Type | Notes |
|---|---|---|
| employee_code | varchar(30) | **unique**. The "Employee ID" (e.g. `6586`) |
| name | varchar(150) | |
| designation | varchar(100) | |
| organization_id, unit_id | FK | required |
| department_id | FK | nullable |
| reporting_manager_id | FK employees | nullable, self-reference |
| email | varchar(150) | nullable, indexed |
| mobile | varchar(20) | |
| pabx | varchar(20) | from paper form |
| floor | varchar(30) | from paper form |
| working_zone | varchar(100) | from prototype |
| ip_address | varchar(45) | from paper form |
| joining_date, end_date | date | `end_date` = "End of Date" on form |
| status | varchar(20) | `active`, `on_leave`, `transferred`, `resigned`, `terminated` |
| source | varchar(10) | `api` / `manual` |
| api_synced_at | timestamp | nullable |
| created_by, updated_by, timestamps, deleted_at | | |

Indexes: `(organization_id, unit_id, status)`, `(department_id)`, `FULLTEXT(name)` is optional, skip on MariaDB 10.4 InnoDB if search uses `LIKE`.

**employee_transfers** — `employee_id`, `from_organization_id`, `from_unit_id`, `from_department_id`, `to_organization_id`, `to_unit_id`, `to_department_id`, `effective_date`, `reason`, `created_by`, `created_at`. Append-only history of transfers. A transfer is **blocked** while the employee still holds devices from the source unit, unless the user ticks "devices move with employee", which updates device ownership and writes history.

### 3.4 Device master data

**device_categories**
| Column | Notes |
|---|---|
| code | **unique**, also the asset-code prefix, e.g. `LAP`, `DSK`, `MON` |
| name | **unique** |
| is_serialized | `true` = each unit is a registered device with its own status (Laptop, Desktop, Monitor). `false` = quantity item handed over by count (Laptop Bag, Pen Drive) |
| has_specs | show Processor/RAM/Storage/OS fields |
| sort_order, is_active, timestamps, deleted_at | |

Seeded from the prompt list plus the paper-form items (Full Set PC, Laptop Bag, Pen Drive, Modem, Ex-HDD/Ex-ROM).

**suppliers** — `name` (unique), `contact_person`, `phone`, `email`, `address`, `is_active`, timestamps, soft delete.

**devices**
| Column | Type | Notes |
|---|---|---|
| asset_code | varchar(30) | **unique**, auto: `NPG-LAP-000231` |
| asset_tag | varchar(50) | **unique**, nullable (physical sticker) |
| name | varchar(150) | |
| device_category_id | FK | |
| brand, model | varchar(100) | |
| serial_number | varchar(100) | **unique**, nullable (MySQL/MariaDB allow multiple NULLs in a unique index) |
| processor, ram, storage, operating_system | varchar(100) | |
| mac_address | varchar(17) | nullable |
| purchase_date | date | |
| purchase_price | decimal(14,2) | |
| invoice_no | varchar(50) | |
| warranty_start, warranty_end | date | `warranty_end` indexed for the expiry report |
| supplier_id | FK | nullable |
| organization_id, unit_id | FK | required |
| department_id | FK | nullable |
| location | varchar(150) | |
| condition | varchar(20) | `new`, `good`, `fair`, `poor`, `damaged` |
| status | varchar(20) | `available`, `assigned`, `under_maintenance`, `damaged`, `lost`, `retired`, `disposed` |
| current_employee_id | FK employees | nullable. Denormalized holder, maintained only inside handover/takeover transactions, for fast lists |
| remarks | text | |
| created_by, updated_by, timestamps, deleted_at | | |

Indexes: `(organization_id, unit_id, status)`, `(device_category_id, status)`, `(current_employee_id)`, `(warranty_end)`.
**Delete rule:** soft delete is allowed only if the device has no `handover_items`, `device_assignments` or `device_maintenance` rows. Otherwise it must be **Retired/Disposed**. This is enforced in `DevicePolicy::delete` and backed by FK `RESTRICT`.

**device_accessories** — catalog of accessories that ship with a device: `name` (unique, e.g. Charger, Power Cable, HDMI Cable), `is_active`, timestamps.

**attachments** (polymorphic, used for device image, invoice, handover signed copy, signature, takeover damage photos)
| Column | Notes |
|---|---|
| attachable_type, attachable_id | morph, indexed |
| category | `image`, `invoice`, `warranty`, `signed_form`, `signature`, `damage_photo`, `other` |
| disk, path | stored on the **private** disk (`storage/app/private`), served only through an authorized controller |
| original_name, mime_type, size_bytes, sha256 | |
| uploaded_by, created_at | |

### 3.5 Transactions

**handovers**
| Column | Type | Notes |
|---|---|---|
| reference_no | varchar(30) | **unique**, `HO-2026-000014` |
| organization_id, unit_id, department_id | FK | copied from the employee, validated against scope |
| employee_id | FK | |
| employee_snapshot | JSON | name, designation, department, email, phone, PABX, floor, IP at the time of handover. The printed form must not change if the employee record changes later |
| handover_date | date | |
| status | varchar(20) | `draft` → `pending_approval` → `approved` / `rejected`; `cancelled` (draft only) |
| handed_over_by | FK users | the authenticated user (Rule 6) |
| approved_by, approved_at, rejection_reason | | |
| acknowledged_at | timestamp | employee acknowledgement |
| acknowledgement_method | varchar(20) | `signature_pad`, `signed_copy_upload` |
| remarks | text | |
| created_by, updated_by, timestamps | | **no soft delete** |

Indexes: `(organization_id, unit_id, status)`, `(employee_id)`, `(handover_date)`.

**handover_items**
| Column | Notes |
|---|---|
| handover_id | FK, cascade |
| line_no | ordering, `UNIQUE(handover_id, line_no)` |
| device_category_id | FK |
| device_id | FK nullable. **Required** when the category is serialized |
| description | "Product Description" / configuration |
| model_name, serial_number | snapshot from device |
| quantity | `SMALLINT`, forced to 1 for serialized items |
| condition | condition at handover |
| remarks | |

`UNIQUE(handover_id, device_id)` prevents adding the same device twice.

**device_assignments** (the source of truth for "who holds what")
| Column | Notes |
|---|---|
| device_id | FK nullable (null for non-serialized quantity items) |
| device_category_id | FK |
| employee_id | FK |
| organization_id, unit_id, department_id | snapshot of where it was assigned |
| handover_id, handover_item_id | FK; `handover_item_id` **unique** |
| quantity | |
| assigned_at | date |
| returned_at | date nullable |
| status | `active`, `returned`, `lost` |
| active_device_id | **STORED GENERATED** `IF(returned_at IS NULL, device_id, NULL)`, **UNIQUE**. Enforces Rule 1 in the database |
| timestamps | no deletes ever |

Indexes: `(employee_id, status)`, `(device_id, assigned_at)`.
*Created when the handover is approved* (or on submit if approval is switched off, see Open Question 1).

**device_assignment_accessories** — `device_assignment_id` FK, `device_accessory_id` FK, `quantity`, `returned_quantity` (default 0), `missing_quantity` (default 0), `remarks`. `UNIQUE(device_assignment_id, device_accessory_id)`.

**takeovers** — same shape as `handovers` (`reference_no` `TO-2026-000003` unique, org/unit/department, `employee_id`, `employee_snapshot`, `takeover_date`, `reason` = `resignation` / `transfer` / `replacement` / `repair` / `other`, `status` workflow, `taken_over_by`, approval and acknowledgement fields, `remarks`).

**takeover_items**
| Column | Notes |
|---|---|
| takeover_id | FK, cascade |
| device_assignment_id | FK, **UNIQUE**. One takeover per assignment (Rule 15) |
| device_id | FK nullable (denormalized for reporting) |
| quantity_returned | for non-serialized items |
| return_condition | `good`, `fair`, `poor`, `damaged`, `not_returned` |
| damage_details | text |
| needs_repair | bool → opens a `device_maintenance` record |
| resulting_status | `available`, `under_maintenance`, `damaged`, `lost`. Derived from condition, editable by IT Manager |
| remarks | |

"Previous Handover Reference" is not stored again. It is read through `device_assignment → handover`.

### 3.6 Maintenance, history, logs, settings

**device_maintenance** — `reference_no` (unique, `MT-2026-000005`), `device_id`, `takeover_item_id` (nullable), `organization_id`, `unit_id`, `issue`, `supplier_id` (repair vendor), `sent_at`, `expected_return_at`, `completed_at`, `cost` decimal(14,2), `status` (`open`, `in_progress`, `completed`, `unrepairable`, `cancelled`), `status_before` (device status to restore), `resolution`, `created_by`, `updated_by`, timestamps.

**asset_histories** (append-only lifecycle ledger)
| Column | Notes |
|---|---|
| device_id | FK, indexed with `occurred_at` |
| event | `registered`, `updated`, `handed_over`, `taken_over`, `status_changed`, `maintenance_opened`, `maintenance_closed`, `transferred`, `lost`, `retired`, `disposed` |
| from_status, to_status | |
| employee_id | nullable |
| organization_id, unit_id | for scoped queries |
| reference_type, reference_id | morph to handover/takeover/maintenance |
| description | human readable |
| meta | JSON (changed fields etc.) |
| performed_by | FK users |
| occurred_at | timestamp; **no** `updated_at` |

The model throws on `update()`/`delete()`. Only `AssetHistoryRecorder` writes to it.

**activity_logs** — Spatie activitylog schema (`log_name`, `description`, `subject_*`, `causer_*`, `event`, `properties` JSON, `batch_uuid`) plus `ip_address` and `user_agent`. Records all admin actions: user/role changes, permission grants, password resets, setting changes, approvals, exports.

**system_settings** — `organization_id` (nullable = global), `group`, `key`, `value` (text), `type` (`string`, `bool`, `int`, `json`), `is_encrypted` (values encrypted with `Crypt`). `UNIQUE(organization_id, key)`. Examples: `handover.requires_approval`, `print.footer_note`, `employee_api.cache_minutes`.

**document_sequences** — `organization_id` (nullable), `type` (`asset`, `handover`, `takeover`, `maintenance`), `prefix`, `year`, `next_number`. `UNIQUE(organization_id, type, year)`. Read with `lockForUpdate()` inside the calling transaction, so numbers are gap-tolerant but **never duplicated** (Rule 13).

**notifications, jobs, failed_jobs, cache** — Laravel defaults.

### 3.7 Relationship summary

| Relationship | Type | Purpose |
|---|---|---|
| organization → units / departments | 1:N | Hierarchy |
| user ↔ organizations (`organization_user`) | M:N | Organization Admin scope |
| user ↔ units (`user_unit_access`) | M:N | Unit-level scope (multi-unit allowed) |
| user → employee | 1:1 optional | Employee self-service and "my devices" |
| employee → reporting_manager | self N:1 | |
| device → category / supplier / org / unit / dept | N:1 | |
| handover → handover_items | 1:N | Multiple devices and quantity items per form |
| handover_item → device_assignment | 1:1 | Opens a holding period |
| device → device_assignments | 1:N | Full holder history, at most one active |
| device_assignment → takeover_item | 1:0..1 | Closes the holding period exactly once |
| device_assignment → accessories | 1:N | Bundled accessories with return/missing counts |
| takeover_item → device_maintenance | 1:0..1 | Damaged returns go to repair |
| device → asset_histories | 1:N | Immutable lifecycle ledger |

---

## 4. Role & Permission Matrix

**Scope:** G = all organizations · O = assigned organizations · U = assigned units · S = self only

| Permission | Super Admin | Org Admin | Unit Admin | IT Manager | IT Officer | Employee | Auditor | Report Viewer |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| *Scope* | **G** | **O** | **U** | **U** | **U** | **S** | **U/O** | **U/O** |
| dashboard.view | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ | ✓ |
| organization.manage | ✓ | | | | | | | |
| unit.manage | ✓ | ✓ | | | | | | |
| department.manage | ✓ | ✓ | ✓ | | | | | |
| user.view | ✓ | ✓ | ✓ | ✓ | | | ✓ | |
| user.create / user.update | ✓ | ✓ | ✓ | | | | | |
| user.delete | ✓ | ✓ | | | | | | |
| user.reset-password | ✓ | ✓ | ✓ | | | | | |
| role.manage | ✓ | | | | | | | |
| employee.view | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| employee.create / employee.update | ✓ | ✓ | ✓ | ✓ | ✓ | | | |
| employee.transfer | ✓ | ✓ | ✓ | ✓ | | | | |
| device-category.manage | ✓ | ✓ | | ✓ | | | | |
| device.view | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ | ✓ |
| device.create / device.update | ✓ | ✓ | ✓ | ✓ | ✓ | | | |
| device.change-status (lost/damaged) | ✓ | ✓ | ✓ | ✓ | | | | |
| device.retire / device.dispose | ✓ | ✓ | | ✓ | | | | |
| device.delete (no history only) | ✓ | | | | | | | |
| handover.view | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ | ✓ |
| handover.create (= device.handover) | ✓ | ✓ | ✓ | ✓ | ✓ | | | |
| handover.approve | ✓ | ✓ | ✓ | ✓ | | | | |
| takeover.view | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ (own) | ✓ | ✓ |
| takeover.create (= device.takeover) | ✓ | ✓ | ✓ | ✓ | ✓ | | | |
| takeover.approve | ✓ | ✓ | ✓ | ✓ | | | | |
| maintenance.view | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| maintenance.manage | ✓ | ✓ | ✓ | ✓ | ✓ | | | |
| history.view | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| report.view | ✓ | ✓ | ✓ | ✓ | ✓ | | ✓ | ✓ |
| report.export | ✓ | ✓ | ✓ | ✓ | | | ✓ | ✓ |
| settings.manage | ✓ | ✓ (own org) | | | | | | |
| activity-log.view | ✓ | ✓ | | | | | ✓ | |

Rules: a user **cannot approve their own** handover/takeover (maker-checker). Role levels for escalation control: Super Admin 100 › Org Admin 80 › Unit Admin 60 › IT Manager 50 › IT Officer 40 › Auditor 30 › Report Viewer 20 › Employee 10. Custom roles get a level chosen by the creator, lower than the creator's own.

---

## 5. Application Folder Structure

```
it-asset-management/
├── app/
│   ├── Contracts/EmployeeDirectory.php
│   ├── DTO/EmployeeData.php
│   ├── Enums/                 DeviceStatus, DeviceCondition, TransactionStatus,
│   │                          EmployeeStatus, UnitType, AssetEvent, TakeoverReason
│   ├── Exceptions/            DeviceNotAvailableException, ScopeViolationException …
│   ├── Exports/               (Laravel Excel) one class per report
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Auth/          LoginController, PasswordController
│   │   │   ├── Admin/         UserController, RoleController, ActivityLogController,
│   │   │   │                  SettingController
│   │   │   ├── Master/        OrganizationController, UnitController, DepartmentController,
│   │   │   │                  EmployeeController, EmployeeLookupController,
│   │   │   │                  DeviceCategoryController, SupplierController
│   │   │   ├── Asset/         DeviceController, DeviceStatusController, AttachmentController,
│   │   │   │                  AssetHistoryController, MaintenanceController
│   │   │   ├── Transaction/   HandoverController, HandoverApprovalController,
│   │   │   │                  TakeoverController, TakeoverApprovalController,
│   │   │   │                  PrintController
│   │   │   ├── DashboardController.php
│   │   │   └── ReportController.php
│   │   ├── Middleware/        EnsureUserIsActive, EnsurePasswordChanged, SecurityHeaders
│   │   └── Requests/          {Module}/Store*Request, Update*Request
│   ├── Models/                + Scopes/ScopedToUserAccess.php, Concerns/BelongsToUnit.php
│   ├── Notifications/         HandoverPendingApproval, HandoverApproved, WarrantyExpiring
│   ├── Policies/              one per model
│   ├── Providers/
│   ├── Services/
│   │   ├── Access/AccessScope.php
│   │   ├── Employee/HttpEmployeeDirectory.php, NullEmployeeDirectory.php, EmployeeService.php
│   │   ├── Asset/DeviceService.php, AssetHistoryRecorder.php, MaintenanceService.php
│   │   ├── Transaction/HandoverService.php, TakeoverService.php
│   │   ├── Reporting/DashboardService.php, ReportService.php
│   │   └── Support/ReferenceNumberGenerator.php, FileUploadService.php
│   └── View/Components/
├── config/                    services.php (employee_api), itams.php (app-specific)
├── database/
│   ├── factories/
│   ├── migrations/            ordered: org → access → employees → devices → transactions → logs
│   └── seeders/               RolePermissionSeeder, OrganizationSeeder, DeviceCategorySeeder,
│                              SuperAdminSeeder (credentials from .env), DemoDataSeeder (local only)
├── resources/
│   ├── css/app.css
│   ├── js/                    app.js, components/employee-lookup.js, device-picker.js, charts.js
│   └── views/
│       ├── components/        layout/{app,sidebar,header,breadcrumb}, ui/{button,input,select,
│       │                      table,modal,alert,card,stat-card,badge,empty-state,confirm,toast}
│       ├── auth/  dashboard/  admin/  master/  assets/  transactions/  reports/
│       └── print/             handover.blade.php, takeover.blade.php (NPOLY paper-form layout)
├── routes/web.php             module route groups with permission middleware
├── storage/app/private/       uploads (never public)
├── tests/
│   ├── Feature/               Auth, Scope isolation (IDOR), Handover, Takeover, Reports
│   └── Unit/                  ReferenceNumberGenerator, AccessScope, status transitions
└── docs/                      this file + later phase docs
```

---

## 6. Development Roadmap

Each phase ends with: code, artisan commands, test instructions, a security review note, and **your approval** before the next phase starts.

| Phase | Scope | Done when |
|---|---|---|
| **1. Architecture & DB design** | This document | You approve it, or request changes |
| **2. Foundation, auth & authorization** | Laravel 12 install, Tailwind/Alpine/Vite, base layout and components, **all migrations**, models and relationships, login (rate-limited, lockout, login history), forced password change, users, roles and permissions UI, org/unit access assignment, `AccessScope` + global scope, policies, seeders | Super Admin can log in, create a Unit Admin restricted to one unit; feature tests show cross-unit access returns 404/403 |
| **3. Master data** | Organizations, units, departments, employees (CRUD, transfer, resignation), employee API service + lookup + "create new" modal, device categories, suppliers, accessories | Employee lookup works against the real API (or a mock), with timeout and not-found paths tested |
| **4. Asset management** | Device registration (auto asset code, uploads), list with filters, details page, status changes (lost/damaged/retire/dispose), maintenance | Device lifecycle events appear in history; delete is blocked when history exists |
| **5. Transactions** | Handover (multi-device + quantity items + accessories), approval workflow, takeover (shows current holdings, partial return, missing accessories, damage → maintenance), assignment history, printable HO/TO forms in the NPOLY layout | Concurrency test: two simultaneous handovers of the same device → exactly one succeeds |
| **6. Dashboard & reports** | KPI cards, Chart.js charts, filters, all 16 reports with Excel/PDF/print, scoped | Unit Admin's dashboard and exports contain only their unit's data |
| **7. Security & testing** | OWASP pass (headers, CSP, upload checks, session/cookie flags), authorization test matrix, performance (N+1 checks, indexes, eager loading) | Test suite green; security checklist signed off |
| **8. Deployment** | `.env.production` template, `APP_DEBUG=false`, HTTPS/HSTS, config/route/view cache, queue worker, scheduled jobs (warranty alerts), DB backup script + restore drill, log rotation, deployment guide | Deployed to a staging server from the guide |

---

## 7. Open questions (need your answers before Phase 2)

1. **Approval workflow.** Your prototype has *Incomplete / Inprocess / Approved / Rejected*. Proposed: an IT Officer creates the handover (draft), submits it (pending), and an IT Manager/Unit Admin approves it. The device becomes **Assigned only on approval**. While pending, the device is reserved and can't go on another handover. Keep this, or should submit assign immediately (no approval)? *(Recommended: keep it, with a per-organization setting to switch it off.)*
2. **Employee API.** Please share the endpoint, authentication method (Bearer token / Basic / API key), and a sample JSON response for found and not-found. Until then a mock directory will be used.
3. **Database.** Will production run MySQL 8 or MariaDB? Local is MariaDB 10.4 (XAMPP), which reached end of life in 2024. The schema is compatible with both.
4. **Signature capture.** On-screen signature pad (stored as PNG), upload of the scanned signed printout, or both? *(Recommended: both.)*
5. **Non-serialized items.** Laptop Bag, Pen Drive etc. are handed over by quantity with no stock count. Do you also need **stock levels** for these (e.g. "12 pen drives in store")? That would add a small inventory table.
6. **Existing prototype data.** Is there data in the current Hand Over app to migrate, or do we start fresh?
