<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\DepartmentRequest;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Department::class);

        // Global scope limits this to the user's organizations.
        $departments = Department::with('organization')
            ->withCount('employees')
            ->orderBy('organization_id')->orderBy('name')
            ->get();

        return view('master.departments.index', [
            'departments' => $departments->groupBy('organization.name'),
            'organizations' => Organization::visibleTo($request->user())->active()->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Department::class);

        return view('master.departments.form', [
            'department' => (new Department)->forceFill(['is_active' => true]),
            'organizations' => Organization::visibleTo($request->user())->active()->orderBy('name')->get(),
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse|JsonResponse
    {
        $department = Department::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($department)->event('department_created')
            ->log("Created department {$department->name}");

        return $this->saved($request, route('departments.index'), "Department {$department->name} created.", 201);
    }

    public function edit(Request $request, Department $department): View|JsonResponse
    {
        $this->authorize('update', $department);

        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('departments.update', $department),
                'title' => $department->name,
                'organization' => $department->organization->name,
                'fields' => $department->only(['code', 'name', 'is_active']),
            ]);
        }

        return view('master.departments.form', [
            'department' => $department->load('organization'),
            'organizations' => collect([$department->organization]),
        ]);
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse|JsonResponse
    {
        $department->update($request->validated());

        activity('master')->causedBy($request->user())->performedOn($department)->event('department_updated')
            ->log("Updated department {$department->name}");

        return $this->saved($request, route('departments.index'), "Department {$department->name} updated.");
    }

    public function destroy(Request $request, Department $department): RedirectResponse
    {
        $this->authorize('delete', $department);

        $inUse = Employee::withoutGlobalScopes()->where('department_id', $department->id)->exists()
            || Device::withoutGlobalScopes()->where('department_id', $department->id)->exists();

        if ($inUse) {
            return back()->with('error', 'This department is used by employees or devices. Deactivate it instead.');
        }

        $department->delete();

        activity('master')->causedBy($request->user())->performedOn($department)->event('department_deleted')
            ->log("Deleted department {$department->name}");

        return redirect()->route('departments.index')->with('success', 'Department deleted.');
    }
}
