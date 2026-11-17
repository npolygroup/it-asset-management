<?php

namespace App\Http\Controllers\Transaction;

use App\Enums\AttachmentCategory;
use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\HandoverRequest;
use App\Models\Device;
use App\Models\DeviceAccessory;
use App\Models\DeviceCategory;
use App\Models\Handover;
use App\Models\ItemStock;
use App\Services\Support\AttachmentService;
use App\Services\Transaction\HandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HandoverController extends Controller
{
    public function __construct(private readonly HandoverService $handovers) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Handover::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TransactionStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $handovers = Handover::query() // unit-scoped
            ->with(['employee', 'handedOverBy'])
            ->withCount('items')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('reference_no', 'like', "%{$t}%")
                ->orWhereHas('employee', fn ($e) => $e->where('employee_code', 'like', "{$t}%")->orWhere('name', 'like', "%{$t}%"))
                ->orWhereHas('items', fn ($i) => $i->where('serial_number', 'like', "%{$t}%"))))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('handover_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('handover_date', '<=', $d))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('transactions.handovers.index', [
            'handovers' => $handovers,
            'filters' => $filters,
            'counts' => Handover::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'accessories' => DeviceAccessory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // ?open=create (e.g. from the dashboard shortcut) opens the modal straight away.
            'autoOpen' => $request->query('open') === 'create' && $request->user()->can('create', Handover::class),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Handover::class);

        return view('transactions.handovers.form', $this->formData(new Handover(['handover_date' => now()->toDateString()])));
    }

    public function store(HandoverRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        // Draft + completion share one transaction: if completion fails, no orphan draft remains.
        $handover = DB::transaction(function () use ($request, $data) {
            $handover = $this->handovers->saveDraft($request->user(), $data);

            return $data['action'] === 'complete' ? $this->handovers->complete($request->user(), $handover) : $handover;
        });

        return $this->handoverSaved($request, $handover);
    }

    /** Same response for full-page and modal saves (modal → JSON with redirect + message). */
    private function handoverSaved(Request $request, Handover $handover): RedirectResponse|JsonResponse
    {
        $message = $handover->status === TransactionStatus::Completed
            ? "Handover {$handover->reference_no} completed. Devices are now assigned."
            : "Draft {$handover->reference_no} saved.";

        return $request->expectsJson()
            ? response()->json(['redirect' => route('handovers.show', $handover), 'message' => $message])
            : redirect()->route('handovers.show', $handover)->with('success', $message);
    }

    public function show(Handover $handover): View
    {
        $this->authorize('view', $handover);

        $handover->load(['items.category', 'items.device', 'items.assignment.takeoverItem.takeover', 'employee',
            'handedOverBy', 'organization', 'unit', 'attachments' => fn ($q) => $q->latest('id')]);

        return view('transactions.handovers.show', [
            'handover' => $handover,
            'accessoryNames' => DeviceAccessory::pluck('name', 'id'),
        ]);
    }

    /** HTML: full-page form. JSON: the draft for the handover modal. */
    public function edit(Request $request, Handover $handover): View|JsonResponse
    {
        $this->authorize('update', $handover);

        $handover->load(['items.device.category', 'items.category', 'employee']);

        if ($request->expectsJson()) {
            return response()->json([
                'title' => 'Edit draft '.$handover->reference_no,
                'reference' => $handover->reference_no,
                'updateUrl' => route('handovers.update', $handover),
                'employee' => app(\App\Services\Employee\EmployeeService::class)->present($handover->employee),
                'lines' => $this->initialLines($handover),
                'date' => $handover->handover_date->toDateString(),
                'remarks' => $handover->remarks ?? '',
            ]);
        }

        return view('transactions.handovers.form', $this->formData($handover));
    }

    public function update(HandoverRequest $request, Handover $handover): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $handover = DB::transaction(function () use ($request, $handover, $data) {
            $handover = $this->handovers->saveDraft($request->user(), $data, $handover);

            return $data['action'] === 'complete' ? $this->handovers->complete($request->user(), $handover) : $handover;
        });

        return $this->handoverSaved($request, $handover);
    }

    public function complete(Request $request, Handover $handover): RedirectResponse
    {
        $this->authorize('update', $handover);

        $this->handovers->complete($request->user(), $handover);

        return redirect()->route('handovers.show', $handover)->with('success', "Handover {$handover->reference_no} completed. Devices are now assigned.");
    }

    public function cancel(Request $request, Handover $handover): RedirectResponse
    {
        $this->authorize('update', $handover);

        $this->handovers->cancel($request->user(), $handover);

        return redirect()->route('handovers.show', $handover)->with('success', 'Draft cancelled.');
    }

    public function print(Handover $handover): View
    {
        $this->authorize('view', $handover);

        return view('transactions.handovers.print', [
            'handover' => $handover->load(['items.category', 'items.device', 'organization', 'handedOverBy']),
            'accessoryNames' => DeviceAccessory::pluck('name', 'id'),
        ]);
    }

    public function attach(Request $request, Handover $handover, AttachmentService $attachments): RedirectResponse
    {
        $this->authorize('attach', $handover);

        $request->validate(['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120']]);

        $attachments->store($handover, $request->file('file'), AttachmentCategory::SignedForm, $request->user());

        activity('handover')->causedBy($request->user())->performedOn($handover)->event('handover_signed_copy')
            ->log("Uploaded signed copy for {$handover->reference_no}");

        return back()->with('success', 'Signed copy uploaded.');
    }

    // ---- JSON endpoints used by the form ----------------------------------

    /** Available devices matching ?q= (asset ID, serial, name). Scoped and Available only (Rule 2). */
    public function availableDevices(Request $request): JsonResponse
    {
        $this->authorize('create', Handover::class);

        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';

        $devices = Device::with(['category', 'unit'])
            ->where('status', DeviceStatus::Available)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('asset_code', 'like', "%{$q}%")
                ->orWhere('serial_number', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('model', 'like', "%{$q}%")))
            ->orderBy('asset_code')
            ->limit(15)
            ->get();

        return response()->json($devices->map(fn (Device $d) => $this->devicePayload($d))->values());
    }

    /** Stock of quantity items in a unit (the employee's). */
    public function stockLevels(Request $request): JsonResponse
    {
        $this->authorize('create', Handover::class);

        $unitId = (int) $request->validate(['unit_id' => ['required', 'integer']])['unit_id'];

        $levels = ItemStock::where('unit_id', $unitId)->pluck('quantity_on_hand', 'device_category_id'); // scoped

        return response()->json(
            DeviceCategory::active()->where('is_serialized', false)->ordered()->get(['id', 'name'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'available' => (int) ($levels[$c->id] ?? 0)])
        );
    }

    // ---------------------------------------------------------------------

    private function formData(Handover $handover): array
    {
        return [
            'handover' => $handover,
            'accessories' => DeviceAccessory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'conditions' => DeviceCondition::options(),
            'initialLines' => $this->initialLines($handover),
        ];
    }

    /** Lines to pre-fill the form: from old input after a validation error, or from the draft. */
    private function initialLines(Handover $handover): array
    {
        $source = old('items') ?? ($handover->exists ? $handover->items->map(fn ($i) => [
            'type' => $i->device_id ? 'device' : 'stock',
            'device_id' => $i->device_id,
            'device_category_id' => $i->device_category_id,
            'quantity' => $i->quantity,
            'description' => $i->description,
            'model_name' => $i->model_name,
            'condition' => $i->condition,
            'remarks' => $i->remarks,
            'accessories' => $i->accessories ?? [],
        ])->all() : []);

        $devices = Device::with(['category', 'unit'])->whereIn('id', collect($source)->pluck('device_id')->filter())->get()->keyBy('id');
        $categories = DeviceCategory::whereIn('id', collect($source)->pluck('device_category_id')->filter())->pluck('name', 'id');

        return collect($source)->map(function ($line) use ($devices, $categories) {
            $device = isset($line['device_id']) ? $devices->get($line['device_id']) : null;

            return [
                'type' => $line['type'] ?? 'device',
                'device' => $device ? $this->devicePayload($device) : null,
                'device_category_id' => $line['device_category_id'] ?? null,
                'category_name' => $categories[$line['device_category_id'] ?? 0] ?? null,
                'quantity' => (int) ($line['quantity'] ?? 1),
                'description' => $line['description'] ?? '',
                'model_name' => $line['model_name'] ?? '',
                'condition' => $line['condition'] ?? '',
                'remarks' => $line['remarks'] ?? '',
                'accessories' => (object) array_filter((array) ($line['accessories'] ?? [])),
            ];
        })->filter(fn ($l) => $l['type'] === 'stock' || $l['device'] !== null)->values()->all();
    }

    private function devicePayload(Device $d): array
    {
        return [
            'id' => $d->id,
            'asset_code' => $d->asset_code,
            'name' => $d->name,
            'model' => $d->model,
            'serial_number' => $d->serial_number,
            'category' => $d->category->name,
            'unit' => $d->unit->name,
            'condition' => $d->condition->value,
            'specs' => implode(', ', array_filter([$d->processor, $d->ram, $d->storage])),
        ];
    }
}
