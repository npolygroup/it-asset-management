# Phase 5 — Handover, Takeover & Asset History

## What was built

| Area | Details |
|---|---|
| **Handover** | Employee lookup (with *Create New Employee*), handover date, any number of **devices** (search across Available devices only) and **stock items** (bags, keyboards … with live "in stock" counts for the employee's unit), accessories per device (charger, cables …), description / remarks per line. **Save draft** or **Complete handover**. Reference `HO-110-2026-00001`. |
| **On completion** | One locked transaction: each device is re-checked as Available, assignments are created, devices become **Assigned** to the employee and move to the employee's unit/department, stock is issued, history is recorded, and the employee details are snapshotted for the printed form. If anything fails, nothing is saved. |
| **Takeover** | Pick the employee, and everything they hold is listed with the original handover reference. Tick what comes back, set the condition, quantity returned (stock items), returned accessories, and damage details. The result per item is previewed before saving. Reference `TO-110-2026-00001`. |
| **Takeover results** | Good / Fair → **Available**. Poor / Damaged → **Damaged**, or **Under maintenance** if "send for repair" is ticked (a maintenance record is opened automatically). Not returned → **Lost**. Usable stock items go back into stock. Missing accessories are recorded. |
| **Printable forms** | `Print form` on every handover/takeover opens an A4 page matching the NPOLY paper form (logo, *Department of IT & MIS*, employee block, item table, *Handed over by / Received by*). Use the browser's **Save as PDF** for a PDF. Drafts print with a DRAFT watermark. |
| **Signed copy** | Optional upload of the scanned signed form (PDF/JPG/PNG ≤ 5 MB, private storage). |
| **Asset history** | New page under Asset management: every lifecycle event across all devices in scope, searchable by asset ID, serial, employee, event type, unit and date. |
| **Employee page** | *Record takeover* button when the employee holds items. |

## Business rules covered by tests

| Rule | How |
|---|---|
| 1. One holder per device | Row locks + unique `active_device_id` index. Test: two drafts for the same device, the second completion fails |
| 2 / 14. Only Available devices | Checked at completion under lock; the search only offers Available devices |
| 3. Takeover only of current holdings | Each assignment must be active and belong to the chosen employee |
| 4. History never deleted | Assignments are closed (`returned_at`), never removed. Test: reassignment keeps both rows |
| 5. Automatic status changes | Handover → Assigned. Takeover → Available / Damaged / Under maintenance / Lost |
| 6. Authenticated user recorded | `handed_over_by`, `taken_over_by`, history `performed_by`, activity log |
| 12. Transactions | Draft + completion and every takeover run in one DB transaction |
| 15. No double takeover | Assignment-state check + unique `takeover_item_id`. Test: the second takeover is rejected |

## Test it

```bash
php artisan test    # 125 tests
```

Manual walk-through:
1. **Item stock → Receive stock**: 10 laptop bags into a unit.
2. **Handover → New handover**: Employee ID → search a laptop → tick *Charger* → add 1 laptop bag from stock → **Complete handover**.
3. Open the device: status **Assigned**, holder shown, timeline has *Handed Over*. Stock shows 9 bags.
4. **Print form** → compare with the paper form → print / save as PDF.
5. **Takeover → New takeover**: same Employee ID → laptop *Damaged*, damage "Cracked screen", tick *send for repair*, charger returned 0 → **Complete takeover**.
6. Device is **Under maintenance**, a maintenance record exists, and the takeover page shows *Charger: missing 1*.
7. **Asset history** shows the full sequence.

## Database change

One additive migration: `handover_items.accessories` (JSON) stores the accessories chosen on a draft. Already applied to your dev database; no data was changed.

## Next: Phase 6 — Dashboard & Reports

Dashboard filters and charts (monthly handover/takeover, by category, organization and unit, condition), the 16 reports with date/organization/unit/department/employee/category/status filters, Excel export, PDF export and print. Excel/PDF libraries need the PHP **zip** and **gd** extensions enabled in `E:\xampp\php\php.ini`.
