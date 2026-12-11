{{--
    Bloque "Llevar a nómina" de prima e intereses: los lleva a la nómina de liquidación de prestaciones
    sociales del mes (adicional a la nómina del mes). Usa la que esté abierta o crea una nueva.
    Parámetros: $concepto ('prima' | 'intereses_cesantias'), $valores (empleado_id => valor), $destino (anio, mes), $texto.
--}}
@php
    $mesDestino = mb_strtoupper(\Carbon\Carbon::create($destino['anio'], $destino['mes'], 1)->locale('es')->monthName).' '.$destino['anio'];
@endphp
<form method="POST" action="{{ route('nomina.prestaciones.aplicar') }}" class="card border-primary mt-3 d-print-none" data-sin-aviso
    onsubmit="return confirm('¿Llevar los valores calculados a la nómina de liquidación de prestaciones sociales de {{ $mesDestino }}? Reemplaza lo que tenga digitado en ese concepto.');">
    @csrf
    <input type="hidden" name="concepto" value="{{ $concepto }}">
    <input type="hidden" name="anio" value="{{ $destino['anio'] }}">
    <input type="hidden" name="mes" value="{{ $destino['mes'] }}">
    @foreach ($valores as $empleadoId => $valor)
        <input type="hidden" name="valores[{{ $empleadoId }}]" value="{{ $valor }}">
    @endforeach
    <div class="card-body d-flex flex-wrap gap-3 align-items-center">
        <div>
            <div class="fw-semibold">{{ $texto }} NÓMINA DE LIQUIDACIÓN DE PRESTACIONES SOCIALES MES DE {{ $mesDestino }}</div>
            <div class="small text-muted">Es una nómina adicional a la del mes, con su propio comprobante. Si no existe una abierta, se crea.</div>
        </div>
        <button type="submit" class="btn btn-primary ms-auto" @disabled($valores === [])>
            <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Llevar a nómina
        </button>
    </div>
</form>
