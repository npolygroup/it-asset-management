<?php

namespace Tests\Feature\Security;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Role x page matrix. The expected outcome comes from config/itams.php (the
 * permission table the seeder uses), so the test fails if a controller or
 * policy drifts from what a role is supposed to be allowed to do.
 */
class AuthorizationMatrixTest extends TestCase
{
    /** Page route => permission it requires. */
    private const PAGES = [
        'dashboard' => 'dashboard.view',
        'devices.index' => 'device.view',
        'devices.create' => 'device.create',
        'stock.index' => 'stock.view',
        'maintenance.index' => 'maintenance.view',
        'maintenance.create' => 'maintenance.manage',
        'history.index' => 'history.view',
        'reports.index' => 'report.view',
        'handovers.index' => 'handover.view',
        'handovers.create' => 'handover.create',
        'takeovers.index' => 'takeover.view',
        'takeovers.create' => 'takeover.create',
        'organizations.index' => 'organization.manage',
        'organizations.create' => 'organization.manage',
        'units.index' => 'unit.manage',
        'departments.index' => 'department.manage',
        'employees.index' => 'employee.view',
        'employees.create' => 'employee.create',
        'device-categories.index' => 'device-category.manage',
        'suppliers.index' => 'device-category.manage',
        'accessories.index' => 'device-category.manage',
        'admin.users.index' => 'user.view',
        'admin.users.create' => 'user.create',
        'admin.roles.index' => 'role.manage',
        'admin.activity-logs.index' => 'activity-log.view',
    ];

    private Organization $org;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->org, $this->unit] = $this->orgWithTwoUnits();
    }

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        $roles = ['super-admin', 'organization-admin', 'unit-admin', 'it-manager', 'it-officer', 'auditor', 'report-viewer', 'employee'];

        return array_combine($roles, array_map(fn ($r) => [$r], $roles));
    }

    #[DataProvider('roles')]
    public function test_page_access_matches_the_permission_table(string $role): void
    {
        $user = $this->userFor($role);
        $granted = $this->permissionsOf($role);
        $mismatches = [];

        foreach (self::PAGES as $route => $permission) {
            $status = $this->actingAs($user)->get(route($route))->getStatusCode();
            $expected = in_array($permission, $granted, true) ? 200 : 403;

            if ($status !== $expected) {
                $mismatches[] = "{$route} ({$permission}): expected {$expected}, got {$status}";
            }
        }

        $this->assertSame([], $mismatches, "Role [{$role}]:\n".implode("\n", $mismatches));
    }

    #[DataProvider('roles')]
    public function test_report_export_follows_report_export_permission(string $role): void
    {
        $expected = in_array('report.export', $this->permissionsOf($role), true) ? 200 : 403;

        $this->actingAs($this->userFor($role))
            ->get(route('reports.export', ['total-assets', 'xlsx']))
            ->assertStatus($expected);
    }

    #[DataProvider('roles')]
    public function test_write_actions_are_refused_without_the_permission(string $role): void
    {
        $user = $this->userFor($role);
        $granted = $this->permissionsOf($role);
        $device = Device::factory()->forUnit($this->unit)->create();
        $employee = Employee::factory()->forUnit($this->unit)->create();

        // [method, url, payload, permission]. Payloads are deliberately minimal: an
        // allowed role may get a validation error (302/422) but never a 403.
        $actions = [
            ['post', route('devices.store'), [], 'device.create'],
            ['put', route('devices.update', $device), [], 'device.update'],
            ['patch', route('devices.status', $device), ['status' => DeviceStatus::Retired->value, 'reason' => 'Matrix test'], 'device.retire'],
            ['delete', route('devices.destroy', $device), [], 'device.delete'],
            ['post', route('employees.store'), [], 'employee.create'],
            ['put', route('employees.update', $employee), [], 'employee.update'],
            ['post', route('handovers.store'), [], 'handover.create'],
            ['post', route('takeovers.store'), [], 'takeover.create'],
            ['post', route('maintenance.store'), [], 'maintenance.manage'],
            ['post', route('stock.receive'), [], 'stock.manage'],
            ['post', route('departments.store'), [], 'department.manage'],
            ['post', route('units.store'), [], 'unit.manage'],
            ['post', route('organizations.store'), [], 'organization.manage'],
            ['post', route('device-categories.store'), [], 'device-category.manage'],
            ['post', route('admin.users.store'), [], 'user.create'],
            ['post', route('admin.roles.store'), [], 'role.manage'],
        ];

        $mismatches = [];
        foreach ($actions as [$method, $url, $payload, $permission]) {
            $status = $this->actingAs($user)->{$method.'Json'}($url, $payload)->getStatusCode();
            $allowed = in_array($permission, $granted, true);

            if ($allowed === ($status === 403)) {
                $mismatches[] = strtoupper($method)." {$url} ({$permission}): ".($allowed ? 'allowed role got 403' : "forbidden role got {$status}");
            }
        }

        $this->assertSame([], $mismatches, "Role [{$role}]:\n".implode("\n", $mismatches));
        if (! in_array('device.delete', $granted, true)) {
            $this->assertModelExists($device);
        }
    }

    public function test_out_of_scope_records_are_hidden_for_every_scoped_role(): void
    {
        [, $otherUnit] = $this->orgWithTwoUnits();
        $foreign = Device::factory()->forUnit($otherUnit)->create();

        foreach (['organization-admin', 'unit-admin', 'it-manager', 'it-officer', 'auditor', 'report-viewer'] as $role) {
            $status = $this->actingAs($this->userFor($role))->get(route('devices.show', $foreign))->getStatusCode();
            $this->assertContains($status, [403, 404], "Role [{$role}] could open a device of another organization.");
        }
    }

    private function userFor(string $role): User
    {
        return match ($role) {
            'super-admin' => $this->makeUser($role),
            'organization-admin' => $this->makeUser($role, organizations: [$this->org]),
            default => $this->makeUser($role, [$this->unit]),
        };
    }

    /** @return list<string> */
    private function permissionsOf(string $role): array
    {
        return config("itams.roles.{$role}.permissions");
    }
}
