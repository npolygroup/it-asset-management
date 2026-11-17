<?php

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Enums\UnitType;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * MOCK DATA for local development and demos only. Never runs in production.
 *  - a second organization (to demonstrate organization isolation)
 *  - one demo login per role (only when ITAMS_DEMO_PASSWORD is set)
 *  - mock employees across units
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder refused to run in production.');

            return;
        }

        $npg = Organization::where('code', 'NPG')->first();

        // Once real organization codes are entered in the UI, never re-create demo organizations next to them.
        if ($npg === null || Organization::where('code', '!=', 'NPG')->where('code', '!=', 'DEMO')->exists()) {
            $this->command?->warn('Organizations have been customised: demo data skipped.');

            return;
        }

        $demoOrg = Organization::updateOrCreate(['code' => 'DEMO'], [
            'name' => 'Demo Subsidiary Ltd. (mock)', 'short_name' => 'DEMO', 'is_active' => true,
        ]);
        $demoUnit = Unit::updateOrCreate(['organization_id' => $demoOrg->id, 'code' => 'HO'],
            ['name' => 'Demo Head Office', 'type' => UnitType::HeadOffice, 'is_active' => true]);
        Department::withoutGlobalScopes()->updateOrCreate(['organization_id' => $demoOrg->id, 'code' => 'IT'],
            ['name' => 'IT', 'is_active' => true]);

        $this->seedEmployees($npg);
        $this->seedEmployees($demoOrg, 6);

        foreach ([
            ['Mock Computer Source Ltd.', 'Sales Desk', '01810000001'],
            ['Mock Tech Distribution', 'Corporate Team', '01810000002'],
            ['Mock Repair Center', 'Service Desk', '01810000003'],
        ] as [$name, $contact, $phone]) {
            \App\Models\Supplier::firstOrCreate(['name' => $name], ['contact_person' => $contact, 'phone' => $phone, 'is_active' => true]);
        }

        $this->seedDemoUsers($npg, $demoUnit);
    }

    private function seedEmployees(Organization $org, int $count = 30): void
    {
        $units = Unit::where('organization_id', $org->id)->get();
        $departments = Department::withoutGlobalScopes()->where('organization_id', $org->id)->get();
        $designations = ['Executive', 'Senior Executive', 'Assistant Manager', 'Manager', 'Senior Officer', 'Officer', 'Engineer'];
        $first = ['Rahim', 'Karim', 'Nusrat', 'Farhana', 'Tanvir', 'Sabbir', 'Mitu', 'Rafiq', 'Sharmin', 'Imran', 'Jannat', 'Arif', 'Ruma', 'Habib', 'Sadia'];
        $last = ['Hossain', 'Ahmed', 'Rahman', 'Islam', 'Chowdhury', 'Akter', 'Uddin', 'Khan', 'Sarker', 'Mia'];

        for ($i = 1; $i <= $count; $i++) {
            $code = $org->code === 'NPG' ? (string) (6500 + $i) : 'D'.str_pad((string) $i, 4, '0', STR_PAD_LEFT);
            $unit = $units[$i % $units->count()];
            $name = $first[$i % count($first)].' '.$last[($i * 3) % count($last)];

            $employee = Employee::withoutGlobalScopes()->firstOrNew(['employee_code' => $code]);
            $employee->fill([
                'name' => $name,
                'designation' => $designations[$i % count($designations)],
                'organization_id' => $org->id,
                'unit_id' => $unit->id,
                'department_id' => $departments[$i % $departments->count()]->id,
                'email' => strtolower(str_replace(' ', '.', $name)).$i.'@example.com',
                'mobile' => '01700'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'pabx' => (string) (200 + $i),
                'floor' => ($i % 6 + 1).'th Floor',
                'working_zone' => $unit->name,
                'ip_address' => '192.168.252.'.(10 + $i),
                'joining_date' => now()->subDays(30 * $i)->toDateString(),
            ]);
            $employee->forceFill(['status' => EmployeeStatus::Active, 'source' => 'manual'])->save();
        }
    }

    private function seedDemoUsers(Organization $npg, Unit $demoUnit): void
    {
        $password = config('itams.bootstrap.demo_password');

        if (! $password) {
            $this->command?->warn('ITAMS_DEMO_PASSWORD not set: demo users skipped.');

            return;
        }

        $unit1 = Unit::where('organization_id', $npg->id)->where('code', 'U1')->first();
        $ho = Unit::where('organization_id', $npg->id)->where('code', 'HO')->first();

        // username => [name, role, unit ids, organization ids]
        $users = [
            'orgadmin' => ['Demo Org Admin', 'organization-admin', [], [$npg->id]],
            'unitadmin' => ['Demo Unit Admin (Unit 1)', 'unit-admin', [$unit1->id], []],
            'itmanager' => ['Demo IT Manager', 'it-manager', [$ho->id, $unit1->id], []],
            'itofficer' => ['Demo IT Officer (Unit 1)', 'it-officer', [$unit1->id], []],
            'auditor' => ['Demo Auditor', 'auditor', [$ho->id], []],
            'reportviewer' => ['Demo Report Viewer', 'report-viewer', [$ho->id], []],
            'employee' => ['Demo Employee', 'employee', [], []],
            'demoadmin' => ['Demo Subsidiary Unit Admin', 'unit-admin', [$demoUnit->id], []],
        ];

        foreach ($users as $username => [$name, $role, $unitIds, $orgIds]) {
            $user = User::firstOrNew(['username' => $username]);
            $user->fill(['name' => $name, 'email' => $username.'@itams.local']);
            $user->forceFill(['password' => $password, 'is_active' => true, 'must_change_password' => false])->save();
            $user->syncRoles([$role]);
            $user->units()->sync($unitIds);
            $user->organizations()->sync($orgIds);
        }

        $this->command?->info('Demo users created with ITAMS_DEMO_PASSWORD: '.implode(', ', array_keys($users)));
    }
}
