{{--
    Programación por turno: primero los horarios (filas = turnos del catálogo que se llamaron a la
    planilla con el botón «Horarios») y luego, en cada día, los operarios que lo cubren (uno o varios).
    Un operario puede estar en varios turnos el mismo día si los horarios no se cruzan.
    Se envía programacion[Y-m-d][turno_id][] = empleado_id y horarios[] = turnos mostrados.
    Parámetros: $planilla, $semanas, $empleados, $turnos, $horarios, $resumen, $festivos.
--}}
@php
    $programados = [];
    foreach ($resumen as $empleadoId => $fila) {
        foreach ($fila['dias'] as $fecha => $asignaciones) {
            foreach ($asignaciones as $asignacion) {
                $programados[$fecha][$asignacion->turno_id][] = $empleadoId;
            }
        }
    }
    $nombres = $empleados->pluck('nombre_corto', 'id');
    $conError = old('vista') === 'turnos';
    $visibles = $conError ? array_unique(array_merge($horarios, array_map('intval', (array) old('horarios', [])))) : $horarios;
@endphp

<form method="POST" action="{{ route('nomina.planillas-turnos.update', $planilla) }}" id="form-por-turno">
    @csrf
    @method('PUT')
    <input type="hidden" name="vista" value="turnos">
    <div id="horarios-elegidos">
        @foreach ($visibles as $turnoId)
            <input type="hidden" name="horarios[]" value="{{ $turnoId }}">
        @endforeach
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <div class="dropdown">
            <button type="button" class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                Horarios de la planilla
            </button>
            <div class="dropdown-menu p-2 small" style="min-width: 15rem;">
                <div class="text-muted mb-1">Marque los horarios que necesita en esta planilla:</div>
                @foreach ($turnos as $turno)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="horario-{{ $turno->id }}" data-mostrar-horario="{{ $turno->id }}"
                            @checked(in_array($turno->id, $visibles, true))>
                        <label class="form-check-label" for="horario-{{ $turno->id }}">
                            <span class="d-inline-block rounded me-1" style="width: .8rem; height: .8rem; background-color: {{ $turno->color }};"></span>
                            {{ $turno->nombre }} <span class="text-muted">({{ $turno->horario() }})</span>
                        </label>
                    </div>
                @endforeach
                <hr class="my-2">
                <a href="{{ route('nomina.turnos.index') }}">Crear, modificar o borrar horarios</a>
            </div>
        </div>
        <span class="small text-muted">Un operario puede tener varios turnos el mismo día, pero no en horarios que se crucen.</span>
    </div>

    @foreach ($semanas as $indice => $semana)
        <div class="d-flex justify-content-between align-items-center mt-3 mb-1">
            <h2 class="h6 mb-0">Semana {{ $indice + 1 }}: {{ $semana[0]->format('d/m') }} al {{ $semana[6]->format('d/m') }}</h2>
            @if ($indice > 0)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-copiar-semana-turno="{{ $indice }}">Copiar semana anterior</button>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm planilla-semana mb-2" data-semana-turno="{{ $indice }}">
                <thead class="table-light">
                    <tr>
                        <th class="col-empleado">Turno</th>
                        @foreach ($semana as $dia)
                            @php($enMes = $dia->month === $planilla->mes)
                            <th class="{{ ! $enMes ? 'dia-fuera' : ($dia->isSunday() || in_array($dia->toDateString(), $festivos, true) ? 'dia-festivo' : '') }}">
                                {{ mb_strtoupper($dia->locale('es')->minDayName) }} {{ $dia->day }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($turnos as $turno)
                        <tr data-turno="{{ $turno->id }}" @class(['d-none' => ! in_array($turno->id, $visibles, true)])>
                            <td class="col-empleado" style="background-color: {{ $turno->color }};">{{ $turno->nombre }}</td>
                            @foreach ($semana as $posicion => $dia)
                                @if ($dia->month === $planilla->mes)
                                    @php($fecha = $dia->toDateString())
                                    @php($elegidos = array_map('intval', $conError ? (array) old("programacion.{$fecha}.{$turno->id}", []) : ($programados[$fecha][$turno->id] ?? [])))
                                    <td data-posicion="{{ $posicion }}" class="p-1">
                                        <div class="dropdown celda-operarios">
                                            <button type="button" class="btn btn-sm btn-outline-secondary w-100 text-truncate resumen-operarios" data-bs-toggle="dropdown"
                                                data-bs-auto-close="outside" aria-expanded="false" style="max-width: 9rem;"
                                                aria-label="Operarios del turno {{ $turno->nombre }} el {{ $dia->format('d/m') }}">
                                                {{ collect($elegidos)->map(fn ($id) => $nombres[$id] ?? '')->filter()->implode(', ') ?: '—' }}
                                            </button>
                                            <div class="dropdown-menu p-2 small">
                                                @foreach ($empleados as $empleado)
                                                    <div class="form-check text-start">
                                                        <input class="form-check-input" type="checkbox" name="programacion[{{ $fecha }}][{{ $turno->id }}][]"
                                                            value="{{ $empleado->id }}" id="op-{{ $fecha }}-{{ $turno->id }}-{{ $empleado->id }}"
                                                            data-nombre="{{ $empleado->nombre_corto }}" data-empleado="{{ $empleado->id }}" data-fecha="{{ $fecha }}"
                                                            data-turno-nombre="{{ $turno->nombre }}" data-inicio="{{ $turno->minutoInicio() }}" data-duracion="{{ $turno->duracionEnMinutos() }}"
                                                            @checked(in_array($empleado->id, $elegidos, true))>
                                                        <label class="form-check-label" for="op-{{ $fecha }}-{{ $turno->id }}-{{ $empleado->id }}">{{ $empleado->nombre_corto }}</label>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </td>
                                @else
                                    <td class="dia-fuera" data-posicion="{{ $posicion }}"></td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @php($conHoras = $empleados->filter(fn ($empleado) => ($resumen[$empleado->id]['semanas'][$indice] ?? 0) > 0))
        @if ($conHoras->isNotEmpty())
            <div class="small text-muted mb-2">Horas de la semana (guardadas{{ $semana[0]->month !== $planilla->mes ? ', con los días del mes anterior' : '' }}):
                {{ $conHoras->map(fn ($empleado) => $empleado->nombre_corto.' '.(float) $resumen[$empleado->id]['semanas'][$indice])->implode(' · ') }}</div>
        @endif
    @endforeach

    <div class="mb-3">
        <label for="campo-observaciones-turno" class="form-label">Observaciones</label>
        <textarea id="campo-observaciones-turno" name="observaciones" rows="2" class="form-control">{{ old('observaciones', $planilla->observaciones) }}</textarea>
    </div>

    <div class="d-flex gap-2 mb-4">
        <button type="submit" class="btn btn-primary">Guardar turnos</button>
        <span class="small text-muted align-self-center">Las horas se calculan al guardar.</span>
    </div>
</form>

@include('nomina.planillas-turnos.bloqueo-cruces', ['formulario' => 'form-por-turno'])

<script>
    (() => {
        const formulario = document.getElementById('form-por-turno');

        const resumir = (celda) => {
            const nombres = [...celda.querySelectorAll('input:checked')].map((casilla) => casilla.dataset.nombre);
            celda.querySelector('.resumen-operarios').textContent = nombres.length ? nombres.join(', ') : '—';
        };

        formulario.querySelectorAll('.celda-operarios').forEach((celda) => {
            celda.addEventListener('change', () => resumir(celda));
        });

        // Llamar o retirar horarios de la planilla: se muestran u ocultan sus filas en todas las semanas.
        const elegidos = document.getElementById('horarios-elegidos');
        document.querySelectorAll('[data-mostrar-horario]').forEach((casilla) => {
            casilla.addEventListener('change', () => {
                const turno = casilla.dataset.mostrarHorario;
                const filas = formulario.querySelectorAll(`tr[data-turno="${turno}"]`);

                if (! casilla.checked && [...filas].some((fila) => fila.querySelector('input:checked'))) {
                    casilla.checked = true;
                    window.avisarPlanillaTurnos('Este horario tiene operarios programados: quítelos de las celdas antes de retirarlo de la planilla.');
                    return;
                }

                filas.forEach((fila) => fila.classList.toggle('d-none', ! casilla.checked));
                elegidos.querySelector(`input[value="${turno}"]`)?.remove();
                if (casilla.checked) {
                    elegidos.insertAdjacentHTML('beforeend', `<input type="hidden" name="horarios[]" value="${turno}">`);
                }
            });
        });

        document.querySelectorAll('[data-copiar-semana-turno]').forEach((boton) => {
            boton.addEventListener('click', () => {
                const indice = Number(boton.dataset.copiarSemanaTurno);
                const anterior = document.querySelector(`table[data-semana-turno="${indice - 1}"]`);
                const actual = document.querySelector(`table[data-semana-turno="${indice}"]`);

                actual.querySelectorAll('tr[data-turno]').forEach((fila) => {
                    const filaAnterior = anterior.querySelector(`tr[data-turno="${fila.dataset.turno}"]`);

                    fila.querySelectorAll('td[data-posicion] .celda-operarios').forEach((celda) => {
                        const posicion = celda.closest('td').dataset.posicion;
                        const origen = filaAnterior?.querySelector(`td[data-posicion="${posicion}"] .celda-operarios`);
                        if (! origen) {
                            return;
                        }
                        const elegidos = [...origen.querySelectorAll('input:checked')].map((casilla) => casilla.value);
                        celda.querySelectorAll('input').forEach((casilla) => { casilla.checked = elegidos.includes(casilla.value); });
                        resumir(celda);
                    });
                });
            });
        });
    })();
</script>
