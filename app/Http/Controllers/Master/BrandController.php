<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\BrandRequest;
use App\Models\Brand;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BrandController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        return view('master.brands.index', [
            'brands' => Brand::query()
                ->withCount(['devices' => fn ($q) => $q->withoutGlobalScopes()->whereNull('deleted_at')])
                ->when($search, fn ($q, $t) => $q->where('name', 'like', "%{$t}%"))
                ->orderBy('name')->paginate($this->perPage($request))->withQueryString(),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('master.brands.form', ['brand' => (new Brand)->forceFill(['is_active' => true])]);
    }

    public function store(BrandRequest $request): RedirectResponse|JsonResponse
    {
        $brand = Brand::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($brand)->event('brand_created')
            ->log("Created brand {$brand->name}");

        return $this->saved($request, route('brands.index'), "Brand {$brand->name} created.", 201);
    }

    public function edit(Request $request, Brand $brand): View|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('brands.update', $brand),
                'title' => $brand->name,
                'fields' => $brand->only(['name', 'is_active']),
            ]);
        }

        return view('master.brands.form', ['brand' => $brand]);
    }

    public function update(BrandRequest $request, Brand $brand): RedirectResponse|JsonResponse
    {
        $brand->update($request->validated());

        activity('master')->causedBy($request->user())->performedOn($brand)->event('brand_updated')
            ->log("Updated brand {$brand->name}");

        return $this->saved($request, route('brands.index'), "Brand {$brand->name} updated.");
    }

    public function destroy(Request $request, Brand $brand): RedirectResponse
    {
        // Includes soft-deleted devices and devices outside the user's scope.
        if (Device::withoutGlobalScopes()->where('brand_id', $brand->id)->exists()) {
            return back()->with('error', 'This brand is used by devices. Deactivate it instead.');
        }

        $brand->delete();

        activity('master')->causedBy($request->user())->performedOn($brand)->event('brand_deleted')
            ->log("Deleted brand {$brand->name}");

        return redirect()->route('brands.index')->with('success', 'Brand deleted.');
    }
}
