{{-- J1: un listado exportado a PDF (dompdf: tablas y CSS simple). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2937; }
        h1 { font-size: 14px; margin: 0 0 2px; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th { text-align: left; font-weight: bold; border-bottom: 1px solid #9ca3af; padding: 4px 3px; }
        td { border-bottom: 1px solid #e5e7eb; padding: 4px 3px; vertical-align: top; }
        .right { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: bold; background: #f3f4f6; border-bottom: 0; }
        .empty { padding: 16px 3px; color: #6b7280; }
    </style>
</head>
<body>
    <h1>{{ $condominium }} · {{ $title }}</h1>
    <div class="muted">{{ $filters }}</div>
    <div class="muted">{{ __('Generado el :at', ['at' => $generatedAt]) }} · {{ trans_choice(':count fila|:count filas', count($rows), ['count' => count($rows)]) }}</div>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th @class(['right' => $column->isNumeric()])>{{ $column->label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $index => $cell)
                        <td @class(['right' => $columns[$index]->isNumeric()])>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ count($columns) }}">{{ __('No hay filas con estos filtros.') }}</td></tr>
            @endforelse
        </tbody>
        @if ($footer !== null)
            <tfoot>
                <tr>
                    @foreach ($footer as $index => $cell)
                        <td @class(['right' => $columns[$index]->isNumeric()])>{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
