{{-- Cuadrícula de la planilla por semanas: los turnos de cada empleado en cada día (solo consulta). --}}
@foreach ($semanas as $indice => $semana)
    <div class="table-responsive">
        <table class="table table-bordered table-sm planilla-semana mb-3">
            <thead class="table-light">
                <tr>
                    <th class="col-empleado">Semana {{ $indice + 1 }}</th>
                    @foreach ($semana as $dia)
                        <th class="{{ $dia->month !== $planilla->mes ? 'dia-fuera' : ($dia->isSunday() || in_array($dia->toDateString(), $festivos, true) ? 'dia-festivo' : '') }}">
                            {{ mb_strtoupper($dia->locale('es')->dayName) }} {{ $dia->day }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($empleados as $empleado)
                    <tr>
                        <td class="col-empleado">{{ $empleado->nombre_corto }}</td>
                        @foreach ($semana as $dia)
                            @if ($dia->month !== $planilla->mes)
                                <td class="dia-fuera"></td>
                            @elseif ($delDia = $resumen[$empleado->id]['dias'][$dia->toDateString()] ?? null)
                                <td style="background-color: {{ $delDia[0]->turno->color }}">{!! collect($delDia)->map(fn ($asignacion) => e($asignacion->turno->nombre))->implode('<br>') !!}</td>
                            @else
                                <td class="text-muted">Descanso</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endforeach
