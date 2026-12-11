<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Models\Nomina\LiquidacionNomina;
use App\Services\Nomina\ComprobantesNominaService;
use App\Services\Nomina\NominaLiquidacionService;
use App\Services\Nomina\PrestacionesSocialesService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Prima semestral (liquidador masivo) y consolidación anual de cesantías, intereses y vacaciones.
 * La prima y los intereses calculados se pueden llevar a una nómina en borrador para pagarlos.
 */
class PrestacionSocialController extends Controller
{
    public function __construct(private PrestacionesSocialesService $prestaciones) {}

    public function prima(Request $request): View
    {
        $request->validate([
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'semestre' => ['nullable', 'integer', Rule::in([1, 2])],
        ]);
        $anio = $request->integer('anio') ?: now()->year;
        $semestre = $request->integer('semestre') ?: (now()->month <= 6 ? 1 : 2);

        return view('nomina.prestaciones.prima', [
            'anio' => $anio,
            'semestre' => $semestre,
            'filas' => $this->prestaciones->primaSemestral($anio, $semestre),
            'destino' => ['anio' => $anio, 'mes' => $semestre === 1 ? 6 : 12],
        ]);
    }

    public function consolidacion(Request $request, ComprobantesNominaService $comprobantes): View
    {
        $request->validate(['anio' => ['nullable', 'integer', 'min:2020', 'max:2100']]);
        $anio = $request->integer('anio') ?: now()->year;

        return view('nomina.prestaciones.consolidacion', [
            'anio' => $anio,
            'filas' => $this->prestaciones->consolidacion($anio),
            'destino' => ['anio' => $anio + 1, 'mes' => 1],
            'comprobante' => $comprobantes->generar('consolidacion', $anio),
        ]);
    }

    /**
     * Lleva la prima o los intereses de cesantías calculados a la nómina de liquidación de prestaciones
     * sociales del mes (adicional a la del mes): usa la que esté abierta o crea una nueva.
     */
    public function aplicar(Request $request, NominaLiquidacionService $nomina): RedirectResponse
    {
        $validated = $request->validate([
            'concepto' => ['required', Rule::in(['prima', 'intereses_cesantias'])],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'between:1,12'],
            'valores' => ['required', 'array'],
            'valores.*' => ['numeric', 'min:0'],
        ]);

        $liquidacion = LiquidacionNomina::query()
            ->where('tipo', LiquidacionNomina::TIPO_PRESTACIONES)->where('anio', $validated['anio'])->where('mes', $validated['mes'])
            ->where('estado', LiquidacionNomina::ESTADO_BORRADOR)->latest('id')->first();

        $liquidacion ??= $nomina->crear((int) $validated['anio'], (int) $validated['mes'], LiquidacionNomina::TIPO_PRESTACIONES);
        $aplicados = 0;

        DB::transaction(function () use ($liquidacion, $validated, &$aplicados): void {
            foreach ($liquidacion->empleados()->get() as $fila) {
                if (array_key_exists($fila->empleado_id, $validated['valores'])) {
                    $fila->update([$validated['concepto'] => round((float) $validated['valores'][$fila->empleado_id])]);
                    $aplicados++;
                }
            }
        });
        $nomina->recalcular($liquidacion);

        $concepto = $validated['concepto'] === 'prima' ? 'Prima' : 'Intereses de cesantías';

        return redirect()->route('nomina.nominas.show', $liquidacion)
            ->with('success', $concepto.' llevada a la '.mb_strtolower($liquidacion->titulo()).' (No. '.$liquidacion->id.') para '.$aplicados.' empleado(s).');
    }
}
