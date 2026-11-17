<?php

namespace App\Exports;

use App\Reports\Report;
use App\Reports\ReportFilters;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Streams any report to .xlsx; rows come from the same Report::rows() the screen uses. */
class ReportExport implements FromGenerator, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private readonly Report $report, private readonly ReportFilters $filters) {}

    public function generator(): Generator
    {
        foreach ($this->report->rows($this->filters) as $row) {
            // Neutralise spreadsheet formula injection (=, +, -, @ at the start of text cells).
            yield array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, array_values($row));
        }
    }

    public function headings(): array
    {
        return array_values($this->report->columns());
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E3E8F0']]]];
    }

    public function title(): string
    {
        return mb_substr($this->report->title(), 0, 31);
    }
}
