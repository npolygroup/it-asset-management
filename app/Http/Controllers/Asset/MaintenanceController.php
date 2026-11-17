<?php

namespace App\Http\Controllers\Asset;

use App\Enums\DeviceStatus;
use App\Enums\MaintenanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceMaintenance;
use App\Models\Supplier;
use App\Services\Asset\MaintenanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function __construct(private readonly MaintenanceService $maintenance) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', DeviceMaintenance::class);

        $filters = $request->validate([
            'status' => ['nullable', 'in:open,closed,'.implode(',', MaintenanceStatus::values())],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'open';

        $records = DeviceMaintenance::query() // unit-scoped
            ->with(['device.category', 'supplier', 'unit'])
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [MaintenanceStatus::Open, MaintenanceStatus::InProgress]))
            ->when($status === 'closed', fn ($q) => $q->whereNotIn('status', [MaintenanceStatus::Open, MaintenanceStatus::InProgress]))
            ->when(! in_array($status, ['open', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('reference_no', 'like', "%{$t}%")
                ->orWhereHas('device', fn ($d) => $d->where('asset_code', 'like', "%{$t}%")->orWhere('serial_number', 'like', "%{$t}%"))))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('assets.maintenance.index', [
            'records' => $records, 'status' => $status, 'filters' => $filters,
            'maintenanceModal' => self::modalOptions($request),
        ]);
    }

    /** Data for the maintenance modal (devices that can be sent, vendors); null without permission. */
    public static function modalOptions(Request $request): ?array
    {
        if (! $request->user()->can('maintenance.manage')) {
            return null;
        }

        return [
            'devices' => Device::whereIn('status', [DeviceStatus::Available, DeviceStatus::Damaged])
                ->orderBy('asset_code')->limit(1000)->get(['id', 'asset_code', 'name', 'serial_number', 'status']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ];
    }

    public function create(Request $request): View
    {
        $this->authorize('create', DeviceMaintenance::class);

        $data = $request->validate(['device' => ['nullable', 'integer']]);

        return view('assets.maintenance.create', [
            'device' => isset($data['device']) ? Device::with('category')->find($data['device']) : null,
            'devices' => Device::whereIn('status', [DeviceStatus::Available, DeviceStatus::Damaged])
                ->orderBy('asset_code')->limit(1000)->get(['id', 'asset_code', 'name', 'serial_number', 'status']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', DeviceMaintenance::class);

        $data = $request->validate([
            'device_id' => ['required', 'integer'],
            'issue' => ['required', 'string', 'max:2000'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'sent_at' => ['nullable', 'date'],
            'expected_return_at' => ['nullable', 'date', 'after_or_equal:sent_at'],
        ]);

        // Scoped lookup: a device of another unit is "not found".
        $device = Device::find($data['device_id']);
        if ($device === null) {
            throw ValidationException::withMessages(['device_id' => 'The selected device is invalid.']);
        }

        $record = $this->maintenance->open($request->user(), $device, collect($data)->except('device_id')->all());
        $message = "Maintenance {$record->reference_no} opened.";

        return $request->expectsJson()
            ? response()->json(['redirect' => route('maintenance.show', $record), 'message' => $message], 201)
            : redirect()->route('maintenance.show', $record)->with('success', $message);
    }

    public function show(Request $request, DeviceMaintenance $maintenance): View
    {
        $this->authorize('view', $maintenance);

        return view('assets.maintenance.show', [
            'record' => $maintenance->load(['device.category', 'device.currentEmployee', 'supplier', 'unit', 'creator', 'updater']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'maintenanceModal' => self::modalOptions($request),
        ]);
    }

    /** JSON for the "Edit details" modal; HTML requests go to the record page. */
    public function edit(Request $request, DeviceMaintenance $maintenance): JsonResponse|RedirectResponse
    {
        $this->authorize('update', $maintenance);

        if (! $request->expectsJson()) {
            return redirect()->route('maintenance.show', $maintenance);
        }

        $maintenance->load('device');

        return response()->json([
            'update_url' => route('maintenance.update', $maintenance),
            'reference_no' => $maintenance->reference_no,
            'device' => $maintenance->device->asset_code.' '.$maintenance->device->name,
            'issue' => $maintenance->issue,
            'is_open' => $maintenance->status->value === 'open',
            'fields' => [
                'supplier_id' => $maintenance->supplier_id,
                'sent_at' => $maintenance->sent_at?->toDateString(),
                'expected_return_at' => $maintenance->expected_return_at?->toDateString(),
                'cost' => $maintenance->cost,
            ],
        ]);
    }

    public function update(Request $request, DeviceMaintenance $maintenance): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $maintenance);

        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'sent_at' => ['nullable', 'date'],
            'expected_return_at' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'mark_in_progress' => ['nullable', 'boolean'],
        ]);

        $this->maintenance->updateDetails($request->user(), $maintenance, $data);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('maintenance.show', $maintenance), 'message' => "Maintenance {$maintenance->reference_no} updated."])
            : back()->with('success', 'Maintenance updated.');
    }

    public function close(Request $request, DeviceMaintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', $maintenance);

        $data = $request->validate([
            'outcome' => ['required', 'in:repaired,unrepairable'],
            'resolution' => ['required', 'string', 'max:2000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'completed_at' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $this->maintenance->close($request->user(), $maintenance, $data['outcome'], $data);

        return back()->with('success', $data['outcome'] === 'repaired'
            ? 'Maintenance completed. The device is available again.'
            : 'Maintenance closed as unrepairable. The device is marked damaged.');
    }

    public function cancel(Request $request, DeviceMaintenance $maintenance): RedirectResponse
    {
        $this->authorize('update', $maintenance);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $this->maintenance->cancel($request->user(), $maintenance, $data['reason']);

        return back()->with('success', 'Maintenance cancelled. The device status was restored.');
    }
}
