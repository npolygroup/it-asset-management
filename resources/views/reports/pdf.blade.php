<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->title() }}</title>
    <style>
        @page { margin: 14mm 10mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8.5px; color: #111827; }
        .rep-org { margin: 0; font-size: 9px; color: #4a5876; }
        .rep-title { margin: 2px 0 4px; font-size: 15px; color: #14213d; }
        .rep-meta { margin: 0 0 2px; color: #4a5876; }
        .rep-summary { margin: 6px 0; }
        .rep-summary span { margin-right: 18px; }
        .rep-warn { margin: 4px 0; color: #b81e25; font-weight: bold; }
        .rep-table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .rep-table th { background: #e3e8f0; color: #14213d; text-align: left; padding: 4px 4px; border: 0.5px solid #97a3bb; }
        .rep-table td { padding: 3px 4px; border: 0.5px solid #c2cbdb; vertical-align: top; }
        .rep-table tr:nth-child(even) td { background: #f6f8fb; }
        .r { text-align: right; }
        .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7.5px; color: #6b7a97; }
    </style>
</head>
<body>
    <div class="footer">ITAMS, confidential: internal use only</div>
    @include('reports._table')
</body>
</html>
