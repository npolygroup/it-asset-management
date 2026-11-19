# Bulk device registration — design (short)

**Date:** 2026-11-17 · **Status:** approved by user

## Intent
IT buys serialized devices in batches (e.g. 20 identical laptops on one invoice). Today each must be
registered one by one through the device form, retyping the same model/specs/purchase data. Bulk
register lets the user fill shared details once and list serial numbers; one Device is created per serial.

## Goals
- One form → N devices, each with its own auto asset code, serial, optional asset tag.
- Same rules and side effects as single registration (scope, serialized category, history, activity log).
- All-or-nothing: nothing saved unless every line is valid; errors reported by line number.

## Non-goals
- Excel/CSV import; per-device MAC/specs differences (edit afterwards); quantity (stock) items.

## Approaches
- **A. Duplicate button** — pre-fills form from an existing device; still one save per device. Small, but slow for 20+.
- **B. Bulk register (chosen)** — shared fields + serial list textarea. Fits "one invoice, many units".
- **C. CSV import** — most flexible, largest effort, needs template handling. Deferred.

User picked **B**.

## Decided
- Route `GET/POST /devices/bulk` (`devices.bulk.create` / `devices.bulk.store`), button "Bulk register" beside "Register device"; same `create` permission.
- Form = normal device form minus serial number, asset tag, MAC address; plus a **Serial numbers** textarea:
  one device per line, format `SERIAL` or `SERIAL, ASSET-TAG`. Live counter "N devices will be created". Max 100 lines.
- Validation per line: serial required, same regex/length as single form, uppercased; no duplicates within the
  list; not already used by any device (incl. soft-deleted, as the DB unique index covers them). Same for asset tags.
  Errors keyed by line ("Line 4: serial 5CD123 is already registered").
- Save in one DB transaction, calling the existing `DeviceService::register` per line, so asset codes,
  history ("Registered") and activity log are identical to single registration.
- Uploaded photo/invoice are attached to every created device.

## Builder's calls (Claude)
- After saving, redirect to the Devices list with a success flash listing the count and first–last asset code
  (the list has no "by id" filter; adding one isn't worth it).
- Blank lines and surrounding whitespace are ignored.
- Feature tests cover: happy path (N devices, codes unique, history rows), duplicate in list, existing serial,
  non-serialized category rejected, out-of-scope unit rejected, >100 lines rejected, permission denied.
