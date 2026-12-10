<?php

namespace App\Http\Controllers\Asset;

use App\Enums\DeviceCondition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asset\BulkDeviceRequest;
use App\Models\Device;
use App\Services\Asset\DeviceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Register a batch of identical devices: shared details once, one device per serial number. */
class BulkDeviceController extends Controller
{
    public function __construct(private readonly DeviceService $devices) {}

    public function create(Request $request, DeviceController $deviceController): View
    {
        $this->authorize('create', Device::class);

        $device = (new Device)->forceFill(['condition' => DeviceCondition::New]);

        return view('assets.devices.bulk', $deviceController->formData($request, $device));
    }

    public function store(BulkDeviceRequest $request): RedirectResponse
    {
        $created = $this->devices->registerMany(
            $request->user(), $request->sharedData(), $request->lines(), $request->file('image'), $request->file('invoice'),
        );

        $range = $created->count() === 1
            ? $created->first()->asset_code
            : $created->first()->asset_code.' – '.$created->last()->asset_code;

        return redirect()->route('devices.index')
            ->with('success', "{$created->count()} ".str('device')->plural($created->count())." registered: {$range}.");
    }
}
