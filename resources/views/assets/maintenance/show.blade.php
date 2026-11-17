@php
    $isOpen = in_array($record->status->value, ['open', 'in_progress']);
    $tone = match ($record->status->value) { 'open', 'in_progress' => 'amber', 'completed' => 'green', 'unrepairable' => 'red', default => 'slate' };
@endphp
<x-layouts.app :title="$record->reference_no" :breadcrumbs="['Maintenance' => route('maintenance.index'), $record->reference_no => null]">
    <x-ui.page-header :title="$record->reference_no" :description="'Opened '.$record->created_at->format('d M Y').($record->creator ? ' by '.$record->creator->name : '')">
        <x-ui.badge :tone="$tone" class="text-xs">{{ $record->status->label() }}</x-ui.badge>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-6">
            <x-ui.card title="Device">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <a href="{{ route('devices.show', $record->device) }}" class="font-mono font-semibold text-brand-700 hover:underline">{{ $record->device->asset_code }}</a>
                        <p class="text-sm text-slate-600">{{ $record->device->name }}, {{ $record->device->category->name }}, serial {{ $record->device->serial_number ?? 'not recorded' }}</p>
                    </div>
                    <x-device-status :status="$record->device->status" />
                </div>
            </x-ui.card>

            <x-ui.card title="Problem">
                <p class="text-sm whitespace-pre-line text-slate-700">{{ $record->issue }}</p>
            </x-ui.card>

            @if (! $isOpen)
                <x-ui.card title="Outcome">
                    <dl class="grid gap-4 text-sm sm:grid-cols-3">
                        <div><dt class="text-slate-500">Result</dt><dd class="font-medium text-ink-900">{{ $record->status->label() }}</dd></div>
                        <div><dt class="text-slate-500">Closed on</dt><dd>{{ $record->completed_at?->format('d M Y') ?? $record->updated_at->format('d M Y') }}</dd></div>
                        <div><dt class="text-slate-500">Cost</dt><dd class="num">{{ $record->cost !== null ? number_format((float) $record->cost, 2) : '—' }}</dd></div>
                    </dl>
                    @if ($record->resolution)<p class="mt-4 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $record->resolution }}</p>@endif
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.card title="Repair details">
                @can('update', $record)
                    <form method="POST" action="{{ route('maintenance.update', $record) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.select name="supplier_id" label="Repair vendor" placeholder="In-house" :options="$suppliers" :selected="$record->supplier_id" />
                        <x-ui.input type="date" name="sent_at" label="Sent on" :value="$record->sent_at?->toDateString()" />
                        <x-ui.input type="date" name="expected_return_at" label="Expected back" :value="$record->expected_return_at?->toDateString()" />
                        <x-ui.input type="number" name="cost" label="Cost so far" :value="$record->cost" min="0" step="0.01" />
                        @if ($record->status->value === 'open')
                            <input type="hidden" name="mark_in_progress" value="0">
                            <x-ui.checkbox name="mark_in_progress" label="Vendor has started work" />
                        @endif
                        <x-ui.button type="submit" variant="secondary" class="w-full">Save details</x-ui.button>
                    </form>
                @else
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-slate-500">Vendor</dt><dd>{{ $record->supplier?->name ?? 'In-house' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Sent on</dt><dd>{{ $record->sent_at?->format('d M Y') ?? '—' }}</dd></div>
                        <div class="flex justify-between"><dt class="text-slate-500">Expected back</dt><dd>{{ $record->expected_return_at?->format('d M Y') ?? '—' }}</dd></div>
                    </dl>
                @endcan
            </x-ui.card>

            @can('update', $record)
                <x-ui.card title="Close maintenance" x-data="{ outcome: 'repaired' }">
                    <form method="POST" action="{{ route('maintenance.close', $record) }}" class="space-y-4">
                        @csrf
                        <fieldset class="grid gap-2">
                            <legend class="form-label">Outcome</legend>
                            <label class="flex cursor-pointer items-start gap-2.5 rounded-md border border-slate-200 p-2.5 has-checked:border-emerald-500 has-checked:bg-emerald-50/50">
                                <input type="radio" name="outcome" value="repaired" x-model="outcome" class="mt-0.5 accent-emerald-600">
                                <span class="text-sm"><span class="font-medium">Repaired</span><span class="block text-xs text-slate-500">Device becomes available.</span></span>
                            </label>
                            <label class="flex cursor-pointer items-start gap-2.5 rounded-md border border-slate-200 p-2.5 has-checked:border-red-400 has-checked:bg-red-50/50">
                                <input type="radio" name="outcome" value="unrepairable" x-model="outcome" class="mt-0.5 accent-red-600">
                                <span class="text-sm"><span class="font-medium">Cannot be repaired</span><span class="block text-xs text-slate-500">Device is marked damaged.</span></span>
                            </label>
                        </fieldset>
                        <div>
                            <label for="f_resolution" class="form-label">What was done <span class="text-red-500">*</span></label>
                            <textarea id="f_resolution" name="resolution" rows="2" required maxlength="2000" class="form-control">{{ old('resolution') }}</textarea>
                            @error('resolution')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input type="number" name="cost" label="Final cost" :value="$record->cost" min="0" step="0.01" />
                        <x-ui.input type="date" name="completed_at" label="Returned on" required :value="now()->toDateString()" />
                        <x-ui.button type="submit" class="w-full" icon="check">Close maintenance</x-ui.button>
                    </form>
                </x-ui.card>

                <form method="POST" action="{{ route('maintenance.cancel', $record) }}" class="space-y-2" x-data
                      @submit.prevent="$dispatch('confirm', { title: 'Cancel maintenance?', message: 'The device goes back to {{ strtolower($record->status_before->label()) }}.', confirmLabel: 'Cancel maintenance', form: $el })">
                    @csrf
                    <x-ui.input name="reason" label="Cancel instead" required maxlength="255" placeholder="Reason, e.g. sent by mistake" />
                    <x-ui.button type="submit" variant="ghost" class="w-full text-red-600 hover:bg-red-50">Cancel maintenance</x-ui.button>
                </form>
            @endcan
        </div>
    </div>
</x-layouts.app>
