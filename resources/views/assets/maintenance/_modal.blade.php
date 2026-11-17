{{--
    Maintenance modal: send a device for repair (create) or edit an open record's details.
    Include once per page with $maintenanceModal (MaintenanceController::modalOptions).
    Open with: $dispatch('open-maintenance-modal', { mode: 'create', deviceId })  or  { mode: 'edit', url }
--}}
@if ($maintenanceModal ?? null)
<div x-data="maintenanceModal(@js(['storeUrl' => route('maintenance.store')]))" @open-maintenance-modal.window="show($event.detail)">
    <x-ui.dialog size="max-w-2xl" icon="wrench" labelledby="maintenance-modal-title">
        <x-slot:title><span x-text="editing ? 'Edit ' + (meta.reference_no ?? 'maintenance') : 'Send device for maintenance'"></span></x-slot:title>
        <x-slot:subtitle><span x-text="editing ? meta.device : 'The device is marked Under maintenance until the record is closed.'"></span></x-slot:subtitle>

        <form id="maintenance-modal-form" x-ref="form" @submit.prevent="save()" novalidate class="space-y-4 px-6 py-5">
            <div x-show="loading" class="absolute inset-0 z-10 flex items-center justify-center bg-white/80 text-sm text-slate-500"><span class="spinner"></span><span class="ml-2.5 font-medium">Loading…</span></div>
            <template x-if="errorList.length">
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <ul class="list-disc pl-5"><template x-for="e in errorList"><li x-text="e"></li></template></ul>
                </div>
            </template>

            <template x-if="!editing">
                <div class="space-y-4">
                    <div>
                        <label class="form-label" for="mm_device">Device <span class="text-red-500">*</span></label>
                        <select id="mm_device" name="device_id" x-ref="first" x-model="form.device_id" class="form-control" :class="errors.device_id && 'is-invalid'">
                            <option value="">— Select an available or damaged device —</option>
                            @foreach ($maintenanceModal['devices'] as $d)
                                <option value="{{ $d->id }}">{{ $d->asset_code }}  {{ $d->name }}{{ $d->serial_number ? ' (SN '.$d->serial_number.')' : '' }}{{ $d->status->value === 'damaged' ? ' [damaged]' : '' }}</option>
                            @endforeach
                        </select>
                        <p class="form-hint">Assigned devices are sent through a takeover instead.</p>
                    </div>
                    <div>
                        <label class="form-label" for="mm_issue">Problem description <span class="text-red-500">*</span></label>
                        <textarea id="mm_issue" name="issue" rows="3" maxlength="2000" x-model="form.issue" class="form-control" :class="errors.issue && 'is-invalid'"
                                  placeholder="e.g. Battery drains within an hour; keyboard keys not responding"></textarea>
                    </div>
                </div>
            </template>
            <template x-if="editing">
                <p class="rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700" x-text="meta.issue"></p>
            </template>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="form-label" for="mm_supplier">Repair vendor</label>
                    <select id="mm_supplier" name="supplier_id" x-model="form.supplier_id" class="form-control" :class="errors.supplier_id && 'is-invalid'">
                        <option value="">In-house</option>
                        @foreach ($maintenanceModal['suppliers'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="form-label" for="mm_sent">Sent on</label>
                    <input id="mm_sent" type="date" name="sent_at" x-model="form.sent_at" class="form-control" :class="errors.sent_at && 'is-invalid'">
                </div>
                <div>
                    <label class="form-label" for="mm_expected">Expected back</label>
                    <input id="mm_expected" type="date" name="expected_return_at" x-model="form.expected_return_at" class="form-control" :class="errors.expected_return_at && 'is-invalid'">
                </div>
                <template x-if="editing">
                    <div>
                        <label class="form-label" for="mm_cost">Cost so far</label>
                        <input id="mm_cost" type="number" min="0" step="0.01" name="cost" x-model="form.cost" class="form-control" :class="errors.cost && 'is-invalid'">
                    </div>
                </template>
                <template x-if="editing && meta.is_open">
                    <label class="flex items-center gap-2 self-end pb-2 text-sm text-slate-700 sm:col-span-2">
                        <input type="hidden" name="mark_in_progress" value="0">
                        <input type="checkbox" name="mark_in_progress" value="1" x-model="form.mark_in_progress" class="accent-brand-700">
                        Vendor has started work
                    </label>
                </template>
            </div>
        </form>

        <x-slot:footer>
            <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
            <x-ui.button type="submit" form="maintenance-modal-form" icon="check" ::disabled="saving || loading">
                <span x-text="saving ? 'Saving…' : (editing ? 'Save details' : 'Send for maintenance')">Save</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
@endif
