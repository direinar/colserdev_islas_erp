<?php

namespace App\Http\Controllers;

use App\Models\Conteo;
use App\Services\ComprobanteConteoService;
use App\Services\ConteoExcelService;
use App\Services\ConteoService;
use App\Support\DescargaExcel;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Módulo CONTEO: cuadre del efectivo de la EDS. Cada tabla de la plantilla es un submódulo
 * (Conteo::SECCIONES) que se guarda por separado sobre el mismo conteo.
 */
class ConteoController extends Controller
{
    public function index(): View
    {
        return view('conteos.index', [
            'conteos' => Conteo::query()->with('user')->orderByDesc('numero')->paginate(20),
            'esPrimero' => ! Conteo::query()->exists(),
        ]);
    }

    public function store(Request $request, ConteoService $conteos): RedirectResponse
    {
        $esPrimero = ! Conteo::query()->exists();

        $validated = $request->validate([
            'fecha' => ['required', 'date'],
            // El primer conteo trae el punto de partida (como el saldo inicial de cartera).
            'consignacion_anterior' => [$esPrimero ? 'required' : 'nullable', 'integer', 'min:0'],
            'saldo_moneda_inicial' => [$esPrimero ? 'required' : 'nullable', 'string', 'max:30'],
        ], [
            'consignacion_anterior.required' => 'Digite el último No. de consignación del conteo anterior (punto de partida).',
            'saldo_moneda_inicial.required' => 'Digite el saldo de moneda con el que arranca el control de moneda.',
        ]);

        $conteo = $conteos->crear($validated, $request->user());

        return redirect()->route('conteos.seccion', [$conteo, 'efectivo'])
            ->with('success', 'Conteo No. '.$conteo->numero.' creado. Digite el cuadre de efectivo.');
    }

    public function seccion(Request $request, Conteo $conteo, string $seccion, ConteoService $conteos, ComprobanteConteoService $comprobantes): View|RedirectResponse
    {
        // Pestañas que se unieron a otras (enlaces anteriores): los retiros antes del cierre van en
        // el cuadre de efectivo y la consignación en bancos en el cuadre del conteo.
        if ($seccion === 'retiros') {
            return redirect()->route('conteos.seccion', [$conteo, 'efectivo']);
        }
        if ($seccion === 'aplicaciones') {
            return redirect()->to(route('conteos.seccion', [$conteo, 'gastos']).'#aplicaciones');
        }

        abort_unless(array_key_exists($seccion, Conteo::SECCIONES), 404);

        $conteo->load(['billetes', 'movimientos.cuenta', 'consignaciones.turno', 'aplicaciones.cuenta']);

        return view('conteos.secciones.'.$seccion, [
            'conteo' => $conteo,
            'seccion' => $seccion,
            'resumen' => $conteos->resumen($conteo),
            'editable' => $conteo->esUltimo(),
            // Conteo cerrado: administración corrige retiros, gastos y destino de los fondos.
            'editableCerrado' => ! $conteo->esUltimo() && in_array($seccion, Conteo::SECCIONES_EDITABLES_CERRADO, true) && $request->user()->isAdministrador(),
            'listaConteos' => Conteo::query()->orderByDesc('numero')->get(['id', 'numero', 'fecha']),
            'fueraDeConsecutivo' => $seccion === 'consignaciones' ? $conteos->fueraDeConsecutivo($conteo) : collect(),
            // Tabla de DESTINOS DE LOS FONDOS DEL CONTEO (cuenta, destino, tercero y NIT).
            'cuentas' => in_array($seccion, ['efectivo', 'gastos', 'moneda'], true) ? $comprobantes->cuentas() : collect(),
            'comprobante' => $seccion === 'comprobante' ? $comprobantes->comprobante($conteo) : null,
        ]);
    }

