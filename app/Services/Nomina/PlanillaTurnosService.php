<?php

namespace App\Services\Nomina;

use App\Models\Nomina\AsignacionTurno;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Festivo;
use App\Models\Nomina\ParametroLiquidacion;
use App\Models\Nomina\PlanillaTurno;
use App\Models\Nomina\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Programación de la planilla de turnos del mes y su liquidación de recargos:
 * semanas de domingo a sábado, empleados que participan, guardado de los turnos
 * con sus horas calculadas y resúmenes por semana y por mes.
 */
class PlanillaTurnosService
{
    public function __construct(private CalculoHorasTurnoService $calculoHoras) {}

    /**
     * Semanas que cubren el mes, cada una de domingo a sábado. Los días de los meses
     * vecinos se incluyen para completar la semana y no se programan.
     *
     * @return list<list<CarbonImmutable>>
     */
    public function semanas(PlanillaTurno $planilla): array
    {
        $dia = $planilla->inicioDelMes()->startOfWeek(CarbonImmutable::SUNDAY);
        $fin = $planilla->finDelMes();
        $semanas = [];

        while ($dia->lte($fin)) {
            $semana = [];
            for ($i = 0; $i < 7; $i++) {
                $semana[] = $dia;
                $dia = $dia->addDay();
            }
            $semanas[] = $semana;
        }

        return $semanas;
    }

    /**
     * Empleados con sobresueldos y recargos que estuvieron vinculados en el mes, más
     * los que ya tienen turnos en la planilla aunque hoy no cumplan esas condiciones.
     *
     * @return Collection<int, Empleado>
     */
    public function empleados(PlanillaTurno $planilla): Collection
    {
        $inicio = $planilla->inicioDelMes()->toDateString();
        $fin = $planilla->finDelMes()->toDateString();

        return Empleado::query()
            ->where(function ($query) use ($inicio, $fin) {
                $query->where('aplica_recargos', true)
                    ->whereDate('fecha_ingreso', '<=', $fin)
                    ->where(fn ($query) => $query->where('activo', true)->orWhereDate('fecha_retiro', '>=', $inicio));
            })
            ->orWhereIn('id', $planilla->asignaciones()->select('empleado_id'))
            ->orderBy('nombre_corto')
            ->get();
    }

    /**
     * Reemplaza los turnos de la planilla por los enviados y calcula sus horas. Un empleado puede
     * tener varios turnos el mismo día, pero no dos cuyos horarios se crucen.
     *
     * @param  array<int|string, array<string, int|string|list<int|string>|null>>  $turnosPorEmpleado  empleado_id => [Y-m-d => turno_id o [turno_id, ...]]
     */
    public function guardar(PlanillaTurno $planilla, array $turnosPorEmpleado): void
    {
        $empleados = $this->empleados($planilla)->keyBy('id');
        $turnos = Turno::all()->keyBy('id');
        $inicio = $planilla->inicioDelMes();
        $fin = $planilla->finDelMes();
        $registros = [];

        foreach ($turnosPorEmpleado as $empleadoId => $dias) {
            if (! $empleados->has((int) $empleadoId)) {
                throw ValidationException::withMessages(['turnos' => 'Uno de los empleados no pertenece a esta planilla.']);
            }

            $delEmpleado = [];

            foreach ((array) $dias as $fecha => $turnosDelDia) {
                $turnosDelDia = array_unique(array_filter(array_map('strval', (array) $turnosDelDia), fn (string $id): bool => $id !== ''));
                if ($turnosDelDia === []) {
                    continue;
                }

                $dia = CarbonImmutable::createFromFormat('!Y-m-d', (string) $fecha) ?: null;
                if ($dia === null || $dia->lt($inicio) || $dia->gt($fin)) {
                    throw ValidationException::withMessages(['turnos' => "El día {$fecha} no pertenece al mes de la planilla."]);
                }

                foreach ($turnosDelDia as $turnoId) {
                    if (! $turnos->has((int) $turnoId)) {
                        throw ValidationException::withMessages(['turnos' => 'Uno de los turnos seleccionados no existe.']);
                    }

                    $delEmpleado[] = ['turno' => $turnos[(int) $turnoId], 'dia' => $dia];
                    $registros[] = [
                        'empleado_id' => (int) $empleadoId,
                        'turno_id' => (int) $turnoId,
                        'fecha' => $dia->toDateString(),
                    ];
                }
            }

            $this->validarCruces($empleados[(int) $empleadoId]->nombre_corto, $delEmpleado);
        }

        DB::transaction(function () use ($planilla, $registros) {
            $planilla->asignaciones()->delete();

            foreach ($registros as $registro) {
                $planilla->asignaciones()->create($registro);
            }

            $this->recalcular($planilla);
        });
    }

