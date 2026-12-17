{{-- G2 (BIL-09): recibo interno de un abono, en PDF (dompdf: tablas y CSS simple, sin flex). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ __('Recibo') }} {{ $number }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 16px; margin: 0; }
        .muted { color: #6b7280; }
        .right { text-align: right; }
        .header td { vertical-align: top; }
        .number { font-size: 18px; font-weight: bold; }
        .box { border: 1px solid #d1d5db; border-radius: 4px; padding: 10px 12px; margin-top: 16px; }
        .facts td { padding: 3px 0; }
        .facts td.label { color: #6b7280; width: 32%; }
        .amount { font-size: 15px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        .lines th { text-align: left; font-weight: bold; border-bottom: 1px solid #d1d5db; padding: 6px 4px; }
        .lines th.right { text-align: right; }
        .lines td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; }
        .lines tfoot td { border-bottom: none; font-weight: bold; }
        .notice { margin-top: 24px; font-size: 9px; color: #6b7280; }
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
                <div class="muted">{{ __('Recibo de pago') }}</div>
                <div class="number">{{ __('N.º') }} {{ $number }}</div>
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="facts">
            <tr>
                <td class="label">{{ __('Recibimos de') }}</td>
                <td>{{ $payer ?? __('Unidad :code', ['code' => $unit]) }}</td>
            </tr>
            <tr>
                <td class="label">{{ __('Unidad') }}</td>
                <td>{{ $unit }}@if ($unitType) · {{ $unitType }}@endif</td>
            </tr>
            <tr>
                <td class="label">{{ __('La suma de') }}</td>
                <td class="amount">{{ $amount }}</td>
            </tr>
            <tr>
                <td class="label">{{ __('Fecha de pago') }}</td>
                <td>{{ $paidOn }}</td>
            </tr>
            <tr>
                <td class="label">{{ __('Forma de pago') }}</td>
                <td>{{ $method }}@if ($reference) · {{ __('Ref.') }} {{ $reference }}@endif</td>
            </tr>
        </table>
    </div>

    <div class="box">
        <table class="lines">
            <thead>
                <tr>
                    <th>{{ __('Concepto') }}</th>
                    <th>{{ __('Período') }}</th>
                    <th class="right">{{ __('Importe') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($lines as $line)
                    <tr>
                        <td>{{ $line['account'] }} · {{ $line['concept'] }}</td>
                        <td>{{ $line['period'] }}</td>
                        <td class="right">{{ $line['amount'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="muted">{{ $refunds === [] ? __('No cubrió cargos: todo quedó a favor de la unidad.') : __('No cubrió cargos.') }}</td>
                    </tr>
                @endforelse
                @foreach ($refunds as $refund)
                    <tr>
                        <td>{{ __('Reintegro') }} · {{ $refund['reason'] }}</td>
                        <td>{{ $refund['date'] }}</td>
                        <td class="right">{{ $refund['amount'] }}</td>
                    </tr>
                @endforeach
                @if ($credit !== null)
                    <tr>
                        <td colspan="2">{{ __('Saldo a favor') }}</td>
                        <td class="right">{{ $credit }}</td>
                    </tr>
                @endif
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2">{{ __('Total') }}</td>
                    <td class="right">{{ $amount }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <p class="notice">
        {{ __('Recibo interno del condominio: no es una factura ni tiene valor fiscal.') }}
        {{ __('Registrado el :date', ['date' => $recordedAt]) }}@if ($recordedBy) {{ __('por :name', ['name' => $recordedBy]) }}@endif.
    </p>
</body>
</html>
