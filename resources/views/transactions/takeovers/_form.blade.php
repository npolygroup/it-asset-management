{{--
    Takeover form: used on the full page and inside the modal on the Takeover list.
    Vars: $config (takeoverForm config), $employee (preset or null), $reasons, $conditions, $lookupScope, $inModal, $cancelUrl
    Saves in the background; errors are shown at the top.
--}}
<form method="POST" x-ref="form" x-data="takeoverForm(@js($config))"
      @employee-selected="onEmployee($event.detail)" @takeover-load.window="reset($event.detail.employee ?? null)"
      class="space-y-6 {{ $inModal ? 'px-6 pt-5' : '' }}">
    @csrf

    <template x-if="errorList.length">
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">The takeover was not saved.</p>
            <ul class="mt-1 list-disc pl-5"><template x-for="e in errorList"><li x-text="e"></li></template></ul>
        </div>
    </template>


        <x-ui.card title="Employee">
            <div class="grid gap-6 lg:grid-cols-[1fr_16rem]">
                <x-employee-lookup name="employee_id" :selected="$employee" :allow-create="false" :scope="$lookupScope" required />
                <div class="space-y-4">
                    <x-ui.input type="date" name="takeover_date" label="Takeover date" required :value="now()->toDateString()" max="{{ now()->toDateString() }}" :id="$lookupScope.'_date'" />
                    <x-ui.select name="reason" label="Reason" required :options="$reasons" selected="resignation" />
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Items held by the employee" :padding="false">
            <x-slot:actions>
                <button type="button" x-show="rows.length" @click="toggleAll()" class="text-[13px] font-medium text-brand-700 hover:underline"
                        x-text="allSelected ? 'Deselect all' : 'Select all'"></button>
            </x-slot:actions>

            <p x-show="!employee" class="px-5 py-10 text-center text-sm text-slate-500">Search for the employee to see what they hold.</p>
            <p x-cloak x-show="employee && loading" class="flex items-center justify-center gap-2.5 px-5 py-10 text-sm text-slate-500"><span class="spinner"></span>Loading items…</p>
            <div x-cloak x-show="employee && !loading && !rows.length" class="px-5 py-10 text-center">
                <p class="text-sm font-medium text-ink-900">This employee holds no IT equipment.</p>
                <p class="text-sm text-slate-500">There is nothing to take over.</p>
            </div>

            <div x-cloak x-show="rows.length" class="divide-y divide-slate-100">
                <template x-for="row in rows" :key="row.id">
                    <div class="px-5 py-4" :class="!row.selected && 'bg-slate-50/70 opacity-60'">
                        <div class="flex flex-wrap items-start gap-4">
                            <label class="flex min-w-60 flex-1 cursor-pointer items-start gap-3">
                                <input type="checkbox" x-model="row.selected" class="mt-1 size-4 accent-brand-700">
                                <span>
                                    <span class="font-medium text-ink-900" x-text="row.category"></span>
                                    <span class="ml-1 font-mono text-xs text-brand-700" x-text="row.asset_code"></span>
                                    <span class="block text-sm text-slate-600" x-text="row.name + (row.serial_number ? ', serial ' + row.serial_number : '') + (!row.is_device ? ', quantity ' + row.quantity : '')"></span>
                                    <span class="block text-xs text-slate-500" x-text="'Handed over ' + row.assigned_at + ' (' + row.handover_ref + ')'"></span>
                                </span>
                            </label>

                            <template x-if="row.selected">
                                <div class="grid flex-[2] gap-3 sm:grid-cols-[10rem_6rem_1fr]">
                                    <div>
                                        <label class="form-label" :for="'cond' + row.id">Condition</label>
                                        <select :id="'cond' + row.id" :name="`items[${row.id}][return_condition]`" x-model="row.return_condition" class="form-control">
                                            @foreach ($conditions as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <template x-if="!row.is_device">
                                            <div>
                                                <label class="form-label" :for="'qty' + row.id">Returned</label>
                                                <input :id="'qty' + row.id" type="number" min="0" :max="row.quantity" :name="`items[${row.id}][quantity_returned]`" x-model.number="row.quantity_returned" class="form-control">
                                            </div>
                                        </template>
                                    </div>
                                    <div>
                                        <template x-if="damaged(row)">
                                            <div>
                                                <label class="form-label" :for="'dmg' + row.id">Damage details</label>
                                                <input :id="'dmg' + row.id" type="text" maxlength="1000" class="form-control" placeholder="What is wrong?"
                                                       :name="`items[${row.id}][damage_details]`" :required="row.return_condition === 'damaged'" x-model="row.damage_details">
                                            </div>
                                        </template>
                                        <template x-if="!damaged(row)">
                                            <div>
                                                <label class="form-label" :for="'rem' + row.id">Remarks</label>
                                                <input :id="'rem' + row.id" type="text" maxlength="255" class="form-control" placeholder="Optional"
                                                       :name="`items[${row.id}][remarks]`" x-model="row.remarks">
                                            </div>
                                        </template>
                                    </div>
                                    <template x-if="row.is_device && damaged(row)">
                                        <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-3">
                                            <input type="hidden" :name="`items[${row.id}][needs_repair]`" value="0">
                                            <input type="checkbox" :name="`items[${row.id}][needs_repair]`" value="1" x-model="row.needs_repair" class="accent-brand-700">
                                            Send for repair now (opens a maintenance record)
                                        </label>
                                    </template>
                                    <template x-if="row.accessories.length">
                                        <div class="sm:col-span-3">
                                            <p class="form-label">Accessories returned</p>
                                            <div class="flex flex-wrap gap-3">
                                                <template x-for="a in row.accessories" :key="a.id">
                                                    <label class="flex items-center gap-2 rounded-md border border-slate-200 px-2 py-1 text-sm">
                                                        <span x-text="a.name"></span>
                                                        <input type="number" min="0" :max="a.quantity" :name="`items[${row.id}][accessories][${a.id}]`" x-model.number="row.acc[a.id]" class="w-14 rounded border border-slate-300 px-1 py-0.5 text-sm">
                                                        <span class="text-xs text-slate-500" x-text="'of ' + a.quantity"></span>
                                                    </label>
                                                </template>
                                            </div>
                                            <p x-show="missing(row).length" class="mt-1 text-xs font-medium text-red-600" x-text="'Missing: ' + missing(row).map(a => a.name).join(', ')"></p>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <p x-show="row.selected" class="w-36 shrink-0 text-right text-xs">
                                <span class="block text-slate-500">Result</span>
                                <span class="font-semibold" :class="row.return_condition === 'not_returned' || (damaged(row) && !row.needs_repair) ? 'text-red-700' : 'text-ink-900'" x-text="outcome(row)"></span>
                            </p>
                        </div>
                    </div>
                </template>
            </div>
        </x-ui.card>

        <x-ui.card title="Remarks">
            <textarea name="remarks" rows="2" maxlength="1000" class="form-control" placeholder="Anything to note on the takeover form" aria-label="Remarks"></textarea>
        </x-ui.card>


    {{-- Action bar: sticks to the bottom of the page, or of the modal body --}}
    <div class="sticky bottom-0 z-10 border-t border-slate-200 bg-white/95 backdrop-blur {{ $inModal ? '-mx-6 px-6' : 'rounded-t-lg px-4' }} py-3">
        <div class="flex items-center justify-between gap-3">
            <p class="text-xs text-slate-500" x-text="rows.length ? selectedCount + ' of ' + rows.length + ' items selected' : ''"></p>
            <div class="flex gap-2">
                @if ($inModal)
                    <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
                @else
                    <x-ui.button variant="secondary" :href="$cancelUrl">Cancel</x-ui.button>
                @endif
                <x-ui.button icon="check" ::disabled="saving || !selectedCount" @click="confirmComplete()">
                    <span x-text="saving ? 'Saving…' : 'Complete takeover'">Complete takeover</span>
                </x-ui.button>
            </div>
        </div>
    </div>
</form>