    /**
     * Convierte la programación por turno (filas = turnos, en cada día uno o varios operarios)
     * al formato por empleado de guardar(), que valida los cruces de horario.
     *
     * @param  array<string, array<int|string, list<int|string>>>  $programacion  Y-m-d => [turno_id => [empleado_id, ...]]
     * @return array<int, array<string, list<int>>> empleado_id => [Y-m-d => [turno_id, ...]]
     */
    public function desdeProgramacion(array $programacion): array
    {
        $porEmpleado = [];

        foreach ($programacion as $fecha => $turnos) {
            foreach ((array) $turnos as $turnoId => $empleados) {
                foreach (array_unique(array_map('intval', (array) $empleados)) as $empleadoId) {
                    $porEmpleado[$empleadoId][(string) $fecha][] = (int) $turnoId;
                }
            }
        }

        return $porEmpleado;
    }

    /**
     * Bloquea dos turnos del mismo empleado cuyos horarios se crucen (también el de la noche
     * anterior que termina en la mañana). Turnos que solo se tocan (uno termina cuando el otro
     * empieza) sí se permiten.
     *
     * @param  list<array{turno: Turno, dia: CarbonImmutable}>  $programados
     */
    private function validarCruces(string $empleado, array $programados): void
    {
        $intervalos = array_map(function (array $programado): array {
            $inicio = intdiv($programado['dia']->getTimestamp(), 60) + $programado['turno']->minutoInicio();

            return $programado + ['inicio' => $inicio, 'fin' => $inicio + $programado['turno']->duracionEnMinutos()];
        }, $programados);
        usort($intervalos, fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);

        // El que termina más tarde de los ya revisados: si el siguiente empieza antes, se cruzan.
        $anterior = null;

        foreach ($intervalos as $actual) {
            if ($anterior !== null && $actual['inicio'] < $anterior['fin']) {
                throw ValidationException::withMessages([
                    'turnos' => "{$empleado} ya está en el turno {$anterior['turno']->nombre} del {$anterior['dia']->format('d/m')}: "
                        ."no se puede programar en {$actual['turno']->nombre} del {$actual['dia']->format('d/m')} porque los horarios se cruzan.",
                ]);
            }

            if ($anterior === null || $actual['fin'] > $anterior['fin']) {
                $anterior = $actual;
            }
        }
    }

    /**
     * Vuelve a calcular las horas de todos los turnos con los parámetros y festivos actuales.
     */
    public function recalcular(PlanillaTurno $planilla): void
    {
        $parametros = ParametroLiquidacion::orderByDesc('vigente_desde')->get();
        $festivos = $this->festivosDelPeriodo($planilla);

        $planilla->asignaciones()->with('turno')->get()->each(function (AsignacionTurno $asignacion) use ($parametros, $festivos) {
            $vigencia = $this->vigenciaEn($parametros, $asignacion->fecha);

            if ($vigencia === null) {
                throw ValidationException::withMessages([
                    'turnos' => 'No hay parámetros de liquidación vigentes para el '.$asignacion->fecha->format('d/m/Y').'.',
                ]);
            }

            $asignacion->update($this->calculoHoras->calcular($asignacion->turno, $asignacion->fecha, $vigencia, $festivos));
        });
    }

