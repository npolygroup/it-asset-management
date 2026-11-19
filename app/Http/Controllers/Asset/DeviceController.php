<?php

namespace App\Http\Controllers\Asset;

use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asset\DeviceRequest;
use App\Models\Brand;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Supplier;
use App\Models\Unit;
use App\Policies\DevicePolicy;
use App\Services\Asset\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DeviceController extends Controller
{
    public function __construct(private readonly DeviceService $devices) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Device::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(DeviceStatus::class)],
            'unit' => ['nullable', 'integer'],
            'condition' => ['nullable', Rule::enum(DeviceCondition::class)],
            'warranty' => ['nullable', 'in:expiring,expired'],
        ]);

        $devices = Device::query() // unit-scoped by the global scope
            ->with(['category', 'unit', 'currentEmployee'])
            ->when($filters['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('asset_code', 'like', "%{$t}%")
                ->orWhere('asset_tag', 'like', "%{$t}%")
                ->orWhere('serial_number', 'like', "%{$t}%")
                ->orWhere('name', 'like', "%{$t}%")
                ->orWhere('model', 'like', "%{$t}%")
                ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$t}%"))))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('device_category_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['unit'] ?? null, fn ($q, $id) => $q->where('unit_id', $id))
            ->when($filters['condition'] ?? null, fn ($q, $c) => $q->where('condition', $c))
            ->when(($filters['warranty'] ?? null) === 'expiring', fn ($q) => $q
                ->whereBetween('warranty_end', [now()->toDateString(), now()->addDays(60)->toDateString()]))
            ->when(($filters['warranty'] ?? null) === 'expired', fn ($q) => $q->where('warranty_end', '<', now()->toDateString()))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $statusCounts = Device::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('assets.devices.index', [
            'devices' => $devices,
            'filters' => $filters,
            'statusCounts' => $statusCounts,
            'categories' => DeviceCategory::where('is_serialized', true)->ordered()->pluck('name', 'id'),
            'units' => Unit::visibleTo($request->user())->orderBy('name')->pluck('name', 'id'),
            'modal' => $this->modalOptions($request),
            'maintenanceModal' => MaintenanceController::modalOptions($request),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Device::class);

        $device = (new Device)->forceFill(['condition' => DeviceCondition::New]);

        return view('assets.devices.form', $this->formData($request, $device));
    }

    public function store(DeviceRequest $request): RedirectResponse|JsonResponse
    {
        $device = $this->devices->register($request->user(), $request->deviceData(), $request->file('image'), $request->file('invoice'));
        $message = "Device {$device->asset_code} registered.";

        return $request->expectsJson()
            ? response()->json(['redirect' => route('devices.show', $device), 'message' => $message], 201)
            : redirect()->route('devices.show', $device)->with('success', $message);
    }

    public function show(Request $request, Device $device): View
    {
        $this->authorize('view', $device);

        $device->load([
            'category', 'brand', 'unit.organization', 'department', 'supplier', 'currentEmployee', 'creator',
            'attachments' => fn ($q) => $q->latest('id'),
            'histories' => fn ($q) => $q->with(['performer', 'employee'])->latest('occurred_at')->latest('id'),
            'assignments' => fn ($q) => $q->with(['employee', 'handover', 'takeoverItem.takeover'])->latest('assigned_at')->latest('id'),
            'maintenances' => fn ($q) => $q->with('supplier')->latest('id'),
        ]);

        return view('assets.devices.show', [
            'device' => $device,
            'statusTargets' => DevicePolicy::targetsFor($request->user(), $device),
            'image' => $device->attachments->firstWhere('category.value', 'image'),
            'modal' => $this->modalOptions($request),
            'maintenanceModal' => MaintenanceController::modalOptions($request),
        ]);
    }

    /** HTML: full-page form (fallback). JSON: values for the device modal. */
    public function edit(Request $request, Device $device): View|JsonResponse
    {
        $this->authorize('update', $device);

        if ($request->expectsJson()) {
            $device->load('category');

            return response()->json([
                'update_url' => route('devices.update', $device),
                'asset_code' => $device->asset_code,
                'category' => $device->category->name,
                'has_specs' => $device->category->has_specs,
                'status' => $device->status->label(),
                'allows_relocation' => $device->status->allowsRelocation(),
                'fields' => collect($device->only([
                    'name', 'brand_id', 'model', 'serial_number', 'asset_tag', 'processor', 'ram', 'storage', 'operating_system',
                    'mac_address', 'supplier_id', 'invoice_no', 'unit_id', 'department_id', 'location', 'remarks',
                ]))->merge([
                    'purchase_date' => $device->purchase_date?->toDateString(),
                    'purchase_price' => $device->purchase_price,
                    'warranty_start' => $device->warranty_start?->toDateString(),
                    'warranty_end' => $device->warranty_end?->toDateString(),
                    'condition' => $device->condition->value,
                ]),
            ]);
        }

        return view('assets.devices.form', $this->formData($request, $device->load('category')));
    }

    public function update(DeviceRequest $request, Device $device): RedirectResponse|JsonResponse
    {
        $this->devices->update($request->user(), $device, $request->deviceData(), $request->file('image'), $request->file('invoice'));

        return $request->expectsJson()
            ? response()->json(['redirect' => route('devices.show', $device), 'message' => "Device {$device->asset_code} updated."])
            : redirect()->route('devices.show', $device)->with('success', 'Device updated.');
    }

    /** Dropdown data for the device modal (only when the user can register or edit devices). */
    private function modalOptions(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->can('device.create') && ! $user->can('device.update')) {
            return null;
        }

        $data = $this->formData($request, new Device);
        unset($data['device']);

        return $data;
    }

    public function changeStatus(Request $request, Device $device): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(DeviceStatus::class)],
            'reason' => ['required', 'string', 'max:200'],
        ]);
        $target = DeviceStatus::from($data['status']);

        $this->authorize('changeStatus', [$device, $target]);

        $this->devices->changeStatus($request->user(), $device, $target, $data['reason']);

        return redirect()->route('devices.show', $device)->with('success', "Device marked {$target->label()}.");
    }

    public function destroy(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('delete', $device);

        $this->devices->delete($request->user(), $device);

        return redirect()->route('devices.index')->with('success', "Device {$device->asset_code} deleted.");
    }

    /** Dropdown data for the device forms (single, modal and bulk). */
    public function formData(Request $request, Device $device): array
    {
        $user = $request->user();

        return [
            'device' => $device,
            'categories' => DeviceCategory::active()->where('is_serialized', true)->ordered()->get(['id', 'name', 'code', 'has_specs']),
            'units' => Unit::visibleTo($user)->active()->with('organization:id,code')->orderBy('organization_id')->orderBy('name')->get(),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name', 'organization_id']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            // Active brands, plus the device's current brand if it has since been deactivated.
            'brands' => Brand::where(fn ($q) => $q->where('is_active', true)->when($device->brand_id, fn ($q, $id) => $q->orWhere('id', $id)))
                ->orderBy('name')->get(['id', 'name', 'is_active']),
            'conditions' => DeviceCondition::options(),
        ];
    }
}
