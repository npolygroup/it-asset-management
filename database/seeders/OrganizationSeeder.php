<?php

namespace Database\Seeders;

use App\Enums\UnitType;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class OrganizationSeeder extends Seeder
{
    public const DEPARTMENTS = [
        'IT' => 'IT & MIS',
        'ACC' => 'Accounts & Finance',
        'HR' => 'HR & Admin',
        'PRD' => 'Production',
        'SCM' => 'Supply Chain',
        'SAL' => 'Sales & Marketing',
        'QC' => 'Quality Control',
    ];

    public function run(): void
    {
        $npg = Organization::updateOrCreate(['code' => 'NPG'], [
            'name' => 'National Polymer Group PLC.',
            'short_name' => 'NPOLY',
            'is_active' => true,
        ]);

        $units = [
            ['HO', 'Head Office', UnitType::HeadOffice],
            ['U1', 'Unit 1', UnitType::Unit],
            ['U2', 'Unit 2', UnitType::Unit],
            ['U3', 'Unit 3', UnitType::Unit],
            ['F1', 'Factory 1', UnitType::Factory],
            ['F2', 'Factory 2', UnitType::Factory],
        ];

        foreach ($units as [$code, $name, $type]) {
            Unit::updateOrCreate(
                ['organization_id' => $npg->id, 'code' => $code],
                ['name' => $name, 'type' => $type, 'is_active' => true],
            );
        }

        foreach (self::DEPARTMENTS as $code => $name) {
            Department::withoutGlobalScopes()->updateOrCreate(
                ['organization_id' => $npg->id, 'code' => $code],
                ['name' => $name, 'is_active' => true],
            );
        }
    }
}
