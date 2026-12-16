@extends('layouts.app')

@section('title', 'Nómina del mes')

@section('content')
    @php($dinero = fn (float $valor): string => '$ '.number_format($valor, 0, ',', '.'))

    @include('nomina.partials.estilos')

    <x-page-header title="Nómina del mes" icon="cash-coin"
        subtitle="Liquidación mensual y nóminas adicionales de liquidación de prestaciones sociales: devengados, deducciones, aportes parafiscales, provisiones, forma de pago, comprobantes y desprendibles." />

    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @include('nomina.partials.errores-formulario')

    <div class="card mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('nomina.nominas.store') }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-sm-12 col-md-3">
                    <label for="campo-tipo" class="form-label">Nómina</label>
                    <select id="campo-tipo" name="tipo" class="form-select">
                        @foreach (\App\Models\Nomina\LiquidacionNomina::TIPOS as $clave => $nombre)
                            <option value="{{ $clave }}" @selected(old('tipo', 'mensual') === $clave)>{{ $nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-4 col-md-2" id="bloque-quincena">
                    <label for="campo-quincena" class="form-label">Quincena</label>
                    <select id="campo-quincena" name="quincena" class="form-select">
                        <option value="1" @selected((int) old('quincena', 1) === 1)>Primera (1 al 15)</option>
                        <option value="2" @selected((int) old('quincena') === 2)>Segunda (16 a fin de mes)</option>
                    </select>
                </div>
                <div class="col-sm-4 col-md-2">
                    <label for="campo-mes" class="form-label">Mes</label>
                    <select id="campo-mes" name="mes" class="form-select" required>
                        @foreach (range(1, 12) as $mes)
                            <option value="{{ $mes }}" @selected((int) old('mes', $siguiente->month) === $mes)>
                                {{ ucfirst(\Carbon\Carbon::create(2000, $mes, 1)->locale('es')->monthName) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-sm-3 col-md-2">
                    <label for="campo-anio" class="form-label">Año</label>
                    <input id="campo-anio" type="number" name="anio" class="form-control" min="2020" max="2100"
                        value="{{ old('anio', $siguiente->year) }}" required>
                </div>
                <div class="col-sm-12 col-md-3" id="bloque-descripcion">
                    <label for="campo-descripcion" class="form-label">Descripción (opcional)</label>
                    <input id="campo-descripcion" type="text" name="descripcion" class="form-control" maxlength="150" value="{{ old('descripcion') }}" placeholder="Ej.: Pago de intereses a las cesantías">
                </div>
                <div class="col-sm-5 col-md-2">
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-plus-circle" aria-hidden="true"></i> Crear nómina</button>
                </div>
                <div class="col-md-3 small text-muted">
                    <strong>Del mes:</strong> empleados vinculados con 30 días (o proporcionales) y recargos de la planilla de turnos.
                    <strong>De quincena:</strong> el mes se paga en dos nóminas de 15 días (no junto con la del mes); los recargos salen de los turnos de cada quincena.
                    <strong>De prestaciones:</strong> nóminas adicionales para pagar prima, cesantías o intereses (puede haber varias en el mes); también se crea desde Prima semestral.
                </div>
            </form>
        </div>
    </div>

    <form method="GET" action="{{ route('nomina.nominas.acumulada') }}" id="form-acumular" class="d-flex flex-wrap align-items-center gap-2 mb-2" data-sin-aviso>
        <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-collection" aria-hidden="true"></i> Acumular las nóminas marcadas</button>
        <span class="small text-muted">Dos o más nóminas del mismo mes en una (p. ej. las dos quincenas, o la del mes con una de prestaciones), con su forma de pago y contabilidad.</span>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-primary">
                <tr>
                    <th class="d-print-none" style="width: 2rem;"><span class="visually-hidden">Acumular</span></th>
                    <th>Mes</th>
                    <th>Nómina</th>
                    <th>Estado</th>
                    <th class="text-end">Empleados</th>
                    <th class="text-end">Neto a pagar</th>
                    <th class="text-end">Costo total</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($liquidaciones as $liquidacion)
                    <tr>
                        <td class="fw-semibold"><a href="{{ route('nomina.nominas.show', $liquidacion) }}">{{ $liquidacion->nombreDelMes() }}</a></td>
                        <td>{{ $liquidacion->esQuincena() ? ($liquidacion->quincena === 2 ? 'Segunda' : 'Primera').' quincena' : (\App\Models\Nomina\LiquidacionNomina::TIPOS[$liquidacion->tipo] ?? $liquidacion->tipo) }} <span class="small text-muted">No. {{ $liquidacion->id }}</span>
                            @if ($liquidacion->descripcion)
                                <div class="small text-muted">{{ $liquidacion->descripcion }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="nm-estado {{ $liquidacion->estado }}">{{ $liquidacion->estaAnulada() ? 'Anulada' : ($liquidacion->estaAprobada() ? 'Cerrada' : 'Abierta') }}</span>
                            @if ($liquidacion->estaAnulada())
                                <div class="small text-muted">{{ $liquidacion->anulada_por }} · {{ $liquidacion->anulada_at?->format('d/m/Y') }}</div>
                            @elseif ($liquidacion->aprobada_por)
                                <div class="small text-muted">{{ $liquidacion->aprobada_por }} · {{ $liquidacion->aprobada_at?->format('d/m/Y') }}</div>
                            @endif
                        </td>
                        <td class="text-end">{{ $liquidacion->empleados_count }}</td>
                        <td class="text-end fw-semibold">{{ $dinero((float) $liquidacion->neto_total) }}</td>
                        <td class="text-end">{{ $dinero((float) $liquidacion->costo_total) }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('nomina.nominas.show', $liquidacion) }}" class="btn btn-sm btn-primary">
                                <i class="bi bi-{{ $liquidacion->esEditable() ? 'pencil-square' : 'eye' }}" aria-hidden="true"></i>
                                {{ $liquidacion->esEditable() ? 'Liquidar' : 'Ver' }}
                            </a>
                            <a href="{{ route('nomina.nominas.desprendibles', $liquidacion) }}" class="btn btn-sm btn-outline-secondary" target="_blank">
                                <i class="bi bi-receipt" aria-hidden="true"></i> Desprendibles
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="text-center text-muted py-4">Aún no hay nóminas. Cree la del mes con el formulario de arriba.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <script>
        (() => {
            const tipo = document.getElementById('campo-tipo');
            const mostrar = () => {
                document.getElementById('bloque-quincena').classList.toggle('d-none', tipo.value !== 'quincena');
                document.getElementById('bloque-descripcion').classList.toggle('d-none', tipo.value !== 'prestaciones');
            };
            tipo.addEventListener('change', mostrar);
            mostrar();
        })();
    </script>
@endsection
