<?php

namespace App\Reports;

use Generator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * One report = one subclass. The on-screen table, Excel, PDF and print all
 * read from query() + map(), so they can never disagree.
 *
 * query() MUST start from a model with the access global scope (or constrain
 * through one via whereHas), so every report respects organization/unit scope.
 */
abstract class Report
{
    /** Hard cap for PDF/print (Excel streams everything). */
    public const PRINT_LIMIT = 3000;

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** @return array<string, string> column key => heading */
    abstract public function columns(): array;

    abstract protected function query(ReportFilters $f): Builder;

    /** @return array<string, scalar|null> keyed like columns() */
    abstract protected function map(mixed $row): array;

    public function group(): string
    {
        return 'Assets';
    }

    /**
     * Filters this report supports: date, organization, unit, department,
     * category, status, employee, search.
     *
     * @return list<string>
     */
    public function filters(): array
    {
        return ['organization', 'unit', 'department', 'category', 'search'];
    }

    /** Label for the date filter, e.g. "Handover date". */
    public function dateLabel(): string
    {
        return 'Date';
    }

    /** @return array<string, string> value => label for the status filter */
    public function statusOptions(): array
    {
        return [];
    }

    /** Columns aligned right (numbers). @return list<string> */
    public function numericColumns(): array
    {
        return [];
    }

    public function paginate(ReportFilters $f, int $perPage = 25): LengthAwarePaginator
    {
        return $this->query($f)->paginate($perPage)->withQueryString()->through(fn ($row) => $this->map($row));
    }

    /** Streams all rows (chunked) for exports. */
    public function rows(ReportFilters $f, ?int $limit = null): Generator
    {
        $n = 0;
        foreach ($this->query($f)->lazy(500) as $row) {
            if ($limit !== null && $n++ >= $limit) {
                return;
            }
            yield $this->map($row);
        }
    }

    public function total(ReportFilters $f): int
    {
        return $this->query($f)->toBase()->getCountForPagination();
    }

    /** Optional headline figures shown above the table. @return array<string, string> */
    public function summary(ReportFilters $f): array
    {
        return [];
    }
}
