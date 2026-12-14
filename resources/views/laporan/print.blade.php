<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font: 10px Arial, sans-serif; color: #111; margin: 0; }
        h1 { font-size: 15px; margin: 0 0 4px; }
        .meta { margin-bottom: 10px; font-size: 10px; }
        h2 { font-size: 12px; margin: 14px 0 6px; }
        table { width: 100%; border-collapse: collapse; overflow-wrap: anywhere; }
        th, td { border: 1px solid #999; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #eee; font-size: 9px; text-transform: uppercase; }
        tr { break-inside: avoid; }
        .num { text-align: right; white-space: nowrap; }
        .summary td { font-weight: bold; }
    </style>
</head>
<body>
    <h1>@yield('title')</h1>
    <div class="meta">
        Periode: {{ empty($dates['start_date']) ? 'Tidak dibatasi' : \Illuminate\Support\Carbon::parse($dates['start_date'])->format('d/m/Y') }} &ndash; {{ empty($dates['end_date']) ? 'Tidak dibatasi' : \Illuminate\Support\Carbon::parse($dates['end_date'])->format('d/m/Y') }}
        &middot; Cabang: {{ $branchName ?? 'Semua' }}
        &middot; Dicetak: {{ now()->format('d/m/Y H:i') }}
    </div>
    @yield('report')
</body>
</html>
