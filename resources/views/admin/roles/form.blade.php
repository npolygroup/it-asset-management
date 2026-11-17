@php $editing = $role->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit role' : 'New role'"
               :breadcrumbs="['Roles & Permissions' => route('admin.roles.index'), ($editing ? $role->label : 'New role') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$role->label : 'New role'"
                      :description="$editing && $role->is_system ? 'System role: the name and level are fixed; permissions can be adjusted.' : 'A role is a named set of permissions.'" />

    @if ($errors->any())
        <x-ui.alert type="error" title="Please fix the highlighted fields." class="mb-6">
            @foreach (['permissions', 'level', 'role'] as $key)
                @error($key)<p>{{ $message }}</p>@enderror
            @endforeach
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="space-y-6"
          x-data="{ toggleGroup(group, on) { document.querySelectorAll('[data-group=' + group + ']').forEach(el => el.checked = on) } }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Role details">
            <div class="grid gap-5 sm:grid-cols-[2fr_3fr_1fr]">
                <x-ui.input name="label" label="Name" :value="$role->label" required maxlength="100" />
                <x-ui.input name="description" label="Description" :value="$role->description" maxlength="255" />
                <x-ui.input type="number" name="level" label="Level" :value="$role->level" required min="1" max="99"
                            :disabled="$editing && $role->is_system" hint="1–99. Higher manages lower." />
                @if ($editing && $role->is_system)<input type="hidden" name="level" value="{{ $role->level }}">@endif
            </div>
        </x-ui.card>

        <x-ui.card title="Permissions" description="Every permission is also checked on the server for each request.">
            <div class="grid gap-x-8 gap-y-6 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($groups as $group => $permissions)
                    <fieldset>
                        <div class="mb-2 flex items-center justify-between border-b border-slate-100 pb-1.5">
                            <legend class="text-xs font-semibold tracking-wide text-slate-600 uppercase">{{ $groupLabels[$group] ?? $group }}</legend>
                            <span class="flex gap-2 text-[11px]">
                                <button type="button" class="text-brand-700 hover:underline" @click="toggleGroup('{{ $group }}', true)">All</button>
                                <button type="button" class="text-slate-500 hover:underline" @click="toggleGroup('{{ $group }}', false)">None</button>
                            </span>
                        </div>
                        <div class="space-y-2">
                            @foreach ($permissions as $permission)
                                <label class="flex cursor-pointer items-start gap-2.5">
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" data-group="{{ $group }}"
                                           @checked(in_array($permission->id, array_map('intval', $selected))) class="mt-0.5 size-4 accent-brand-700">
                                    <span>
                                        <span class="block text-sm text-slate-800">{{ $permission->label }}</span>
                                        <span class="block font-mono text-[11px] text-slate-400">{{ $permission->name }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('admin.roles.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create role' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
