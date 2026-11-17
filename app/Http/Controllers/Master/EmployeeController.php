<?php

namespace App\Http\Controllers\Master;

use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\EmployeeRequest;
use App\Http\Requests\Master\EmployeeTransferRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Unit;
use App\Services\Employee\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(private readonly EmployeeService $employees) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Employee::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'unit' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(EmployeeStatus::class)],
        ]);

        $employees = Employee::query() // scoped to the user's units by the global scope
            ->with(['unit', 'department'])
            ->withCount('activeAssignments')
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('employee_code', 'like', "{$term}%")
                ->orWhere('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")))
            ->when($filters['unit'] ?? null, fn ($q, $id) => $q->where('unit_id', $id))
            ->when($filters['department'] ?? null, fn ($q, $id) => $q->where('department_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('master.employees.index', [
            'employees' => $employees,
            'filters' => $filters,
            'units' => Unit::visibleTo($request->user())->orderBy('name')->pluck('name', 'id'),
            'departments' => Department::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Employee::class);

        $employee = new Employee(['employee_code' => (string) $request->query('code', '')]);

        return view('master.employees.form', $this->formData($request, $employee));
    }

    public function store(EmployeeRequest $request): RedirectResponse|JsonResponse
    {
        $employee = $this->employees->create($request->user(), $request->validated());

        // JSON: used by the "Employee not found → create" modal on handover/takeover forms.
        if ($request->expectsJson()) {
            return response()->json(['employee' => $this->employees->present($employee), 'show_url' => route('employees.show', $employee)], 201);
        }

        return redirect()->route('employees.show', $employee)->with('success', "Employee {$employee->employee_code} created.");
    }

    public function show(Employee $employee): View
    {
        $this->authorize('view', $employee);

        $employee->load([
            'organization', 'unit', 'department', 'reportingManager', 'creator',
            'activeAssignments.device', 'activeAssignments.category', 'activeAssignments.handover',
            'transfers' => fn ($q) => $q->with(['fromUnit', 'toUnit'])->latest('effective_date'),
        ]);

        return view('master.employees.show', [
            'employee' => $employee,
            'units' => Unit::visibleTo(request()->user())->active()->with('organization')->orderBy('name')->get(),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_id']),
            'statuses' => EmployeeStatus::options(),
        ]);
    }

    /** HTML: full-page form (fallback). JSON: field values for the global employee modal. */
    public function edit(Request $request, Employee $employee): View|JsonResponse
    {
        $this->authorize('update', $employee);

        if ($request->expectsJson()) {
            $employee->load('unit.organization');

            return response()->json([
                'id' => $employee->id,
                'update_url' => route('employees.update', $employee),
                'show_url' => route('employees.show', $employee),
                'unit_name' => $employee->unit->name.' ('.$employee->unit->organization->code.')',
                'organization_name' => $employee->unit->organization->name,
                // Lets the modal keep the current unit selectable even if it was deactivated since.
                'current_unit' => ['id' => $employee->unit->id, 'name' => $employee->unit->name, 'organization_id' => $employee->unit->organization_id, 'org' => $employee->unit->organization->code],
                'current_organization' => ['id' => $employee->unit->organization->id, 'name' => $employee->unit->organization->name, 'code' => $employee->unit->organization->code],
                'can_change_unit' => $request->user()->can('transfer', $employee),
                'fields' => [
                    'employee_code' => $employee->employee_code,
                    'organization_id' => $employee->organization_id,
                    'name' => $employee->name,
                    'mobile' => $employee->mobile,
                    'email' => $employee->email,
                    'department_id' => $employee->department_id,
                    'designation' => $employee->designation,
                    'pabx' => $employee->pabx,
                    'floor' => $employee->floor,
                    'joining_date' => $employee->joining_date?->toDateString(),
                    'unit_id' => $employee->unit_id,
                    'reporting_manager_id' => $employee->reporting_manager_id,
                    'working_zone' => $employee->working_zone,
                    'ip_address' => $employee->ip_address,
                    'end_date' => $employee->end_date?->toDateString(),
                ],
            ]);
        }

        return view('master.employees.form', $this->formData($request, $employee->load('unit')));
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse|JsonResponse
    {
        $this->employees->update($request->user(), $employee, $request->validated());

        if ($request->expectsJson()) {
            return response()->json(['employee' => $this->employees->present($employee->fresh()), 'show_url' => route('employees.show', $employee)]);
        }

        return redirect()->route('employees.show', $employee)->with('success', 'Employee updated.');
    }

    /** Dropdown data for the global employee modal, loaded on first open (scoped to the user). */
    public function formOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('employee.create') || $request->user()->can('employee.update'), 403);

        $user = $request->user();
        $units = Unit::visibleTo($user)->active()->with('organization:id,code,name')->orderBy('name')->get();

        return response()->json([
            'organizations' => $units->pluck('organization')->unique('id')->sortBy('name')->values()
                ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'code' => $o->code]),
            'units' => $units->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'organization_id' => $u->organization_id, 'org' => $u->organization->code]),
            'departments' => Department::where('is_active', true)->with('organization:id,code')->orderBy('name')->get(['id', 'name', 'organization_id'])
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'organization_id' => $d->organization_id, 'org' => $d->organization->code]),
            'managers' => Employee::where('status', EmployeeStatus::Active)->orderBy('name')->limit(1000)
                ->get(['id', 'employee_code', 'name'])
                ->map(fn ($e) => ['id' => $e->id, 'label' => $e->employee_code.' · '.$e->name]),
        ]);
    }

    /** GET /employees/lookup?code=6586 → JSON (see EmployeeService::lookup for statuses). */
    public function lookup(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Employee::class);

        $data = $request->validate(['code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/']]);

        return response()->json($this->employees->lookup($request->user(), $data['code']));
    }

    public function transfer(EmployeeTransferRequest $request, Employee $employee): RedirectResponse
    {
        $this->employees->transfer($request->user(), $employee, $request->validated());

        return redirect()->route('employees.show', $employee)->with('success', 'Employee transferred.');
    }

    public function changeStatus(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorize('changeStatus', $employee);

        $data = $request->validate([
            'status' => ['required', Rule::enum(EmployeeStatus::class)],
            'end_date' => ['nullable', 'required_if:status,resigned,terminated', 'date'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ]);

        $status = EmployeeStatus::from($data['status']);
        $outstanding = $this->employees->changeStatus($request->user(), $employee, $status, $data['end_date'] ?? null, $data['remarks'] ?? null);

        $redirect = redirect()->route('employees.show', $employee)->with('success', "Status changed to {$status->label()}.");

        return $outstanding > 0 && $status !== EmployeeStatus::Active
            ? $redirect->with('warning', "This employee still holds {$outstanding} item(s). Record a takeover to clear them.")
            : $redirect;
    }

    private function formData(Request $request, Employee $employee): array
    {
        $units = Unit::visibleTo($request->user())->active()->with('organization')
            ->orderBy('organization_id')->orderBy('name')->get();

        // Keep the employee's current unit selectable even if it has been deactivated since.
        if ($employee->exists && ! $units->contains('id', $employee->unit_id)) {
            $units->push($employee->unit->load('organization'));
        }

        return [
            'employee' => $employee,
            'units' => $units,
            'organizations' => $units->pluck('organization')->unique('id')->sortBy('name')->values(),
            'canChangeUnit' => ! $employee->exists || $request->user()->can('transfer', $employee),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_id']),
            'managers' => Employee::where('status', EmployeeStatus::Active)
                ->when($employee->exists, fn ($q) => $q->whereKeyNot($employee->id))
                ->orderBy('name')->limit(500)->get(['id', 'employee_code', 'name']),
        ];
    }
}
