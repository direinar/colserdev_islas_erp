@extends('layouts.app')

@section('title', 'Conteo - Comprobante contable')

@section('content')
    @include('conteos.partials.encabezado')

    @php
        $pesos = fn ($valor): string => round((float) $valor, 2) == 0.0 ? '' : number_format((float) $valor, 0, ',', '.');
        $cuadrado = round($comprobante['debito'] - $comprobante['credito'], 2) == 0.0;
        $rangoConteo = ['desde' => $conteo->fecha->toDateString(), 'hasta' => $conteo->fecha->toDateString()];
    @endphp

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <strong>COMPROBANTE CONTABLE DE CONTEO No. {{ $conteo->numero }}</strong>
            <span class="d-flex flex-wrap gap-2">
                <a href="{{ route('informes.comprobante-conteo.index', $rangoConteo) }}" class="btn btn-sm btn-outline-secondary" target="_blank">
                    <i class="bi bi-printer" aria-hidden="true"></i> Imprimir
                </a>
                <a href="{{ route('informes.comprobante-conteo.exportar', $rangoConteo) }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> Excel
                </a>
            </span>
        </div>
        <div class="card-body">
            @if ($comprobante['lineas'] === [])
                <div class="text-center text-muted py-4">
                    Este conteo no tiene destinos de los fondos.
                    <a href="{{ route('conteos.seccion', [$conteo, 'gastos']) }}#aplicaciones">Regístrelos en «Cuadre del conteo» → Destino de los fondos del conteo</a>.
                </div>
            @else
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <span class="badge {{ $cuadrado ? 'text-bg-success' : 'text-bg-danger' }}">{{ $cuadrado ? 'Sumas iguales' : 'Descuadre' }}</span>
                    @if ($comprobante['sin_cuenta'] > 0)
                        <span class="badge text-bg-warning" id="lineas-sin-cuenta">
                            {{ $comprobante['sin_cuenta'] }} línea(s) sin destino de los fondos: elíjalo en el Cuadre del conteo
                        </span>
                    @endif
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0 conteo-tabla" id="tabla-comprobante">
                        <thead>
                            <tr>
                                <th>CUENTA</th>
                                <th>CONCEPTO</th>
                                <th>TERCERO</th>
                                <th>NIT</th>
                                <th>DÉBITO</th>
                                <th>CRÉDITO</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($comprobante['lineas'] as $linea)
                                <tr @class(['table-warning' => $linea['sin_cuenta']])>
                                    <td>{!! $linea['sin_cuenta'] ? '<span class="text-danger small">SIN DESTINO</span>' : e($linea['cuenta']) !!}</td>
                                    <td>{{ $linea['concepto'] }}</td>
                                    <td>{{ $linea['tercero'] }}</td>
                                    <td>{{ $linea['nit'] }}</td>
                                    <td class="text-end">{{ $pesos($linea['debito']) }}</td>
                                    <td class="text-end">{{ $pesos($linea['credito']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="total">
                                <td colspan="4" class="text-end">SUMAS IGUALES</td>
                                <td class="text-end">{{ number_format($comprobante['debito'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($comprobante['credito'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="small text-muted mt-2 mb-0">
                    Cada débito es una fila del Destino de los fondos del conteo (cuenta, tercero y NIT de la tabla) y su concepto
                    termina en «CON CONTEO No. {{ $conteo->numero }}». El crédito a caja es por el total consignado. Todos los
                    comprobantes, por rango de fechas, están en Informes → Contables → Comprobante contable de conteo.
                </p>
            @endif
        </div>
    </div>
@endsection
