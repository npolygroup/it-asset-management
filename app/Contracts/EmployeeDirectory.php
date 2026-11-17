<?php

namespace App\Contracts;

use App\DTO\EmployeeData;
use App\Exceptions\EmployeeDirectoryUnavailable;

/**
 * External source of employee information (HR system).
 * Swap implementations in config/itams.php → employee_api.driver.
 */
interface EmployeeDirectory
{
    /**
     * @return EmployeeData|null null when the directory has no such employee
     *
     * @throws EmployeeDirectoryUnavailable on timeout, connection or server errors
     */
    public function findByCode(string $employeeCode): ?EmployeeData;
}
