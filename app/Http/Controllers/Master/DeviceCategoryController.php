<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\DeviceCategoryRequest;
use App\Models\DeviceCategory;
use App\Models\HandoverItem;
use App\Models\ItemStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeviceCategoryController extends Controller
{
    public function index(): View
    {
        return view('master.device-categories.index', [
            // Device counts across all units: categories are global master data.
            'categories' => DeviceCategory::withCount(['devices' => fn ($q) => $q->withoutGlobalScopes()])->ordered()->get(),
            'nextSort' => (int) DeviceCategory::max('sort_order') + 10,
        ]);
    }

    public function create(): View
    {
        return view('master.device-categories.form', [
            'category' => (new DeviceCategory)->forceFill(['is_active' => true, 'is_serialized' => true,
                'sort_order' => (int) DeviceCategory::max('sort_order') + 10]),
        ]);
    }

    public function store(DeviceCategoryRequest $request): RedirectResponse|JsonResponse
    {
        $category = DeviceCategory::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($category)->event('category_created')
            ->log("Created device category {$category->name}");

        return $this->saved($request, route('device-categories.index'), "Category {$category->name} created.", 201);
    }

    public function edit(Request $request, DeviceCategory $deviceCategory): View|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('device-categories.update', $deviceCategory),
                'title' => $deviceCategory->name,
                'in_use' => $this->inUse($deviceCategory),
                'fields' => $deviceCategory->only(['code', 'name', 'is_serialized', 'has_specs', 'sort_order', 'is_active']),
            ]);
        }

        return view('master.device-categories.form', ['category' => $deviceCategory]);
    }

    public function update(DeviceCategoryRequest $request, DeviceCategory $deviceCategory): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        // Switching serialized ↔ quantity-tracked would corrupt existing devices/stock.
        if ($data['is_serialized'] !== $deviceCategory->is_serialized && $this->inUse($deviceCategory)) {
            throw ValidationException::withMessages(['is_serialized' => 'Tracking type cannot change once the category is in use.']);
        }

        $deviceCategory->update($data);

        activity('master')->causedBy($request->user())->performedOn($deviceCategory)->event('category_updated')
            ->log("Updated device category {$deviceCategory->name}");

        return $this->saved($request, route('device-categories.index'), "Category {$deviceCategory->name} updated.");
    }

    public function destroy(Request $request, DeviceCategory $deviceCategory): RedirectResponse
    {
        if ($this->inUse($deviceCategory)) {
            return back()->with('error', 'This category is in use. Deactivate it instead.');
        }

        $deviceCategory->delete();

        activity('master')->causedBy($request->user())->performedOn($deviceCategory)->event('category_deleted')
            ->log("Deleted device category {$deviceCategory->name}");

        return redirect()->route('device-categories.index')->with('success', 'Category deleted.');
    }

    private function inUse(DeviceCategory $category): bool
    {
        return $category->devices()->withoutGlobalScopes()->exists()
            || HandoverItem::where('device_category_id', $category->id)->exists()
            || ItemStock::withoutGlobalScopes()->where('device_category_id', $category->id)->exists();
    }
}
