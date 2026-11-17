<?php

namespace App\Services\Employee;

use App\Contracts\EmployeeDirectory;
use App\DTO\EmployeeData;
use App\Exceptions\EmployeeDirectoryUnavailable;

/**
 * MOCK directory backed by database/mock/employee-directory.json.
 * Used until the real HR API is available (EMPLOYEE_API_DRIVER=mock).
 *
 * Employee code "9999" simulates the API being down, so the UI's
 * "directory unavailable" path can be exercised.
 */
class MockEmployeeDirectory implements EmployeeDirectory
{
    public const UNAVAILABLE_CODE = '9999';

    public function __construct(private readonly string $fixturePath) {}

    public function findByCode(string $employeeCode): ?EmployeeData
    {
        if ($employeeCode === self::UNAVAILABLE_CODE) {
            throw new EmployeeDirectoryUnavailable('Mock directory: simulated outage.');
        }

        $records = json_decode((string) @file_get_contents($this->fixturePath), true);

        if (! is_array($records)) {
            throw new EmployeeDirectoryUnavailable('Mock directory fixture is missing or invalid.');
        }

        foreach ($records as $record) {
            if ((string) ($record['employee_id'] ?? '') === $employeeCode) {
                return EmployeeData::fromArray($record);
            }
        }

        return null;
    }
}
