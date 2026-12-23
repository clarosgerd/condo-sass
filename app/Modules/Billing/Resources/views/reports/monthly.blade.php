{{-- RE4 (REP-06, REP-07): rendición de cuentas del mes, en PDF (dompdf: tablas y CSS simple, sin flex). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Rendición de cuentas') }} {{ $month }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0; }
        h2 { font-size: 12px; margin: 18px 0 6px; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        .title { font-size: 15px; font-weight: bold; }
        .draft { color: #b45309; font-weight: bold; }
        .box { border: 1px solid #d1d5db; border-radius: 4px; padding: 10px 12px; margin-top: 16px; }
        table { width: 100%; border-collapse: collapse; }
        .totals td { padding: 3px 8px 3px 0; width: 25%; }
        .totals .value { font-size: 12px; font-weight: bold; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #d1d5db; padding: 5px 4px; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 4px; vertical-align: top; }
        .lines td.money, .lines th.money { text-align: right; white-space: nowrap; width: 90px; }
        .lines .total td { font-weight: bold; background: #f9fafb; }
        .lines .item td { color: #4b5563; font-size: 9px; }
        .lines .item td.first { padding-left: 16px; }
        .notes { white-space: pre-line; }
        .lines.budget td.money, .lines.budget th.money { width: 78px; font-size: 9px; }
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
                <div class="title">{{ __('Rendición de cuentas') }}</div>
                <div class="muted">{{ ucfirst($month) }}</div>
                @if ($draft)
                    <div class="draft">{{ __('Borrador: los números todavía pueden cambiar') }}</div>
                @elseif ($approved)
                    <div class="muted">{{ __('Aprobada por el directorio el :date', ['date' => $approved]) }}</div>
                @else
                    <div class="muted">{{ __('Cerrada, esperando aprobación del directorio') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="totals">
            <tr>
                <td><div class="muted">{{ __('Saldo inicial') }}</div><div class="value">{{ $money($data['opening_balance']) }}</div></td>
                <td><div class="muted">{{ __('Ingresos') }}</div><div class="value">{{ $money($data['income_total']) }}</div></td>
                <td><div class="muted">{{ __('Egresos') }}</div><div class="value">{{ $money($data['expense_total']) }}</div></td>
                <td><div class="muted">{{ __('Saldo final') }}</div><div class="value">{{ $money($data['closing_balance']) }}</div></td>
            </tr>
        </table>
    </div>

    <h2>{{ __('Ingresos') }}</h2>
    <table class="lines">
        <thead><tr><th>{{ __('Cuenta') }}</th><th class="money">{{ __('Monto') }}</th></tr></thead>
        <tbody>
            @foreach ($data['income'] as $line)
                <tr><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['amount']) }}</td></tr>
            @endforeach
            @if ($data['credit'] !== 0)
                <tr><td>{{ __('A cuenta (saldo a favor)') }}</td><td class="money">{{ $money($data['credit']) }}</td></tr>
            @endif
            @if ($data['refunds'] !== 0)
                <tr><td>{{ __('Reintegros') }}</td><td class="money">{{ $money($data['refunds']) }}</td></tr>
            @endif
            @if ($data['late']['amount'] !== 0)
                <tr><td>{{ __('Registrado después del cierre del mes anterior') }}</td><td class="money">{{ $money($data['late']['amount']) }}</td></tr>
            @endif
            <tr class="total"><td>{{ __('Total ingresos') }}</td><td class="money">{{ $money($data['income_total']) }}</td></tr>
        </tbody>
    </table>

    <h2>{{ __('Egresos') }}</h2>
    <table class="lines">
        <thead><tr><th>{{ __('Cuenta') }}</th><th class="money">{{ __('Monto') }}</th></tr></thead>
        <tbody>
            @forelse ($data['expenses'] as $line)
                <tr><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['amount']) }}</td></tr>
                @foreach ($line['items'] as $item)
                    <tr class="item">
                        <td class="first">{{ $date($item['date']) }} · {{ $item['number'] }} · {{ $item['description'] }}@if ($item['supplier']) · {{ $item['supplier'] }}@endif</td>
                        <td class="money">{{ $money($item['amount']) }}</td>
                    </tr>
                @endforeach
            @empty
                <tr><td colspan="2" class="muted">{{ __('Sin egresos en el mes.') }}</td></tr>
            @endforelse
            <tr class="total"><td>{{ __('Total egresos') }}</td><td class="money">{{ $money($data['expense_total']) }}</td></tr>
            <tr class="total"><td>{{ __('Resultado del mes') }}</td><td class="money">{{ $money($data['result']) }}</td></tr>
        </tbody>
    </table>

    @if (! empty($data['budget']))
        <h2>{{ __('Comparación con el presupuesto') }}</h2>
        <table class="lines budget">
            <thead><tr><th>{{ __('Cuenta') }}</th><th class="money">{{ __('Presupuesto del mes') }}</th><th class="money">{{ __('Real del mes') }}</th><th class="money">{{ __('Presupuesto acumulado') }}</th><th class="money">{{ __('Real acumulado') }}</th></tr></thead>
            <tbody>
                @foreach ($data['budget']['income'] as $line)
                    @include('billing::reports.budget-row', ['line' => $line, 'total' => false])
                @endforeach
                @include('billing::reports.budget-row', ['line' => $data['budget']['income_total'], 'total' => true])
                @foreach ($data['budget']['expenses'] as $line)
                    @include('billing::reports.budget-row', ['line' => $line, 'total' => false])
                @endforeach
                @include('billing::reports.budget-row', ['line' => $data['budget']['expense_total'], 'total' => true])
                @include('billing::reports.budget-row', ['line' => $data['budget']['result'], 'total' => true])
            </tbody>
        </table>
        <div class="muted">{{ __('Presupuesto :year, versión :version. Acumulado de enero a este mes; lo real, por caja, como Ingresos y egresos.', ['year' => $data['budget']['year'], 'version' => $data['budget']['version']]) }}</div>
    @endif

    @if (! empty($data['funds']))
        <h2>{{ __('Fondos') }}</h2>
        <table class="lines budget">
            <thead><tr><th>{{ __('Fondo') }}</th><th class="money">{{ __('Saldo inicial') }}</th><th class="money">{{ __('Entró') }}</th><th class="money">{{ __('Se gastó') }}</th><th class="money">{{ __('Apartado') }}</th><th class="money">{{ __('Saldo final') }}</th></tr></thead>
            <tbody>
                @foreach ($data['funds']['lines'] as $line)
                    <tr><td>{{ $line['name'] }}@if ($line['target'] !== null) <span class="muted">({{ __('meta :amount', ['amount' => $money($line['target'])]) }})</span>@endif</td><td class="money">{{ $money($line['opening']) }}</td><td class="money">{{ $money($line['income']) }}</td><td class="money">{{ $money($line['expenses']) }}</td><td class="money">{{ $money($line['transfers']) }}</td><td class="money">{{ $money($line['closing']) }}</td></tr>
                @endforeach
                <tr class="total"><td colspan="5">{{ __('En fondos') }}</td><td class="money">{{ $money($data['funds']['total']) }}</td></tr>
                <tr class="total"><td colspan="5">{{ __('Saldo libre (saldo final − fondos)') }}</td><td class="money">{{ $money($data['funds']['free']) }}</td></tr>
            </tbody>
        </table>
    @endif

    @if (! empty($data['treasuries']))
        <h2>{{ __('Por caja') }}</h2>
        <table class="lines budget">
            <thead><tr><th>{{ __('Caja') }}</th><th class="money">{{ __('Saldo inicial') }}</th><th class="money">{{ __('Entró') }}</th><th class="money">{{ __('Salió') }}</th><th class="money">{{ __('Traspasos') }}</th><th class="money">{{ __('Saldo final') }}</th></tr></thead>
            <tbody>
                @foreach ($data['treasuries']['lines'] as $line)
                    <tr><td>{{ $line['name'] }}</td><td class="money">{{ $money($line['opening']) }}</td><td class="money">{{ $money($line['in']) }}</td><td class="money">{{ $money($line['out']) }}</td><td class="money">{{ $money($line['transfers_in'] - $line['transfers_out']) }}</td><td class="money">{{ $money($line['closing']) }}</td></tr>
                @endforeach
                <tr class="total"><td>{{ __('Total en cajas') }}</td><td class="money">{{ $money($data['treasuries']['total']['opening']) }}</td><td class="money">{{ $money($data['treasuries']['total']['in']) }}</td><td class="money">{{ $money($data['treasuries']['total']['out']) }}</td><td class="money">{{ $money(0) }}</td><td class="money">{{ $money($data['treasuries']['total']['closing']) }}</td></tr>
            </tbody>
        </table>
        @if ($data['treasuries']['difference'] !== 0)
            <div class="muted">{{ __('Lo que hay en las cajas difiere del saldo final en :amount: son las garantías en custodia y lo que haya quedado distinto entre el saldo inicial de las cajas y el de la rendición.', ['amount' => $money($data['treasuries']['difference'])]) }}</div>
        @endif
    @endif

    @if ($data['custody'] !== [])
        <h2>{{ __('En custodia') }}</h2>
        <table class="lines">
            <tbody>
                @foreach ($data['custody'] as $line)
                    <tr><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['amount']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="muted">{{ __('Garantías cobradas en el mes: no son ingreso del condominio y no suman al saldo.') }}</div>
    @endif

    <h2>{{ __('Cobranza y deuda') }}</h2>
    <table class="lines">
        <tbody>
            <tr><td>{{ __('Cargos del mes: emitido') }}</td><td class="money">{{ $money($data['collection']['issued']) }}</td></tr>
            <tr><td>{{ __('Cargos del mes: cobrado') }}</td><td class="money">{{ $money($data['collection']['collected']) }}</td></tr>
            <tr><td>{{ __('Cobranza del mes') }}</td><td class="money">{{ $data['collection']['rate'] === null ? '—' : $data['collection']['rate'].' %' }}</td></tr>
            <tr><td>{{ __('Deuda vencida al :date', ['date' => $date($data['debt']['as_of'])]) }}</td><td class="money">{{ $money($data['debt']['overdue']) }}</td></tr>
            @unless ($residents)
                <tr><td>{{ __('Viviendas en mora') }}</td><td class="money">{{ $data['debt']['in_arrears'] }} {{ __('de') }} {{ $data['debt']['units'] }}</td></tr>
            @endunless
        </tbody>
    </table>

    @if ($data['notes'])
        <h2>{{ __('Notas de la administración') }}</h2>
        <div class="notes">{{ $data['notes'] }}</div>
    @endif

    <div class="notice">
        {{ __('Por caja: cuenta lo que entró y salió en el mes. Un cobro de este mes puede pagar un cargo de otro mes.') }}
        @if ($residents)
            {{ __('Versión para residentes: solo totales, sin viviendas ni nombres.') }}
        @endif
    </div>
</body>
</html>
