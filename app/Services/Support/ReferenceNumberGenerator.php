<?php

namespace App\Services\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Duplicate-proof sequential numbers (asset IDs, handover/takeover/maintenance references).
 *
 * The sequence row is locked with SELECT … FOR UPDATE, so concurrent requests
 * queue up instead of reading the same number (Business Rule 13). Must be called
 * inside the caller's DB transaction: if that transaction rolls back, the number
 * is released too, so gaps are rare.
 */
class ReferenceNumberGenerator
{
    public function next(int $organizationId, string $type, string $prefix, int $year = 0, int $pad = 6): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('ReferenceNumberGenerator::next() must run inside a database transaction.');
        }

        $key = ['organization_id' => $organizationId, 'type' => $type, 'year' => $year];

        // Create the sequence on first use; a concurrent duplicate insert is silently ignored.
        DB::table('document_sequences')->insertOrIgnore($key + [
            'prefix' => $prefix, 'next_number' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = DB::table('document_sequences')->where($key)->lockForUpdate()->first();

        DB::table('document_sequences')->where('id', $row->id)
            ->update(['next_number' => $row->next_number + 1, 'updated_at' => now()]);

        return $prefix.str_pad((string) $row->next_number, $pad, '0', STR_PAD_LEFT);
    }

    /** e.g. 110-LAP-000231 (no year: asset IDs are permanent). */
    public function assetCode(int $organizationId, string $organizationCode, string $categoryCode): string
    {
        $code = $this->next($organizationId, 'asset:'.$categoryCode, "{$organizationCode}-{$categoryCode}-");

        if (strlen($code) > 30) {
            throw new LogicException("Asset code {$code} exceeds 30 characters; shorten the organization or category code.");
        }

        return $code;
    }

    /** e.g. MT-110-2026-00005 */
    public function yearly(int $organizationId, string $organizationCode, string $type, string $letters): string
    {
        $year = (int) now()->format('Y');

        return $this->next($organizationId, $type, "{$letters}-{$organizationCode}-{$year}-", $year, 5);
    }
}
