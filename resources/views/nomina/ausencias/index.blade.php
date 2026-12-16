@extends('layouts.app')

@section('title', 'Incapacidades y ausencias '.$anio)

@section('content')
    <x-page-header :title="'Incapacidades, suspensiones y permisos · '.$anio" icon="calendar-x"
        subtitle="Sus días no cuentan como tiempo laborado: se descuentan de los días de la nómina, de la prima del semestre, de la consolidación del año y de la liquidación del contrato.">
        <form method="GET" action="{{ route('nomina.ausencias.index') }}" class="d-flex gap-2 align-items-end">
            <div>
                <label for="filtro-anio" class="form-label">AÑO</label>
                <input id="filtro-anio" type="number" name="anio" value="{{ $anio }}" min="2020" max="2100" class="form-control form-control-sm" style="width:6rem;" onchange="this.form.submit()">
            </div>
            <div>
                <label for="filtro-empleado" class="form-label">EMPLEADO</label>
                <select id="filtro-empleado" name="empleado" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Todos</option>
                    @foreach ($empleados as $empleado)
                        <option value="{{ $empleado->id }}" @selected($empleadoId === $empleado->id)>{{ $empleado->nombre_completo }}</option>
                    @endforeach
                </select>
            </div>
        </form>
        <button type="button" class="btn btn-outline-light btn-sm" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Imprimir</button>
    </x-page-header>

    @if (session('success'))
        <div class="alert alert-success d-print-none">{{ session('success') }}</div>
    @endif
    @include('nomina.partials.errores-formulario')

    <div class="card mb-3 d-print-none">
        <div class="card-header fw-semibold">Registrar novedad</div>
        <div class="card-body">
            <form method="POST" action="{{ route('nomina.ausencias.store') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-3">
                    <label for="campo-empleado" class="form-label">Empleado</label>
                    <select id="campo-empleado" name="empleado_id" class="form-select" required>
                        <option value="">— Elegir —</option>
                        @foreach ($empleados as $empleado)
                            <option value="{{ $empleado->id }}" @selected((int) old('empleado_id', $empleadoId) === $empleado->id)>{{ $empleado->nombre_completo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="campo-tipo" class="form-label">Novedad</label>
                    <select id="campo-tipo" name="tipo" class="form-select" required>
                        @foreach (\App\Models\Nomina\Ausencia::TIPOS as $clave => $nombre)
                            <option value="{{ $clave }}" @selected(old('tipo') === $clave)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="campo-fecha_inicio" class="form-label">Desde</label>
                    <input id="campo-fecha_inicio" type="date" name="fecha_inicio" class="form-control" value="{{ old('fecha_inicio') }}" required>
                </div>
                <div class="col-md-2">
                    <label for="campo-fecha_fin" class="form-label">Hasta</label>
                    <input id="campo-fecha_fin" type="date" name="fecha_fin" class="form-control" value="{{ old('fecha_fin') }}" required>
                </div>
                <div class="col-md-2">
                    <label for="campo-observaciones" class="form-label">Observaciones</label>
                    <input id="campo-observaciones" type="text" name="observaciones" class="form-control" maxlength="500" value="{{ old('observaciones') }}">
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-primary w-100">Registrar</button>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-striped align-middle">
            <thead class="table-primary">
                <tr>
                    <th>Empleado</th>
                    <th>Novedad</th>
                    <th>Desde</th>
                    <th>Hasta</th>
                    <th class="text-end">Días</th>
                    <th>Observaciones</th>
                    <th class="d-print-none"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($ausencias as $ausencia)
                    <tr>
                        <td>{{ $ausencia->empleado->nombre_completo }}</td>
                        <td>{{ \App\Models\Nomina\Ausencia::TIPOS[$ausencia->tipo] ?? $ausencia->tipo }}</td>
                        <td>{{ $ausencia->fecha_inicio->format('d/m/Y') }}</td>
                        <td>{{ $ausencia->fecha_fin->format('d/m/Y') }}</td>
                        <td class="text-end">{{ $ausencia->dias() }}</td>
                        <td>{{ $ausencia->observaciones }}</td>
                        <td class="d-print-none text-end">
                            <form method="POST" action="{{ route('nomina.ausencias.destroy', $ausencia) }}" data-sin-aviso onsubmit="return confirm('¿Eliminar esta novedad?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">No hay novedades registradas en {{ $anio }}.</td></tr>
                @endforelse
            </tbody>
            @if ($ausencias->isNotEmpty())
                <tfoot>
                    <tr class="fw-semibold"><td colspan="4">Total días</td><td class="text-end">{{ $ausencias->sum(fn ($ausencia) => $ausencia->dias()) }}</td><td colspan="2"></td></tr>
                </tfoot>
            @endif
        </table>
    </div>
@endsection
