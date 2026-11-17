# Phase 4 — IT Asset Management

## What was built

| Area | Details |
|---|---|
| **Device registration** | Serialized categories only. Asset ID generated automatically as `{organization code}-{category code}-{number}`, e.g. `110-LAP-000001`; numbering is per organization and category and never reused. Specification fields appear only for categories that have them. Optional photo and invoice. |
| **Device list** | Status chips with counts (these also act as the filter), search by asset ID / serial / tag / name / model, filters for category, unit and warranty (ending in 60 days / expired). |
| **Device page** | Asset tag card, current holder, all details, full **lifecycle timeline**, assignment history (filled by Phase 5), maintenance records, files. |
| **Status changes** | Manual changes allowed: Available → Damaged / Lost / Retired; Damaged → Available / Lost / Retired / Disposed; Lost → Available (found) / Disposed; Retired → Available / Disposed. Disposed is final. Assigned and Under-maintenance devices change only through takeover or maintenance. Each change needs a reason. |
| **Maintenance** | Send an available or damaged device for repair (`MT-110-2026-00001`), set vendor, dates and cost, then close as **Repaired** (→ Available) or **Cannot be repaired** (→ Damaged), or **cancel** (→ previous status). Overdue returns are highlighted. |
| **Item stock** | Quantity items per unit: receive stock, adjust (+ / − / write-off, reason required), reorder level with low-stock warning, and a full movement ledger with running balance. |
| **Asset history** | Append-only ledger: registered, updated, moved between units, status changes, maintenance opened/closed (handover/takeover events are added in Phase 5). |

Key files: `app/Services/Asset/{DeviceService,StockService,MaintenanceService,AssetHistoryRecorder}.php`, `app/Services/Support/{ReferenceNumberGenerator,AttachmentService}.php`, `app/Enums/DeviceStatus.php` (status rules), `app/Policies/{DevicePolicy,ItemStockPolicy,DeviceMaintenancePolicy}.php`, `app/Http/Controllers/Asset/*`, `resources/views/assets/*`.

## Permissions used

| Action | Permission (default roles) |
|---|---|
| Register / edit devices | `device.create` / `device.update` (IT Officer and up) |
| Mark damaged / lost / found | `device.change-status` (Unit Admin, IT Manager, Org Admin) |
| Retire | `device.retire` (IT Manager, Org Admin) |
| Dispose | `device.dispose` (IT Manager, Org Admin) |
| Delete (only devices with no history) | `device.delete` (Super Admin) |
| Stock receive / adjust | `stock.manage` |
| Maintenance | `maintenance.manage` |

## Optional mock devices

Nothing was added to your database. To add sample devices (6 per active unit) plus opening stock, run:

```bash
php artisan db:seed --class=MockDeviceSeeder
```

It only adds records (through the real services, so asset IDs, history and audit log are genuine); it never changes or deletes anything. Mock serial numbers start with `MOCK`.

## Test it

```bash
php artisan test     # 106 tests
```

Manual checks:
1. **Devices → Register device**, category Laptop → spec fields appear; save → asset ID `110-LAP-000001`.
2. Register a second laptop with the same serial → rejected.
3. Device page → **Change status → Damaged** (reason required) → timeline shows the change, dashboard bar updates.
4. **Send for maintenance** → device shows Under Maintenance → close as Repaired → Available again.
5. **Item stock → Receive stock** 10 laptop bags → adjust out 12 → rejected ("Only 10 in stock").
6. Sign in as a user of another unit → the device URL returns "not found", and so does its photo URL.

## Security notes

- Files go to `storage/app/private` with random names. File types are checked by **content**, so a script renamed to `.png` is rejected. They are served only through `/attachments/{id}`, which re-checks access to the owning device, sets `nosniff` and a sandboxing CSP.
- `status`, `asset_code`, `organization_id` and `current_employee_id` can never be set from a form. A test proves forged values are ignored.
- Asset and maintenance numbers come from a row-locked sequence inside the same transaction, so numbers cannot be duplicated (Business Rule 13).
- Status changes and stock movements lock the row before checking, so two people acting at the same moment cannot both succeed.
- Devices with any handover or maintenance history cannot be deleted (Business Rule: never delete assets with history). The delete button only appears for clean records, and only for Super Admin.

## Environment notes

- `Number::fileSize()` was avoided because PHP's `intl` extension is not enabled in XAMPP.
- The upload test uses a harmless PHP payload: Windows Defender locks files containing real web-shell code, which breaks the test run.

## Next: Phase 5 — Handover & Takeover

Handover form (employee lookup, multiple devices plus quantity items from stock, accessories), takeover form (the employee's current holdings, return condition, missing accessories, damage leading to maintenance), assignment history, and printable handover/takeover documents in the NPOLY paper-form layout.
