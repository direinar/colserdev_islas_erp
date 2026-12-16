<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\LiquidacionNomina;
use App\Models\Nomina\LiquidacionNominaEmpleado;
use App\Models\Nomina\PlanillaTurno;
use App\Services\Nomina\ComprobantesNominaService;
use App\Services\Nomina\NominaLiquidacionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Nómina del mes y nóminas adicionales de liquidación de prestaciones sociales: novedades,
 * liquidación por empleado, forma de pago, aportes parafiscales, comprobantes y desprendibles.
 */
class LiquidacionNominaController extends Controller
{
    public function __construct(private NominaLiquidacionService $nomina, private ComprobantesNominaService $comprobantes) {}

    /**
     * Nómina acumulada: dos o más nóminas del mismo mes en una (las quincenas, o la del mes con una de
     * prestaciones): neto de cada empleado, forma de pago y comprobantes contables sumados.
     */
    public function acumulada(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:2'],
            'ids.*' => ['integer', 'exists:nomina_liquidaciones,id'],
        ], [
            'ids.required' => 'Marque al menos dos nóminas para acumular.',
            'ids.min' => 'Marque al menos dos nóminas para acumular.',
        ]);
        $liquidaciones = LiquidacionNomina::query()->with(['empleados.empleado', 'parametros'])
            ->whereIn('id', $validated['ids'])->orderBy('id')->get();

        if ($liquidaciones->contains(fn (LiquidacionNomina $liquidacion): bool => $liquidacion->estaAnulada())) {
            return redirect()->route('nomina.nominas.index')->with('error', 'Una nómina anulada no se acumula.');
        }
        if ($liquidaciones->unique(fn (LiquidacionNomina $liquidacion): string => $liquidacion->anio.'-'.$liquidacion->mes)->count() > 1) {
            return redirect()->route('nomina.nominas.index')->with('error', 'Solo se acumulan nóminas del mismo mes.');
        }

        $empleados = $liquidaciones->flatMap(fn (LiquidacionNomina $liquidacion): Collection => $liquidacion->empleados)
            ->groupBy('empleado_id')
            ->map(fn (Collection $filas): array => [
                'empleado' => $filas->first()->empleado,
                'netos' => $filas->mapWithKeys(fn (LiquidacionNominaEmpleado $fila): array => [$fila->liquidacion_id => $fila->neto_pagar])->all(),
                'devengado' => (float) $filas->sum('total_devengado'),
                'deducciones' => (float) $filas->sum('total_deducciones'),
                'neto' => (float) $filas->sum('neto_pagar'),
                'medio_pago' => $filas->last()->medio_pago,
            ])
            ->sortBy(fn (array $fila): string => $fila['empleado']->nombreParaNomina())
            ->values();

        return view('nomina.liquidaciones.acumulada', [
            'liquidaciones' => $liquidaciones,
            'empleados' => $empleados,
            'formaPago' => $this->comprobantes->formaDePagoAcumulada($liquidaciones),
            'comprobantes' => $this->comprobantes->acumulados($liquidaciones),
        ]);
    }

    public function index(): View
    {
        $liquidaciones = LiquidacionNomina::query()
            ->withCount('empleados')
            ->withSum('empleados as neto_total', 'neto_pagar')
            ->withSum('empleados as costo_total', 'costo_total')
            ->orderByDesc('anio')
            ->orderByDesc('mes')
            ->orderBy('id')
            ->get();
        $ultimaMensual = $liquidaciones->first(fn (LiquidacionNomina $liquidacion): bool => $liquidacion->esDeSueldos() && ! $liquidacion->estaAnulada());

        $siguiente = $ultimaMensual
            ? $ultimaMensual->inicioDelMes()->addMonth()
            : now()->startOfMonth();

        return view('nomina.liquidaciones.index', compact('liquidaciones', 'siguiente'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'tipo' => ['nullable', Rule::in(array_keys(LiquidacionNomina::TIPOS))],
            'quincena' => ['nullable', 'required_if:tipo,'.LiquidacionNomina::TIPO_QUINCENA, 'integer', Rule::in([1, 2])],
            'descripcion' => ['nullable', 'string', 'max:150'],
        ], [
            'quincena.required_if' => 'Elija la quincena (primera o segunda).',
        ]);
        $tipo = $validated['tipo'] ?? LiquidacionNomina::TIPO_MENSUAL;
        $quincena = $tipo === LiquidacionNomina::TIPO_QUINCENA ? (int) $validated['quincena'] : null;

        if ($conflicto = $this->sueldosYaLiquidados((int) $validated['anio'], (int) $validated['mes'], $tipo, $quincena)) {
            return back()->withInput()->withErrors(['mes' => $conflicto]);
        }

        $liquidacion = $this->nomina->crear((int) $validated['anio'], (int) $validated['mes'], $tipo, $quincena, $validated['descripcion'] ?? null);

        return redirect()
            ->route('nomina.nominas.show', $liquidacion)
            ->with('success', Str::ucfirst(mb_strtolower($liquidacion->titulo())).' creada con '.$liquidacion->empleados()->count().' empleado(s). Revise las novedades y guarde.');
    }

    public function show(LiquidacionNomina $nomina): View
    {
        $nomina->load(['parametros', 'empleados.empleado']);
        $nomina->setRelation('empleados', $nomina->empleados->sortBy(fn (LiquidacionNominaEmpleado $fila): string => $fila->empleado->nombreParaNomina())->values());

        return view('nomina.liquidaciones.show', [
            'liquidacion' => $nomina,
            'totales' => $this->nomina->totales($nomina),
            'formaPago' => $this->nomina->formaPago($nomina),
            'pagosNomina' => $this->comprobantes->formaDePago($nomina),
            'comprobantes' => collect($this->comprobantes->tiposDeNomina($nomina))->mapWithKeys(fn (string $tipo): array => [$tipo => $this->comprobantes->generar($tipo, $nomina)])->all(),
            'parafiscales' => $nomina->esDeSueldos() ? $this->comprobantes->parafiscalesAPagar($nomina) : null,
            'alertas' => $this->nomina->alertas($nomina),
            'mediosPago' => $this->nomina->mediosPago(),
            'planilla' => $nomina->planillaTurnos(),
        ]);
    }

    /**
     * Guarda las novedades del mes y recalcula.
     */
    public function update(Request $request, LiquidacionNomina $nomina): RedirectResponse
    {
        if (! $nomina->esEditable()) {
            return back()->with('error', $this->motivoNoEditable($nomina));
        }

        $validated = $request->validate([
            'filas' => ['nullable', 'array'],
            'filas.*.dias_trabajados' => ['required', 'integer', 'min:0', 'max:30'],
            'filas.*.dias_vacaciones_disfrutadas' => ['nullable', 'integer', 'min:0', 'max:30'],
            'filas.*.dias_vacaciones_dinero' => ['nullable', 'integer', 'min:0', 'max:90'],
            'filas.*.horas_nocturnas' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'filas.*.horas_festivas' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'filas.*.horas_extra_diurna' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'filas.*.horas_extra_nocturna' => ['nullable', 'numeric', 'min:0', 'max:200'],
            'filas.*.cesantias' => ['nullable', 'numeric', 'min:0'],
            'filas.*.intereses_cesantias' => ['nullable', 'numeric', 'min:0'],
            'filas.*.prima' => ['nullable', 'numeric', 'min:0'],
            'filas.*.anticipos' => ['nullable', 'numeric', 'min:0'],
            'filas.*.faltantes' => ['nullable', 'numeric', 'min:0'],
            'filas.*.medio_pago' => ['nullable', 'string', 'max:60'],
            'filas.*.observaciones' => ['nullable', 'string', 'max:500'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ], [
            'filas.*.dias_trabajados.max' => 'Los días trabajados van de 0 a 30.',
        ]);

        $filas = collect($validated['filas'] ?? [])->map(fn (array $fila): array => array_map(
            fn (mixed $valor): mixed => $valor === null ? 0 : $valor,
            array_diff_key($fila, array_flip(['medio_pago', 'observaciones'])),
        ) + ['medio_pago' => $fila['medio_pago'] ?? null, 'observaciones' => $fila['observaciones'] ?? null])->all();

        $this->nomina->guardarNovedades($nomina, $filas);
        $nomina->update(['observaciones' => $validated['observaciones'] ?? null]);

        return redirect()->route('nomina.nominas.show', $nomina)->with('success', 'Novedades guardadas y nómina recalculada.');
    }

    public function recargos(LiquidacionNomina $nomina): RedirectResponse
    {
        if (! $nomina->esEditable()) {
            return back()->with('error', $this->motivoNoEditable($nomina));
        }

        return $this->nomina->traerRecargos($nomina)
            ? back()->with('success', 'Horas nocturnas y festivas tomadas de la planilla de turnos de '.$nomina->nombreDelMes().'.')
            : back()->with('error', 'No existe la planilla de turnos de '.$nomina->nombreDelMes().'.');
    }

    public function sincronizar(LiquidacionNomina $nomina): RedirectResponse
    {
        if (! $nomina->esEditable()) {
            return back()->with('error', $this->motivoNoEditable($nomina));
        }

        $agregados = $this->nomina->sincronizarEmpleados($nomina);

        return back()->with('success', $agregados > 0 ? $agregados.' empleado(s) agregado(s) a la nómina.' : 'La nómina ya tiene a todos los empleados vinculados en el mes.');
    }

    public function quitarEmpleado(LiquidacionNomina $nomina, LiquidacionNominaEmpleado $fila): RedirectResponse
    {
        abort_unless($fila->liquidacion_id === $nomina->id, 404);

        if (! $nomina->esEditable()) {
            return back()->with('error', $this->motivoNoEditable($nomina));
        }

        $nombre = $fila->empleado->nombreParaNomina();
        $fila->delete();

        return back()->with('success', $nombre.' se quitó de la nómina.');
    }

    public function aprobar(Request $request, LiquidacionNomina $nomina): RedirectResponse
    {
        if (! $nomina->esEditable()) {
            return back()->with('error', $nomina->estaAnulada() ? $this->motivoNoEditable($nomina) : 'La nómina ya está cerrada.');
        }

        $this->nomina->recalcular($nomina);
        $formaPago = $this->nomina->formaPago($nomina);

        if ($nomina->empleados()->doesntExist()) {
            return back()->with('error', 'La nómina no tiene empleados.');
        }

        if ($nomina->empleados()->where('neto_pagar', '<', 0)->exists() || $nomina->empleados()->whereNull('medio_pago')->exists()) {
            return back()->with('error', 'Revise los avisos: hay empleados con neto negativo o sin medio de pago.');
        }

        // Cerrar la nómina: queda fija; la del mes o la de la segunda quincena cierra la planilla de turnos (sus recargos ya se pagaron).
        $nomina->update([
            'estado' => LiquidacionNomina::ESTADO_APROBADA,
            'aprobada_por' => $request->user()->name,
            'aprobada_at' => now(),
        ]);
        if ($nomina->cierraLaPlanilla()) {
            $nomina->planillaTurnos()?->update(['estado' => PlanillaTurno::ESTADO_CERRADA]);
        }

        return back()->with('success', Str::ucfirst(mb_strtolower($nomina->titulo())).' cerrada. Neto a pagar $'.number_format($formaPago['neto'], 0, ',', '.').'.');
    }

    /**
     * Reversar una nómina cerrada para corregirla: vuelve a quedar abierta.
     */
    public function reabrir(LiquidacionNomina $nomina): RedirectResponse
    {
        if ($nomina->estaAnulada()) {
            return back()->with('error', 'La nómina está anulada: no se puede reabrir. Cree una nueva.');
        }

        $nomina->update(['estado' => LiquidacionNomina::ESTADO_BORRADOR, 'aprobada_por' => null, 'aprobada_at' => null]);

        return back()->with('success', Str::ucfirst(mb_strtolower($nomina->titulo())).' reabierta para corregirla.');
    }

    /**
     * Anular una nómina (abierta o cerrada): se conserva con el motivo, pero no cuenta para los
     * acumulados, las prestaciones ni los certificados, y deja crear otra para el mismo periodo.
     */
    public function anular(Request $request, LiquidacionNomina $nomina): RedirectResponse
    {
        $validated = $request->validate(['motivo_anulacion' => ['required', 'string', 'max:500']], [
            'motivo_anulacion.required' => 'Escriba el motivo de la anulación.',
        ]);

        if ($nomina->estaAnulada()) {
            return back()->with('error', 'La nómina ya está anulada.');
        }

        $nomina->update([
            'estado' => LiquidacionNomina::ESTADO_ANULADA,
            'anulada_por' => $request->user()->name,
            'anulada_at' => now(),
            'motivo_anulacion' => $validated['motivo_anulacion'],
        ]);

        return back()->with('success', Str::ucfirst(mb_strtolower($nomina->titulo())).' anulada.');
    }

    /**
     * Cambio esporádico de la forma de pago de los empleados: no cambia los valores, solo el
     * comprobante (efectivo / bancos), por eso se permite también con la nómina cerrada.
     */
    public function mediosPago(Request $request, LiquidacionNomina $nomina): RedirectResponse
    {
        if ($nomina->estaAnulada()) {
            return back()->with('error', $this->motivoNoEditable($nomina));
        }

        $validated = $request->validate([
            'medios' => ['required', 'array'],
            'medios.*' => ['required', 'string', 'max:60'],
        ]);

        foreach ($nomina->empleados()->whereKey(array_keys($validated['medios']))->get() as $fila) {
            $fila->update(['medio_pago' => $validated['medios'][$fila->id]]);
        }

        return back()->with('success', 'Formas de pago actualizadas: el comprobante contable ya las tiene en cuenta.');
    }

    public function destroy(LiquidacionNomina $nomina): RedirectResponse
    {
        if (! $nomina->esEditable()) {
            return back()->with('error', $nomina->estaAnulada() ? 'La nómina está anulada y se conserva como registro.' : 'Una nómina cerrada no se elimina: reábrala o anúlela.');
        }

        $nombre = $nomina->nombreDelMes();
        $nomina->delete();

        return redirect()->route('nomina.nominas.index')->with('success', 'Nómina de '.$nombre.' eliminada.');
    }

    /**
     * Los sueldos de un mes van en una nómina del mes o en dos de quincena, no en ambas. Las
     * anuladas no cuentan.
     */
    private function sueldosYaLiquidados(int $anio, int $mes, string $tipo, ?int $quincena): ?string
    {
        if ($tipo === LiquidacionNomina::TIPO_PRESTACIONES) {
            return null;
        }

        $existentes = LiquidacionNomina::query()->vigentes()->where('anio', $anio)->where('mes', $mes)
            ->whereIn('tipo', [LiquidacionNomina::TIPO_MENSUAL, LiquidacionNomina::TIPO_QUINCENA])->get();

        if ($existentes->contains(fn (LiquidacionNomina $otra): bool => $otra->esMensual())) {
            return 'Ya existe la nómina de ese mes.';
        }
        if ($tipo === LiquidacionNomina::TIPO_MENSUAL && $existentes->isNotEmpty()) {
            return 'Ese mes ya se liquida por quincenas.';
        }
        if ($existentes->contains('quincena', $quincena)) {
            return 'Ya existe la nómina de esa quincena.';
        }

        return null;
    }

    private function motivoNoEditable(LiquidacionNomina $nomina): string
    {
        return $nomina->estaAnulada() ? 'La nómina está anulada: no se puede modificar.' : 'La nómina está cerrada: reábrala para modificarla.';
    }

    /**
     * Desprendibles para imprimir: todos o el de un empleado (?fila=), dos por hoja (media hoja,
     * ?por_pagina=2, por defecto) o uno por hoja (?por_pagina=1).
     */
    public function desprendibles(Request $request, LiquidacionNomina $nomina): View
    {
        return view('nomina.liquidaciones.desprendibles', $this->datosDesprendibles($request, $nomina) + ['paraPdf' => false]);
    }

    public function desprendiblesPdf(Request $request, LiquidacionNomina $nomina): Response
    {
        $datos = $this->datosDesprendibles($request, $nomina);
        $nombre = $datos['filas']->count() === 1
            ? 'desprendible-'.Str::slug($datos['filas']->first()->empleado->nombreParaNomina()).'-'.$nomina->anio.'-'.str_pad((string) $nomina->mes, 2, '0', STR_PAD_LEFT)
            : 'desprendibles-nomina-'.$nomina->anio.'-'.str_pad((string) $nomina->mes, 2, '0', STR_PAD_LEFT);

        return Pdf::loadView('nomina.liquidaciones.desprendibles', $datos + ['paraPdf' => true])
            ->setPaper('letter')
            ->download($nombre.'.pdf');
    }

    /**
     * @return array{liquidacion: LiquidacionNomina, filas: Collection<int, LiquidacionNominaEmpleado>, porPagina: int}
     */
    private function datosDesprendibles(Request $request, LiquidacionNomina $nomina): array
    {
        $filas = $nomina->empleados()->with('empleado')
            ->when($request->integer('fila'), fn ($query, int $fila) => $query->whereKey($fila))
            ->get()
            ->sortBy(fn (LiquidacionNominaEmpleado $fila): string => $fila->empleado->nombreParaNomina())
            ->values();

        abort_if($filas->isEmpty(), 404);

        return ['liquidacion' => $nomina->load('parametros'), 'filas' => $filas, 'porPagina' => $request->integer('por_pagina') === 1 ? 1 : 2];
    }
}
