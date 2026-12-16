<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\PlanillaTurno;
use App\Models\Nomina\Turno;
use App\Services\Nomina\PlanillaTurnosService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

class PlanillaTurnoController extends Controller
{
    /**
     * Vigencia del enlace con el que se comparte la planilla con los empleados.
     */
    public const DIAS_ENLACE_COMPARTIDO = 90;

    public function __construct(private PlanillaTurnosService $planillas) {}

    public function index(): View
    {
        $planillas = PlanillaTurno::withCount('asignaciones')
            ->orderByDesc('anio')
            ->orderByDesc('mes')
            ->get();

        $siguiente = $planillas->first()
            ? $planillas->first()->inicioDelMes()->addMonth()
            : now()->startOfMonth();

        return view('nomina.planillas-turnos.index', compact('planillas', 'siguiente'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => [
                'required', 'integer', 'min:1', 'max:12',
                Rule::unique('nomina_planillas_turnos', 'mes')->where('anio', $request->integer('anio')),
            ],
        ], [
            'mes.unique' => 'Ya existe una planilla para ese mes.',
        ]);

        $planilla = PlanillaTurno::create($validated);

        return redirect()
            ->route('nomina.planillas-turnos.edit', $planilla)
            ->with('success', 'Planilla creada: asigne los turnos de cada empleado.');
    }

    /**
     * Versión 1: solo los turnos, para publicar los horarios a los isleros.
     */
    public function show(PlanillaTurno $planillas_turno): View
    {
        return view('nomina.planillas-turnos.show', [
            'planilla' => $planillas_turno,
            'semanas' => $this->planillas->semanas($planillas_turno),
            'empleados' => $this->planillas->empleados($planillas_turno),
            'resumen' => $this->planillas->resumen($planillas_turno),
            'festivos' => $this->planillas->festivosDelPeriodo($planillas_turno),
            'enlaceCompartido' => URL::temporarySignedRoute('planillas-turnos.compartida', now()->addDays(self::DIAS_ENLACE_COMPARTIDO), ['planilla' => $planillas_turno->id]),
        ]);
    }

    /**
     * Planilla de turnos para los empleados (enlace compartido): solo consulta y sin iniciar sesión.
     */
    public function compartida(PlanillaTurno $planilla): View
    {
        return view('nomina.planillas-turnos.compartida', [
            'planilla' => $planilla,
            'semanas' => $this->planillas->semanas($planilla),
            'empleados' => $this->planillas->empleados($planilla),
            'resumen' => $this->planillas->resumen($planilla),
            'festivos' => $this->planillas->festivosDelPeriodo($planilla),
        ]);
    }

    /**
     * Programar: por turno (filas = turnos, en cada día los operarios) o por empleado.
     */
    public function edit(Request $request, PlanillaTurno $planillas_turno): View|RedirectResponse
    {
        if ($planillas_turno->estaCerrada()) {
            return redirect()
                ->route('nomina.planillas-turnos.show', $planillas_turno)
                ->with('error', 'La planilla está cerrada: reábrala para modificar los turnos.');
        }

        $resumen = $this->planillas->resumen($planillas_turno);
        $asignados = collect($resumen)->flatMap(fn (array $fila) => collect($fila['dias'])->flatten(1)->pluck('turno_id'))->unique()->values();
        $turnos = Turno::query()
            ->where('activo', true)
            ->orWhereIn('id', $asignados)
            ->orderBy('hora_inicio')
            ->get();

        return view('nomina.planillas-turnos.edit', [
            'planilla' => $planillas_turno,
            'vista' => $request->query('vista') === 'empleados' ? 'empleados' : 'turnos',
            'semanas' => $this->planillas->semanas($planillas_turno),
            'empleados' => $this->planillas->empleados($planillas_turno),
            'resumen' => $resumen,
            'festivos' => $this->planillas->festivosDelPeriodo($planillas_turno),
            'turnos' => $turnos,
            'horarios' => $this->horariosDeLaPlanilla($planillas_turno, $turnos, $asignados->all()),
        ]);
    }

    public function update(Request $request, PlanillaTurno $planillas_turno): RedirectResponse
    {
        if ($planillas_turno->estaCerrada()) {
            return redirect()
                ->route('nomina.planillas-turnos.show', $planillas_turno)
                ->with('error', 'La planilla está cerrada: reábrala para modificar los turnos.');
        }

        $validated = $request->validate([
            'vista' => ['nullable', Rule::in(['turnos', 'empleados'])],
            'turnos' => ['nullable', 'array'],
            'programacion' => ['nullable', 'array'],
            'horarios' => ['nullable', 'array'],
            'horarios.*' => ['integer', Rule::exists('nomina_turnos', 'id')],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ]);
        $vista = $validated['vista'] ?? 'empleados';

        $turnos = $vista === 'turnos'
            ? $this->planillas->desdeProgramacion($validated['programacion'] ?? [])
            : ($validated['turnos'] ?? []);
        $this->planillas->guardar($planillas_turno, $turnos);
        $planillas_turno->update(['observaciones' => $validated['observaciones'] ?? null]);
        if ($vista === 'turnos') {
            $planillas_turno->update(['horarios' => array_values(array_unique(array_map('intval', $validated['horarios'] ?? [])))]);
        }

        return redirect()
            ->route('nomina.planillas-turnos.edit', [$planillas_turno, 'vista' => $vista])
            ->with('success', 'Turnos guardados y horas recalculadas.');
    }

