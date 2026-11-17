{{--
    Handover form: used on the full page and inside the modal on the Handover list.
    Vars: $config (handoverForm config), $accessories, $selectedEmployee, $lookupScope, $inModal, $cancelUrl
    Saves in the background (Save draft / Complete); errors are shown at the top.
--}}
<form method="POST" x-ref="form" novalidate x-data="handoverForm(@js($config))"
      @employee-selected="onEmployee($event.detail)" @handover-load.window="load($event.detail)"
      class="space-y-6 {{ $inModal ? 'px-6 pt-5' : '' }}">
    @csrf
    <input type="hidden" name="action" x-ref="action" value="draft">

    <template x-if="errorList.length">
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">The handover was not saved.</p>
            <ul class="mt-1 list-disc pl-5"><template x-for="e in errorList"><li x-text="e"></li></template></ul>
        </div>
    </template>

    <x-ui.card title="Employee" description="Search by Employee ID. If they are not registered yet, you can create them here.">
        <div class="grid gap-6 lg:grid-cols-[1fr_16rem]">
            <x-employee-lookup name="employee_id" :selected="$selectedEmployee" :scope="$lookupScope" required />
            <div>
                <label for="{{ $lookupScope }}_date" class="form-label">Handover date <span class="text-red-500">*</span></label>
                <input id="{{ $lookupScope }}_date" type="date" name="handover_date" x-model="date" max="{{ now()->toDateString() }}"
                       class="form-control" :class="errors.handover_date && 'is-invalid'">
            </div>
        </div>
    </x-ui.card>

    <x-ui.card title="Items" :padding="false">
        <x-slot:actions>
            <span class="text-xs text-slate-500" x-text="lines.length + (lines.length === 1 ? ' item' : ' items')"></span>
        </x-slot:actions>

        {{-- Add items --}}
        <div class="grid gap-4 border-b border-slate-100 px-5 py-4 lg:grid-cols-[1fr_auto]">
            <div class="relative" @click.outside="results = []">
                <label for="{{ $lookupScope }}_search" class="form-label">Add a device</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                    <input id="{{ $lookupScope }}_search" x-ref="deviceSearch" type="search" x-model="query" @input.debounce.300ms="searchDevices()"
                           @keydown.escape.stop="results = []" @keydown.enter.prevent autocomplete="off" maxlength="100"
                           placeholder="Asset ID, serial number or name of an available device" class="form-control pl-9 pr-9">
                    <span x-cloak x-show="searching" class="spinner absolute top-2.5 right-3 !size-4 !border-2" aria-label="Searching"></span>
                </div>
                <div x-cloak x-show="results.length || (searched && !searching)" class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                    <template x-for="d in results" :key="d.id">
                        <button type="button" @click="addDevice(d)" class="flex w-full items-start justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left last:border-0 hover:bg-ink-50">
                            <span class="min-w-0">
                                <span class="font-mono text-[13px] font-semibold text-ink-900" x-text="d.asset_code"></span>
                                <span class="block truncate text-sm text-slate-700" x-text="d.name + (d.specs ? ' (' + d.specs + ')' : '')"></span>
                                <span class="block text-xs text-slate-500" x-text="(d.serial_number ? 'Serial ' + d.serial_number + ', ' : '') + d.unit"></span>
                            </span>
                            <span class="shrink-0 text-xs font-medium text-brand-700">Add</span>
                        </button>
                    </template>
                    <p x-show="searched && !searching && !results.length" class="px-4 py-3 text-sm text-slate-500">No available device matches. Only devices with status Available can be handed over.</p>
                </div>
            </div>

            <div>
                <p class="form-label">Device category <span class="font-normal text-slate-400" x-show="!employee">(select the employee first)</span></p>
                <div class="flex gap-2">
                    <select x-model="stockCategory" :disabled="!employee" class="form-control w-52" aria-label="Device category">
                        <option value="">— Device category —</option>
                        <template x-for="s in stockLevels" :key="s.id">
                            <option :value="s.id" :disabled="s.available < 1" x-text="s.name + ' (' + s.available + ' in stock)'"></option>
                        </template>
                    </select>
                    <input type="number" min="1" max="1000" x-model.number="stockQty" :disabled="!employee" class="form-control w-20" aria-label="Quantity">
                    <x-ui.button variant="secondary" icon="plus" @click="addStock()" ::disabled="!stockCategory">Add</x-ui.button>
                </div>
            </div>
        </div>

        {{-- Lines --}}
        <div class="overflow-x-auto">
            <table class="data-table">
                <thead><tr><th class="w-10">Sl</th><th>Item</th><th>Description</th><th class="w-20">Qty</th><th>Accessories</th><th>Remarks</th><th class="w-10"><span class="sr-only">Remove</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="(line, i) in lines" :key="line.type === 'device' ? 'd' + line.device.id : 's' + line.device_category_id">
                        <tr class="align-top">
                            <td class="pt-4 text-slate-500 num" x-text="i + 1"></td>
                            <td class="min-w-48">
                                <input type="hidden" :name="`items[${i}][type]`" :value="line.type">
                                <template x-if="line.type === 'device'">
                                    <div>
                                        <input type="hidden" :name="`items[${i}][device_id]`" :value="line.device.id">
                                        <p class="font-medium text-ink-900" x-text="line.device.category"></p>
                                        <p class="font-mono text-xs text-brand-700" x-text="line.device.asset_code"></p>
                                        <p class="text-xs text-slate-500" x-text="line.device.serial_number ? 'Serial ' + line.device.serial_number : 'No serial recorded'"></p>
                                    </div>
                                </template>
                                <template x-if="line.type === 'stock'">
                                    <div>
                                        <input type="hidden" :name="`items[${i}][device_category_id]`" :value="line.device_category_id">
                                        <p class="font-medium text-ink-900" x-text="line.category_name"></p>
                                        <p class="text-xs text-slate-500">From stock</p>
                                    </div>
                                </template>
                            </td>
                            <td class="min-w-56">
                                <input type="text" :name="`items[${i}][description]`" x-model="line.description" maxlength="255" class="form-control"
                                       :placeholder="line.type === 'device' ? line.device.name + (line.device.specs ? ' (' + line.device.specs + ')' : '') : 'Brand / description'">
                            </td>
                            <td>
                                <template x-if="line.type === 'device'"><p class="pt-2 text-center num">1</p></template>
                                <template x-if="line.type === 'stock'">
                                    <div>
                                        <input type="number" min="1" max="1000" :name="`items[${i}][quantity]`" x-model.number="line.quantity" class="form-control"
                                               :class="stockFor(line.device_category_id) && line.quantity > stockFor(line.device_category_id).available && 'is-invalid'">
                                        <p class="mt-1 text-[11px] text-slate-500" x-show="stockFor(line.device_category_id)" x-text="stockFor(line.device_category_id)?.available + ' in stock'"></p>
                                    </div>
                                </template>
                            </td>
                            <td class="min-w-44">
                                <template x-if="line.type === 'device'">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($accessories as $acc)
                                            <button type="button" @click="toggleAccessory(line, {{ $acc->id }})"
                                                    class="rounded-full border px-2 py-0.5 text-xs transition-colors"
                                                    :class="line.accessories[{{ $acc->id }}] ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-slate-300 text-slate-600 hover:border-slate-400'"
                                                    :aria-pressed="!!line.accessories[{{ $acc->id }}]">{{ $acc->name }}</button>
                                            <template x-if="line.accessories[{{ $acc->id }}]"><input type="hidden" :name="`items[${i}][accessories][{{ $acc->id }}]`" value="1"></template>
                                        @endforeach
                                    </div>
                                </template>
                                <template x-if="line.type === 'stock'"><span class="text-xs text-slate-400">—</span></template>
                            </td>
                            <td class="min-w-40"><input type="text" :name="`items[${i}][remarks]`" x-model="line.remarks" maxlength="255" class="form-control" aria-label="Remarks"></td>
                            <td class="pt-3">
                                <button type="button" @click="remove(i)" class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" :aria-label="'Remove line ' + (i + 1)">
                                    <x-icon name="x" class="size-4" />
                                </button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <div x-show="!lines.length" class="px-5 py-10 text-center text-sm text-slate-500">
                No items yet. Search for a device above, or add laptop bags, keyboards and other items from stock.
            </div>
        </div>
    </x-ui.card>

    <x-ui.card title="Remarks">
        <textarea name="remarks" rows="2" maxlength="1000" x-model="remarks" class="form-control" placeholder="Anything to note on the handover form" aria-label="Remarks"></textarea>
    </x-ui.card>

    {{-- Action bar: sticks to the bottom of the page, or of the modal body --}}
    <div class="sticky bottom-0 z-10 -mx-px border-t border-slate-200 bg-white/95 backdrop-blur {{ $inModal ? '-mx-6 px-6' : 'rounded-t-lg px-4' }} py-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500">
                <span x-show="overStock.length" class="font-medium text-red-600">Some stock quantities exceed what is available. </span>
                <span x-show="!employee">Select an employee to continue.</span>
                <span x-show="reference" x-text="'Draft ' + reference"></span>
            </p>
            <div class="flex gap-2">
                @if ($inModal)
                    <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
                @else
                    <x-ui.button variant="secondary" :href="$cancelUrl">Cancel</x-ui.button>
                @endif
                <x-ui.button variant="secondary" ::disabled="saving || !employee || !lines.length" @click="submit('draft')">
                    <span x-text="saving ? 'Saving…' : 'Save draft'">Save draft</span>
                </x-ui.button>
                <x-ui.button icon="check" ::disabled="saving || !employee || !lines.length || overStock.length" @click="confirmComplete()">Complete handover</x-ui.button>
            </div>
        </div>
    </div>
</form>
