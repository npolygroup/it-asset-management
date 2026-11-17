<?php

namespace App\Http\Controllers\Transaction;

use App\Enums\AttachmentCategory;
use App\Enums\ReturnCondition;
use App\Enums\TakeoverReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\TakeoverRequest;
use App\Models\Employee;
use App\Models\Takeover;
use App\Services\Support\AttachmentService;
use App\Services\Transaction\TakeoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TakeoverController extends Controller
{
    public function __construct(private readonly TakeoverService $takeovers) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Takeover::class);

        $filters = $request->validate([
            'reason' => ['nullable', Rule::enum(TakeoverReason::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $takeovers = Takeover::query() // unit-scoped
            ->with(['employee', 'takenOverBy'])
            ->withCount('items')
            ->when($filters['reason'] ?? null, fn ($q, $r) => $q->where('reason', $r))
            ->when($filters['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('reference_no', 'like', "%{$t}%")
                ->orWhereHas('employee', fn ($e) => $e->where('employee_code', 'like', "{$t}%")->orWhere('name', 'like', "%{$t}%"))))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('takeover_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('takeover_date', '<=', $d))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        // ?open=create[&employee=ID] (from an employee or handover row) opens the modal straight away.
        $autoOpen = null;
        if ($request->query('open') === 'create' && $request->user()->can('create', Takeover::class)) {
            $preset = $request->filled('employee') ? Employee::find($request->integer('employee')) : null; // scoped
            $autoOpen = ['config' => ['employee' => $preset ? app(\App\Services\Employee\EmployeeService::class)->present($preset) : null]];
        }

        return view('transactions.takeovers.index', [
            'takeovers' => $takeovers,
            'filters' => $filters,
            'reasons' => TakeoverReason::options(),
            'conditions' => ReturnCondition::options(),
            'autoOpen' => $autoOpen,
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Takeover::class);

        $employee = $request->filled('employee') ? Employee::find($request->integer('employee')) : null;

        return view('transactions.takeovers.form', [
            'employee' => $employee,
            'reasons' => TakeoverReason::options(),
            'conditions' => ReturnCondition::options(),
        ]);
    }

    public function store(TakeoverRequest $request): RedirectResponse|JsonResponse
    {
        $takeover = $this->takeovers->complete($request->user(), $request->validated());
        $message = "Takeover {$takeover->reference_no} completed.";

        return $request->expectsJson()
            ? response()->json(['redirect' => route('takeovers.show', $takeover), 'message' => $message], 201)
            : redirect()->route('takeovers.show', $takeover)->with('success', $message);
    }

    public function show(Takeover $takeover): View
    {
        $this->authorize('view', $takeover);

        return view('transactions.takeovers.show', [
            'takeover' => $takeover->load([
                'items.assignment.category', 'items.assignment.handover', 'items.assignment.accessories.accessory',
                'items.device', 'employee', 'takenOverBy', 'attachments' => fn ($q) => $q->latest('id'),
            ]),
        ]);
    }

    public function print(Takeover $takeover): View
    {
        $this->authorize('view', $takeover);

        return view('transactions.takeovers.print', [
            'takeover' => $takeover->load([
                'items.assignment.category', 'items.assignment.handover', 'items.assignment.accessories.accessory',
                'items.device', 'organization', 'takenOverBy',
            ]),
        ]);
    }

    /** JSON: what the employee currently holds. Employee binding is unit-scoped (other units → 404). */
    public function holdings(Employee $employee): JsonResponse
    {
        $this->authorize('create', Takeover::class);

        return response()->json($this->takeovers->holdings($employee));
    }

    public function attach(Request $request, Takeover $takeover, AttachmentService $attachments): RedirectResponse
    {
        $this->authorize('attach', $takeover);

        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);

        $attachments->store($takeover, $request->file('file'), AttachmentCategory::SignedForm, $request->user());

        activity('takeover')->causedBy($request->user())->performedOn($takeover)->event('takeover_signed_copy')
            ->log("Uploaded signed copy for {$takeover->reference_no}");

        return back()->with('success', 'Signed copy uploaded.');
    }
}
