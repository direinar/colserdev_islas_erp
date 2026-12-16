@extends('layouts.app')

@section('title', 'Nómina acumulada '.$liquidaciones->first()->nombreDelMes())

@php
    $dinero = fn (float $valor): string => '$ '.number_format($valor, 0, ',', '.');
    $cifra = fn (float $valor): string => round($valor, 2) == 0.0 ? '' : number_format($valor, 0, ',', '.');
@endphp

@section('content')
    @include('nomina.partials.estilos')

    <x-page-header :title="'Nómina acumulada · '.$liquidaciones->first()->nombreDelMes()" icon="collection"
        :subtitle="$liquidaciones->map(fn ($liquidacion) => $liquidacion->titulo().' (No. '.$liquidacion->id.')')->implode(' + ')">
        <button type="button" class="btn btn-outline-light btn-sm" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Imprimir</button>
        <a href="{{ route('nomina.nominas.index') }}" class="btn btn-outline-light btn-sm">Volver</a>
    </x-page-header>

    @if ($liquidaciones->contains(fn ($liquidacion) => ! $liquidacion->estaAprobada()))
        <div class="alert alert-warning small">Hay nóminas abiertas: las cifras pueden cambiar hasta que se cierren.</div>
    @endif

    <div class="table-responsive">
        <table class="table table-bordered table-sm nm-tabla" id="empleados-acumulados">
            <thead class="table-primary">
                <tr>
                    <th>EMPLEADO</th>
                    @foreach ($liquidaciones as $liquidacion)
                        <th class="num">NETO {{ mb_strtoupper($liquidacion->titulo()) }}</th>
                    @endforeach
                    <th class="num">TOTAL DEVENGADO</th>
                    <th class="num">TOTAL DEDUCCIONES</th>
                    <th class="num">NETO A PAGAR</th>
                    <th>MEDIO</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($empleados as $fila)
                    <tr>
                        <td>{{ $fila['empleado']->nombre_completo }}</td>
                        @foreach ($liquidaciones as $liquidacion)
                            <td class="num">{{ isset($fila['netos'][$liquidacion->id]) ? $dinero($fila['netos'][$liquidacion->id]) : '' }}</td>
                        @endforeach
                        <td class="num">{{ $dinero($fila['devengado']) }}</td>
                        <td class="num">{{ $dinero($fila['deducciones']) }}</td>
                        <td class="num fw-bold">{{ $dinero($fila['neto']) }}</td>
                        <td class="small">{{ $fila['medio_pago'] }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="fila-total">
                    <td>TOTALES</td>
                    @foreach ($liquidaciones as $liquidacion)
                        <td class="num">{{ $dinero($empleados->sum(fn ($fila) => $fila['netos'][$liquidacion->id] ?? 0)) }}</td>
                    @endforeach
                    <td class="num">{{ $dinero($empleados->sum('devengado')) }}</td>
                    <td class="num">{{ $dinero($empleados->sum('deducciones')) }}</td>
                    <td class="num">{{ $dinero($empleados->sum('neto')) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <table class="table table-bordered table-sm nm-tabla" style="max-width: 36rem;" id="forma-pago-acumulada">
        <thead class="table-primary"><tr><th colspan="2">FORMA DE PAGO ACUMULADA</th></tr><tr><th>BANCO / EFECTIVO</th><th class="num">VALOR</th></tr></thead>
        <tbody>
            @foreach ($formaPago['detalle'] as $pago)
                <tr><td>{{ $pago['medio'] }}</td><td class="num">{{ $dinero($pago['valor']) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="fila-total"><td>TOTAL PAGOS</td><td class="num">{{ $dinero($formaPago['total']) }}</td></tr>
            <tr class="fila-subtotal"><td>NETO A PAGAR</td><td class="num">{{ $dinero($formaPago['neto']) }}</td></tr>
            <tr><td class="fw-bold">DIFERENCIA</td><td class="num fw-bold {{ round($formaPago['diferencia'], 2) == 0.0 ? 'text-success' : 'text-danger' }}">{{ $dinero($formaPago['diferencia']) }}</td></tr>
        </tfoot>
    </table>
    <p class="small text-muted d-print-none">La forma de pago de cada nómina se cambia en su pestaña Forma de pago; aquí se suman.</p>

    @foreach ($comprobantes as $comprobante)
        <div class="card mb-3 nm-comprobante">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>{{ $comprobante['titulo'] }}</strong>
                <span class="badge {{ round($comprobante['debito'] - $comprobante['credito'], 2) == 0.0 ? 'text-bg-success' : 'text-bg-danger' }}">{{ round($comprobante['debito'] - $comprobante['credito'], 2) == 0.0 ? 'Sumas iguales' : 'Descuadre' }}</span>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-bordered table-sm nm-tabla mb-0">
                    <thead class="table-primary"><tr><th>CUENTA</th><th>CONCEPTO</th><th>TERCERO</th><th>IDENTIFICACIÓN</th><th class="num">DÉBITO</th><th class="num">CRÉDITO</th></tr></thead>
                    <tbody>
                        @foreach ($comprobante['lineas'] as $linea)
                            <tr>
                                <td>{!! $linea['cuenta'] ? e($linea['cuenta']) : '<span class="text-danger small">Sin cuenta</span>' !!}</td>
                                <td>{{ $linea['concepto'] }}</td>
                                <td>{{ $linea['tercero'] }}</td>
                                <td>{{ $linea['identificacion'] }}</td>
                                <td class="num">{{ $cifra($linea['debito']) }}</td>
                                <td class="num">{{ $cifra($linea['credito']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fila-total"><td colspan="4">SUMAS IGUALES</td><td class="num">{{ number_format($comprobante['debito'], 0, ',', '.') }}</td><td class="num">{{ number_format($comprobante['credito'], 0, ',', '.') }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    @endforeach
    <p class="small text-muted d-print-none">Las cifras de cada comprobante (con sus ajustes a la PILA) se modifican en cada nómina; aquí se suman por cuenta, tercero y concepto.</p>
@endsection
