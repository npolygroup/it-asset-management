@props(['documentTitle', 'documentHeading', 'organization', 'backUrl', 'watermark' => null])
{{-- Shared A4 print shell for handover / takeover forms (mirrors the NPOLY paper form). --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $documentTitle }}</title>
    <style>
        @page { size: A4; margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e9edf2; color: #111827; font: 11.5px/1.4 Calibri, 'Segoe UI', Arial, sans-serif; }
        .sheet { width: 210mm; min-height: 297mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.12); display: flex; flex-direction: column; }
        .head { display: grid; grid-template-columns: 34mm 1fr 34mm; align-items: center; }
        .logo { display: block; max-width: 30mm; max-height: 22mm; object-fit: contain; }
        .center { text-align: center; }
        .org { font-size: 19px; font-weight: 700; margin: 0; letter-spacing: .2px; }
        .dept { font-size: 12px; margin: 2px 0 8px; }
        .doc-title { font-size: 12.5px; font-weight: 700; text-decoration: underline; margin: 0; }
        .meta { display: flex; justify-content: space-between; margin: 10px 0 6px; font-size: 11px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 1px solid #222; padding: 5px 6px; vertical-align: middle; }
        .info td { height: 23px; }
        .info .k { font-weight: 700; width: 17%; }
        .info .v { width: 33%; }
        .items { margin-top: 14px; }
        .items th { font-weight: 700; text-align: center; font-size: 11px; height: 30px; }
        .items td { height: 30px; }
        .items .sl { width: 7%; text-align: center; }
        .items .name { width: 16%; font-weight: 700; }
        .items .qty { width: 9%; text-align: center; }
        .small { font-size: 10px; color: #333; }
        .remarks-box { margin-top: 10px; min-height: 16px; }
        .sign { margin-top: auto; padding-top: 60px; display: flex; justify-content: space-between; gap: 40mm; }
        .sign div { flex: 1; border-top: 1px solid #222; padding-top: 4px; font-weight: 700; font-size: 11px; }
        .sign .who { font-weight: 400; font-size: 10.5px; margin-top: 2px; }
        .toolbar { position: sticky; top: 0; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #14213d; }
        .toolbar button, .toolbar a { font: 600 13px 'Segoe UI', sans-serif; padding: 7px 14px; border-radius: 6px; border: 0; cursor: pointer; text-decoration: none; }
        .toolbar button { background: #fff; color: #14213d; }
        .toolbar a { color: #c2cbdb; }
        .watermark { position: fixed; top: 45%; left: 0; right: 0; text-align: center; font-size: 80px; font-weight: 800; color: rgba(215, 38, 46, .12); transform: rotate(-20deg); pointer-events: none; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; width: auto; min-height: 265mm; box-shadow: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" data-print>Print / Save as PDF</button>
        <a href="{{ $backUrl }}">Back</a>
    </div>
    @if ($watermark)<div class="watermark">{{ $watermark }}</div>@endif
    <div class="sheet">
        <div class="head">
            <div>
                {{-- Handover / takeover forms always carry the NPOLY (bilingual) group logo. --}}
                <img src="{{ asset('images/npoly-logo-print.png') }}" alt="NPOLY — National Polymer" class="logo">
            </div>
            <div class="center">
                <p class="org">{{ strtoupper($organization->name) }}</p>
                <p class="dept">Department of IT &amp; MIS</p>
                <p class="doc-title">{{ $documentHeading }}</p>
            </div>
            <div></div>
        </div>

        {{ $slot }}
    </div>
    <script nonce="{{ Vite::cspNonce() }}">document.querySelector('[data-print]')?.addEventListener('click', () => window.print());</script>
</body>
</html>
