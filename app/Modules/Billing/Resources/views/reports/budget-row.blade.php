{{-- PR2: una fila de la comparación con el presupuesto en la rendición. --}}
<tr @class(['total' => $total])><td>{{ $line['account'] }}</td><td class="money">{{ $money($line['month_budget']) }}</td><td class="money">{{ $money($line['month_actual']) }}</td><td class="money">{{ $money($line['ytd_budget']) }}</td><td class="money">{{ $money($line['ytd_actual']) }}</td></tr>