    /**
     * Resumen por empleado: turnos por día (uno o varios, por hora de inicio), horas por semana y
     * totales y valores del mes. Las semanas que empiezan o terminan en otro mes suman también los turnos de esos días programados en la
     * planilla del mes vecino ("fuera"), para que el total de la semana sea completo.
     *
     * @return array<int, array{
     *     dias: array<string, list<AsignacionTurno>>,
     *     fuera: array<string, list<AsignacionTurno>>,
     *     semanas: list<float>,
     *     horas_trabajadas: float,
     *     horas_nocturnas: float,
     *     horas_festivas: float,
     *     valor_nocturnas: float,
     *     valor_festivas: float
     * }>
     */
    public function resumen(PlanillaTurno $planilla): array
    {
        $semanas = $this->semanas($planilla);
        $parametros = ParametroLiquidacion::orderByDesc('vigente_desde')->get();
        $asignaciones = $this->ordenarPorHora($planilla->asignaciones()->with('turno')->get())->groupBy('empleado_id');
        $diasFuera = collect($semanas)->flatten()
            ->reject(fn (CarbonImmutable $dia): bool => $dia->month === $planilla->mes)
            ->map(fn (CarbonImmutable $dia): string => $dia->toDateString())->values()->all();
        $deOtrasPlanillas = AsignacionTurno::query()->with('turno')
            ->where('planilla_turno_id', '!=', $planilla->id)
            ->where(function ($query) use ($diasFuera): void {
                $query->whereRaw('1 = 0');
                foreach ($diasFuera as $dia) {
                    $query->orWhereDate('fecha', $dia);
                }
            })
            ->get();
        $deOtrasPlanillas = $this->ordenarPorHora($deOtrasPlanillas)->groupBy('empleado_id');
        $resumen = [];

        foreach ($this->empleados($planilla) as $empleado) {
            $dias = [];
            $fuera = $deOtrasPlanillas->get($empleado->id, collect())
                ->groupBy(fn (AsignacionTurno $asignacion): string => $asignacion->fecha->toDateString())
                ->map(fn (Collection $delDia): array => $delDia->values()->all())->all();
            $fila = [
                'dias' => [],
                'fuera' => $fuera,
                'semanas' => array_fill(0, count($semanas), 0.0),
                'horas_trabajadas' => 0.0,
                'horas_nocturnas' => 0.0,
                'horas_festivas' => 0.0,
                'valor_nocturnas' => 0.0,
                'valor_festivas' => 0.0,
            ];

            foreach ($asignaciones->get($empleado->id, collect()) as $asignacion) {
                $dias[$asignacion->fecha->toDateString()][] = $asignacion;
                $vigencia = $this->vigenciaEn($parametros, $asignacion->fecha);

                $fila['horas_trabajadas'] += $asignacion->horas_trabajadas;
                $fila['horas_nocturnas'] += $asignacion->horas_nocturnas;
                $fila['horas_festivas'] += $asignacion->horas_festivas;
                $fila['valor_nocturnas'] += $vigencia ? $asignacion->horas_nocturnas * $vigencia->valorHoraRecargoNocturno() : 0;
                $fila['valor_festivas'] += $vigencia ? $asignacion->horas_festivas * $vigencia->valorHoraRecargoFestivo() : 0;
            }

            foreach ($semanas as $indice => $semana) {
                foreach ($semana as $dia) {
                    foreach ($dias[$dia->toDateString()] ?? $fuera[$dia->toDateString()] ?? [] as $asignacion) {
                        $fila['semanas'][$indice] += $asignacion->horas_trabajadas;
                    }
                }
            }

            $fila['dias'] = $dias;
            $resumen[$empleado->id] = $fila;
        }

        return $resumen;
    }

    /**
     * @param  Collection<int, AsignacionTurno>  $asignaciones
     * @return Collection<int, AsignacionTurno>
     */
    private function ordenarPorHora(Collection $asignaciones): Collection
    {
        return $asignaciones->sortBy(fn (AsignacionTurno $asignacion): string => $asignacion->fecha->toDateString().' '.$asignacion->turno->hora_inicio)->values();
    }

    /**
     * Horas nocturnas y festivas de cada empleado en los días de la planilla entre dos fechas (la
     * quincena o el mes completo), para llevarlas a la nómina.
     *
     * @return array<int, array{horas_nocturnas: float, horas_festivas: float}>
     */
    public function horasEntre(PlanillaTurno $planilla, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        return $planilla->asignaciones()
            ->whereDate('fecha', '>=', $desde->toDateString())
            ->whereDate('fecha', '<=', $hasta->toDateString())
            ->get()
            ->groupBy('empleado_id')
            ->map(fn (Collection $asignaciones): array => [
                'horas_nocturnas' => (float) $asignaciones->sum('horas_nocturnas'),
                'horas_festivas' => (float) $asignaciones->sum('horas_festivas'),
            ])
            ->all();
    }

