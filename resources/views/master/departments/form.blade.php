@php $editing = $department->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit department' : 'New department'"
               :breadcrumbs="['Departments' => route('departments.index'), ($editing ? $department->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$department->name : 'New department'" />

    <form method="POST" action="{{ $editing ? route('departments.update', $department) : route('departments.store') }}" class="max-w-2xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <div class="grid gap-5 sm:grid-cols-2">
                @if ($editing)
                    <div class="sm:col-span-2">
                        <p class="form-label">Organization</p>
                        <p class="text-sm text-slate-800">{{ $department->organization->name }}</p>
                    </div>
                @else
                    <x-ui.select name="organization_id" label="Organization" required placeholder="— Select —" class="sm:col-span-2"
                                 :options="$organizations->pluck('name', 'id')" :selected="$organizations->count() === 1 ? $organizations->first()->id : null" />
                @endif
                <x-ui.input name="code" label="Code" :value="$department->code" required maxlength="20" class="uppercase" />
                <x-ui.input name="name" label="Name" :value="$department->name" required maxlength="150" />
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $department->is_active)" label="Active" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('departments.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create department' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
