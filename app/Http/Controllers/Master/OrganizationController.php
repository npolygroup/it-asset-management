<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\OrganizationRequest;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** Organizations are deactivated, never deleted (every record in the system hangs off them). */
class OrganizationController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Organization::class);

        return view('master.organizations.index', [
            'organizations' => Organization::withCount(['units', 'departments'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Organization::class);

        return view('master.organizations.form', ['organization' => (new Organization)->forceFill(['is_active' => true])]);
    }

    public function store(OrganizationRequest $request): RedirectResponse|JsonResponse
    {
        $org = new Organization($request->safe()->except('logo'));
        $this->storeLogo($org, $request->file('logo'));
        $org->save();

        activity('master')->causedBy($request->user())->performedOn($org)->event('organization_created')
            ->log("Created organization {$org->code}");

        return $this->saved($request, route('organizations.index'), "Organization {$org->name} created.", 201);
    }

    /** HTML: full-page form (fallback). JSON: values for the edit modal. */
    public function edit(Request $request, Organization $organization): View|JsonResponse
    {
        $this->authorize('update', $organization);

        if ($request->expectsJson()) {
            return response()->json([
                'update_url' => route('organizations.update', $organization),
                'title' => $organization->name,
                'logo_url' => $organization->logoUrl(),
                'fields' => $organization->only(['code', 'name', 'short_name', 'address', 'phone', 'email', 'is_active']),
            ]);
        }

        return view('master.organizations.form', ['organization' => $organization]);
    }

    public function update(OrganizationRequest $request, Organization $organization): RedirectResponse|JsonResponse
    {
        $organization->fill($request->safe()->except('logo'));
        $this->storeLogo($organization, $request->file('logo'));
        $changed = array_keys($organization->getDirty());
        $organization->save();

        activity('master')->causedBy($request->user())->performedOn($organization)->event('organization_updated')
            ->withProperties(['changed_fields' => $changed])->log("Updated organization {$organization->code}");

        return $this->saved($request, route('organizations.index'), "Organization {$organization->name} updated.");
    }

    private function storeLogo(Organization $org, ?UploadedFile $file): void
    {
        if ($file === null) {
            return;
        }

        $old = $org->logo_path;
        // Random file name; the original name is never used on disk.
        $org->logo_path = $file->store('logos', 'public');

        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }
}
