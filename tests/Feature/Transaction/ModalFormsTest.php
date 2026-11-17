<?php

namespace Tests\Feature\Transaction;

use App\Enums\DeviceStatus;
use App\Enums\TransactionStatus;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\DeviceMaintenance;
use App\Models\Handover;
use App\Models\Takeover;

/** JSON endpoints behind the device / maintenance / handover / takeover modals, and the list pages that host them. */
class ModalFormsTest extends TransactionTestCase
{
    public function test_device_register_and_edit_through_the_modal_endpoints(): void
    {
        $this->actingAs($this->officer)->postJson(route('devices.store'), [
            'device_category_id' => $this->laptop->id, 'name' => 'Modal Laptop', 'unit_id' => $this->unit->id, 'condition' => 'new',
        ])->assertCreated()->assertJsonStructure(['redirect', 'message']);

        $device = Device::where('name', 'Modal Laptop')->firstOrFail();

        $data = $this->actingAs($this->officer)->getJson(route('devices.edit', $device))->assertOk()
            ->assertJsonPath('fields.name', 'Modal Laptop')->assertJsonPath('allows_relocation', true)->json();

        $this->actingAs($this->officer)->postJson($data['update_url'], [
            '_method' => 'PUT', 'name' => 'Renamed Laptop', 'unit_id' => $this->unit->id, 'condition' => 'good',
        ])->assertOk()->assertJsonPath('redirect', route('devices.show', $device));
        $this->assertSame('Renamed Laptop', $device->fresh()->name);

        $this->actingAs($this->officer)->postJson(route('devices.store'), ['name' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['device_category_id', 'name', 'unit_id', 'condition']);
    }

    public function test_device_edit_json_of_another_unit_is_404(): void
    {
        $foreign = Device::factory()->forUnit($this->otherUnit)->create();

        $this->actingAs($this->officer)->getJson(route('devices.edit', $foreign))->assertNotFound();
    }

    public function test_maintenance_open_and_edit_through_the_modal_endpoints(): void
    {
        $device = $this->device();

        $this->actingAs($this->officer)->postJson(route('maintenance.store'), ['device_id' => $device->id, 'issue' => 'Fan noise'])
            ->assertCreated()->assertJsonStructure(['redirect', 'message']);
        $record = DeviceMaintenance::firstOrFail();
        $this->assertSame(DeviceStatus::UnderMaintenance, $device->fresh()->status);

        $data = $this->actingAs($this->officer)->getJson(route('maintenance.edit', $record))->assertOk()->json();
        $this->actingAs($this->officer)->postJson($data['update_url'], ['_method' => 'PUT', 'cost' => '1200.00', 'mark_in_progress' => '1'])
            ->assertOk();
        $this->assertSame('1200.00', $record->fresh()->cost);

        // A device of another unit is rejected as a validation error (no leak, no 500).
        $foreign = Device::factory()->forUnit($this->otherUnit)->create();
        $this->actingAs($this->officer)->postJson(route('maintenance.store'), ['device_id' => $foreign->id, 'issue' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors('device_id');
    }

    public function test_handover_draft_and_complete_through_the_modal_with_json_errors(): void
    {
        $device = $this->device();

        $this->actingAs($this->officer)->postJson(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]], 'draft'))
            ->assertOk()->assertJsonStructure(['redirect', 'message']);
        $handover = Handover::firstOrFail();

        $draft = $this->actingAs($this->officer)->getJson(route('handovers.edit', $handover))->assertOk()
            ->assertJsonPath('reference', $handover->reference_no)->assertJsonPath('lines.0.device.id', $device->id)->json();

        $this->actingAs($this->officer)->postJson($draft['updateUrl'],
            array_merge($this->payload([['type' => 'device', 'device_id' => $device->id]], 'complete'), ['_method' => 'PUT']))
            ->assertOk();
        $this->assertSame(TransactionStatus::Completed, $handover->fresh()->status);

        // Availability errors come back as 422 so the modal can show them.
        $this->actingAs($this->officer)->postJson(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]]))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_takeover_through_the_modal_endpoint(): void
    {
        $device = $this->device();
        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]]));
        $assignment = DeviceAssignment::firstOrFail();

        $this->actingAs($this->officer)->postJson(route('takeovers.store'), [
            'employee_id' => $this->employee->id, 'takeover_date' => now()->toDateString(), 'reason' => 'transfer',
            'items' => [$assignment->id => ['return_condition' => 'good']],
        ])->assertCreated()->assertJsonStructure(['redirect', 'message']);

        $this->assertSame(1, Takeover::count());
        $this->assertSame(DeviceStatus::Available, $device->fresh()->status);
    }

    public function test_list_pages_host_their_modals_and_action_menus(): void
    {
        $device = $this->device();
        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]], 'draft'));

        $this->actingAs($this->officer)->get(route('devices.index', ['open' => 'create']))->assertOk()
            ->assertSee('device-modal-form', false)->assertSee('maintenance-modal-form', false)->assertSee('x-data="rowMenu"', false);
        $this->actingAs($this->officer)->get(route('devices.show', [$device, 'status' => 1]))->assertOk()->assertSee('device-modal-form', false);
        $this->actingAs($this->officer)->get(route('handovers.index', ['open' => 'create']))->assertOk()
            ->assertSee('handover-modal-title', false)->assertSee('Edit draft');
        $this->actingAs($this->officer)->get(route('takeovers.index', ['open' => 'create', 'employee' => $this->employee->id]))->assertOk()
            ->assertSee('takeover-modal-title', false)->assertSee($this->employee->employee_code);
        $this->actingAs($this->officer)->get(route('maintenance.index'))->assertOk()->assertSee('maintenance-modal-form', false);
        $this->actingAs($this->officer)->get(route('dashboard'))->assertOk()->assertSee('open=create', false);
    }

    public function test_viewers_without_rights_get_no_modals(): void
    {
        $viewer = $this->makeUser('report-viewer', [$this->unit]);

        $this->actingAs($viewer)->get(route('devices.index'))->assertOk()->assertDontSee('device-modal-form', false);
        $this->actingAs($viewer)->get(route('handovers.index'))->assertOk()->assertDontSee('handover-modal-title', false);
        $this->actingAs($viewer)->get(route('maintenance.index'))->assertOk()->assertDontSee('maintenance-modal-form', false);
    }
}
