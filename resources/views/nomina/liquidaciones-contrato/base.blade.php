{{--
    Cifras que componen el salario base de liquidación ($detalleBase = PrestacionesSocialesService::detalleBaseLiquidacion()):
    cada nómina cerrada de los últimos 12 meses, su ingreso salarial llevado a 30 días y el promedio.
    $manual (opcional): valor digitado que reemplaza el promedio.
--}}
@php
    $manual ??= null;
    $pesos = fn (float $valor): string => '$ '.number_format($valor, 0, ',', '.');
@endphp
<details class="mb-3 d-print-none" id="detalle-base-liquidacion" @if ($abierto ?? false) open @endif>
    <summary class="fw-semibold">Cifras de la base de liquidación ({{ $detalleBase['sin_historial'] ? 'sin nóminas cerradas' : count($detalleBase['filas']).' nómina(s)' }} · promedio {{ $pesos($detalleBase['promedio']) }})</summary>
    @if ($detalleBase['sin_historial'])
        <p class="small text-muted mt-2 mb-0">No hay nóminas cerradas en los últimos 12 meses: la base es el sueldo básico más el auxilio de transporte vigente.</p>
    @else
        <div class="table-responsive mt-2">
            <table class="table table-bordered table-sm nm-tabla mb-1" style="max-width: 60rem;">
                <thead class="table-light">
                    <tr><th>NÓMINA</th><th class="num">DÍAS</th><th class="num">BÁSICO</th><th class="num">RECARGOS Y H. EXTRA</th><th class="num">AUXILIO</th><th class="num">INGRESO</th><th class="num">LLEVADO A 30 DÍAS</th></tr>
                </thead>
                <tbody>
                    @foreach ($detalleBase['filas'] as $fila)
                        <tr>
                            <td><a href="{{ route('nomina.nominas.show', $fila['nomina_id']) }}">{{ $fila['nomina'] }}</a></td>
                            <td class="num">{{ $fila['dias'] }}</td>
                            <td class="num">{{ $pesos($fila['basico']) }}</td>
                            <td class="num">{{ $pesos($fila['recargos']) }}</td>
                            <td class="num">{{ $pesos($fila['auxilio']) }}</td>
                            <td class="num">{{ $pesos($fila['ingreso']) }}</td>
                            <td class="num">{{ $pesos($fila['a_30_dias']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fila-total"><td colspan="6">PROMEDIO (SALARIO BASE DE LIQUIDACIÓN)</td><td class="num">{{ $pesos($detalleBase['promedio']) }}</td></tr>
                </tfoot>
            </table>
        </div>
        <p class="small text-muted mb-0">Ingreso salarial = básico + recargos y horas extra + auxilio de transporte. Un mes con pocos días (ingreso o retiro) se lleva a 30 días para no bajar el promedio.</p>
    @endif
    @if ($manual !== null)
        <p class="small text-warning-emphasis mb-0">En esta liquidación la base se digitó a mano: {{ $pesos($manual) }}.</p>
    @endif
</details>
