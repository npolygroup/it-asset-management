@php $editing = $organization->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit organization' : 'New organization'"
               :breadcrumbs="['Organizations' => route('organizations.index'), ($editing ? $organization->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$organization->name : 'New organization'" />

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('organizations.update', $organization) : route('organizations.store') }}" class="max-w-3xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <div class="grid gap-5 sm:grid-cols-[1fr_2fr]">
                <x-ui.input name="code" label="Code" :value="$organization->code" required maxlength="20" hint="Used in asset IDs, e.g. NPG-LAP-000001." class="uppercase" />
                <x-ui.input name="name" label="Name" :value="$organization->name" required maxlength="150" />
                <x-ui.input name="short_name" label="Short name" :value="$organization->short_name" maxlength="50" />
                <x-ui.input name="address" label="Address" :value="$organization->address" maxlength="255" />
                <x-ui.input name="phone" label="Phone" :value="$organization->phone" maxlength="30" />
                <x-ui.input type="email" name="email" label="Email" :value="$organization->email" maxlength="150" />
            </div>
        </x-ui.card>

        <x-ui.card title="Logo" description="Printed on handover and takeover forms. PNG or JPG, up to 1 MB.">
            <div class="flex flex-wrap items-center gap-5">
                @if ($organization->logoUrl())
                    <img src="{{ $organization->logoUrl() }}" alt="Current logo" class="h-16 rounded border border-slate-200 bg-white object-contain p-1">
                @endif
                <div>
                    <input type="file" name="logo" accept="image/png,image/jpeg" class="block text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                    @error('logo')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </x-ui.card>

        <x-ui.card>
            <input type="hidden" name="is_active" value="0">
            <x-ui.checkbox name="is_active" :checked="old('is_active', $organization->is_active)" label="Active"
                           description="Inactive organizations cannot be chosen for new records. Existing history is kept." />
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('organizations.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create organization' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
