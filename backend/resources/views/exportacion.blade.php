<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $titulo }}</title>
<style>
    @@page { margin: 12mm 12mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7pt; margin: 0; color: #1f2937; }
    .cabecera { width: 100%; border-bottom: 1.5px solid #2563eb; margin-bottom: 12px; }
    .cabecera td { border: 0; padding: 0 0 8px; vertical-align: middle; }
    .cabecera img { height: 40px; }
    h1 { font-size: 14pt; margin: 0 0 3px; }
    h2 { font-size: 10pt; margin: 14px 0 5px; }
    .pie { color: #6b7280; }
    table.datos { width: 100%; border-collapse: collapse; }
    table.datos th { background: #d9e2f3; text-align: left; padding: 4px 5px; }
    table.datos td { border-bottom: 0.5px solid #d1d5db; padding: 3.5px 5px; vertical-align: top; }
    table.datos tr { page-break-inside: avoid; }
    .numero { text-align: right; }
@if ($impresion ?? false)
    @@page { size: letter landscape; @@bottom-right { content: 'Página ' counter(page) ' de ' counter(pages); font: 7pt sans-serif; color: #6b7280; } }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 8pt; }
    @@media screen {
        html { background: #e5e7eb; }
        body { box-sizing: border-box; max-width: 279mm; margin: 24px auto; padding: 12mm; background: #fff; box-shadow: 0 1px 6px rgba(0, 0, 0, .2); }
    }
@endif
</style>
</head>
<body>
<table class="cabecera"><tr>
    <td><h1>{{ $titulo }}</h1><div class="pie">{{ $pie }}</div></td>
    <td class="numero"><img src="{{ $logo }}" alt=""></td>
</tr></table>
@foreach ($hojas as $h)
    @if (count($hojas) > 1)<h2>{{ $h['titulo'] }}</h2>@endif
    <table class="datos">
        <thead><tr>@foreach ($h['columnas'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($h['filas'] as $fila)
            <tr>@foreach ($fila as $v)<td>{{ $v ?? '—' }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($h['columnas']) }}">Sin datos con estos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
@endforeach
</body>
</html>
