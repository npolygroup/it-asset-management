<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $actor = $request->user();

        $users = User::visibleTo($actor)
            ->with(['roles', 'units.organization', 'organizations'])
            ->when($filters['search'] ?? null, function ($q, $term) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                    ->orWhere('username', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"));
            })
            ->when($filters['role'] ?? null, fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
            ->when($filters['unit'] ?? null, fn ($q, $unit) => $q->whereHas('units', fn ($u) => $u->where('units.id', $unit)))
            ->when(($filters['status'] ?? null) === 'active', fn ($q) => $q->where('is_active', true))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // Every row came from visibleTo($actor): spare the policy a query per row.
        $actor->markUsersVisible($users);

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $filters,
            'roles' => Role::orderByDesc('level')->get(['name', 'label']),
            'units' => Unit::visibleTo($actor)->with('organization')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', User::class);

        return view('admin.users.form', $this->formData($request->user(), (new User)->forceFill(['is_active' => true])));
    }

    public function store(UserRequest $request): RedirectResponse
    {
        [$user, $temporaryPassword] = $this->users->create($request->user(), $request->validated());

        $redirect = redirect()->route('admin.users.show', $user)->with('success', "User {$user->username} created.");

        return $temporaryPassword
            ? $redirect->with('temporary_password', $temporaryPassword)
            : $redirect;
    }

    public function show(Request $request, User $user): View
    {
        $this->authorize('view', $user);

        $user->load(['roles', 'units.organization', 'organizations', 'employee', 'creator']);

        return view('admin.users.show', [
            'user' => $user,
            'logins' => $user->loginHistories()->latest('created_at')->limit(20)->get(),
        ]);
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorize('update', $user);

        $user->load(['roles', 'units', 'organizations']);

        return view('admin.users.form', $this->formData($request->user(), $user));
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($request->user(), $user, $request->validated());

        return redirect()->route('admin.users.show', $user)->with('success', 'User updated.');
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->authorize('toggleStatus', $user);

        $this->users->setActive($request->user(), $user, ! $user->is_active);

        return back()->with('success', $user->is_active ? 'User activated.' : 'User deactivated and signed out.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $temporary = $this->users->resetPassword($request->user(), $user);

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Password reset. The user must change it at next login.')
            ->with('temporary_password', $temporary);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorize('delete', $user);

        $this->users->delete($request->user(), $user);

        return redirect()->route('admin.users.index')->with('success', "User {$user->username} deleted.");
    }

    private function formData(User $actor, User $user): array
    {
        $scope = $actor->accessScope();

        return [
            'user' => $user,
            'roles' => Role::assignableBy($actor)->orderByDesc('level')->get(),
            'units' => Unit::visibleTo($actor)->active()->with('organization')
                ->orderBy('organization_id')->orderBy('name')->get()->groupBy('organization.name'),
            'organizations' => $scope->canGrantOrganizations()
                ? Organization::active()->when(! $scope->isUnrestricted(),
                    fn ($q) => $q->whereIn('id', $scope->managedOrganizationIds()))->orderBy('name')->get()
                : collect(),
            'selectedRoles' => old('roles', $user->exists ? $user->roles->pluck('id')->all() : []),
            'selectedUnits' => old('units', $user->exists ? $user->units->pluck('id')->all() : []),
            'selectedOrganizations' => old('organizations', $user->exists ? $user->organizations->pluck('id')->all() : []),
        ];
    }
}
