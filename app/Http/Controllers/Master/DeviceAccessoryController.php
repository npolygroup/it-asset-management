<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\DeviceAccessoryRequest;
use App\Models\DeviceAccessory;
use App\Models\DeviceAssignmentAccessory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DeviceAccessoryController extends Controller
{
    public function index()
    {
        return view('master.accessories.index', [
            'accessories' => DeviceAccessory::orderBy('name')->get(),
            'usage' => DeviceAssignmentAccessory::selectRaw('device_accessory_id, COUNT(*) as total')
                ->groupBy('device_accessory_id')->pluck('total', 'device_accessory_id'),
        ]);
    }

    public function store(DeviceAccessoryRequest $request): RedirectResponse|JsonResponse
    {
        $accessory = DeviceAccessory::create($request->validated());

        activity('master')->causedBy($request->user())->performedOn($accessory)->event('accessory_created')
            ->log("Created accessory {$accessory->name}");

        return $this->saved($request, route('accessories.index'), "Accessory {$accessory->name} added.", 201);
    }

    /** JSON for the edit modal; HTML requests go back to the list (editing happens in the modal). */
    public function edit(Request $request, DeviceAccessory $accessory): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return redirect()->route('accessories.index');
        }

        return response()->json([
            'update_url' => route('accessories.update', $accessory),
            'title' => $accessory->name,
            'fields' => $accessory->only(['name', 'is_active']),
        ]);
    }

    public function update(DeviceAccessoryRequest $request, DeviceAccessory $accessory): RedirectResponse|JsonResponse
    {
        $accessory->update($request->validated());

        activity('master')->causedBy($request->user())->performedOn($accessory)->event('accessory_updated')
            ->log("Updated accessory {$accessory->name}");

        return $this->saved($request, route('accessories.index'), "Accessory {$accessory->name} updated.");
    }

    public function destroy(Request $request, DeviceAccessory $accessory): RedirectResponse
    {
        if (DeviceAssignmentAccessory::where('device_accessory_id', $accessory->id)->exists()) {
            return back()->with('error', 'This accessory appears on handovers. Deactivate it instead.');
        }

        $accessory->delete();

        activity('master')->causedBy($request->user())->performedOn($accessory)->event('accessory_deleted')
            ->log("Deleted accessory {$accessory->name}");

        return redirect()->route('accessories.index')->with('success', 'Accessory deleted.');
    }
}