    /**
     * Horas extra por el exceso de horas trabajadas en la semana (domingo a sábado) sobre la jornada
     * de los parámetros. Cada semana se paga en el periodo que contiene su sábado (así no se paga dos
     * veces la que cruza de mes) y suma los turnos de todos sus días, aunque sean del mes vecino. El
     * exceso son las últimas horas de la semana: se reparte en diurnas y nocturnas según los turnos
     * más recientes.
     *
     * @return array<int, array{horas_extra_diurna: float, horas_extra_nocturna: float}>
     */
    public function horasExtra(PlanillaTurno $planilla, CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $jornadas = $this->jornadaPorSemana($planilla);
        $extras = [];

        foreach ($this->semanas($planilla) as $indice => $semana) {
            $jornada = $jornadas[$indice] ?? null;
            if ($jornada === null || $semana[6]->lt($desde) || $semana[6]->gt($hasta)) {
                continue;
            }

            $porEmpleado = AsignacionTurno::query()->with('turno')
                ->whereDate('fecha', '>=', $semana[0]->toDateString())
                ->whereDate('fecha', '<=', $semana[6]->toDateString())
                ->get()
                ->groupBy('empleado_id');

            foreach ($porEmpleado as $empleadoId => $asignaciones) {
                $resto = (float) $asignaciones->sum('horas_trabajadas') - $jornada;
                $recientes = $this->ordenarPorHora($asignaciones)->reverse();

                foreach ($recientes as $asignacion) {
                    if ($resto <= 0 || $asignacion->horas_trabajadas <= 0) {
                        continue;
                    }
                    $tomadas = min($resto, $asignacion->horas_trabajadas);
                    $nocturnas = $tomadas * $asignacion->horas_nocturnas / $asignacion->horas_trabajadas;
                    $extras[$empleadoId]['horas_extra_nocturna'] = ($extras[$empleadoId]['horas_extra_nocturna'] ?? 0) + $nocturnas;
                    $extras[$empleadoId]['horas_extra_diurna'] = ($extras[$empleadoId]['horas_extra_diurna'] ?? 0) + $tomadas - $nocturnas;
                    $resto -= $tomadas;
                }
            }
        }

        return array_map(fn (array $fila): array => [
            'horas_extra_diurna' => round($fila['horas_extra_diurna'], 2),
            'horas_extra_nocturna' => round($fila['horas_extra_nocturna'], 2),
        ], $extras);
    }

    /**
     * Jornada semanal máxima vigente al iniciar cada semana (para resaltar los excesos).
     *
     * @return list<int|null>
     */
    public function jornadaPorSemana(PlanillaTurno $planilla): array
    {
        $parametros = ParametroLiquidacion::orderByDesc('vigente_desde')->get();

        return array_map(
            fn (array $semana) => $this->vigenciaEn($parametros, $semana[0])?->horas_semanales,
            $this->semanas($planilla),
        );
    }

    /**
     * Festivos del mes y del primer día del mes siguiente (por los turnos que pasan la medianoche).
     *
     * @return list<string>
     */
    public function festivosDelPeriodo(PlanillaTurno $planilla): array
    {
        return Festivo::query()
            ->whereDate('fecha', '>=', $planilla->inicioDelMes()->toDateString())
            ->whereDate('fecha', '<=', $planilla->finDelMes()->addDay()->toDateString())
            ->get()
            ->map(fn (Festivo $festivo) => $festivo->fecha->toDateString())
            ->all();
    }

    /**
     * @param  Collection<int, ParametroLiquidacion>  $parametros  Ordenados de la más reciente a la más antigua.
     */
    private function vigenciaEn(Collection $parametros, CarbonImmutable|\DateTimeInterface $fecha): ?ParametroLiquidacion
    {
        $dia = CarbonImmutable::parse($fecha)->toDateString();

        return $parametros->first(fn (ParametroLiquidacion $parametro) => $parametro->vigente_desde->toDateString() <= $dia);
    }
}
