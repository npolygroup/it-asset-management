<?php

namespace App\DTO;

/**
 * Employee as returned by the external directory. Organization, unit and
 * department are codes/names from the HR system and are mapped to local IDs
 * by EmployeeService.
 */
final readonly class EmployeeData
{
    public function __construct(
        public string $employeeCode,
        public string $name,
        public ?string $designation = null,
        public ?string $organizationCode = null,
        public ?string $unitCode = null,
        public ?string $departmentCode = null,
        public ?string $departmentName = null,
        public ?string $email = null,
        public ?string $mobile = null,
        public ?string $pabx = null,
        public ?string $floor = null,
        public ?string $joiningDate = null,
    ) {}

    /**
     * Maps the directory's JSON payload. Expected keys are documented in
     * docs/PHASE-3-NOTES.md; adjust here when the real API spec is known.
     */
    public static function fromArray(array $data): self
    {
        $str = static fn (string $key, int $max = 150): ?string => isset($data[$key]) && $data[$key] !== ''
            ? mb_substr(trim((string) $data[$key]), 0, $max)
            : null;

        return new self(
            employeeCode: (string) $str('employee_id', 30),
            name: (string) $str('name'),
            designation: $str('designation', 100),
            organizationCode: $str('organization_code', 20),
            unitCode: $str('unit_code', 20),
            departmentCode: $str('department_code', 20),
            departmentName: $str('department_name'),
            email: $str('email'),
            mobile: $str('mobile', 20),
            pabx: $str('pabx', 20),
            floor: $str('floor', 30),
            joiningDate: $str('joining_date', 10),
        );
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
