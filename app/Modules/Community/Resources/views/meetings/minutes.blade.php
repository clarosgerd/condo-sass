{{-- MT1 (COM-04): acta de una reunión, en PDF (dompdf: tablas y CSS simple, sin flex). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Acta') }}: {{ $meeting['title'] }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0; }
        h2 { font-size: 12px; margin: 18px 0 6px; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        .title { font-size: 15px; font-weight: bold; }
        .box { border: 1px solid #d1d5db; border-radius: 4px; padding: 10px 12px; margin-top: 16px; }
        table { width: 100%; border-collapse: collapse; }
        .facts td { padding: 2px 8px 2px 0; }
        .facts td.label { color: #6b7280; width: 120px; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #d1d5db; padding: 5px 4px; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 4px; }
        .lines td.num, .lines th.num { text-align: right; white-space: nowrap; width: 90px; }
        ol { margin: 0; padding-left: 18px; }
        .text { white-space: pre-line; line-height: 1.5; }
        .notice { margin-top: 20px; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <h1>{{ $condominium['name'] }}</h1>
                @if ($condominium['address'])
                    <div class="muted">{{ $condominium['address'] }}</div>
                @endif
            </td>
            <td class="right">
                <div class="title">{{ __('Acta de reunión') }}</div>
                <div class="muted">{{ $meeting['kind'] }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <div class="title">{{ $meeting['title'] }}</div>
        <table class="facts">
            <tr><td class="label">{{ __('Fecha y hora') }}</td><td>{{ $meeting['starts'] }}</td></tr>
            <tr><td class="label">{{ __('Modalidad') }}</td><td>{{ $meeting['modality'] }}@if ($meeting['location']) · {{ $meeting['location'] }}@endif</td></tr>
            <tr><td class="label">{{ __('Convocada el') }}</td><td>{{ $meeting['called'] }}</td></tr>
        </table>
    </div>

    <h2>{{ __('Orden del día') }}</h2>
    <ol>
        @foreach ($meeting['agenda'] as $item)
            <li>{{ $item }}</li>
        @endforeach
    </ol>

    @if ($attendance)
        <h2>{{ __('Asistencia') }}</h2>
        <p>
            @if ($meeting['by_unit'])
                {{ __(':present de :eligible viviendas (:percent %)', ['present' => $attendance['present'], 'eligible' => $attendance['eligible'], 'percent' => number_format((float) $attendance['units_percent'], 2, ',', '.')]) }}@if ($attendance['aliquot_percent'] !== null){{ __(', :percent % de la alícuota', ['percent' => number_format((float) $attendance['aliquot_percent'], 2, ',', '.')]) }}@endif.
                @if ($attendance['quorum_percent'])
                    {{ $attendance['quorum_reached']
                        ? __('Hubo quórum (:quorum % por :basis).', ['quorum' => $attendance['quorum_percent'], 'basis' => $meeting['quorum_basis']])
                        : __('No hubo quórum (:quorum % por :basis).', ['quorum' => $attendance['quorum_percent'], 'basis' => $meeting['quorum_basis']]) }}
                @endif
            @else
                {{ __(':present de :eligible personas.', ['present' => $attendance['present'], 'eligible' => $attendance['eligible']]) }}
            @endif
        </p>
        @if (count($attendance['list']) > 0)
            <table class="lines">
                <thead><tr><th>{{ $meeting['by_unit'] ? __('Vivienda') : __('Persona') }}</th><th>{{ __('Cómo') }}</th></tr></thead>
                <tbody>
                    @foreach ($attendance['list'] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td>{{ $row['proxy'] ? __('Con poder a :name', ['name' => $row['proxy']]) : ($row['joined'] ? __('Entró por la app') : __('Presente')) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (count($polls) > 0)
        <h2>{{ __('Votaciones') }}</h2>
        @foreach ($polls as $poll)
            <p><strong>{{ $poll['title'] }}</strong> <span class="muted">· {{ $poll['mode_label'] }} · {{ __('participación :percent %', ['percent' => number_format((float) $poll['participation'], 2, ',', '.')]) }}@unless ($poll['quorum_reached']) · {{ __('sin quórum') }}@endunless</span></p>
            <table class="lines">
                <thead><tr><th>{{ __('Opción') }}</th><th class="num">{{ __('Votos') }}</th><th class="num">%</th></tr></thead>
                <tbody>
                    @foreach ($poll['options'] as $option)
                        <tr><td>{{ $option['label'] }}</td><td class="num">{{ $option['votes'] }}</td><td class="num">{{ number_format((float) $option['percent'], 2, ',', '.') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    <h2>{{ __('Desarrollo y acuerdos') }}</h2>
    <div class="text">{{ $minutes }}</div>

    <div class="notice">
        {{ __('Acta cerrada el :date', ['date' => $meeting['closed']]) }}@if ($meeting['closed_by']) {{ __('por :name', ['name' => $meeting['closed_by']]) }}@endif.
    </div>
</body>
</html>
