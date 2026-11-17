@php $editing = $unit->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit unit' : 'New unit'"
               :breadcrumbs="['Units' => route('units.index'), ($editing ? $unit->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$unit->name : 'New unit'" />

    <form method="POST" action="{{ $editing ? route('units.update', $unit) : route('units.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <div class="grid gap-5 sm:grid-cols-2">
                @if ($editing)
                    <div>
                        <p class="form-label">Organization</p>
                        <p class="py-2 text-sm text-slate-800">{{ $unit->organization->name }}</p>
                    </div>
                @else
                    <x-ui.select name="organization_id" label="Organization" required placeholder="— Select —"
                                 :options="$organizations->pluck('name', 'id')" :selected="$organizations->count() === 1 ? $organizations->first()->id : null" />
                @endif
                <x-ui.select name="type" label="Type" required :options="$types" :selected="$unit->type?->value" />
                <x-ui.input name="code" label="Code" :value="$unit->code" required maxlength="20" hint="Unique within the organization, e.g. F1." class="uppercase" />
                <x-ui.input name="name" label="Name" :value="$unit->name" required maxlength="150" />
                <x-ui.input name="address" label="Address" :value="$unit->address" maxlength="255" class="sm:col-span-2" />
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $unit->is_active)" label="Active"
                               description="Inactive units cannot receive new employees or devices." />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('units.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create unit' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
