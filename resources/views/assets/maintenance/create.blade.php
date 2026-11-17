<x-layouts.app title="Send for maintenance" :breadcrumbs="['Maintenance' => route('maintenance.index'), 'Send for maintenance' => null]">
    <x-ui.page-header title="Send device for maintenance" description="The device is marked Under maintenance until the record is closed." />

    @if ($errors->any())
        <x-ui.alert type="error" class="mb-6 max-w-3xl">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('maintenance.store') }}" class="max-w-3xl space-y-6">
        @csrf
        <x-ui.card title="Device">
            @if ($device)
                <input type="hidden" name="device_id" value="{{ $device->id }}">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="font-mono font-semibold text-ink-900">{{ $device->asset_code }}</p>
                        <p class="text-sm text-slate-600">{{ $device->name }}, serial {{ $device->serial_number ?? 'not recorded' }}</p>
                    </div>
                    <x-device-status :status="$device->status" />
                </div>
            @else
                <x-ui.select name="device_id" label="Device" required placeholder="— Select an available or damaged device —"
                             :options="$devices->mapWithKeys(fn ($d) => [$d->id => $d->asset_code.'  '.$d->name.($d->serial_number ? ' (SN '.$d->serial_number.')' : '').($d->status->value === 'damaged' ? ' [damaged]' : '')])"
                             hint="Assigned devices must be returned through a takeover first." />
            @endif
        </x-ui.card>

        <x-ui.card title="Repair details">
            <div class="grid gap-5 sm:grid-cols-3">
                <div class="sm:col-span-3">
                    <label for="f_issue" class="form-label">Problem description <span class="text-red-500">*</span></label>
                    <textarea id="f_issue" name="issue" rows="3" required maxlength="2000" class="form-control @error('issue') is-invalid @enderror"
                              placeholder="e.g. Battery drains within an hour; keyboard keys not responding">{{ old('issue') }}</textarea>
                </div>
                <x-ui.select name="supplier_id" label="Repair vendor" placeholder="In-house" :options="$suppliers" />
                <x-ui.input type="date" name="sent_at" label="Sent on" :value="now()->toDateString()" />
                <x-ui.input type="date" name="expected_return_at" label="Expected back" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="$device ? route('devices.show', $device) : route('maintenance.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="wrench">Send for maintenance</x-ui.button>
        </div>
    </form>
</x-layouts.app>
