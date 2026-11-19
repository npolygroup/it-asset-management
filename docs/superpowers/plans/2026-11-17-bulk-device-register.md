# Bulk Device Registration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Register up to 100 identical serialized devices in one form submission, one Device per listed serial.

**Architecture:** A new `BulkDeviceRequest` validates shared fields (same rules as `DeviceRequest`) and parses a
`serials` textarea into lines. `DeviceService::registerMany()` wraps one DB transaction around the existing
`register()` per line, so asset codes, history and activity logs are unchanged. A `BulkDeviceController`
serves a full-page form at `/devices/bulk`.

**Tech Stack:** Laravel (PHP), Blade + Alpine.js, PHPUnit feature tests.

**Spec:** `docs/superpowers/specs/2026-11-17-bulk-device-register-design.md`

## Global Constraints

- Max **100** lines per submission; blank lines ignored; each line `SERIAL` or `SERIAL, ASSET-TAG`.
- Serial/asset tag: same regex `/^[A-Za-z0-9\-_\/. ]+$/` and max lengths (100 / 50) as `DeviceRequest`; uppercased + trimmed before comparing.
- Uniqueness checked against **all** devices incl. soft-deleted (`withTrashed`) and within the list itself.
- Errors keyed `serials` with line-numbered messages, e.g. `Line 4: serial 5CD123 is already registered.`
- All-or-nothing: if any line is invalid or any save fails, zero devices exist afterwards.
- Same permission as single registration: `can('create', Device::class)`.
- Not a git repo: skip commit steps (no `git init` without asking).
- Do **not** run `migrate:fresh` / reseed on the dev DB `itams` — tests use the test DB only.

## Review Focus

- Mixed-case duplicates (`abc1` and `ABC1` in the list) must be flagged as duplicates → test in Task 1.
- Windows line endings (`\r\n`) pasted from Excel must parse as clean lines → test in Task 1.
- Serial of a soft-deleted device must be rejected (DB unique index would otherwise throw a 500) → test in Task 1.
- Asset tag duplicated across two lines / already used → test in Task 1.
- Validation failure must re-show the form with the textarea content kept (`old('serials')`) → test in Task 2.

---

### Task 1: Request validation + service `registerMany`

**Files:**
- Create: `app/Http/Requests/Asset/BulkDeviceRequest.php`
- Modify: `app/Services/Asset/DeviceService.php` (add `registerMany`)
- Create: `app/Http/Controllers/Asset/BulkDeviceController.php` (store only in this task)
- Modify: `routes/web.php` — register **before** `Route::resource('devices', …)` so `devices/bulk` isn't captured by `devices/{device}`:
  `Route::get('devices/bulk', [BulkDeviceController::class, 'create'])->name('devices.bulk.create');`
  `Route::post('devices/bulk', [BulkDeviceController::class, 'store'])->middleware('throttle:uploads')->name('devices.bulk.store');`
- Test: `tests/Feature/Asset/BulkDeviceRegistrationTest.php` (copy setUp/`officer()` pattern from `DeviceManagementTest`)

**Interfaces:**
- Produces: `BulkDeviceRequest::lines(): array` → list of `['serial_number' => string, 'asset_tag' => ?string]` (uppercased, trimmed).
- Produces: `BulkDeviceRequest::sharedData(): array` → validated data without `serials`, `image`, `invoice`.
- Produces: `DeviceService::registerMany(User $actor, array $shared, array $lines, ?UploadedFile $image, ?UploadedFile $invoice): Collection<Device>`
- Produces: `BulkDeviceController::store(BulkDeviceRequest): RedirectResponse` → `redirect()->route('devices.index')->with('success', "{$n} devices registered: {$first} – {$last}.")`

- [ ] **Step 1: Write the failing tests**

Payload helper = `DeviceManagementTest::payload()` minus `serial_number`, plus `'serials' => "sn-001\nsn-002, tag-9\n\nsn-003"`.

```php
test_bulk_registers_one_device_per_line_with_sequential_codes()
  // POST payload → assertRedirect(route('devices.index')), session success contains '3 devices registered'
  // Device codes ['110-LAP-000001','110-LAP-000002','110-LAP-000003']; serials ['SN-001','SN-002','SN-003']
  // device 2 asset_tag 'TAG-9'; each has status Available, name 'Dell Latitude 5440', one Registered history row
test_windows_line_endings_are_parsed()            // "sn-1\r\nsn-2\r\n" → 2 devices, serials 'SN-1','SN-2'
test_duplicate_serial_in_list_is_rejected_case_insensitive()
  // "abc1\nABC1" → assertSessionHasErrors(['serials' => 'Line 2: serial ABC1 is listed twice.']); 0 devices
test_existing_serial_is_rejected_including_soft_deleted()
  // Device::factory()->create(['serial_number'=>'SN-002'])->delete(); "sn-001\nsn-002"
  // → error 'Line 2: serial SN-002 is already registered.'; Device::withTrashed()->count() === 1
test_duplicate_or_existing_asset_tag_is_rejected()
  // "a, t1\nb, T1" → 'Line 2: asset tag T1 is listed twice.'
test_invalid_serial_characters_are_rejected()     // "ok-1\nbad<script>" → error mentions 'Line 2'
test_more_than_100_lines_is_rejected()            // 101 lines → error 'serials'; 0 devices
test_empty_list_is_rejected()                     // "\n \n" → error 'serials'
test_quantity_category_and_out_of_scope_unit_are_rejected()
  // non-serialized category → error device_category_id; unitB → error unit_id; 0 devices in both
test_role_without_create_permission_gets_403()    // makeUser('auditor', [unitA]) → assertForbidden()
test_photo_and_invoice_attach_to_every_device()   // Storage::fake; 2 lines + image → each device has 1 image attachment
```

