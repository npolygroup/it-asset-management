<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $report->title() }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm; }
        body { margin: 0; background: #e9edf2; font: 11px/1.4 'Segoe UI', Arial, sans-serif; color: #111827; }
        .sheet { margin: 16px auto; padding: 12mm; background: #fff; max-width: 297mm; box-shadow: 0 2px 12px rgba(0,0,0,.12); }
        .toolbar { position: sticky; top: 0; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #14213d; }
        .toolbar button { font: 600 13px 'Segoe UI', sans-serif; padding: 7px 14px; border-radius: 6px; border: 0; background: #fff; color: #14213d; cursor: pointer; }
        .toolbar a { color: #c2cbdb; font: 600 13px 'Segoe UI', sans-serif; padding: 7px 14px; text-decoration: none; }
        .rep-org { margin: 0; color: #4a5876; }
        .rep-title { margin: 2px 0 6px; font-size: 20px; color: #14213d; }
        .rep-meta { margin: 0 0 2px; color: #4a5876; }
        .rep-summary { margin: 8px 0; display: flex; gap: 24px; }
        .rep-warn { color: #b81e25; font-weight: 600; }
        .rep-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .rep-table th { background: #e3e8f0; color: #14213d; text-align: left; padding: 5px 6px; border: 1px solid #97a3bb; }
        .rep-table td { padding: 4px 6px; border: 1px solid #c2cbdb; vertical-align: top; }
        .rep-table tr:nth-child(even) td { background: #f6f8fb; }
        .r { text-align: right; font-variant-numeric: tabular-nums; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" data-print>Print</button>
        <a href="{{ route('reports.show', ['key' => $report->key()] + $filters->toQuery()) }}">Back</a>
    </div>
    <div class="sheet">@include('reports._table')</div>
    <script nonce="{{ Vite::cspNonce() }}">document.querySelector('[data-print]')?.addEventListener('click', () => window.print());</script>
</body>
</html>
