@php $editing = $user->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit user' : 'New user'"
               :breadcrumbs="['Users' => route('admin.users.index'), ($editing ? $user->name : 'New user') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$user->name : 'New user'"
                      description="Roles decide what the user can do. Unit and organization access decide whose data they can see." />

    @if ($errors->any())
        <x-ui.alert type="error" title="Please fix the highlighted fields." class="mb-6" />
    @endif

    <form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Account">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="name" label="Full name" :value="$user->name" required maxlength="150" />
                <x-ui.input name="username" label="Username" :value="$user->username" required maxlength="50"
                            hint="Letters, numbers, dashes and underscores." autocomplete="off" />
                <x-ui.input type="email" name="email" label="Email address" :value="$user->email" required maxlength="150" />
                @unless ($editing)
                    <x-ui.input type="password" name="password" label="Temporary password" autocomplete="new-password"
                                hint="Leave blank to generate one. The user must change it at first login." />
                    <x-ui.input type="password" name="password_confirmation" label="Confirm temporary password" autocomplete="new-password" />
                @endunless
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <x-employee-lookup name="employee_id" label="Linked employee (optional)" :selected="$user->employee" />
                <p class="form-hint">Links this login to an employee record, so the user can see their own devices.</p>
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $user->is_active ?? true)" label="Account is active"
                               description="Inactive users cannot sign in." />
            </div>
        </x-ui.card>

        <x-ui.card title="Roles" description="You can only assign roles ranked below your own.">
            @error('roles')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($roles as $role)
                    <label class="flex cursor-pointer items-start gap-3 rounded-md border border-slate-200 p-3 hover:border-brand-300 has-checked:border-brand-500 has-checked:bg-brand-50/50">
                        <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, array_map('intval', $selectedRoles)))
                               class="mt-0.5 size-4 accent-brand-700">
                        <span>
                            <span class="block text-sm font-semibold text-slate-800">{{ $role->label }}</span>
                            <span class="block text-xs text-slate-500">{{ $role->description }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </x-ui.card>

        @if ($organizations->isNotEmpty())
            <x-ui.card title="Organization access" description="Grants every unit of the organization, including units added later. Use for Organization Admins.">
                @error('organizations')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($organizations as $org)
                        <x-ui.checkbox name="organizations[]" :value="$org->id" :label="$org->name" :description="$org->code"
                                       :checked="in_array($org->id, array_map('intval', $selectedOrganizations))" />
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        <x-ui.card title="Unit access" description="The user sees only data belonging to these units.">
            @error('units')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
            @forelse ($units as $orgName => $orgUnits)
                <fieldset @class(['mt-5 border-t border-slate-100 pt-4' => ! $loop->first])>
                    <legend class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ $orgName }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($orgUnits as $unit)
                            <x-ui.checkbox name="units[]" :value="$unit->id" :label="$unit->name" :description="$unit->type->label().' · '.$unit->code"
                                           :checked="in_array($unit->id, array_map('intval', $selectedUnits))" />
                        @endforeach
                    </div>
                </fieldset>
            @empty
                <p class="text-sm text-slate-500">No units available.</p>
            @endforelse
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="$editing ? route('admin.users.show', $user) : route('admin.users.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create user' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
