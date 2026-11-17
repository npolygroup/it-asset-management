<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\SupplierRequest;
use App\Models\Device;
use App\Models\DeviceMaintenance;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? null;

        return view('master.suppliers.index', [
            'suppliers' => Supplier::query()
                ->when($search, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('contact_person', 'like', "%{$t}%")))
                ->orderBy('name')->paginate($this->perPage($request))->withQueryString(),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('master.suppliers.form', ['supplier' => (new Supplier)->forceFill(['is_active' => true])]);
    }

    public function store(SupplierRequest $request): RedirectResponse|JsonResponse
    {
        $supplier = Supplier::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($supplier)->event('supplier_created')
            ->log("Created supplier {$supplier->name}");

        return $this->saved($request, route('suppliers.index'), "Supplier {$supplier->name} created.", 201);
    }

    public function edit(Request $request, Supplier $supplier): View|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('suppliers.update', $supplier),
                'title' => $supplier->name,
                'fields' => $supplier->only(['name', 'contact_person', 'phone', 'email', 'address', 'is_active']),
            ]);
        }

        return view('master.suppliers.form', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse|JsonResponse
    {
        $supplier->update($request->validated());

        activity('master')->causedBy($request->user())->performedOn($supplier)->event('supplier_updated')
            ->log("Updated supplier {$supplier->name}");

        return $this->saved($request, route('suppliers.index'), "Supplier {$supplier->name} updated.");
    }

    public function destroy(Request $request, Supplier $supplier): RedirectResponse
    {
        $inUse = Device::withoutGlobalScopes()->where('supplier_id', $supplier->id)->exists()
            || DeviceMaintenance::withoutGlobalScopes()->where('supplier_id', $supplier->id)->exists();

        if ($inUse) {
            return back()->with('error', 'This supplier is referenced by devices or maintenance records. Deactivate it instead.');
        }

        $supplier->delete();

        activity('master')->causedBy($request->user())->performedOn($supplier)->event('supplier_deleted')
            ->log("Deleted supplier {$supplier->name}");

        return redirect()->route('suppliers.index')->with('success', 'Supplier deleted.');
    }
}
