<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Print · {{ $title }}</title>
    {{-- Self-contained: same lines as the thermal ticket, one ticket per page, for 80 mm receipt printers. --}}
    <style>
        @page { size: 80mm auto; margin: 2mm; }
        body { margin: 0; color: #000; background: #fff; }
        .ticket { font-family: "Courier New", Consolas, monospace; font-size: calc(76mm / var(--cols) * 1.66); width: 76mm; margin: 0 auto; page-break-after: always; }
        .ticket:last-of-type { page-break-after: auto; }
        .t-line { white-space: pre; overflow: hidden; line-height: 1.25; }
        .t-center { text-align: center; } .t-right { text-align: right; }
        .t-bold { font-weight: bold; }
        .t-large { font-size: 2em; line-height: 1.15; }
        .actions { text-align: center; margin: 12px 0; font-family: system-ui, sans-serif; }
        @media screen { .ticket { border-bottom: 1px dashed #999; padding: 8px 0 16px; } }
        @media print { .actions { display: none; } }
    </style>
</head>
<body onload="window.print()">
    @foreach ($documents as $document)
        {!! $document->toHtml() !!}
    @endforeach
    <div class="actions"><button onclick="window.print()">Print</button> <button onclick="window.close()">Close</button></div>
</body>
</html>
