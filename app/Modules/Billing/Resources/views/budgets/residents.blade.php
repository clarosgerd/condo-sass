{{-- PR2 (PRE-05): presupuesto aprobado para residentes, en PDF (dompdf: tablas y CSS simple, sin flex). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Presupuesto') }} {{ $year }}</title>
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
        .totals td { padding: 3px 8px 3px 0; width: 33%; }
        .totals .value { font-size: 12px; font-weight: bold; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #d1d5db; padding: 5px 4px; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 4px; }
        .lines td.money, .lines th.money { text-align: right; white-space: nowrap; width: 110px; }
        .lines .total td { font-weight: bold; background: #f9fafb; }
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
                <div class="title">{{ __('Presupuesto :year', ['year' => $year]) }}</div>
                @if ($version > 1)
                    <div class="muted">{{ __('Versión :version', ['version' => $version]) }}</div>
                @endif
                @if ($approved)
                    <div class="muted">{{ __('Aprobado por el directorio el :date', ['date' => $approved]) }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="totals">
            <tr>
                <td><div class="muted">{{ __('Ingresos previstos') }}</div><div class="value">{{ $money($income_total) }}</div></td>
                <td><div class="muted">{{ __('Egresos previstos') }}</div><div class="value">{{ $money($expense_total) }}</div></td>
                <td><div class="muted">{{ __('Resultado') }}</div><div class="value">{{ $money($income_total - $expense_total) }}</div></td>
            </tr>
        </table>
    </div>

    <h2>{{ __('Ingresos') }}</h2>
    <table class="lines">
        <thead><tr><th>{{ __('Cuenta') }}</th><th class="money">{{ __('En el año') }}</th></tr></thead>
        <tbody>
            @foreach ($income as $line)
                <tr><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['total']) }}</td></tr>
            @endforeach
            <tr class="total"><td>{{ __('Total ingresos') }}</td><td class="money">{{ $money($income_total) }}</td></tr>
        </tbody>
    </table>

    <h2>{{ __('Egresos') }}</h2>
    <table class="lines">
        <thead><tr><th>{{ __('Cuenta') }}</th><th class="money">{{ __('En el año') }}</th></tr></thead>
        <tbody>
            @foreach ($expenses as $line)
                <tr><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['total']) }}</td></tr>
            @endforeach
            <tr class="total"><td>{{ __('Total egresos') }}</td><td class="money">{{ $money($expense_total) }}</td></tr>
        </tbody>
    </table>

    <h2>{{ __('Mes a mes') }}</h2>
    <table class="lines">
        <thead><tr><th>{{ __('Mes') }}</th><th class="money">{{ __('Ingresos') }}</th><th class="money">{{ __('Egresos') }}</th><th class="money">{{ __('Resultado') }}</th></tr></thead>
        <tbody>
            @foreach ($months as $month)
                <tr><td>{{ $month['label'] }}</td><td class="money">{{ $money($month['income']) }}</td><td class="money">{{ $money($month['expenses']) }}</td><td class="money">{{ $money($month['result']) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="notice">
        {{ __('Lo que el condominio prevé cobrar y gastar en el año. Cada rendición mensual lo compara con lo real.') }}
    </div>
</body>
</html>
