{{--
    Comprobante contable de nómina ($comprobante = ComprobantesNominaService::generar()). Las cifras se
    pueden modificar para cuadrarlas con lo liquidado por el operador (PILA); la línea del banco cuadra
    el comprobante sola. $editable = false lo muestra solo para consulta.
--}}
@php
    $editable ??= true;
    $formulario = 'comprobante-'.$comprobante['tipo'].'-'.$comprobante['origen'];
    $cifra = fn (float $valor): string => round($valor, 2) == 0.0 ? '' : number_format($valor, 0, ',', '.');
    $cuadrado = round($comprobante['debito'] - $comprobante['credito'], 2) == 0.0;
@endphp

<div class="card mb-3 nm-comprobante" id="{{ $formulario }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <strong>{{ $comprobante['titulo'] }}</strong>
        <span class="d-flex flex-wrap align-items-center gap-2">
            @if ($comprobante['ajustado'])
                <span class="badge text-bg-warning">Cifras ajustadas</span>
            @endif
            <span class="badge {{ $cuadrado ? 'text-bg-success' : 'text-bg-danger' }}">{{ $cuadrado ? 'Sumas iguales' : 'Descuadre' }}</span>
        </span>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('nomina.comprobantes.guardar', [$comprobante['tipo'], $comprobante['origen']]) }}" id="form-{{ $formulario }}">
            @csrf
            @if (collect($comprobante['lineas'])->contains('banco', true) && $editable)
                <div class="row g-2 align-items-end mb-2 d-print-none">
                    <div class="col-sm-6 col-lg-4">
                        <label for="banco-{{ $formulario }}" class="form-label small mb-1">Banco con que se paga (cuenta del neto pagado)</label>
                        <select name="banco_id" id="banco-{{ $formulario }}" class="form-select form-select-sm">
                            <option value="">— Elegir banco —</option>
                            @foreach ($comprobante['bancos'] as $banco)
                                <option value="{{ $banco->id }}" @selected($comprobante['banco_id'] === $banco->id)>{{ $banco->name }}{{ $banco->cuenta_contable ? ' · '.$banco->cuenta_contable : ' · sin cuenta' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif
            <div class="table-responsive">
                <table class="table table-bordered table-sm nm-tabla mb-2">
                    <thead class="table-primary">
                        <tr><th>CUENTA</th><th>CONCEPTO</th><th>TERCERO</th><th>IDENTIFICACIÓN</th><th class="num" style="width:9rem;">DÉBITO</th><th class="num" style="width:9rem;">CRÉDITO</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($comprobante['lineas'] as $linea)
                            @php($nombre = 'lineas['.$loop->index.']')
                            <tr @class(['table-warning' => $linea['ajustado']])>
                                <td>{!! $linea['cuenta'] ? e($linea['cuenta']) : '<span class="text-danger small">Sin cuenta</span>' !!}</td>
                                <td>{{ $linea['concepto'] }}
                                    @if ($linea['ajustado'])
                                        <div class="small text-muted">Calculado: {{ $cifra($linea['calculado']['debito'] ?: $linea['calculado']['credito']) ?: '0' }}</div>
                                    @endif
                                </td>
                                <td>{{ $linea['tercero'] }}</td>
                                <td>{{ $linea['identificacion'] }}</td>
                                @if ($linea['banco'] || ! $editable)
                                    <td class="num">{{ $cifra($linea['debito']) }}</td>
                                    <td class="num">{{ $cifra($linea['credito']) }}</td>
                                @else
                                    <input type="hidden" name="{{ $nombre }}[clave]" value="{{ $linea['clave'] }}">
                                    @foreach (['debito', 'credito'] as $lado)
                                        <td>
                                            @if ($linea['calculado'][$lado] != 0 || $linea[$lado] != 0)
                                                <input type="number" name="{{ $nombre }}[{{ $lado }}]" value="{{ round($linea[$lado]) }}" min="0" step="1"
                                                    class="form-control form-control-sm text-end" aria-label="{{ $lado === 'debito' ? 'Débito' : 'Crédito' }} de {{ $linea['concepto'] }}">
                                            @else
                                                <input type="hidden" name="{{ $nombre }}[{{ $lado }}]" value="0">
                                            @endif
                                        </td>
                                    @endforeach
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted">Sin movimientos.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="fila-total"><td colspan="4">SUMAS IGUALES</td><td class="num">{{ number_format($comprobante['debito'], 0, ',', '.') }}</td><td class="num">{{ number_format($comprobante['credito'], 0, ',', '.') }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </form>
        @if ($editable)
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 d-print-none">
                <span class="small text-muted">Modifique las cifras para cuadrarlas con la liquidación del operador (PILA) y guarde. La línea del banco cuadra el comprobante.
                    Las cuentas y los conceptos se cambian en <a href="{{ route('informes.cuentas-contables.index', ['pestana' => 'nomina']) }}">Cuentas de los comprobantes</a>.</span>
                <span class="d-flex gap-2">
                    @if ($comprobante['ajustado'])
                        <form method="POST" action="{{ route('nomina.comprobantes.restablecer', [$comprobante['tipo'], $comprobante['origen']]) }}" data-sin-aviso
                            onsubmit="return confirm('¿Volver a las cifras calculadas?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-secondary">Volver a lo calculado</button>
                        </form>
                    @endif
                    <button type="submit" form="form-{{ $formulario }}" class="btn btn-sm btn-primary"><i class="bi bi-save" aria-hidden="true"></i> Guardar comprobante</button>
                </span>
            </div>
        @endif
    </div>
</div>
