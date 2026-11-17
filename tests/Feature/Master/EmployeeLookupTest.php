<?php

namespace Tests\Feature\Master;

use App\Contracts\EmployeeDirectory;
use App\DTO\EmployeeData;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Unit;
use App\Services\Employee\HttpEmployeeDirectory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EmployeeLookupTest extends TestCase
{
    private Organization $org;

    private Unit $unitA;

    private Unit $unitB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create(['code' => 'NPG']);
        $this->unitA = Unit::factory()->for($this->org)->create(['code' => 'U1']);
        $this->unitB = Unit::factory()->for($this->org)->create(['code' => 'U2']);
        Department::factory()->for($this->org)->create(['code' => 'IT', 'name' => 'IT & MIS']);
    }

    /** Replace the directory with a fixed in-memory one. */
    private function directory(?array $record): void
    {
        $this->app->instance(EmployeeDirectory::class, new class($record) implements EmployeeDirectory
        {
            public function __construct(private ?array $record) {}

            public function findByCode(string $employeeCode): ?EmployeeData
            {
                return $this->record ? EmployeeData::fromArray($this->record) : null;
            }
        });
    }

    private function lookup(string $code, ?string $role = 'it-officer', array $units = [])
    {
        $user = $this->makeUser($role, $units ?: [$this->unitA]);

        return $this->actingAs($user)->getJson(route('employees.lookup', ['code' => $code]));
    }

    public function test_local_employee_in_scope_is_found(): void
    {
        $this->directory(null);
        Employee::factory()->forUnit($this->unitA)->create(['employee_code' => '6586', 'name' => 'Local Person']);

        $this->lookup('6586')->assertOk()
            ->assertJson(['status' => 'found', 'source' => 'local', 'employee' => ['name' => 'Local Person']]);
    }

    public function test_local_employee_in_another_unit_is_forbidden_without_leaking_details(): void
    {
        $this->directory(null);
        Employee::factory()->forUnit($this->unitB)->create(['employee_code' => '6586', 'name' => 'Secret Person']);

        $this->lookup('6586')->assertOk()
            ->assertJson(['status' => 'forbidden'])
            ->assertJsonMissing(['name' => 'Secret Person'])
            ->assertJsonMissingPath('employee');
    }

    public function test_directory_employee_is_imported_once_and_mapped_to_local_ids(): void
    {
        $this->directory(['employee_id' => '7001', 'name' => 'Directory Person', 'organization_code' => 'NPG',
            'unit_code' => 'U1', 'department_code' => 'IT', 'email' => 'dp@example.com']);

        $this->lookup('7001')->assertOk()->assertJson(['status' => 'found', 'source' => 'directory']);

        $employee = Employee::withoutGlobalScopes()->where('employee_code', '7001')->firstOrFail();
        $this->assertSame('api', $employee->source);
        $this->assertSame($this->unitA->id, $employee->unit_id);
        $this->assertSame($this->org->id, $employee->organization_id);
        $this->assertNotNull($employee->department_id);

        // Second lookup comes from the local DB, no duplicate.
        $this->lookup('7001')->assertJson(['status' => 'found', 'source' => 'local']);
        $this->assertSame(1, Employee::withoutGlobalScopes()->where('employee_code', '7001')->count());
    }

    public function test_directory_employee_with_unknown_unit_returns_prefill_and_is_not_saved(): void
    {
        $this->directory(['employee_id' => '7008', 'name' => 'Warehouse Person', 'organization_code' => 'NPG', 'unit_code' => 'WH9']);

        $this->lookup('7008')->assertOk()
            ->assertJson(['status' => 'prefill', 'prefill' => ['employee_code' => '7008', 'name' => 'Warehouse Person']]);

        $this->assertFalse(Employee::withoutGlobalScopes()->where('employee_code', '7008')->exists());
    }

    public function test_directory_employee_in_another_unit_is_forbidden_and_not_imported(): void
    {
        $this->directory(['employee_id' => '7003', 'name' => 'Other Unit', 'organization_code' => 'NPG', 'unit_code' => 'U2']);

        $this->lookup('7003')->assertJson(['status' => 'forbidden']);
        $this->assertFalse(Employee::withoutGlobalScopes()->where('employee_code', '7003')->exists());
    }

    public function test_unknown_code_returns_not_found(): void
    {
        $this->directory(null);

        $this->lookup('5555')->assertOk()->assertJson(['status' => 'not_found']);
    }

    public function test_invalid_code_is_rejected(): void
    {
        $this->directory(null);

        $this->lookup("1' OR 1=1")->assertUnprocessable();
    }

    public function test_user_without_employee_permission_cannot_lookup(): void
    {
        $this->directory(null);

        $this->lookup('6586', 'employee')->assertForbidden();
    }

    public function test_http_directory_timeout_is_reported_as_unavailable(): void
    {
        config(['itams.employee_api.driver' => 'http', 'itams.employee_api.url' => 'https://hr.example.test/api']);
        $this->app->forgetInstance(EmployeeDirectory::class);
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $this->lookup('7001')->assertOk()->assertJson(['status' => 'unavailable']);
    }

    public function test_http_directory_maps_found_and_404_responses(): void
    {
        Http::fake([
            'hr.example.test/api/employees/7001' => Http::response(['data' => ['employee_id' => '7001', 'name' => 'Http Person', 'unit_code' => 'U1']]),
            'hr.example.test/api/employees/*' => Http::response([], 404),
        ]);
        $directory = new HttpEmployeeDirectory('https://hr.example.test/api', 'secret-token', 5);

        $this->assertSame('Http Person', $directory->findByCode('7001')?->name);
        $this->assertNull($directory->findByCode('0000'));
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secret-token'));
    }

    public function test_mock_directory_reads_the_fixture(): void
    {
        $this->app->forgetInstance(EmployeeDirectory::class);
        $directory = app(EmployeeDirectory::class);

        $this->assertSame('Ayesha Siddiqua', $directory->findByCode('7001')?->name);
        $this->assertNull($directory->findByCode('123456'));
    }
}
