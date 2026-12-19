{{-- H4 (BIL-14): estado de cuenta de una vivienda, en PDF (dompdf: tablas y CSS simple, sin flex). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Estado de cuenta') }} {{ $unit['code'] }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        .title { font-size: 15px; font-weight: bold; }
        .box { border: 1px solid #d1d5db; border-radius: 4px; padding: 10px 12px; margin-top: 16px; }
        table { width: 100%; border-collapse: collapse; }
        .facts td { padding: 3px 0; }
        .facts td.label { color: #6b7280; width: 30%; }
        .totals td { padding: 3px 8px 3px 0; width: 25%; }
        .totals .value { font-size: 12px; font-weight: bold; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #d1d5db; padding: 5px 4px; }
        .lines th.right { text-align: right; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 5px 4px; vertical-align: top; }
        .lines td.date { white-space: nowrap; width: 62px; }
        .lines td.money { text-align: right; white-space: nowrap; width: 84px; }
        .lines .opening td, .lines tfoot td { font-weight: bold; background: #f9fafb; }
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
                <div class="title">{{ __('Estado de cuenta') }}</div>
                <div class="muted">{{ __('Del :from al :to', ['from' => $from, 'to' => $to]) }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="facts">
            <tr>
                <td class="label">{{ __('Unidad') }}</td>
                <td>{{ $unit['code'] }} · {{ $unit['type_label'] }}</td>
            </tr>
            <tr>
                <td class="label">{{ __('Responsable de pago') }}</td>
                <td>{{ $unit['contact'] ?? '—' }}</td>
            </tr>
        </table>
    </div>

    <div class="box">
        <table class="totals">
            <tr>
                <td><div class="muted">{{ __('Saldo inicial') }}</div><div class="value">{{ $opening }}</div></td>
                <td><div class="muted">{{ __('Cargos') }}</div><div class="value">{{ $debits }}</div></td>
                <td><div class="muted">{{ __('Abonos') }}</div><div class="value">{{ $credits }}</div></td>
                <td><div class="muted">{{ __('Saldo final') }}</div><div class="value">{{ $closing }}</div></td>
            </tr>
        </table>
    </div>

    <div class="box">
        <table class="lines">
            <thead>
                <tr>
                    <th>{{ __('Fecha') }}</th>
                    <th>{{ __('Movimiento') }}</th>
                    <th class="right">{{ __('Cargo') }}</th>
                    <th class="right">{{ __('Abono') }}</th>
                    <th class="right">{{ __('Saldo') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr class="opening">
                    <td class="date">{{ $from }}</td>
                    <td colspan="3">{{ __('Saldo inicial') }}</td>
                    <td class="money">{{ $opening }}</td>
                </tr>
                @forelse ($movements as $movement)
                    <tr>
                        <td class="date">{{ $movement['date'] }}</td>
                        <td>{{ $movement['description'] }}</td>
                        <td class="money">{{ $movement['debit'] }}</td>
                        <td class="money">{{ $movement['credit'] }}</td>
                        <td class="money">{{ $movement['balance'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="muted">{{ __('Sin movimientos en el período.') }}</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td class="date">{{ $to }}</td>
                    <td>{{ __('Saldo final') }}</td>
                    <td class="money">{{ $debits }}</td>
                    <td class="money">{{ $credits }}</td>
                    <td class="money">{{ $closing }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <p class="notice">
        {{ __('Saldo positivo: lo que la unidad debe; negativo: saldo a favor.') }}
        @if ($closingInFavor) {{ __('Al cierre, la unidad tiene saldo a favor.') }} @endif
        @if ($after !== null) {{ __('Después del :to hay movimientos por :amount (cargos de períodos que todavía no empezaron); con ellos, el saldo es :ledger.', ['to' => $to, 'amount' => $after, 'ledger' => $ledger]) }} @endif
        {{ __('Emitido el :date. Documento interno del condominio: no es una factura ni tiene valor fiscal.', ['date' => $issuedAt]) }}
    </p>
</body>
</html>
