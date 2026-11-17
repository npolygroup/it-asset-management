<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Admin\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    public function index(): View
    {
        $this->authorize('viewAny', Role::class);

        return view('admin.roles.index', [
            'roles' => Role::withCount(['users', 'permissions'])->orderByDesc('level')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Role::class);

        return view('admin.roles.form', $this->formData(new Role(['level' => 10])));
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $role = $this->roles->create($request->user(), $request->validated());

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->label} created.");
    }

    public function edit(Role $role): View
    {
        $this->authorize('update', $role);

        return view('admin.roles.form', $this->formData($role->load('permissions')));
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $this->roles->update($request->user(), $role, $request->validated());

        return redirect()->route('admin.roles.index')->with('success', "Role {$role->label} updated.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        $this->authorize('delete', $role);

        $this->roles->delete($request->user(), $role);

        return redirect()->route('admin.roles.index')->with('success', 'Role deleted.');
    }

    private function formData(Role $role): array
    {
        return [
            'role' => $role,
            'groups' => Permission::orderBy('id')->get()->groupBy('group'),
            'groupLabels' => collect(config('itams.permissions'))->map(fn ($g) => $g['label']),
            'selected' => old('permissions', $role->exists ? $role->permissions->pluck('id')->all() : []),
        ];
    }
}