- [ ] **Step 2: Run** `php artisan test --filter=BulkDeviceRegistrationTest` — Expected: FAIL (route not defined).

- [ ] **Step 3: Implement `BulkDeviceRequest`**

`authorize()`: `$this->user()->can('create', Device::class)`. `rules()`: reuse `DeviceRequest` rules minus
`serial_number`, `asset_tag`, `mac_address` (extract the shared array into a `protected static function sharedRules(): array`
on `DeviceRequest`, call it from both), plus `'serials' => ['required', 'string', 'max:20000']`.
In `after()` (or `withValidator`): split on `/\r\n|\r|\n/`, trim, drop blanks; for each line `explode(',', $line, 2)`,
uppercase/trim both parts; collect errors (first error per line, all lines reported):
count 0 → "Enter at least one serial number."; count > 100 → "You can register at most 100 devices at once.";
regex/length failures → "Line N: serial X has invalid characters." / "...is too long.";
in-list duplicates → "Line N: serial X is listed twice."; existing (one `Device::withoutGlobalScopes()->withTrashed()->whereIn(...)` query each for serials and tags) → "Line N: serial X is already registered."
Same wording with "asset tag" for tags. Join errors as multiple messages on key `serials`.

- [ ] **Step 4: Implement `DeviceService::registerMany`** — `DB::transaction` looping `$this->register($actor, $shared + $line, $image, $invoice)`; returns collection. (Nested transactions in `register` become savepoints — fine.)

- [ ] **Step 5: Implement controller `store` and routes** as in Interfaces.

- [ ] **Step 6: Run** `php artisan test --filter=BulkDeviceRegistrationTest` — Expected: all PASS. Then `php artisan test --filter=DeviceManagementTest` — still PASS (shared-rules refactor).

### Task 2: Bulk form page + entry button

**Files:**
- Create: `resources/views/assets/devices/bulk.blade.php`
- Modify: `app/Http/Controllers/Asset/BulkDeviceController.php` (add `create`)
- Modify: `app/Http/Controllers/Asset/DeviceController.php` — make `formData()` `public` (or extract to a reusable method) so the bulk controller can reuse its dropdown data
- Modify: `resources/views/assets/devices/index.blade.php:9` — add secondary button "Bulk register" → `route('devices.bulk.create')`, shown under `@can('create', App\Models\Device::class)` like the existing one
- Test: `tests/Feature/Asset/BulkDeviceRegistrationTest.php`

**Interfaces:**
- Consumes: routes `devices.bulk.create` / `devices.bulk.store` from Task 1; `DeviceController::formData(Request, Device): array`.
- Produces: `BulkDeviceController::create(Request): View` → view `assets.devices.bulk` with formData + `device` = new Device with condition New.

- [ ] **Step 1: Write failing tests**

```php
test_bulk_page_renders_and_index_links_to_it()
  // GET devices.bulk.create → 200, assertSee('Bulk register'), assertSee('Serial numbers')
  // GET devices.index → assertSee(route('devices.bulk.create'))
test_validation_failure_keeps_the_serial_list()
  // from(route('devices.bulk.create'))->post(... "abc1\nABC1") → redirect back;
  // follow GET → assertSee("abc1\nABC1", false) inside textarea
```

- [ ] **Step 2: Run** filter — Expected: FAIL.

- [ ] **Step 3: Build `bulk.blade.php`** — copy structure of `form.blade.php` (create mode only): same cards & components,
title "Bulk register devices", description "One device is created per serial number. Shared details below apply to all.";
Identification card drops Serial number / Asset tag; Specifications card drops MAC address.
New card "Serial numbers" (first card, full width): `<textarea name="serials" rows="10">` with `old('serials')`,
placeholder `5CD1234XYZ\n5CD1234XZA, NPG-0451`, hint "One per line. Optionally add the asset tag after a comma.",
`@error('serials')` showing **all** messages (`$errors->get('serials')` as a list). Alpine counter:
`x-data` gets `serials: @js(old('serials',''))`, `get count(){ return this.serials.split(/\r?\n/).filter(l => l.trim()).length }`;
text "<count> devices will be created" (red + "max 100" when count > 100). Submit button: "Register devices".

- [ ] **Step 4: Run** `php artisan test --filter=BulkDeviceRegistrationTest` — PASS; then full suite `php artisan test` — PASS.

- [ ] **Step 5: Manual check** — `/devices/bulk` in the browser at http://localhost (XAMPP): counter updates, error list shows line numbers (submit a duplicated serial). Do **not** submit a valid list against the dev DB — it would create real devices and consume asset-code numbers in the user's data; the success path is covered by tests, and the user does the first real save.
