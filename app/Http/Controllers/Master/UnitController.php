<?php

namespace App\Http\Controllers\Master;

use App\Enums\UnitType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\UnitRequest;
use App\Models\Organization;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Units are deactivated, never deleted. */
class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Unit::class);

        $scope = $request->user()->accessScope();

        $units = Unit::query()
            ->with('organization')
            ->when(! $scope->isUnrestricted(), fn ($q) => $q->whereIn('organization_id', $scope->managedOrganizationIds()))
            ->orderBy('organization_id')->orderBy('name')
            ->get();

        return view('master.units.index', [
            'units' => $units->groupBy('organization.name'),
            'organizations' => $this->manageableOrganizations($request),
            'types' => UnitType::options(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Unit::class);

        return view('master.units.form', [
            'unit' => (new Unit)->forceFill(['is_active' => true]),
            'organizations' => $this->manageableOrganizations($request),
            'types' => UnitType::options(),
        ]);
    }

    public function store(UnitRequest $request): RedirectResponse|JsonResponse
    {
        $unit = Unit::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($unit)->event('unit_created')
            ->log("Created unit {$unit->name}");

        return $this->saved($request, route('units.index'), "Unit {$unit->name} created.", 201);
    }

    public function edit(Request $request, Unit $unit): View|JsonResponse
    {
        $this->authorize('update', $unit);

        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('units.update', $unit),
                'title' => $unit->name,
                'organization' => $unit->organization->name,
                'fields' => ['code' => $unit->code, 'name' => $unit->name, 'type' => $unit->type->value,
                    'address' => $unit->address, 'is_active' => $unit->is_active],
            ]);
        }

        return view('master.units.form', [
            'unit' => $unit->load('organization'),
            'organizations' => collect([$unit->organization]),
            'types' => UnitType::options(),
        ]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse|JsonResponse
    {
        $unit->fill($request->validated());
        $changed = array_keys($unit->getDirty());
        $unit->save();

        activity('master')->causedBy($request->user())->performedOn($unit)->event('unit_updated')
            ->withProperties(['changed_fields' => $changed])->log("Updated unit {$unit->name}");

        return $this->saved($request, route('units.index'), "Unit {$unit->name} updated.");
    }

    private function manageableOrganizations(Request $request)
    {
        $scope = $request->user()->accessScope();

        return Organization::active()
            ->when(! $scope->isUnrestricted(), fn ($q) => $q->whereIn('id', $scope->managedOrganizationIds()))
            ->orderBy('name')->get();
    }
}
