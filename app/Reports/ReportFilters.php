<?php

namespace App\Reports;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Validated report filters. Organization/unit/department IDs are only ever
 * used to NARROW an already scoped query, so a forged ID can't widen access:
 * it simply returns nothing.
 */
final class ReportFilters
{
    public function __construct(
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly ?int $organizationId = null,
        public readonly ?int $unitId = null,
        public readonly ?int $departmentId = null,
        public readonly ?int $categoryId = null,
        public readonly ?string $status = null,
        public readonly ?string $employee = null,
        public readonly ?string $search = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $d = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'organization_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'],
            'employee' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return new self(
            $d['from'] ?? null, $d['to'] ?? null,
            isset($d['organization_id']) ? (int) $d['organization_id'] : null,
            isset($d['unit_id']) ? (int) $d['unit_id'] : null,
            isset($d['department_id']) ? (int) $d['department_id'] : null,
            isset($d['category_id']) ? (int) $d['category_id'] : null,
            $d['status'] ?? null, $d['employee'] ?? null, $d['search'] ?? null,
        );
    }

    /** Copy keeping only the filters a report declares (others are ignored, never applied). */
    public function only(array $declared): self
    {
        $has = fn (string $k) => in_array($k, $declared, true);

        return new self(
            $has('date') ? $this->from : null, $has('date') ? $this->to : null,
            $has('organization') ? $this->organizationId : null, $has('unit') ? $this->unitId : null,
            $has('department') ? $this->departmentId : null, $has('category') ? $this->categoryId : null,
            $has('status') ? $this->status : null, $has('employee') ? $this->employee : null,
            $has('search') ? $this->search : null,
        );
    }

    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from, 'to' => $this->to, 'organization_id' => $this->organizationId,
            'unit_id' => $this->unitId, 'department_id' => $this->departmentId, 'category_id' => $this->categoryId,
            'status' => $this->status, 'employee' => $this->employee, 'search' => $this->search,
        ], fn ($v) => $v !== null && $v !== '');
    }

    public function isEmpty(): bool
    {
        return $this->toQuery() === [];
    }

    /** Apply organization / unit / department narrowing on the given (qualified) columns. */
    public function applyPlacement(Builder $q, string $prefix): Builder
    {
        return $q
            ->when($this->organizationId, fn ($q, $id) => $q->where("{$prefix}.organization_id", $id))
            ->when($this->unitId, fn ($q, $id) => $q->where("{$prefix}.unit_id", $id))
            ->when($this->departmentId, fn ($q, $id) => $q->where("{$prefix}.department_id", $id));
    }

    public function applyDates(Builder $q, string $column): Builder
    {
        return $q
            ->when($this->from, fn ($q, $d) => $q->whereDate($column, '>=', $d))
            ->when($this->to, fn ($q, $d) => $q->whereDate($column, '<=', $d));
    }

    /** Employee by code (prefix) or name (contains) on a relation or the model itself. */
    public function applyEmployee(Builder $q, ?string $relation = 'employee'): Builder
    {
        if (! $this->employee) {
            return $q;
        }

        $match = fn ($e) => $e->where(fn ($w) => $w->where('employee_code', 'like', "{$this->employee}%")
            ->orWhere('name', 'like', "%{$this->employee}%"));

        return $relation ? $q->whereHas($relation, $match) : $match($q);
    }
}
