<?php

namespace Tests\Feature\Reporting;

use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Exports\ReportExport;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Reports\Definitions\TotalAssetReport;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Transaction\TransactionTestCase;

class ReportsTest extends TransactionTestCase
{
    /** A realistic mix: handover, takeover, damaged, lost, retired, a leaver still holding a bag. */
    private function scenario(): void
    {
        $this->stock(5);
        $returned = $this->device(['name' => 'Returned Laptop', 'warranty_end' => now()->addDays(20)->toDateString()]);
        $held = $this->device(['name' => 'Held Laptop']);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
            ['type' => 'device', 'device_id' => $returned->id],
            ['type' => 'device', 'device_id' => $held->id],
            ['type' => 'stock', 'device_category_id' => $this->bag->id, 'quantity' => 1],
        ]))->assertRedirect();

        $assignment = DeviceAssignment::where('device_id', $returned->id)->firstOrFail();
        $this->actingAs($this->officer)->post(route('takeovers.store'), [
            'employee_id' => $this->employee->id, 'takeover_date' => now()->toDateString(), 'reason' => 'resignation',
            'items' => [$assignment->id => ['return_condition' => 'damaged', 'damage_details' => 'Hinge broken', 'needs_repair' => '1']],
        ])->assertRedirect();

        $this->device(['name' => 'Spare Laptop']);
        $this->device(['name' => 'Broken Monitor', 'status' => DeviceStatus::Damaged]);
        $this->device(['name' => 'Missing Phone', 'status' => DeviceStatus::Lost]);
        $this->device(['name' => 'Old Desktop', 'status' => DeviceStatus::Retired]);
        $this->employee->forceFill(['status' => EmployeeStatus::Resigned, 'end_date' => now()->toDateString()])->save();
    }

    public function test_every_report_renders_prints_and_has_rows(): void
    {
        $this->scenario();
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('Handover report');

        foreach (app(ReportRegistry::class)->all() as $key => $report) {
            $this->actingAs($admin)->get(route('reports.show', $key))->assertOk()->assertSee($report->title());
            $this->actingAs($admin)->get(route('reports.print', $key))->assertOk();
            $this->assertGreaterThan(0, $report->total(new ReportFilters), "Report {$key} returned no rows for the scenario.");
        }
    }

    public function test_report_specific_results(): void
    {
        $this->scenario();
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->get(route('reports.show', 'assigned-devices'))->assertSee('Held Laptop')->assertDontSee('Returned Laptop');
        $this->actingAs($admin)->get(route('reports.show', 'under-maintenance'))->assertSee('Hinge broken');
        $this->actingAs($admin)->get(route('reports.show', 'lost-assets'))->assertSee('Missing Phone');
        $this->actingAs($admin)->get(route('reports.show', 'warranty-expiry'))->assertSee('Returned Laptop');
        $this->actingAs($admin)->get(route('reports.show', ['key' => 'resignation-clearance', 'status' => 'pending']))
            ->assertSee($this->employee->name)->assertSee('Pending');
        $this->actingAs($admin)->get(route('reports.show', ['key' => 'takeovers', 'status' => 'transfer']))
            ->assertSee('No rows match these filters');
    }

    public function test_reports_respect_unit_scope_and_forged_filters_cannot_widen_it(): void
    {
        $this->device(['name' => 'Mine Laptop']);
        Device::factory()->forUnit($this->otherUnit)->create(['name' => 'Foreign Laptop']);

        $this->actingAs($this->officer)->get(route('reports.show', 'total-assets'))
            ->assertOk()->assertSee('Mine Laptop')->assertDontSee('Foreign Laptop');

        $this->actingAs($this->officer)->get(route('reports.show', ['key' => 'total-assets', 'unit_id' => $this->otherUnit->id]))
            ->assertOk()->assertDontSee('Foreign Laptop')->assertSee('No rows match these filters');
    }

    public function test_undeclared_filters_are_ignored_instead_of_breaking_the_query(): void
    {
        $this->actingAs($this->makeUser('super-admin'))
            ->get(route('reports.show', ['key' => 'asset-history', 'department_id' => 5, 'category_id' => 3]))->assertOk();
    }

    public function test_excel_and_pdf_exports_need_permission_and_are_audited(): void
    {
        $this->device(['name' => 'Export Laptop']);
        $manager = $this->makeUser('it-manager', [$this->unit]);

        $this->actingAs($this->officer)->get(route('reports.export', ['key' => 'total-assets', 'format' => 'xlsx']))->assertForbidden();

        $xlsx = $this->actingAs($manager)->get(route('reports.export', ['key' => 'total-assets', 'format' => 'xlsx']));
        $xlsx->assertOk()->assertDownload();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('content-type'));

        $pdf = $this->actingAs($manager)->get(route('reports.export', ['key' => 'total-assets', 'format' => 'pdf']));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->assertSame(2, Activity::where('event', 'report_exported')->count());
        $this->actingAs($manager)->get(route('reports.export', ['key' => 'total-assets', 'format' => 'csv']))->assertNotFound();
    }

    public function test_spreadsheet_formula_injection_is_neutralised(): void
    {
        $this->device(['name' => '=HYPERLINK("http://evil.example","click")']);
        $this->actingAs($this->officer);

        $rows = iterator_to_array((new ReportExport(app(TotalAssetReport::class), new ReportFilters))->generator(), false);

        $this->assertStringStartsWith("'=", $rows[0][1]);
    }

    public function test_users_without_report_permission_are_forbidden(): void
    {
        $employeeUser = $this->makeUser('employee', [$this->unit]);

        $this->actingAs($employeeUser)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($employeeUser)->get(route('reports.show', 'total-assets'))->assertForbidden();
        $this->actingAs($this->officer)->get(route('reports.show', 'no-such-report'))->assertNotFound();
    }

    public function test_dashboard_renders_with_and_without_filters_and_is_scoped(): void
    {
        $this->scenario();
        Device::factory()->forUnit($this->otherUnit)->count(4)->create();
        $manager = $this->makeUser('it-manager', [$this->unit]);

        $page = $this->actingAs($manager)->get(route('dashboard'))->assertOk();
        // 6 devices in the manager's unit (2 handed over + spare + damaged + lost + retired), not the 4 in the other unit.
        $page->assertSee('Device status breakdown: Available 1, Assigned 1, Under Maintenance 1, Damaged 1, Lost 1, Retired 1, Disposed 0', false);
        $page->assertSee('Handovers and takeovers per month');

        $this->actingAs($manager)->get(route('dashboard', ['unit_id' => $this->unit->id, 'from' => now()->subMonths(2)->format('Y-m'), 'to' => now()->format('Y-m')]))
            ->assertOk();
        $this->actingAs($this->makeUser('super-admin'))->get(route('dashboard'))->assertOk();
    }
}