    public function guardar(Request $request, Conteo $conteo, string $seccion, ConteoService $conteos): RedirectResponse
    {
        abort_unless(array_key_exists($seccion, Conteo::SECCIONES), 404);

        // El comprobante contable es de solo consulta: sale de los destinos de los fondos.
        abort_if($seccion === 'comprobante', 404);

        $fila = ['nullable', 'string', 'max:30'];
        $reglas = match ($seccion) {
            'efectivo' => [
                'billetes' => ['nullable', 'array'],
                'billetes.*.denominacion' => ['nullable', Rule::in(Conteo::DENOMINACIONES)],
                'billetes.*.valor' => $fila,
                'moneda' => $fila,
                // Retiros antes de este cierre (misma pantalla): concepto de la lista del destino de los fondos.
                'filas' => ['nullable', 'array'],
                'filas.*.conteo_cuenta_id' => ['nullable', 'integer', 'exists:conteo_cuentas,id'],
                'filas.*.valor' => $fila,
            ],
            'consignaciones' => [
                'ultima_consignacion' => ['required', 'integer', 'min:1'],
                'consignacion_anterior' => ['nullable', 'integer', 'min:0'],
                // Cambio de talonario (opcional) y filas manuales.
                'talonario_fin' => ['nullable', 'integer', 'min:0'],
                'talonario_inicio' => ['nullable', 'integer', 'min:1'],
                'manuales' => ['nullable', 'array'],
                'manuales.*.numero' => ['nullable', 'string', 'max:40'],
                'manuales.*.valor' => $fila,
                'manuales.*.concepto' => ['nullable', 'string', 'max:200'],
            ],
            // Cuadre del conteo: gastos y retiros (filas) y destino de los fondos del conteo.
            'gastos' => [
                'filas' => ['nullable', 'array'],
                'filas.*.conteo_cuenta_id' => ['nullable', 'integer', 'exists:conteo_cuentas,id'],
                'filas.*.valor' => $fila,
                'aplicaciones' => ['nullable', 'array'],
                'aplicaciones.*.conteo_cuenta_id' => ['nullable', 'integer', 'exists:conteo_cuentas,id'],
                'aplicaciones.*.valor' => $fila,
            ],
            // Control de moneda: retiros con concepto de la lista del destino de los fondos.
            default => [
                'filas' => ['nullable', 'array'],
                'filas.*.conteo_cuenta_id' => ['nullable', 'integer', 'exists:conteo_cuentas,id'],
                'filas.*.valor' => $fila,
                'saldo_moneda_inicial' => $fila,
            ],
        };

        $conteos->guardar($conteo, $seccion, $request->validate($reglas, [
            'ultima_consignacion.required' => 'Digite el último No. de consignación de este conteo.',
        ]), $request->user()->isAdministrador());

        return redirect()->route('conteos.seccion', [$conteo, $seccion])
            ->with('success', Conteo::SECCIONES[$seccion].' del conteo No. '.$conteo->numero.' guardado.');
    }

    /**
     * El conteo completo, con todas sus tablas, para imprimir.
     */
    public function reporte(Conteo $conteo, ConteoService $conteos): View
    {
        return view('conteos.reporte', $this->datosReporte($conteo, $conteos) + ['paraPdf' => false]);
    }

    public function pdf(Conteo $conteo, ConteoService $conteos): Response
    {
        return Pdf::loadView('conteos.reporte', $this->datosReporte($conteo, $conteos) + ['paraPdf' => true])
            ->setPaper('letter')
            ->download('conteo-'.$conteo->numero.'-'.$conteo->fecha->format('Y-m-d').'.pdf');
    }

    public function exportar(Conteo $conteo, ConteoExcelService $excel): StreamedResponse
    {
        return DescargaExcel::respuesta($excel->generar($conteo), 'conteo-'.$conteo->numero.'-'.$conteo->fecha->format('Y-m-d').'.xlsx');
    }

    /**
     * @return array<string, mixed>
     */
    private function datosReporte(Conteo $conteo, ConteoService $conteos): array
    {
        $conteo->load(['billetes', 'movimientos', 'consignaciones.turno', 'aplicaciones.cuenta', 'aplicaciones.destino', 'aplicaciones.tercero', 'user']);

        return ['conteo' => $conteo, 'resumen' => $conteos->resumen($conteo)];
    }
}
