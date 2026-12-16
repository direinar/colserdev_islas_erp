@extends('layouts.app')

@section('title', 'Planilla de turnos '.$planilla->nombreDelMes())

@section('content')
    @include('nomina.planillas-turnos.estilos')

    <div class="container-fluid">

        <x-page-header :title="'Planilla de turnos · '.$planilla->nombreDelMes()" icon="calendar-week"
            subtitle="Horarios de trabajo del mes, sin liquidación de recargos.">
            <button type="button" class="btn btn-light" onclick="window.print()">Imprimir</button>
            @if ($planilla->estaCerrada())
                <form method="POST" action="{{ route('nomina.planillas-turnos.reabrir', $planilla) }}" class="d-inline"
                    onsubmit="return confirm('¿Reabrir la planilla cerrada para modificar los turnos?');">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-light">Reabrir para modificar</button>
                </form>
            @else
                <a href="{{ route('nomina.planillas-turnos.edit', $planilla) }}" class="btn btn-light">Programar</a>
            @endif
            <a href="{{ route('nomina.planillas-turnos.liquidacion', $planilla) }}" class="btn btn-light">Recargos</a>
            <a href="{{ route('nomina.planillas-turnos.index') }}" class="btn btn-light">Volver</a>
        </x-page-header>

        @if (session('error'))
            <div class="alert alert-danger d-print-none">{{ session('error') }}</div>
        @endif

        <div class="card mb-3 d-print-none" id="compartir-planilla">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <span class="fw-semibold"><i class="bi bi-share" aria-hidden="true"></i> Compartir con los empleados</span>
                <input type="text" class="form-control form-control-sm" style="max-width: 32rem;" value="{{ $enlaceCompartido }}" readonly aria-label="Enlace de la planilla para los empleados" id="enlace-compartido">
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="navigator.clipboard.writeText(document.getElementById('enlace-compartido').value).then(() => { this.textContent = 'Copiado'; })">Copiar enlace</button>
                <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode('Planilla de turnos '.$planilla->nombreDelMes().': '.$enlaceCompartido) }}"><i class="bi bi-whatsapp" aria-hidden="true"></i> WhatsApp</a>
                <span class="small text-muted">Solo consulta, sin iniciar sesión; el enlace vence en {{ \App\Http\Controllers\Nomina\PlanillaTurnoController::DIAS_ENLACE_COMPARTIDO }} días y siempre muestra la programación vigente.</span>
            </div>
        </div>

        @include('nomina.planillas-turnos.semanas')

        @if ($planilla->observaciones)
            <p><strong>Observaciones:</strong> {{ $planilla->observaciones }}</p>
        @endif

    </div>
@endsection
