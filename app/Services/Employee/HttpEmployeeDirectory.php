<?php

namespace App\Services\Employee;

use App\Contracts\EmployeeDirectory;
use App\DTO\EmployeeData;
use App\Exceptions\EmployeeDirectoryUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Real HR directory over HTTP. URL and token come from .env only.
 * GET {EMPLOYEE_API_URL}/employees/{code}  → 200 JSON | 404
 */
class HttpEmployeeDirectory implements EmployeeDirectory
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $token,
        private readonly int $timeout,
    ) {}

    public function findByCode(string $employeeCode): ?EmployeeData
    {
        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->acceptJson()
                ->when($this->token, fn ($http) => $http->withToken($this->token))
                ->connectTimeout(3)
                ->timeout($this->timeout)
                // Retry only network failures, never 4xx responses.
                ->retry(2, 200, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->get('/employees/'.rawurlencode($employeeCode));
        } catch (ConnectionException $e) {
            Log::warning('Employee directory unreachable', ['employee_code' => $employeeCode]);
            throw new EmployeeDirectoryUnavailable('Employee directory unreachable.', previous: $e);
        }

        if ($response->notFound()) {
            return null;
        }

        if ($response->failed()) {
            // Log status only — never the token or the response body (may contain PII).
            Log::warning('Employee directory error', ['employee_code' => $employeeCode, 'status' => $response->status()]);
            throw new EmployeeDirectoryUnavailable('Employee directory returned HTTP '.$response->status());
        }

        $data = $response->json('data', $response->json());

        if (! is_array($data) || empty($data['employee_id']) || empty($data['name'])) {
            return null;
        }

        return EmployeeData::fromArray($data);
    }
}
