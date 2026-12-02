@extends('layouts.app')

@section('title', 'Comprobante contable de conteo')

@php
    use Illuminate\Support\Carbon;

    $pesos = fn ($valor): string => round((float) $valor, 2) == 0.0 ? '' : number_format((float) $valor, 0, ',', '.');
    $cuadrado = round($periodo['debito'] - $periodo['credito'], 2) == 0.0;
@endphp

@section('content')
    @include('informes.partials.impresion')

    <style>
        .cc-tabla th { background: #eeece1; text-align: center; }
        .cc-tabla td.num { text-align: right; white-space: nowrap; }
        .cc-tabla td.cc-fecha { white-space: nowrap; }
        .cc-tabla tr.cc-inicio-conteo td { border-top: 2px solid #8c8c8c; }
        .cc-tabla tr.cc-total td { background: #fff2cc; font-weight: 800; }
        .cc-tabla tr.cc-sin-cuenta td { background: #fff3cd; }
    </style>

    <x-page-header title="Comprobante contable de conteo" icon="journal-text"
        :subtitle="'DESDE '.Carbon::parse($desde)->format('d/m/Y').' HASTA '.Carbon::parse($hasta)->format('d/m/Y').'. Un comprobante por conteo: débitos por el destino de los fondos y crédito a caja por el total consignado.'">
        @include('informes.partials.filtro-rango', ['ruta' => 'informes.comprobante-conteo.index', 'rutaExportar' => 'informes.comprobante-conteo.exportar'])
    </x-page-header>

    <div class="d-flex flex-wrap gap-2 mb-2 d-print-none">
        <span class="badge {{ $cuadrado ? 'text-bg-success' : 'text-bg-danger' }}">{{ $cuadrado ? 'Sumas iguales' : 'Descuadre' }}</span>
        <span class="badge text-bg-light border">{{ count($periodo['comprobantes']) }} conteo(s)</span>
        @if ($periodo['sin_cuenta'] > 0)
            <span class="badge text-bg-warning">{{ $periodo['sin_cuenta'] }} línea(s) sin destino de los fondos: elíjalo en el Cuadre del conteo</span>
        @endif
        <a href="{{ route('informes.cuentas-contables.index', ['pestana' => 'conteo']) }}" class="small ms-auto">Destinos de los fondos del conteo</a>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-sm cc-tabla" id="comprobante-conteo">
            <thead>
                <tr>
                    <th>FECHA</th>
                    <th>CUENTA</th>
                    <th>CONCEPTO</th>
                    <th>TERCERO</th>
                    <th>NIT</th>
                    <th>DÉBITO</th>
                    <th>CRÉDITO</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($periodo['comprobantes'] as $comprobante)
                    {{-- La fecha del conteo lleva a su destino de los fondos. --}}
                    @php($enlaceConteo = route('conteos.seccion', [$comprobante['conteo'], 'gastos']).'#aplicaciones')
                    @foreach ($comprobante['lineas'] as $linea)
                        <tr @class(['cc-sin-cuenta' => $linea['sin_cuenta'], 'cc-inicio-conteo' => $loop->first && ! $loop->parent->first])>
                            <td class="cc-fecha"><a href="{{ $enlaceConteo }}" title="Conteo No. {{ $comprobante['conteo']->numero }}: ver destino de los fondos">{{ $comprobante['conteo']->fecha->format('d/m/Y') }}</a></td>
                            <td>{!! $linea['sin_cuenta'] ? '<span class="text-danger small">SIN DESTINO</span>' : e($linea['cuenta']) !!}</td>
                            <td>{{ $linea['concepto'] }}</td>
                            <td>{{ $linea['tercero'] }}</td>
                            <td>{{ $linea['nit'] }}</td>
                            <td class="num">{{ $pesos($linea['debito']) }}</td>
                            <td class="num">{{ $pesos($linea['credito']) }}</td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">No hay conteos con consignaciones en el periodo.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="cc-total">
                    <td colspan="5" class="text-end">SUMAS IGUALES</td>
                    <td class="num">{{ number_format($periodo['debito'], 0, ',', '.') }}</td>
                    <td class="num">{{ number_format($periodo['credito'], 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endsection
