@extends('layouts.app')

@section('title', 'Programar turnos '.$planilla->nombreDelMes())

@section('content')
    @include('nomina.planillas-turnos.estilos')

    <div class="container-fluid">

        <x-page-header :title="'Programar turnos · '.$planilla->nombreDelMes()" icon="calendar-week"
            :subtitle="$vista === 'turnos' ? 'Primero los horarios: en cada turno y día elija el operario, o varios si el turno lleva más de uno. Las horas se calculan al guardar.' : 'Marque el turno de cada empleado por día (puede tener varios si los horarios no se cruzan); deje «—» en los días de descanso. Las horas se calculan al guardar.'">
            <a href="{{ route('nomina.planillas-turnos.show', $planilla) }}" class="btn btn-light">Ver turnos</a>
            <a href="{{ route('nomina.planillas-turnos.liquidacion', $planilla) }}" class="btn btn-light">Recargos</a>
            <a href="{{ route('nomina.planillas-turnos.index') }}" class="btn btn-light">Volver</a>
        </x-page-header>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @include('nomina.partials.errores-formulario')

        <div class="btn-group mb-2" role="group" aria-label="Forma de programar">
            <a href="{{ route('nomina.planillas-turnos.edit', [$planilla, 'vista' => 'turnos']) }}" class="btn btn-sm {{ $vista === 'turnos' ? 'btn-primary' : 'btn-outline-primary' }}">Por turno</a>
            <a href="{{ route('nomina.planillas-turnos.edit', [$planilla, 'vista' => 'empleados']) }}" class="btn btn-sm {{ $vista === 'empleados' ? 'btn-primary' : 'btn-outline-primary' }}">Por empleado</a>
        </div>

        @if ($empleados->isEmpty())
            <div class="alert alert-warning">
                No hay empleados con «Sobresueldos y recargos» vinculados en este mes.
                <a href="{{ route('nomina.empleados.index') }}">Revise los empleados</a>.
            </div>
        @elseif ($turnos->isEmpty())
            <div class="alert alert-warning">
                No hay turnos activos. <a href="{{ route('nomina.turnos.create') }}">Cree los turnos</a> antes de programar.
            </div>
        @elseif ($vista === 'turnos')
            @include('nomina.planillas-turnos.por-turno')
        @else
            <form method="POST" action="{{ route('nomina.planillas-turnos.update', $planilla) }}" id="form-por-empleado">
                @csrf
                @method('PUT')
                <input type="hidden" name="vista" value="empleados">

                @foreach ($semanas as $indice => $semana)
                    <div class="d-flex justify-content-between align-items-center mt-3 mb-1">
                        <h2 class="h6 mb-0">Semana {{ $indice + 1 }}: {{ $semana[0]->format('d/m') }} al {{ $semana[6]->format('d/m') }}</h2>
                        @if ($indice > 0)
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-copiar-semana="{{ $indice }}">
                                Copiar semana anterior
                            </button>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm planilla-semana mb-2" data-semana="{{ $indice }}">
                            <thead class="table-light">
                                <tr>
                                    <th class="col-empleado">Empleado</th>
                                    @foreach ($semana as $dia)
                                        @php($enMes = $dia->month === $planilla->mes)
                                        <th class="{{ ! $enMes ? 'dia-fuera' : ($dia->isSunday() || in_array($dia->toDateString(), $festivos, true) ? 'dia-festivo' : '') }}">
                                            {{ mb_strtoupper($dia->locale('es')->minDayName) }} {{ $dia->day }}
                                        </th>
                                    @endforeach
                                    <th>Horas</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($empleados as $empleado)
                                    <tr data-empleado="{{ $empleado->id }}">
                                        <td class="col-empleado">{{ $empleado->nombre_corto }}</td>
                                        @foreach ($semana as $posicion => $dia)
                                            @if ($dia->month === $planilla->mes)
                                                @php($fecha = $dia->toDateString())
                                                @php($actuales = array_map('intval', old('vista') === 'empleados' ? (array) old("turnos.{$empleado->id}.{$fecha}", []) : collect($resumen[$empleado->id]['dias'][$fecha] ?? [])->pluck('turno_id')->all()))
                                                @php($primero = $turnos->firstWhere('id', $actuales[0] ?? null))
                                                <td data-posicion="{{ $posicion }}" class="p-1">
                                                    <div class="dropdown celda-turnos">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary w-100 text-truncate resumen-turnos" data-bs-toggle="dropdown"
                                                            data-bs-auto-close="outside" aria-expanded="false" style="max-width: 9rem; background-color: {{ $primero?->color }};"
                                                            aria-label="Turnos de {{ $empleado->nombre_corto }} el {{ $dia->format('d/m') }}">
                                                            {{ $turnos->whereIn('id', $actuales)->pluck('nombre')->implode(', ') ?: '—' }}
                                                        </button>
                                                        <div class="dropdown-menu p-2 small">
                                                            @foreach ($turnos as $turno)
                                                                <div class="form-check text-start">
                                                                    <input class="form-check-input" type="checkbox" name="turnos[{{ $empleado->id }}][{{ $fecha }}][]"
                                                                        value="{{ $turno->id }}" id="tu-{{ $empleado->id }}-{{ $fecha }}-{{ $turno->id }}"
                                                                        data-color="{{ $turno->color }}" data-nombre="{{ $empleado->nombre_corto }}" data-empleado="{{ $empleado->id }}" data-fecha="{{ $fecha }}"
                                                                        data-turno-nombre="{{ $turno->nombre }}" data-inicio="{{ $turno->minutoInicio() }}" data-duracion="{{ $turno->duracionEnMinutos() }}"
                                                                        @checked(in_array($turno->id, $actuales, true))>
                                                                    <label class="form-check-label" for="tu-{{ $empleado->id }}-{{ $fecha }}-{{ $turno->id }}">{{ $turno->nombre }}</label>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                </td>
                                            @else
                                                <td class="dia-fuera" data-posicion="{{ $posicion }}">{{ collect($resumen[$empleado->id]['fuera'][$dia->toDateString()] ?? [])->map(fn ($asignacion) => $asignacion->turno->nombre)->implode(', ') }}</td>
                                            @endif
                                        @endforeach
                                        <td>{{ (float) $resumen[$empleado->id]['semanas'][$indice] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach

                <div class="mb-3">
                    <label for="campo-observaciones" class="form-label">Observaciones</label>
                    <textarea id="campo-observaciones" name="observaciones" rows="2" class="form-control">{{ old('observaciones', $planilla->observaciones) }}</textarea>
                </div>

                <div class="d-flex gap-2 mb-4">
                    <button type="submit" class="btn btn-primary">Guardar turnos</button>
                    <span class="small text-muted align-self-center">La columna «Horas» muestra lo guardado (incluye los días del mes vecino de la semana); se actualiza al guardar.</span>
                </div>
            </form>
        @endif

    </div>

    @include('nomina.planillas-turnos.bloqueo-cruces', ['formulario' => 'form-por-empleado'])

    <script>
        (() => {
            const resumir = (celda) => {
                const marcadas = [...celda.querySelectorAll('input:checked')];
                const boton = celda.querySelector('.resumen-turnos');
                boton.textContent = marcadas.length ? marcadas.map((casilla) => casilla.nextElementSibling.textContent.trim()).join(', ') : '—';
                boton.style.backgroundColor = marcadas[0]?.dataset.color || '';
            };

            document.querySelectorAll('.celda-turnos').forEach((celda) => {
                celda.addEventListener('change', () => resumir(celda));
            });

            document.querySelectorAll('[data-copiar-semana]').forEach((boton) => {
                boton.addEventListener('click', () => {
                    const indice = Number(boton.dataset.copiarSemana);
                    const anterior = document.querySelector(`table[data-semana="${indice - 1}"]`);
                    const actual = document.querySelector(`table[data-semana="${indice}"]`);

                    actual.querySelectorAll('tr[data-empleado]').forEach((fila) => {
                        const filaAnterior = anterior.querySelector(`tr[data-empleado="${fila.dataset.empleado}"]`);

                        fila.querySelectorAll('td[data-posicion] .celda-turnos').forEach((celda) => {
                            const posicion = celda.closest('td').dataset.posicion;
                            const origen = filaAnterior?.querySelector(`td[data-posicion="${posicion}"] .celda-turnos`);

                            if (origen) {
                                const elegidos = [...origen.querySelectorAll('input:checked')].map((casilla) => casilla.value);
                                celda.querySelectorAll('input').forEach((casilla) => { casilla.checked = elegidos.includes(casilla.value); });
                                resumir(celda);
                            }
                        });
                    });
                });
            });
        })();
    </script>
@endsection