    /**
     * Horarios (turnos del catálogo) que se muestran como filas en «Por turno»: los que se llamaron
     * a la planilla más los que ya tienen operarios. Una planilla que nunca eligió horarios muestra
     * todos los activos.
     *
     * @param  Collection<int, Turno>  $turnos
     * @param  list<int>  $asignados
     * @return list<int>
     */
    private function horariosDeLaPlanilla(PlanillaTurno $planilla, Collection $turnos, array $asignados): array
    {
        $elegidos = $planilla->horarios === null
            ? $turnos->where('activo', true)->pluck('id')->all()
            : array_map('intval', $planilla->horarios);

        return $turnos->pluck('id')
            ->filter(fn (int $id): bool => in_array($id, $elegidos, true) || in_array($id, $asignados, true))
            ->values()->all();
    }

    /**
     * Versión 2 (fin de mes): recargos nocturnos y festivos, horas por semana y resumen del mes.
     */
    public function liquidacion(PlanillaTurno $planillas_turno): View
    {
        return view('nomina.planillas-turnos.liquidacion', [
            'planilla' => $planillas_turno,
            'semanas' => $this->planillas->semanas($planillas_turno),
            'empleados' => $this->planillas->empleados($planillas_turno),
            'resumen' => $this->planillas->resumen($planillas_turno),
            'jornadas' => $this->planillas->jornadaPorSemana($planillas_turno),
            'festivos' => $this->planillas->festivosDelPeriodo($planillas_turno),
        ]);
    }

    /**
     * Cerrar recalcula las horas con los parámetros y festivos actuales y bloquea la edición.
     */
    public function cerrar(PlanillaTurno $planillas_turno): RedirectResponse
    {
        $this->planillas->recalcular($planillas_turno);
        $planillas_turno->update(['estado' => PlanillaTurno::ESTADO_CERRADA]);

        return redirect()
            ->route('nomina.planillas-turnos.liquidacion', $planillas_turno)
            ->with('success', 'Planilla cerrada: los recargos quedan listos para la nómina.');
    }

    /**
     * Reabrir una planilla cerrada para modificarla. Si la nómina de sueldos del mes ya se cerró, se
     * avisa: los recargos pagados no cambian hasta reabrir esa nómina y traer de nuevo los recargos.
     */
    public function reabrir(PlanillaTurno $planillas_turno): RedirectResponse
    {
        $planillas_turno->update(['estado' => PlanillaTurno::ESTADO_BORRADOR]);
        $mensaje = 'Planilla reabierta para edición.';

        if ($this->nominaCerrada($planillas_turno)) {
            $mensaje .= ' La nómina de '.$planillas_turno->nombreDelMes().' está cerrada: si cambian los recargos, reábrala y use «Traer recargos».';
        }

        return redirect()
            ->route('nomina.planillas-turnos.edit', $planillas_turno)
            ->with('success', $mensaje);
    }

    /**
     * Anular (eliminar) la planilla con sus turnos, también si está cerrada, siempre que la nómina de
     * sueldos del mes no esté cerrada (sus recargos ya se pagaron con estos turnos).
     */
    public function destroy(PlanillaTurno $planillas_turno): RedirectResponse
    {
        if ($this->nominaCerrada($planillas_turno)) {
            return redirect()
                ->route('nomina.planillas-turnos.index')
                ->with('error', 'La nómina de '.$planillas_turno->nombreDelMes().' está cerrada: reábrala o anúlela antes de anular la planilla.');
        }

        $planillas_turno->delete();

        return redirect()
            ->route('nomina.planillas-turnos.index')
            ->with('success', 'Planilla anulada: se eliminaron sus turnos.');
    }

    private function nominaCerrada(PlanillaTurno $planilla): bool
    {
        return LiquidacionNomina::query()
            ->where('anio', $planilla->anio)->where('mes', $planilla->mes)
            ->whereIn('tipo', [LiquidacionNomina::TIPO_MENSUAL, LiquidacionNomina::TIPO_QUINCENA])
            ->where('estado', LiquidacionNomina::ESTADO_APROBADA)
            ->exists();
    }
}
