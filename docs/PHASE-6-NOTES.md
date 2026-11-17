# Phase 6 — Dashboard & Reports

## Dashboard

- **Filters** (one row above everything): organization (when you can see several), unit, department, and an activity month range.
- **Fleet status bar**: all devices by status; click a status to open the matching devices.
- **Key figures**: today's handovers, today's takeovers, active employees, warranties ending within 60 days, units, organizations.
- **Handovers and takeovers per month**: grouped columns for the last 12 months (or the chosen range, up to 24 months); hover a month for exact numbers.
- **Assets by category**, **by unit / by organization** (organizations when you can see several), **device condition**: horizontal bars with values. Hover a bar for its share.
- **Recent activity.**

Super Admin sees consolidated figures for every organization; everyone else sees only their units. Filters only ever narrow that.

Chart colors: handovers `#2a78d6`, takeovers `#eb6834`. They passed the palette validator (lightness, chroma, colour-blind separation ΔE 24.7, contrast). Status colors stay reserved for device status.

## Reports (menu: Reports)

| # | Report | Main filters |
|---|---|---|
| 1 | Total asset report | purchase date, org/unit/department, category, status, search |
| 2 | Available device report | same |
| 3 | Assigned device report | + employee |
| 4 | Employee-wise asset report | assigned date, placement, category, employee |
| 5 | Organization-wise asset report | counts by status + purchase value |
| 6 | Unit-wise asset report | 〃 |
| 7 | Department-wise asset report | 〃 |
| 8 | Handover report | handover date, placement, category, employee, reference |
| 9 | Takeover report | takeover date, placement, reason, employee, reference |
| 10 | Asset history report | event date, placement, event type, employee, asset |
| 11 | Warranty expiry report | warranty end date (default: next 90 days) |
| 12 | Under maintenance report | sent date, placement, category |
| 13 | Damaged asset report | |
| 14 | Lost asset report | includes last holder |
| 15 | Retired and disposed asset report | status: retired / disposed |
| 16 | Employee resignation asset clearance report | last working day, placement, employee, pending / cleared |

Every report has **on-screen paging, Print (A4 landscape), PDF and Excel**. All four come from the same report definition (`app/Reports/Definitions/*`), so they always agree.

- Excel streams every row; Print and PDF show up to 3,000 rows (with a note pointing to Excel beyond that).
- Viewing needs `report.view`; **PDF / Excel need `report.export`** (IT Officers can view but not export by default).
- Every export is written to the activity log (who, which report, which filters).

## Security notes

- Every report query starts from a scoped model (or constrains through one), so organization/unit isolation holds; a test confirms another unit's devices never appear.
- Filters can only narrow: a forged `unit_id` from another unit returns no rows (tested). Filters a report doesn't declare are dropped, never applied.
- Excel cells beginning with `=`, `+`, `-`, `@` are prefixed with `'` so a device or employee name can't run as a spreadsheet formula (tested).
- PDF uses font subsetting (≈22 KB per page instead of ≈880 KB).

## Environment change made on this machine

`E:\xampp\php\php.ini`: enabled `extension=gd` and `extension=zip` (required by the Excel/PDF libraries). A backup of the original is at `E:\xampp\php\php.ini.bak-itams-20261116`. **Restart Apache** in the XAMPP control panel if you serve the app through Apache rather than `php artisan serve`.

New packages: `maatwebsite/excel` 3.1, `barryvdh/laravel-dompdf` 3.1.

## Test it

```bash
php artisan test    # 133 tests
```

1. Dashboard → choose a unit → all figures and charts change; **Reset** returns to everything.
2. Reports → *Handover report* → set a date range → **Excel**: opens in Excel with a bold header row and frozen top row.
3. *Employee resignation asset clearance* → Clearance: *Clearance pending* → leavers still holding equipment.
4. Sign in as `itofficer`: reports open, but there are no PDF/Excel buttons, and the export URLs return 403.

## Next: Phase 7 — Security hardening & testing

Content-Security-Policy, secure cookie/session settings for production, authorization test matrix across all roles, upload and rate-limit review, N+1/performance pass (indexes, eager loading), and a final security checklist.
