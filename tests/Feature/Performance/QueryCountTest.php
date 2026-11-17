<?php

namespace Tests\Feature\Performance;

use App\Models\DeviceAssignment;
use App\Models\Employee;
use App\Models\User;
use App\Reports\Report;
use App\Reports\ReportRegistry;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Transaction\TransactionTestCase;

/**
 * N+1 guard. Strict mode already throws on lazy loading; this also catches
 * per-row queries that strict mode cannot see (->count(), ->exists(), helper
 * lookups in views). Each list page must use the same number of queries for
 * 2 rows as for 12.
 */
class QueryCountTest extends TransactionTestCase
{
    private User $viewer;

    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->viewer = $this->makeUser('super-admin');
        DB::listen(function () { $this->queries++; });
    }

    public function test_list_pages_do_not_run_a_query_per_row(): void
    {
        $pages = [
            'dashboard' => route('dashboard'),
            'devices' => route('devices.index'),
            'employees' => route('employees.index'),
            'handovers' => route('handovers.index'),
            'takeovers' => route('takeovers.index'),
            'maintenance' => route('maintenance.index'),
            'history' => route('history.index'),
            'stock' => route('stock.index'),
            'users' => route('admin.users.index'),
            'activity logs' => route('admin.activity-logs.index'),
        ];
        foreach (app(ReportRegistry::class)->all() as $key => $report) {
            /** @var Report $report */
            $pages["report: {$key}"] = route('reports.show', $key);
        }

        $this->addActivity(2);
        $small = $this->measure($pages);

        $this->addActivity(10);
        $large = $this->measure($pages);

        $growing = [];
        foreach ($pages as $name => $url) {
            if ($large[$name] > $small[$name]) {
                $growing[] = "{$name}: {$small[$name]} queries with 2 rows, {$large[$name]} with 12";
            }
        }

        $this->assertSame([], $growing, "Query count grows with the number of rows:\n".implode("\n", $growing));
    }

    /** @return array<string, int> page name => queries */
    private function measure(array $pages): array
    {
        $counts = [];
        foreach ($pages as $name => $url) {
            $before = $this->queries;
            $this->actingAs($this->viewer)->get($url)->assertOk();
            $counts[$name] = $this->queries - $before;
        }

        return $counts;
    }

    /** Creates $n of everything the list pages show, through the real HTTP flows. */
    private function addActivity(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $employee = Employee::factory()->forUnit($this->unit)->create();
            $returned = $this->device();
            $kept = $this->device();
            $repair = $this->device();

            $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
                ['type' => 'device', 'device_id' => $returned->id],
                ['type' => 'device', 'device_id' => $kept->id],
            ], overrides: ['employee_id' => $employee->id]))->assertSessionHasNoErrors();

            $assignment = DeviceAssignment::where('device_id', $returned->id)->firstOrFail();
            $this->actingAs($this->officer)->post(route('takeovers.store'), [
                'employee_id' => $employee->id,
                'takeover_date' => now()->toDateString(),
                'reason' => 'resignation',
                'items' => [$assignment->id => ['return_condition' => 'good']],
            ])->assertSessionHasNoErrors();

            $this->actingAs($this->officer)->post(route('maintenance.store'), ['device_id' => $repair->id, 'issue' => 'Battery'])
                ->assertSessionHasNoErrors();

            $this->makeUser('it-officer', [$this->unit]);
        }
    }
}
